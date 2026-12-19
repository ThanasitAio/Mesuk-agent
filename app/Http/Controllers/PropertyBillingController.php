<?php

namespace App\Http\Controllers;

use App\Helpers\HappyestInvoiceBridge;
use App\Helpers\MenuCounts;
use App\Models\HrCompany;
use App\Models\HrInvoice;
use App\Models\HrPaymentRecord;
use App\Models\HrProperty;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class PropertyBillingController extends Controller
{
    public function index()
    {
        $agentCode = session('agent_code');

        $properties = HrProperty::where('manager_agent_code', $agentCode)
            ->with(['propertyStatus', 'activeBookings.customer', 'activeBookings.paymentRecords', 'activeBookings.invoices', 'primaryImageMedia'])
            ->get();

        MenuCounts::putSlip((string) $agentCode, $properties); // ตัวเลขหลังเมนู "แนบสลิป" ตรงกับหน้านี้ทันที

        $withContract    = $properties->filter(fn ($p) => $p->activeBookings->isNotEmpty())->values();
        $withoutContract = $properties->reject(fn ($p) => $p->activeBookings->isNotEmpty())->values();

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Property',
            action: 'VIEW',
            description: 'ดูรายการอสังหาริมทรัพย์ที่ดูแล'
        );

        return view('properties.index', compact('withContract', 'withoutContract'));
    }

    public function show(Request $request, HrProperty $property)
    {
        if ($property->manager_agent_code !== session('agent_code')) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงอสังหาริมทรัพย์นี้');
        }

        $property->load(['owner', 'imageMedia']);

        // ปกติจะมี active booking แค่รายการเดียว แต่ช่วงต่อสัญญา (สัญญาเดิมยังไม่ปิด + สัญญาใหม่เปิดแล้ว)
        // อาจมีซ้อนกัน 2 รายการ - ดึงมาทั้งหมดเพื่อให้เลือกดูทีละรายการผ่าน ?booking= ได้ ไม่ซ่อนรายการเดิม
        $activeBookings = $property->activeBookings()->with(['customer'])->orderBy('id')->get();

        $bookingId = $request->query('booking');
        $booking = $bookingId
            ? $activeBookings->firstWhere('id', (int) $bookingId)
            : $activeBookings->sortByDesc('id')->first();

        if (! $booking) {
            return redirect()->route('properties.index')
                ->with('error', 'อสังหาริมทรัพย์นี้ยังไม่มีการจอง');
        }

        $booking->load(['paymentRecords', 'invoices']);
        // กัน lazy-load ต่อแถวตอนเรียก resolveInvoiceMatch() ใน buildRecordMeta() (ดู
        // HrPaymentRecord::resolveInvoiceMatch()) - booking ที่ setRelation ไว้มี invoices eager-loaded มาแล้ว
        $booking->paymentRecords->each(fn ($r) => $r->setRelation('booking', $booking));

        // งาน #81: ใบแจ้งหนี้ของรายการที่แนบสลิปได้ต้องตรงข้อมูลล่าสุดก่อนผู้บริหารโครงการเห็นยอด - happyest อัปเดตให้เอง
        // (HappyestInvoiceBridge) แล้วโหลดใบ/ยอดใหม่ · ใบต้องออกใหม่ = ปิดปุ่มแนบสลิปของรายการนั้นพร้อมเหตุผล
        $invoiceCheck = HappyestInvoiceBridge::prepareSlip(
            $booking->id,
            $booking->paymentRecords->filter(fn ($r) => $r->canUploadSlip($booking))->pluck('id')->all(),
            'view'
        );
        if ($invoiceCheck['refreshed']) {
            $booking->load(['paymentRecords', 'invoices']);
            $booking->paymentRecords->each(fn ($r) => $r->setRelation('booking', $booking));
        }

        $otherActiveBookings = $activeBookings->reject(fn ($b) => $b->id === $booking->id)->values();

        $company = HrCompany::getActive();
        $billing = $this->buildBillingContext($booking, $property, $company);
        foreach ($invoiceCheck['blocked'] as $recordId => $block) {
            if (isset($billing['recordMeta'][$recordId])) {
                $billing['recordMeta'][$recordId]['can_upload'] = false;
                $billing['recordMeta'][$recordId]['invoice_block'] = $block;
            }
        }

        $invoices = HrInvoice::where('booking_id', $booking->id)
            ->where('status', 'approved')
            ->orderBy('approved_at', 'desc')
            ->get();

        // เกณฑ์เดียวกับหน้ารายการ (/properties): ทรัพย์ว่าง/การจองยังเป็น deposit_confirmed ไม่นับว่า "ค้างแนบสลิป"
        $slipEligible = $this->slipEligible($property, $booking);
        $slipDueUntil = now()->endOfMonth();
        // บิลที่เพิ่งแนบสลิป (flash จาก uploadSlip) - หน้าเปิดแท็บ "แนบแล้ว" และไฮไลต์บิลนั้นให้เห็นว่าข้อมูลอยู่ครบ
        $attachedRecordId = session('attached_record');

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Property',
            action: 'VIEW',
            description: "ดูรอบบิลของ {$property->title} (#{$property->property_code})"
        );

        return view('properties.show', array_merge(
            compact('property', 'booking', 'company', 'invoices', 'otherActiveBookings', 'invoiceCheck', 'slipEligible', 'slipDueUntil', 'attachedRecordId'),
            $billing
        ));
    }

    public function togglePrePay(Request $request, HrProperty $property)
    {
        if ($property->manager_agent_code !== session('agent_code')) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงอสังหาริมทรัพย์นี้');
        }

        $booking = $property->activeBooking()->with('paymentRecords')->first();
        abort_if(! $booking, 404, 'ไม่พบข้อมูลการจอง');

        if ($booking->isContractSent()) {
            return redirect()
                ->route('properties.show', $property->id)
                ->with('error', 'สัญญาส่งแล้ว ไม่จำเป็นต้องเปิดเงื่อนไขนี้');
        }

        if (! $booking->hasInitialPaymentsUploaded()) {
            return redirect()
                ->route('properties.show', $property->id)
                ->with('error', 'ยังไม่ได้อัปโหลดสลิปมัดจำ ไม่สามารถสลับสถานะได้');
        }

        $newValue = ! $booking->allow_pay_before_contract;
        $booking->update(['allow_pay_before_contract' => $newValue]);
        MenuCounts::forgetSlip(session('agent_code'));

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Property',
            action: 'UPDATE',
            description: ($newValue ? 'เปิด' : 'ปิด') . "ชำระค่าเช่าก่อนสัญญา - {$property->title}"
        );

        return redirect()
            ->route('properties.show', $property->id)
            ->with('success', ($newValue ? 'เปิด' : 'ปิด') . 'การชำระค่าเช่าก่อนสัญญาเรียบร้อย');
    }

    public function uploadSlip(Request $request, HrPaymentRecord $record)
    {
        $record->load('booking.paymentRecords', 'booking.invoices');
        $booking = $record->booking;
        abort_if(! $booking, 404, 'ไม่พบข้อมูลการจอง');

        $property = HrProperty::where('id', $booking->property_id)
            ->where('manager_agent_code', session('agent_code'))
            ->firstOrFail();

        if (! $record->canUploadSlip($booking)) {
            if (in_array($record->payment_type, ['monthly_rent', 'utility'], true) && ! $record->hasIssuedInvoice($booking)) {
                $invoiceTypeLabel = $record->payment_type === 'utility' ? 'ค่าน้ำ/ไฟ' : 'ค่าเช่า';

                return back()->with('error', "ยังไม่เปิดใบแจ้งหนี้สำหรับ{$invoiceTypeLabel}งวดนี้ ไม่สามารถแนบสลิปได้");
            }

            return back()->with('error', 'รายการนี้ไม่สามารถอัพโหลดสลิปได้ในขั้นตอนปัจจุบัน');
        }

        $request->validate([
            'payment_slips'    => 'required|array|min:1|max:5',
            'payment_slips.*'  => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'transfer_date'    => 'required|date|before_or_equal:today',
            'rental_types'     => 'nullable|array',
            'rental_types.*'   => 'string|in:rent,land_tax,side_area,utility,deposit,processing_fee',
        ], [
            'payment_slips.required'  => 'กรุณาเลือกไฟล์สลิปอย่างน้อย 1 ไฟล์',
            'payment_slips.max'       => 'อัพโหลดได้สูงสุด 5 ไฟล์',
            'payment_slips.*.mimes'   => 'ไฟล์ต้องเป็น JPG, PNG หรือ PDF เท่านั้น',
            'payment_slips.*.max'     => 'ขนาดแต่ละไฟล์ต้องไม่เกิน 5MB',
            'transfer_date.required'  => 'กรุณาระบุวันที่โอน',
            'transfer_date.date'      => 'วันที่โอนไม่ถูกต้อง',
            'transfer_date.before_or_equal' => 'วันที่โอนต้องไม่เกินวันนี้',
        ]);

        // งาน #81: ใบแจ้งหนี้ต้องตรงข้อมูลล่าสุดก่อนรับสลิป (happyest อัปเดตให้เอง) - ตรวจไม่ได้ = ยังไม่รับ (สลิปที่แนบล็อกใบไว้ตลอด)
        $invoiceCheck = HappyestInvoiceBridge::prepareSlip($booking->id, [$record->id], 'upload');
        if (! $invoiceCheck['ok']) {
            return back()->with('error', 'ตรวจใบแจ้งหนี้กับระบบหลักไม่สำเร็จ ('.$invoiceCheck['error'].') ยังแนบสลิปไม่ได้ ลองอีกครั้ง หรือแจ้งทีมงาน');
        }
        if ($block = $invoiceCheck['blocked'][$record->id] ?? null) {
            return back()->with('error', "ใบแจ้งหนี้ {$block['code']} ต้องออกใหม่ แจ้งทีมงานให้ออกใบใหม่ก่อน แล้วจึงแนบสลิป · เหตุผล: {$block['reason']}");
        }
        // เปลี่ยนยอด/บัญชีรับเงิน/วันครบกำหนด = ให้ดูใบใหม่ก่อน · เปลี่ยนแค่หัวใบ/ข้อมูลประกอบ = อัปเดตแล้วรับสลิปต่อ
        $mustRecheck = array_filter($invoiceCheck['refreshed'], fn ($r) => $r['pay'] ?? true);
        if ($mustRecheck) {
            return back()->with('error', 'ใบแจ้งหนี้เพิ่งอัปเดตตามข้อมูลล่าสุด: '.HappyestInvoiceBridge::refreshedText($mustRecheck)
                .' ตรวจยอดและบัญชีที่ลูกค้าต้องโอนอีกครั้ง แล้วแนบสลิปใหม่');
        }

        $bookingId = $record->booking_id;
        $paidAt = \Carbon\Carbon::parse($request->input('transfer_date'))->setTimeFrom(now());

        $rentalTypeLabels = HrPaymentRecord::rentalTypeLabels();
        $rentalTypeTags = array_values($request->input('rental_types', []));
        // รับเฉพาะประเภทที่มีอยู่จริงในบิลนี้ (เหมือนปุ่มใน popup) - เงินมัดจำ/ค่าดำเนินการไม่มีปุ่มให้เลือก จึงคงแท็กเดิมไว้
        $applicableRentalTags = $record->applicableRentalTypeTags();
        if (! empty($applicableRentalTags)) {
            $rentalTypeTags = array_values(array_intersect($rentalTypeTags, $applicableRentalTags));
        }
        $selectedRentalTypes = collect($rentalTypeTags)
            ->map(fn ($key) => $rentalTypeLabels[$key] ?? $key)
            ->implode(', ');

        // ค่าน้ำ/ไฟต้องแนบจากรายการของตัวเองเท่านั้น เพื่อให้สถานะใบแจ้งหนี้และประเภทสลิปใน popup ชัดเจน
        $linkedUtilityRecord = null;

        if ($record->payment_status === 'failed') {
            $oldSlips = $record->payment_slips ?? [];
            if ($record->payment_slip_path && ! in_array($record->payment_slip_path, $oldSlips, true)) {
                $oldSlips[] = $record->payment_slip_path;
            }
            foreach ($oldSlips as $oldPath) {
                Storage::disk('payment_storage')->delete($oldPath);
            }
            // ล้างชื่อไฟล์เดิมด้วย: ไฟล์ถูกลบไปแล้ว ถ้ายังค้างใน payment_slips สลิปใบแรกของบิลจะเปิดไม่ได้ (404) ทั้งที่นี่และฝั่งแอดมิน
            $record->update(['payment_slip_batches' => [], 'payment_slips' => [], 'payment_slip_path' => null]);
        }

        $newPaths = [];
        foreach ($request->file('payment_slips') as $file) {
            $path       = $file->store("payment_slips/{$bookingId}", 'payment_storage');
            $newPaths[] = $path;
        }

        $managerName = session('agent_name');

        // แนบสลิปรอบนี้เข้า payment_slip_batches - ไม่ล้างรอบก่อนหน้า รองรับจ่ายหลายรอบ/หลายวันต่อ 1 บิล
        $record->appendSlipBatch($newPaths, $paidAt, $rentalTypeTags, 'agent_manager', $managerName);

        if ($linkedUtilityRecord) {
            $linkedUtilityRecord->appendSlipBatch($newPaths, $paidAt, $rentalTypeTags, 'agent_manager', $managerName);
        }

        $booking->updatePaymentStatus();

        MenuCounts::forgetSlip(session('agent_code'));

        $logDescription = $linkedUtilityRecord
                ? "แนบสลิปแทนลูกค้า (รวม): {$record->getTypeLabel()} + ค่าน้ำ/ไฟ - {$property->title}"
                : "แนบสลิปแทนลูกค้า: {$record->getTypeLabel()} - {$property->title}";
        $logDescription .= " | วันที่โอน: {$paidAt->format('d/m/Y')}";
        if ($selectedRentalTypes !== '') {
            $logDescription .= " | ประเภท: {$selectedRentalTypes}";
        }

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Property',
            action: 'CREATE',
            description: $logDescription
        );

        $successMessage = $linkedUtilityRecord
                ? 'อัพโหลดสลิปรวม (ค่าเช่า + ค่าน้ำ/ไฟ) เรียบร้อยแล้ว รอการตรวจสอบจากทีมงาน'
                : "แนบสลิป {$record->getBillLabel()} เรียบร้อยแล้ว รอทีมงานตรวจสอบ";
        // บอกวันที่โอนที่บันทึก (ค่าปรับล่าช้านับถึงวันนี้) ให้เห็นอีกครั้งว่าตรงกับสลิป
        $successMessage .= ' · วันที่โอน ' . \App\Helpers\ThaiDate::format($paidAt, 'j M Y');

        // บอกบิลที่ยังค้างแนบของสัญญาเดียวกัน (ค่าเช่ากับค่าน้ำ/ไฟเป็นคนละบิล ต้องแนบทีละบิล) กันเข้าใจผิดว่าแนบครบแล้ว
        $remaining = $this->remainingSlipLabels($booking, $property, $record->id);
        if (! empty($remaining)) {
            $successMessage .= ' · ยังไม่ได้แนบ: ' . implode(', ', $remaining) . ' (ต้องแนบแยกบิล)';
        } else {
            $successMessage .= ' · ไม่มีบิลที่ค้างแนบสลิปแล้ว';
        }

        return redirect()
            ->route('properties.show', ['property' => $property->id, 'booking' => $booking->id])
            ->with('success', $successMessage)
            ->with('attached_record', $record->id);
    }

    private function slipEligible(HrProperty $property, $booking): bool
    {
        return optional($property->propertyStatus)->slug !== 'available'
            && $booking->status !== 'deposit_confirmed';
    }

    /** ชื่อบิลที่ถึงกำหนดแล้วแต่ยังไม่ได้แนบ (หรือถูกปฏิเสธต้องแนบใหม่) ของสัญญานี้ ไม่รวมบิลที่เพิ่งแนบ */
    private function remainingSlipLabels($booking, HrProperty $property, int $exceptRecordId): array
    {
        $booking->load(['paymentRecords', 'invoices']);
        $eligible = $this->slipEligible($property, $booking);
        $dueUntil = now()->endOfMonth();

        return $booking->paymentRecords
            ->reject(fn ($r) => $r->id === $exceptRecordId)
            ->filter(fn ($r) => in_array($r->slipUiState($booking, $eligible, $dueUntil), ['needed', 'rejected'], true))
            ->map(fn ($r) => $r->getBillLabel())
            ->values()
            ->all();
    }

    public function cancelSlip(HrPaymentRecord $record)
    {
        $record->load('booking.paymentRecords');
        $booking = $record->booking;
        abort_if(! $booking, 404, 'ไม่พบข้อมูลการจอง');

        $property = HrProperty::where('id', $booking->property_id)
            ->where('manager_agent_code', session('agent_code'))
            ->firstOrFail();

        if ($record->payment_status !== 'pending_verification') {
            return back()->with('error', 'ไม่สามารถยกเลิกสลิปได้ - สถานะไม่ใช่รอตรวจสอบ');
        }

        $oldSlipPath = $record->payment_slip_path;
        $oldSlips    = $record->payment_slips ?? [];
        $allPaths    = $oldSlips;
        if ($oldSlipPath && ! in_array($oldSlipPath, $allPaths, true)) {
            $allPaths[] = $oldSlipPath;
        }
        foreach ($allPaths as $path) {
            Storage::disk('payment_storage')->delete($path);
        }

        $record->update([
            'payment_slip_path' => null,
            'payment_slips'     => null,
            'payment_slip_batches' => null,
            'payment_status'    => 'pending',
            'paid_at'           => null,
        ]);

        // ถ้าเป็นค่าเช่า/ค่าน้ำ-ไฟที่แนบสลิปรวมกัน (utility combo) ให้รีเซ็ตอีกฝั่งที่ใช้สลิปเดียวกันด้วย
        if (in_array($record->payment_type, ['monthly_rent', 'utility'], true) && $oldSlipPath) {
            $linkedType = $record->payment_type === 'monthly_rent' ? 'utility' : 'monthly_rent';
            $linked = $booking->paymentRecords
                ->where('payment_type', $linkedType)
                ->where('payment_status', 'pending_verification')
                ->filter(fn ($r) => $r->payment_slip_path === $oldSlipPath)
                ->first();

            if ($linked) {
                $linked->update([
                    'payment_slip_path' => null,
                    'payment_slips'     => null,
                    'payment_slip_batches' => null,
                    'payment_status'    => 'pending',
                    'paid_at'           => null,
                ]);
            }
        }

        $booking->updatePaymentStatus();

        MenuCounts::forgetSlip(session('agent_code'));

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Property',
            action: 'DELETE',
            description: "ยกเลิกสลิป: {$record->getTypeLabel()} - {$property->title}"
        );

        return redirect()
            ->route('properties.show', $property->id)
            ->with('success', 'ยกเลิกสลิปเรียบร้อยแล้ว สามารถแนบสลิปใหม่ได้');
    }

    public function cancelSlipBatch(Request $request, HrPaymentRecord $record, int $batchIndex)
    {
        $record->load('booking.paymentRecords');
        $booking = $record->booking;
        abort_if(! $booking, 404, 'ไม่พบข้อมูลการจอง');

        $property = HrProperty::where('id', $booking->property_id)
            ->where('manager_agent_code', session('agent_code'))
            ->firstOrFail();

        if ($record->payment_status !== 'pending_verification') {
            return back()->with('error', 'ไม่สามารถยกเลิกสลิปได้ - สถานะไม่ใช่รอตรวจสอบ');
        }

        $batches = $record->payment_slip_batches ?? [];

        if (! isset($batches[$batchIndex])) {
            return back()->with('error', 'ไม่พบรายการสลิปที่ต้องการยกเลิก');
        }

        $removedBatch = $batches[$batchIndex];
        unset($batches[$batchIndex]);
        $batches = array_values($batches);

        // ลบไฟล์เฉพาะที่ไม่ได้ถูกอ้างอิงโดย batch อื่นที่เหลืออยู่ (ของ record นี้เอง หรือ record คู่ combo ที่แชร์สลิปเดียวกัน)
        $remainingPaths = collect($batches)->flatMap(fn ($b) => $b['paths'] ?? [])
            ->merge(
                $booking->paymentRecords
                    ->where('id', '!=', $record->id)
                    ->flatMap(fn ($r) => collect($r->payment_slip_batches ?? [])->flatMap(fn ($b) => $b['paths'] ?? []))
            )->all();

        foreach ($removedBatch['paths'] ?? [] as $path) {
            if (! in_array($path, $remainingPaths, true)) {
                Storage::disk('payment_storage')->delete($path);
            }
        }

        if (empty($batches)) {
            $record->update([
                'payment_slip_path'    => null,
                'payment_slips'        => null,
                'payment_slip_batches' => null,
                'payment_status'       => 'pending',
                'paid_at'              => null,
            ]);
        } else {
            $allPaths  = collect($batches)->flatMap(fn ($b) => $b['paths'] ?? [])->values()->all();
            $lastBatch = end($batches);
            $record->update([
                'payment_slip_batches' => $batches,
                'payment_slips'        => $allPaths,
                'payment_slip_path'    => $allPaths[0] ?? null,
                'paid_at'              => $lastBatch['transfer_date'] ?? $record->paid_at,
            ]);
        }

        $booking->updatePaymentStatus();

        $rentalLabels = collect($removedBatch['rental_type_tags'] ?? [])
            ->map(fn ($k) => HrPaymentRecord::rentalTypeLabels()[$k] ?? $k)
            ->implode(', ');

        $logDescription = "ยกเลิกสลิปบางรายการ: {$record->getTypeLabel()} - {$property->title}";
        $logDescription .= ' | วันที่โอน: ' . \Carbon\Carbon::parse($removedBatch['transfer_date'])->format('d/m/Y');
        if ($rentalLabels !== '') {
            $logDescription .= " | ประเภท: {$rentalLabels}";
        }

        MenuCounts::forgetSlip(session('agent_code'));

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Property',
            action: 'DELETE',
            description: $logDescription
        );

        return redirect()
            ->route('properties.show', $property->id)
            ->with('success', 'ยกเลิกสลิปรายการนี้เรียบร้อยแล้ว');
    }

    public function deleteSlip(HrPaymentRecord $record, int $index)
    {
        $record->load('booking.paymentRecords');
        $booking = $record->booking;
        abort_if(! $booking, 404, 'ไม่พบข้อมูลการจอง');

        $property = HrProperty::where('id', $booking->property_id)
            ->where('manager_agent_code', session('agent_code'))
            ->firstOrFail();

        if ($record->payment_status !== 'pending_verification') {
            return back()->with('error', 'ไม่สามารถลบไฟล์สลิปได้ - สถานะไม่ใช่รอตรวจสอบ');
        }

        $slips = $record->payment_slips ?? [];
        if (empty($slips) && $record->payment_slip_path) {
            $slips = [$record->payment_slip_path];
        }

        if (count($slips) <= 1) {
            return back()->with('error', 'ต้องมีสลิปเหลืออย่างน้อย 1 ไฟล์ กรุณาใช้ปุ่ม "ยกเลิกทั้งหมด" แทน');
        }

        if (! isset($slips[$index])) {
            return back()->with('error', 'ไม่พบไฟล์สลิปที่ต้องการลบ');
        }

        $removedPath = $slips[$index];
        unset($slips[$index]);
        $slips = array_values($slips);

        // ตัดไฟล์นี้ออกจาก batch ที่แนบมันไว้ด้วย - ถ้า batch เหลือ path ว่างให้ตัด batch ทั้งก้อนทิ้ง
        $batches = $record->payment_slip_batches ?? [];
        foreach ($batches as &$batch) {
            $paths = $batch['paths'] ?? [];
            $pos   = array_search($removedPath, $paths, true);
            if ($pos !== false) {
                unset($paths[$pos]);
                $batch['paths'] = array_values($paths);
            }
        }
        unset($batch);
        $batches = array_values(array_filter($batches, fn ($b) => ! empty($b['paths'])));

        // ลบไฟล์จริงเฉพาะกรณีไม่มี record อื่นในบุ๊คกิ้งเดียวกันอ้างอิงสลิปเดียวกันอยู่ (เคสแนบรวมค่าเช่า+ค่าน้ำ/ไฟ)
        $stillReferencedElsewhere = $booking->paymentRecords
            ->where('id', '!=', $record->id)
            ->flatMap(fn ($r) => collect($r->payment_slip_batches ?? [])->flatMap(fn ($b) => $b['paths'] ?? []))
            ->contains($removedPath);

        if (! $stillReferencedElsewhere) {
            Storage::disk('payment_storage')->delete($removedPath);
        }

        $record->update([
            'payment_slips'        => $slips,
            'payment_slip_path'    => $slips[0] ?? null,
            'payment_slip_batches' => $batches,
        ]);

        MenuCounts::forgetSlip(session('agent_code'));

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Property',
            action: 'DELETE',
            description: "ลบไฟล์สลิปบางไฟล์: {$record->getTypeLabel()} - {$property->title}"
        );

        return redirect()
            ->route('properties.show', $property->id)
            ->with('success', 'ลบไฟล์สลิปเรียบร้อยแล้ว');
    }

    public function viewSlip(Request $request, HrPaymentRecord $record)
    {
        $booking = $record->booking()->withTrashed()->first();
        abort_if(! $booking, 404);

        HrProperty::where('id', $booking->property_id)
            ->where('manager_agent_code', session('agent_code'))
            ->firstOrFail();

        $index = (int) $request->query('index', 0);
        $slips = $record->payment_slips ?? [];
        if (empty($slips) && $record->payment_slip_path) {
            $slips = [$record->payment_slip_path];
        }

        abort_if(empty($slips) || ! isset($slips[$index]), 404, 'ไม่พบไฟล์สลิป');

        $slipPath = $slips[$index];
        abort_if(! Storage::disk('payment_storage')->exists($slipPath), 404, 'ไม่พบไฟล์สลิป');

        return response()->file(Storage::disk('payment_storage')->path($slipPath));
    }

    public function printInvoice(HrInvoice $invoice)
    {
        $booking = $invoice->booking()->first();
        abort_if(! $booking, 404, 'ไม่พบข้อมูลการจอง');

        HrProperty::where('id', $booking->property_id)
            ->where('manager_agent_code', session('agent_code'))
            ->firstOrFail();

        abort_if($invoice->status !== 'approved', 403, 'ใบแจ้งหนี้นี้ยังไม่ได้รับการอนุมัติ');

        $company = HrCompany::getActive();
        $happyestPublic = rtrim(env('HAPPYEST_APP_URL', 'http://127.0.0.1/happyest/public'), '/');

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Property',
            action: 'VIEW',
            description: "พิมพ์ใบแจ้งหนี้ {$invoice->invoice_code}"
        );

        return view('invoices.print', compact('invoice', 'company', 'happyestPublic'));
    }

    /**
     * Build billing display context - mirrors happyest payment/show.blade.php logic.
     */
    private function buildBillingContext($booking, HrProperty $property, ?HrCompany $company): array
    {
        $paymentCondition    = $property->payment_condition ?? 'customer_company_investor';
        $depositRoute        = $property->deposit_payment_route ?? 'customer_company_investor';
        $isRentToInvestor    = $paymentCondition === 'customer_investor_company';
        $isDepositToInvestor = $depositRoute === 'customer_investor_company';
        $isUtilityToInvestor = ($property->utility_payment_route ?? 'customer_company') === 'customer_investor';

        $depositInvestorPct = (float) ($property->deposit_investor_percent ?? 90);
        $depositCompanyPct  = (float) ($property->deposit_company_percent ?? 10);
        $landTaxToInvestor  = $booking->land_tax_to_investor ?? ($property->land_tax_to_investor ?? false);
        $stampDutyToInvestor = $booking->stamp_duty_to_investor ?? ($property->stamp_duty_to_investor ?? false);

        $owner         = $property->owner;
        $companyName   = $company?->name_th ?? 'บริษัท';
        $investorName  = $owner ? trim(($owner->first_name ?? '') . ' ' . ($owner->last_name ?? '')) : 'นักลงทุน';
        $investorName  = $investorName ?: 'นักลงทุน';
        $happyestPublic = rtrim(env('HAPPYEST_APP_URL', 'http://127.0.0.1/happyest/public'), '/');

        $currentPaymentPhase   = $booking->currentPaymentPhase();
        $phasePaymentTypes     = $booking->allowedPaymentTypesForCurrentPhase();
        $isInitialPaymentPhase = $currentPaymentPhase === 'initial';
        $isWaitingContract     = $currentPaymentPhase === 'waiting_contract';
        $isFinalPaymentPhase   = $currentPaymentPhase === 'final';

        $phaseTitle = match ($currentPaymentPhase) {
            'initial'          => 'เฟสที่ 1: ชำระเงินมัดจำ',
            'waiting_contract' => 'รอดำเนินการสัญญา',
            default            => 'เฟสที่ 2: ค่าเช่าที่เหลือ',
        };

        $realFinalPhase = in_array($currentPaymentPhase, ['final', 'waiting_contract'], true);

        $ph1Records = $realFinalPhase
            ? $booking->paymentRecords
                ->whereIn('payment_type', ['deposit', 'processing_fee'])
                ->filter(fn ($r) => ! ($r->payment_type === 'deposit' && (int) $r->deposit_phase === 2))
                ->sortBy([['due_date', 'asc'], ['id', 'asc']])
                ->values()
            : collect();

        $isDepositPendingVerification = $realFinalPhase
            && $ph1Records->contains(fn ($r) => $r->payment_status === 'pending_verification');

        $allRecords = $booking->paymentRecords
            ->sortBy([['due_date', 'asc'], ['id', 'asc']])
            ->values();

        $pendingRecords   = $allRecords->where('payment_status', 'pending')->values();
        $verifyingRecords = $allRecords->where('payment_status', 'pending_verification')->values();
        $paidRecords      = $allRecords->where('payment_status', 'paid')->values();
        $failedRecords    = $allRecords->where('payment_status', 'failed')->values();

        $depositIsUploaded = $isInitialPaymentPhase
            && $pendingRecords->isEmpty()
            && $failedRecords->isEmpty()
            && ($verifyingRecords->isNotEmpty() || $paidRecords->isNotEmpty());

        $allowPay = (bool) ($booking->allow_pay_before_contract ?? false);

        $phaseDescription = match (true) {
            $isInitialPaymentPhase && $depositIsUploaded => 'สลิปมัดจำกำลังรอตรวจสอบ ทีมงานจะดำเนินการภายใน 1–3 ชั่วโมง',
            $isInitialPaymentPhase                       => 'ชำระเงินมัดจำก่อน ทีมงานจะตรวจสอบสลิปและดำเนินการจัดทำสัญญาให้ต่อไป',
            $isWaitingContract                           => 'เงินมัดจำได้รับการยืนยันแล้ว รอแอดมินดำเนินการจัดทำสัญญา',
            $isDepositPendingVerification                => 'สลิปมัดจำอยู่ระหว่างรอตรวจสอบ ลูกค้าสามารถชำระค่าเช่าที่เหลือได้เลย (หากเปิดชำระก่อนสัญญา)',
            default                                      => 'เงินมัดจำได้รับการยืนยันแล้ว ระบบแสดงเฉพาะรายการค่าเช่าที่เหลือให้ชำระต่อ',
        };

        $phase2DepositRecord = null;
        $firstPendingRent    = null;
        $actionableRecords   = collect();
        $lockedRecords       = collect();

        if ($isFinalPaymentPhase) {
            $firstPendingRent = $allRecords
                ->whereIn('payment_status', ['pending', 'failed'])
                ->where('payment_type', 'monthly_rent')
                ->first();

            $phase2DepositRecord = $allRecords
                ->where('payment_type', 'deposit')
                ->where('deposit_phase', 2)
                ->whereIn('payment_status', ['pending', 'failed'])
                ->first();

            if ($firstPendingRent) {
                $actionableRecords = $allRecords
                    ->whereIn('payment_status', ['pending', 'failed'])
                    ->filter(fn ($r) =>
                        ($r->payment_type === 'deposit' && (int) $r->deposit_phase === 2) ||
                        ($r->id === $firstPendingRent->id) ||
                        ($r->payment_type === 'late_fee' && $r->source_payment_record_id === $firstPendingRent->id)
                    )
                    ->sortBy(fn ($r) => [(int) $r->deposit_phase === 2 ? 0 : 1, $r->due_date?->timestamp ?? 0])
                    ->values();

                $firstBarrierRent = $allRecords
                    ->whereNotIn('payment_status', ['paid'])
                    ->where('payment_type', 'monthly_rent')
                    ->first();

                $lockedRecords = $allRecords
                    ->where('payment_type', 'monthly_rent')
                    ->whereIn('payment_status', ['pending', 'failed'])
                    ->filter(fn ($r) => $firstBarrierRent ? $r->id !== $firstBarrierRent->id : true)
                    ->values();
            } else {
                $actionableRecords = $allRecords->whereIn('payment_status', ['pending', 'failed'])->values();
            }
        } else {
            $actionableRecords = $allRecords->whereIn('payment_status', ['pending', 'failed'])->values();
        }

        // Agent: แสดง record ทุกเฟสรวมกัน ไม่มี locked section
        $actionableRecords = $allRecords->whereIn('payment_status', ['pending', 'failed'])->values();
        $lockedRecords     = collect();
        $displayRecords    = $allRecords;

        $allForMeta = $displayRecords->merge($lockedRecords)->unique('id');

        $recordMeta = $this->buildRecordMeta(
            $booking,
            $allForMeta,
            $allRecords,
            $isRentToInvestor,
            $isDepositToInvestor,
            $isUtilityToInvestor,
            $depositInvestorPct,
            $depositCompanyPct,
            $landTaxToInvestor,
            $stampDutyToInvestor,
            $investorName,
            $companyName,
            $owner,
            $company,
            $happyestPublic
        );

        $billingRecords = $booking->paymentRecords;

        return compact(
            'billingRecords',
            'displayRecords',
            'lockedRecords',
            'ph1Records',
            'allRecords',
            'actionableRecords',
            'currentPaymentPhase',
            'phaseTitle',
            'phaseDescription',
            'isInitialPaymentPhase',
            'isWaitingContract',
            'isFinalPaymentPhase',
            'realFinalPhase',
            'isDepositPendingVerification',
            'allowPay',
            'phase2DepositRecord',
            'paymentCondition',
            'depositRoute',
            'isRentToInvestor',
            'isDepositToInvestor',
            'isUtilityToInvestor',
            'depositInvestorPct',
            'depositCompanyPct',
            'landTaxToInvestor',
            'stampDutyToInvestor',
            'companyName',
            'investorName',
            'happyestPublic',
            'recordMeta'
        );
    }

    private function buildRecordMeta(
        $booking,
        Collection $displayRecords,
        Collection $allRecords,
        bool $isRentToInvestor,
        bool $isDepositToInvestor,
        bool $isUtilityToInvestor,
        float $depositInvestorPct,
        float $depositCompanyPct,
        bool $landTaxToInvestor,
        bool $stampDutyToInvestor,
        string $investorName,
        string $companyName,
        $owner,
        ?HrCompany $company,
        string $happyestPublic
    ): array {
        $meta = [];

        foreach ($displayRecords as $record) {
            $isRentRec  = in_array($record->payment_type, ['monthly_rent', 'late_fee'], true);

            // Invoice-priority: ถ้าแอดมินอนุมัติใบแจ้งหนี้จริง (hr_invoices) ของรายการนี้แล้ว ยอด/ผู้รับเงิน
            // ต้องยึดตามใบแจ้งหนี้จริง ไม่ใช่คำนวณสดจาก Property/Booking config ด้านล่าง - เหมือนหน้า
            // payment.show ฝั่งลูกค้า (ดู HrPaymentRecord::resolveInvoiceMatch()) รายการที่ชำระแล้ว (paid) ไม่
            // ต้อง override เพราะยอดที่ตรวจสอบไปแล้วต้องคงยอดประวัติศาสตร์เดิมไว้
            $recEffective = $record->payment_status === 'paid' ? null : $record->resolveInvoiceMatch(approvedOnly: true);
            $recEffective = ($recEffective && $recEffective['net_total'] !== null) ? $recEffective : null;

            $recToInv   = $recEffective
                ? (((float) ($recEffective['split']['investor'] ?? 0)) > 0 && ((float) ($recEffective['split']['company'] ?? 0)) <= 0)
                : match (true) {
                    $isRentRec => $isRentToInvestor,
                    $record->payment_type === 'utility' => $isUtilityToInvestor,
                    default => $isDepositToInvestor,
                };
            $isSplit    = false;
            $splitInv   = 0.0;
            $splitCom   = 0.0;
            $ownAmount  = (float) $record->amount;

            if ($recEffective) {
                $ownAmount = (float) $recEffective['net_total'];
                if ($recEffective['invoices']->isNotEmpty() && $recEffective['split']) {
                    $companyAmt = round((float) $recEffective['split']['company'], 2);
                    $investorAmt = round((float) $recEffective['split']['investor'], 2);
                    if ($companyAmt > 0 && $investorAmt > 0) {
                        $isSplit  = true;
                        $splitInv = $investorAmt;
                        $splitCom = $companyAmt;
                        $recToInv = true;
                    }
                }
            } elseif ($recToInv && in_array($record->payment_type, ['monthly_rent', 'deposit', 'processing_fee'], true)) {
                if ($record->payment_type === 'monthly_rent') {
                    $baseRent = (float) ($record->base_rent_amount ?? 0) > 0
                        ? (float) $record->base_rent_amount
                        : (float) $record->amount;
                    $splitInv = $baseRent
                        + ($landTaxToInvestor ? (float) ($record->land_tax_amount ?? 0) : 0)
                        + ($stampDutyToInvestor ? (float) ($record->stamp_duty_amount ?? 0) : 0);
                    $splitCom = round((float) $record->amount - $splitInv, 2);
                } else {
                    $splitInv = round((float) $record->amount * $depositInvestorPct / 100, 2);
                    $splitCom = round((float) $record->amount - $splitInv, 2);
                }

                $isSplit = $splitCom > 0 && (
                    $record->payment_type === 'monthly_rent' ||
                    ($depositInvestorPct > 0 && $depositCompanyPct > 0 && ($depositInvestorPct + $depositCompanyPct) >= 99)
                );
            }

            $promptpayId = $recToInv
                ? ($owner->promptpay_id ?? ($owner->mobile ?? null))
                : ($company->promptpay_id ?? null);

            $qrPath = $recToInv ? ($owner->bank_qr_code_path ?? null) : ($company->qr_code_image ?? null);
            $qrUrl  = (! $promptpayId && $qrPath) ? $happyestPublic . '/storage/' . $qrPath : null;

            $canUpload = $record->canUploadSlip($booking);

            $meta[$record->id] = [
                'display_label'         => $record->getTypeLabel(),
                'combo_amount'          => $ownAmount,
                'to_investor'           => $recToInv,
                'recipient_name'      => $recToInv ? $investorName : $companyName,
                'is_split_payment'      => $isSplit,
                'split_investor_amount' => $splitInv,
                'split_company_amount'  => $splitCom,
                'sep_display_label'     => $record->getTypeLabel(),
                'own_amount'            => $ownAmount,
                'can_upload'            => $canUpload,
                'is_locked'             => false,
                'bank_name'             => $recToInv ? ($owner->bank_name ?? null) : ($company->bank_name ?? null),
                'bank_account'          => $recToInv ? ($owner->bank_account_number ?? null) : ($company->bank_account_number ?? null),
                'bank_acct_name'        => $recToInv ? ($owner->bank_account_name ?? null) : ($company->bank_account_name ?? null),
                'bank_branch'           => $recToInv ? ($owner->bank_branch ?? null) : ($company->bank_branch ?? null),
                'qr_url'                => $qrUrl,
                'promptpay_id'          => $promptpayId,
                'payment_type'          => $record->payment_type,
                'has_land_tax'          => (float) ($record->land_tax_amount ?? 0) > 0,
                'applicable_tags'       => $record->applicableRentalTypeTags(),
                // popup แนบสลิป: วันครบกำหนด + วันสุดท้ายที่โอนแล้วไม่มีค่าปรับ (เตือนเมื่อเลือกวันที่โอนเลยวันนั้น)
                'late_fee'              => $canUpload ? $record->lateFeeFreeUntil($booking) : null,
            ];
        }

        return $meta;
    }
}
