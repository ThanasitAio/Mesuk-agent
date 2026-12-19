<?php

namespace App\Http\Controllers;

use App\Helpers\HappyestInvoiceBridge;
use App\Helpers\LateFees;
use App\Helpers\ManagedAssets;
use App\Helpers\MenuCounts;
use App\Helpers\ThaiDate;
use App\Models\HrInvoice;
use App\Models\HrPaymentRecord;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * ค่าปรับล่าช้า (/late-fees, ผู้ใช้ 2026-12-17: ผู้บริหารโครงการบางคนแนบสลิปช้าหลายวัน วันที่โอนเลยเป็นวันที่แนบ ค่าปรับผิด)
 * บิลค่าเช่า/ค่าน้ำไฟของทรัพย์ในความดูแลที่ happyest จะคิดหรือคิดค่าปรับแล้ว (LateFees = สำเนา LateFeeService)
 * แก้วันที่โอนของสลิปที่ผู้บริหารแนบ ระหว่างรอทีมงานตรวจ (หลังตรวจแล้ว = แจ้งแอดมิน) ออกใบค่าปรับเองได้เหมือนแอดมิน (issue())
 * และตั้งไม่คิดค่าปรับได้ทีละบิล หลายบิล หรือทั้งเดือน (waive()) แล้วย้อนกลับมาคิดได้แบบเดียวกัน ไม่ว่าใครตั้ง (restoreWaive())
 * ถอนใบค่าปรับที่ออกแล้วได้ก่อนลูกค้าแนบสลิปค่าปรับ ไม่ว่าใครออก (withdraw()) ประวัติการถอนอยู่ที่แท็บ "ประวัติการถอนใบ"
 * ตั้งอัตรา / ถอนใบที่ลูกค้าแนบสลิปแล้ว ยังเป็นของแอดมิน
 */
class LateFeeController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request)
    {
        $this->authorize();
        $agentCode = (string) session('agent_code');
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $check = $request->query('check') === '1';

        $rows = collect(LateFees::rows($agentCode));
        $summary = LateFees::checkSummary($rows->all());
        MenuCounts::putLateFee($agentCode, $summary); // ตัวเลขหลังเมนู = "บิลรอคิดค่าปรับ" บนหัวหน้านี้

        // ประวัติการถอนใบค่าปรับ (แท็บ "ประวัติการถอนใบ", ผู้ใช้ 2026-12-19) · แถวที่เคยถอนใบ = บอกในแถวด้วย (ถอนล่าสุดของบิลนั้น)
        $history = collect(LateFees::history($agentCode));
        $lastWithdrawn = $history->filter(fn ($h) => $h['record'])->groupBy(fn ($h) => $h['record']->id)->map->first();
        $rows = $rows->map(fn ($r) => $r + ['withdrawn' => $lastWithdrawn[$r['record']->id] ?? null]);

        $needle = mb_strtolower($search);
        $matches = fn ($r) => str_contains(mb_strtolower(implode(' ', [
            $r['booking']->property->property_code, $r['booking']->property->title, $r['booking']->booking_code,
            ManagedAssets::tenantName($r['booking']), $r['record']?->getBillLabel(), $r['code'] ?? $r['late_invoice']?->invoice_code,
        ])), $needle);
        $searched = $needle === '' ? $rows : $rows->filter($matches);
        $historySearched = $needle === '' ? $history : $history->filter($matches);

        // รอบเดือน (ผู้ใช้ 2026-12-17: "ต้องแยกรอบเดือน") = เดือนครบกำหนดของบิล (= เดือนในชื่อบิล getBillLabel())
        // ?month=YYYY-MM กรองทั้งตัวเลขบนแท็บและรายการ · ไม่เลือก = ทุกเดือน แสดงหัวรอบเดือนคั่นในรายการ · แถวประวัติมี month ของตัวเอง
        $monthOf = fn ($r) => $r['month'] ?? $r['record']->due_date->format('Y-m');
        $requestedMonth = is_string($request->query('month')) ? $request->query('month') : '';
        $month = $searched->merge($historySearched)->contains(fn ($r) => $monthOf($r) === $requestedMonth) ? $requestedMonth : '';
        $inMonth = $month === '' ? $searched : $searched->filter(fn ($r) => $monthOf($r) === $month);

        $counts = array_map(fn ($key) => $inMonth->where('tab', $key)->count(), array_combine(array_keys(LateFees::TABS), array_keys(LateFees::TABS)));
        $counts['history'] = ($month === '' ? $historySearched : $historySearched->filter(fn ($r) => $monthOf($r) === $month))->count();
        $requested = is_string($request->query('tab')) && (isset(LateFees::TABS[$request->query('tab')]) || $request->query('tab') === 'history') ? $request->query('tab') : null;
        // ไม่ได้เลือกแท็บ = แท็บแรกที่มีรายการ (รอทีมงานตรวจ = ที่ยังแก้วันที่โอนได้) ไม่นับแท็บประวัติ
        $tab = $check ? 'verify' : ($requested ?? (collect($counts)->except('history')->filter()->keys()->first() ?? 'verify'));
        $isHistory = $tab === 'history';
        // ปุ่ม "ต้องตรวจวันที่โอน" นับทุกเดือน (= ตัวเลขหลังเมนู) กดแล้วดูทุกเดือน
        $checkCount = $searched->where('needs_check', true)->count();

        // แถวของแท็บนี้ทุกเดือน: ตัวเลขบนปุ่มรอบเดือน + ยอดบนหัวรอบเดือน (ทั้งเดือน ไม่ใช่เฉพาะหน้านี้)
        $tabRows = $isHistory ? $historySearched : $searched->where('tab', $tab)->when($check, fn ($c) => $c->where('needs_check', true));
        $months = $tabRows->groupBy($monthOf)->map(fn ($g) => [
            'n' => $g->count(),
            'amount' => match ($tab) {
                'waived' => null,
                'history' => (float) $g->sum('amount'),
                default => (float) $g->sum(fn ($r) => $r['state'] === 'charged'
                    ? (float) ($r['late_record']?->amount ?? 0)
                    : $r['calc']['amount']),
            },
        ])->sortKeysDesc();
        if ($month !== '' && ! $months->has($month)) {
            $months->put($month, ['n' => 0, 'amount' => null]);
            $months = $months->sortKeysDesc();
        }

        // รอบเดือนล่าสุดก่อน ในเดือนเดียวกัน ต้องตรวจก่อน แล้วงวดล่าสุดก่อน · ประวัติ: ในเดือนเดียวกัน ถอนล่าสุดก่อน
        $list = $tabRows->when($month !== '', fn ($c) => $c->filter(fn ($r) => $monthOf($r) === $month))
            ->sort(fn ($a, $b) => $isHistory
                ? [$monthOf($b), $b['withdrawn']['at'], $b['trash_id']] <=> [$monthOf($a), $a['withdrawn']['at'], $a['trash_id']]
                : [$monthOf($b), $b['needs_check'], $b['record']->due_date, $b['record']->id] <=> [$monthOf($a), $a['needs_check'], $a['record']->due_date, $a['record']->id])
            ->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator($list->forPage($page, self::PER_PAGE)->values(), $list->count(), self::PER_PAGE, $page, [
            'path' => route('late-fees.index'),
            'query' => array_filter(['search' => $search, 'tab' => $check ? null : $tab, 'check' => $check ? '1' : null, 'month' => $month ?: null]),
        ]);

        $todo = $rows->where('state', 'todo');

        // ไม่คิดค่าปรับ: แถวที่ตั้งได้ของแท็บนี้ทุกหน้า (ปุ่ม "ทั้งเดือน" ส่งทุกบิลของเดือนนั้นในแท็บนี้ ไม่ใช่เฉพาะหน้านี้)
        // ไม่ใช่แอดมินที่เข้ามาแทน (แอดมินตั้งในหน้าค่าปรับของระบบหลัก = เหมือนออกใบ)
        $canWaive = ! session('agent_sso_admin_id');
        $waiveRows = ! $canWaive ? collect() : $tabRows->where('waivable', true)->mapWithKeys(fn ($r) => [$r['record']->id => [
            'label' => $r['record']->getBillLabel(),
            'property' => $r['booking']->property->property_code.' · '.ManagedAssets::tenantName($r['booking']),
            'amount' => (float) $r['calc']['amount'],
            'month' => $monthOf($r),
        ]]);
        // กลับมาคิดค่าปรับ (แท็บไม่คิดค่าปรับ): ทุกบิลของแท็บทุกหน้า ใครตั้งไม่คิดก็ได้ · amount = ค่าปรับที่จะกลับมา (ถึงวันที่โอน/วันนี้)
        // charged = มีรายการค่าปรับจริงอยู่ (ตั้งไม่คิดทับใบเดิม) กลับไปที่ "ออกใบค่าปรับแล้ว" · closed = สัญญาปิดแล้ว ออกใบเองไม่ได้
        $restorable = ! $canWaive ? collect() : $tabRows->where('restorable', true);
        $withLateRecord = $restorable->isEmpty() ? collect() : HrPaymentRecord::where('payment_type', 'late_fee')
            ->whereIn('source_payment_record_id', $restorable->map(fn ($r) => $r['record']->id)->values())
            ->pluck('source_payment_record_id')->flip();
        // unbilled = ยังไม่มีใบแจ้งหนี้ค่าเช่า/น้ำไฟ (LateFees::billed()) กลับมาแล้วไม่อยู่ในรายการ ไม่มีค่าปรับ
        $restoreRows = $restorable->mapWithKeys(function ($r) use ($withLateRecord, $monthOf) {
            $charged = $withLateRecord->has($r['record']->id);
            $unbilled = ! $charged && ! LateFees::billed($r['record'], $r['booking']);

            return [$r['record']->id => [
                'label' => $r['record']->getBillLabel(),
                'property' => $r['booking']->property->property_code.' · '.ManagedAssets::tenantName($r['booking']),
                'amount' => ($charged || $unbilled) ? 0.0 : (float) $r['calc']['amount'],
                'month' => $monthOf($r),
                'by' => $this->waivedBy($r['waiver']),
                'charged' => $charged,
                'unbilled' => $unbilled,
                'closed' => in_array($r['booking']->status, LateFees::EXEMPT_BOOKING_STATUSES, true),
            ]];
        });

        // ถอนใบค่าปรับ (แท็บออกใบค่าปรับแล้ว, ผู้ใช้ 2026-12-19): แถวในหน้านี้ที่ถอนได้ (LateFees::rows() withdrawable) ใครออกใบก็ได้
        // ไม่ใช่แอดมินที่เข้ามาแทน (แอดมินถอนที่หน้าใบแจ้งหนี้ของระบบหลัก)
        $withdrawRows = ! $canWaive || $isHistory ? collect() : collect($paginator->items())->filter(fn ($r) => $r['withdrawable'])
            ->mapWithKeys(function ($r) {
                $inv = $r['late_invoice'];
                $calc = LateFees::calculate($r['record'], $r['booking']);

                return [$r['record']->id => [
                    'label' => $r['record']->getBillLabel(),
                    'property' => $r['booking']->property->property_code.' · '.ManagedAssets::tenantName($r['booking']),
                    'code' => $inv?->invoice_code,
                    'amount' => (float) ($inv?->total_amount ?? $r['late_record']->amount),
                    'issued_at' => $r['issued']['at'] ? ThaiDate::format($r['issued']['at'], 'j M Y H:i').' น.' : '',
                    'issued_by' => LateFees::byLabel($r['issued']),
                    'mine' => $r['issued']['by'] === 'mine',
                    'late_id' => $r['late_record']->id,
                    'action' => route('late-fees.withdraw', $r['record']->id),
                    // หลังถอน: บิลกลับไปรอคิดค่าปรับ (ค่าปรับตามวันจริงตอนนี้) · สัญญาปิดแล้ว = ออกใบใหม่เองไม่ได้
                    'back_amount' => $calc['is_late'] ? (float) $calc['amount'] : 0.0,
                    'closed' => in_array($r['booking']->status, LateFees::EXEMPT_BOOKING_STATUSES, true),
                ]];
            });

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'LateFee',
            action: 'VIEW',
            description: 'ดูค่าปรับล่าช้าของทรัพย์ในความดูแล'
        );

        return view('late-fees.index', [
            'paginator' => $paginator,
            'tab' => $tab,
            'month' => $month,
            'months' => $months,
            'counts' => $counts,
            'search' => $search,
            'check' => $check,
            'checkCount' => $checkCount,
            'checkUrgent' => $summary['check_urgent'],
            'totals' => [
                'check' => $summary['check'],
                'todo' => $summary['n'], // = ตัวเลขหลังเมนู
                'amount' => (float) $todo->sum(fn ($r) => $r['calc']['amount']),
            ],
            'rent' => LateFees::rentConfig(),
            'utility' => LateFees::utilityConfig(),
            // ปุ่มออกใบค่าปรับ: ระบบหลักพร้อมแล้ว และไม่ใช่แอดมินที่เข้ามาแทน
            'canIssue' => LateFees::issueReady() && ! session('agent_sso_admin_id'),
            'canWaive' => $canWaive,
            'waiveRows' => $waiveRows,
            'restoreRows' => $restoreRows,
            'withdrawRows' => $withdrawRows,
        ]);
    }

    /**
     * ถอนใบแจ้งหนี้ค่าปรับที่ออกแล้ว (ผู้ใช้ 2026-12-19: "เมื่อเปิดใบแจ้งหนี้ค่าปรับแล้ว สามารถถอนใบแจ้งหนี้ค่าปรับได้") $record = บิลต้นทาง
     * (ค่าเช่า/ค่าน้ำไฟ) late_record_id = รายการค่าปรับที่ popup เปิดอยู่ (ไม่ตรง = มีคนเปลี่ยนไปแล้ว) · เหตุผลบังคับ (= การลบใบของแอดมิน
     * InvoiceTraceService::REASON_MIN 3 ตัว: ใบที่ลูกค้าได้รับไปแล้วหายไป ทีมงานต้องรู้เหตุผล) · ใครออกใบก็ถอนได้ (= ปุ่มถอนของแอดมิน)
     * = AdminRent/UtilityLateFeeController::revert() + LateFeeService::revertLateFee() ของ happyest ทำบนฐานข้อมูลร่วมที่นี่ (ไม่มี bridge,
     * เหมือน waive()): ลูกค้าแนบสลิป/ชำระค่าปรับแล้ว = ถอนไม่ได้ · ปลดบิลต้นทาง (late_fee_amount 0, late_fee_applied_at null,
     * late_fee_deferred false) · ใบค่าปรับที่คู่กันย้ายไปถังขยะ (hr_trash_records เหตุผล "ถอนค่าปรับ ..." = TrashService::softDelete())
     * · ลบรายการค่าปรับ (soft delete) · hr_audit_logs ทุกขั้นแบบเดียวกับของแอดมิน + new_values.by_type agent_manager (ที่ LateFees::history() อ่าน)
     */
    public function withdraw(Request $request, int $record)
    {
        $this->authorize();
        abort_if((bool) session('agent_sso_admin_id'), 403, 'แอดมินถอนใบค่าปรับที่หน้าใบแจ้งหนี้ของระบบหลัก');
        $agentCode = (string) session('agent_code');
        $source = $this->ownedBills($agentCode)->findOrFail($record);

        $back = fn (string $message) => $this->backToList()->withInput()->with('error', $message)->with('late_fee_withdraw_reopen', $source->id);
        $request->merge(['reason' => trim((string) $request->input('reason', ''))]);
        $validator = Validator::make($request->all(), [
            'late_record_id' => 'required|integer|min:1',
            'reason' => 'required|string|min:3|max:200',
        ], [
            'late_record_id.*' => 'ไม่พบใบค่าปรับที่จะถอน โหลดหน้าใหม่แล้วลองอีกครั้ง',
            'reason.required' => 'ระบุเหตุผลที่ถอนใบค่าปรับ ทีมงานจะเห็นเหตุผลนี้ในประวัติ',
            'reason.min' => 'ระบุเหตุผลที่ถอนใบค่าปรับอย่างน้อย 3 ตัวอักษร',
            'reason.max' => 'เหตุผลยาวเกิน 200 ตัวอักษร',
        ]);
        if ($validator->fails()) {
            return $back($validator->errors()->first());
        }
        $data = $validator->validated();
        $reason = $data['reason'];
        $name = (string) (session('agent_name') ?: $agentCode);

        $error = null;
        $result = null;
        DB::transaction(function () use ($source, $data, $reason, $name, $agentCode, $request, &$error, &$result) {
            $late = HrPaymentRecord::query()->where('payment_type', 'late_fee')->where('source_payment_record_id', $source->id)
                ->whereKey((int) $data['late_record_id'])->lockForUpdate()->first();
            if (! $late) {
                $error = 'ใบค่าปรับนี้ถูกถอนหรือเปลี่ยนไปแล้ว โหลดหน้าใหม่เพื่อดูสถานะล่าสุด';

                return;
            }
            if (in_array($late->payment_status, LateFees::WITHDRAW_LOCKED_STATUSES, true)) {
                $error = $late->payment_status === 'paid'
                    ? 'ลูกค้าชำระค่าปรับนี้แล้ว ถอนใบไม่ได้ ถ้าต้องการคืนเงินให้แจ้งแอดมิน'
                    : 'ลูกค้าแนบสลิปค่าปรับนี้แล้ว ถอนเองไม่ได้ ถ้าต้องการถอนให้แจ้งแอดมิน';

                return;
            }
            $src = HrPaymentRecord::whereKey($source->id)->lockForUpdate()->first();
            $now = now()->startOfSecond();
            $by = ['by_type' => 'agent_manager', 'by_code' => $agentCode, 'by_name' => $name, 'reason' => $reason];
            $audit = fn (string $action, string $table, $id, ?array $old, ?array $new, string $description) => DB::table('hr_audit_logs')->insert([
                'user_id' => null,
                'action' => $action,
                'table_name' => $table,
                'record_id' => (string) $id,
                'old_values' => $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
                'new_values' => json_encode(($new ?? []) + $by, JSON_UNESCAPED_UNICODE),
                'ip_address' => $request->ip() === '::1' ? '127.0.0.1' : $request->ip(),
                'user_agent' => $request->userAgent(),
                'description' => $description." (ผู้บริหารโครงการ {$name} ถอนเอง) เหตุผล: {$reason}",
                'module' => 'ค่าปรับล่าช้า',
                'menu_name' => null,
                'route_name' => 'agent.late-fees.withdraw',
                'http_method' => 'POST',
                'url' => $request->fullUrl(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // ── ปลดบิลต้นทาง (= revertLateFee()) ──
            $old = $src->toArray();
            $src->update(['late_fee_amount' => 0, 'late_fee_applied_at' => null, 'late_fee_deferred' => false]);
            $audit('updated', 'hr_payment_records', $src->id, $old, $src->fresh()->toArray(), "ยกเลิกค่าปรับ: reset source ".($src->payment_code ?: $src->getBillLabel()." #{$src->id}"));

            // ── ใบค่าปรับที่คู่กัน → ถังขยะ (= TrashService::softDelete(): บันทึกถังขยะ + deleted_at + audit "deleted") ──
            $key = LateFees::invoiceKey($src);
            $invoice = $key ? HrInvoice::query()->where('booking_id', $late->booking_id)->where('invoice_type', 'late_fee')
                ->where('billing_month', $key[1])->whereNotIn('status', ['cancelled', 'voided'])->lockForUpdate()->get()
                ->first(fn ($inv) => ($inv->invoice_sub_type === 'utility') === ($key[0] === 'utility')) : null;
            if ($invoice) {
                $snapshot = $invoice->toArray();
                DB::table('hr_trash_records')->insert([
                    'trashable_type' => 'App\\Models\\Invoice', // คลาสของ happyest: แอดมินกู้คืนจากถังขยะได้
                    'trashable_id' => $invoice->id,
                    'table_name' => 'hr_invoices',
                    'original_data' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                    'deleted_by' => null, // = แอดมิน (hr_admins) ผู้บริหารโครงการอยู่ในเหตุผล + audit
                    // "ถอนค่าปรับ ..." = ข้อความเดียวกับของแอดมิน (InvoiceTraceService / LateFees::history() หาจากคำนี้) · " · เหตุผล: " = REASON_MARK
                    'reason' => "ถอนค่าปรับ {$late->payment_code} - ลบใบแจ้งหนี้ {$invoice->invoice_code} ที่คู่กัน · เหตุผล: {$reason} (ผู้บริหารโครงการ {$name} ถอนเอง)",
                    'deleted_at' => $now,
                    'expires_at' => $now->copy()->addDays(90), // = TrashService::RETENTION_DAYS
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $invoice->delete();
                $audit('deleted', 'hr_invoices', $invoice->id, $snapshot, null, "ย้ายไปถังขยะ: hr_invoices #{$invoice->id} ถอนใบค่าปรับ {$invoice->invoice_code}");
            }

            // ── ลบรายการค่าปรับ (soft delete เหมือน revertLateFee()) ──
            $audit('deleted', 'hr_payment_records', $late->id, $late->toArray(), null, "ยกเลิกค่าปรับ: ลบรายการ {$late->payment_code} ฿".number_format((float) $late->amount, 2));
            $late->delete();

            $src->setRelation('booking', $source->booking);
            $result = ['source' => $src, 'code' => $invoice?->invoice_code ?? $late->payment_code, 'amount' => (float) ($invoice?->total_amount ?? $late->amount)];
        });

        if ($error) {
            return $back($error);
        }

        $src = $result['source'];
        $booking = $src->booking;
        $property = $booking->property;
        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'LateFee',
            action: 'DELETE',
            description: "ถอนใบค่าปรับ {$result['code']} ฿".number_format($result['amount'], 2).": {$src->getBillLabel()} - {$property->title} | เหตุผล: {$reason}"
        );
        MenuCounts::forgetSlip($agentCode);

        // บิลไปอยู่แท็บไหน (= LateFees::rows()): เลยกำหนดและออกใบแจ้งหนี้แล้ว = แท็บตามสถานะการชำระ · ไม่งั้นไม่อยู่ในรายการ
        $calc = LateFees::calculate($src, $booking);
        $where = match (true) {
            ! $calc['is_late'] || ! LateFees::billed($src, $booking) => null,
            $src->payment_status === 'pending_verification' => 'verify',
            $src->payment_status === 'paid' => 'paid',
            default => 'unpaid',
        };
        $next = match (true) {
            $where === null => 'บิลนี้ไม่มีค่าปรับแล้ว จึงไม่อยู่ในรายการ',
            in_array($booking->status, LateFees::EXEMPT_BOOKING_STATUSES, true) => 'บิลกลับไปที่แท็บ "'.LateFees::TABS[$where].'" สัญญาปิดแล้ว ออกใบใหม่เองไม่ได้ ไม่คิดค่าปรับได้',
            default => 'บิลกลับไปที่แท็บ "'.LateFees::TABS[$where].'" ออกใบใหม่หรือไม่คิดค่าปรับได้',
        };

        return $this->backToList()->with('success', "ถอนใบค่าปรับ {$result['code']} ฿".number_format($result['amount'], fmod($result['amount'], 1) ? 2 : 0)." ({$src->getBillLabel()} {$property->property_code}) แล้ว · {$next} · ดูประวัติที่แท็บ \"ประวัติการถอนใบ\"");
    }

    /**
     * ไม่คิดค่าปรับ (ผู้ใช้ 2026-12-18: "ต้องเพิ่มปุ่มไม่คิดค่าปรับบางรายการ และทั้งหมดของเดือนนั้นด้วย")
     * ids = บิลที่เลือก ทุกบิลของเดือน หรือทุกบิลในแท็บที่ดูอยู่ (ดูทุกเดือน) คั่นด้วยจุลภาค ช่องเดียว (ไม่ใช่ ids[]: เกิน
     * max_input_vars 1000 ช่องแล้ว PHP ตัดทิ้งเงียบ ๆ) · เหตุผล (ไม่บังคับ) เก็บในประวัติ
     * = LateFeeService::waiveSourceLateFee() ของ happyest ต่อบิล: ล็อกแถว, คิดค่าปรับไปแล้ว = ข้าม, ตั้งไว้แล้ว = ข้าม,
     * late_fee_waived + late_fee_waived_at (late_fee_waived_by = แอดมิน จึงว่างไว้) + hr_audit_logs action *_late_fee.waive
     * (new_values บอกว่าผู้บริหารคนไหนตั้ง = ที่ LateFees::waivers() อ่าน) · แถวย้ายไปแท็บ "ไม่คิดค่าปรับ" ทั้งสองระบบ
     */
    public function waive(Request $request)
    {
        $this->authorize();
        abort_if((bool) session('agent_sso_admin_id'), 403, 'แอดมินตั้งไม่คิดค่าปรับที่หน้าค่าปรับของระบบหลัก');
        $agentCode = (string) session('agent_code');

        $ids = $request->input('ids');
        $ids = is_string($ids) ? array_values(array_filter(array_map('trim', explode(',', $ids)), fn ($v) => $v !== '')) : $ids;
        $validator = Validator::make(['ids' => $ids] + $request->only('reason'), [
            'ids' => 'required|array|min:1|max:3000',
            'ids.*' => 'integer|min:1',
            'reason' => 'nullable|string|max:200',
        ], [
            'ids.required' => 'เลือกบิลที่จะไม่คิดค่าปรับก่อน',
            'ids.array' => 'เลือกบิลที่จะไม่คิดค่าปรับก่อน',
            'ids.min' => 'เลือกบิลที่จะไม่คิดค่าปรับก่อน',
            'ids.max' => 'ตั้งได้ครั้งละไม่เกิน 3,000 บิล',
            'ids.*' => 'ไม่พบบิลที่เลือก โหลดหน้าใหม่แล้วลองอีกครั้ง',
            'reason.max' => 'เหตุผลยาวเกิน 200 ตัวอักษร',
        ]);
        if ($validator->fails()) {
            return $this->backToList()->with('error', $validator->errors()->first());
        }
        $data = $validator->validated();
        $reason = trim((string) ($data['reason'] ?? '')) ?: null;

        $records = $this->ownedBills($agentCode)->whereIn('id', array_unique(array_map('intval', $data['ids'])))->get();
        if ($records->isEmpty()) {
            return $this->backToList()->with('error', 'ไม่พบบิลที่เลือก อาจถูกเปลี่ยนไปแล้ว โหลดหน้าใหม่แล้วลองอีกครั้ง');
        }

        $name = (string) (session('agent_name') ?: $agentCode);
        $done = collect();
        $charged = 0;
        $already = 0;
        DB::transaction(function () use ($records, $agentCode, $name, $reason, $request, &$done, &$charged, &$already) {
            foreach ($records as $record) {
                $locked = HrPaymentRecord::whereKey($record->id)->lockForUpdate()->first();
                if ($locked->late_fee_waived) {
                    $already++;

                    continue;
                }
                if ($locked->late_fee_deferred) {
                    $charged++;

                    continue;
                }

                [, $prefix, $short] = LateFees::SOURCE_LABELS[$locked->payment_type];
                $now = now()->startOfSecond();
                $old = [
                    'late_fee_waived' => (bool) $locked->late_fee_waived,
                    'late_fee_waived_at' => $locked->late_fee_waived_at,
                    'late_fee_waived_by' => $locked->late_fee_waived_by,
                ];
                $locked->update([
                    'late_fee_waived' => true,
                    'late_fee_waived_at' => $now->format('Y-m-d H:i:s'),
                    'late_fee_waived_by' => null,
                ]);

                DB::table('hr_audit_logs')->insert([
                    'user_id' => null,
                    'action' => "{$prefix}.waive",
                    'table_name' => 'hr_payment_records',
                    'record_id' => $locked->id,
                    'old_values' => json_encode($old, JSON_UNESCAPED_UNICODE),
                    'new_values' => json_encode([
                        'late_fee_waived' => true,
                        'late_fee_waived_at' => $now->format('Y-m-d H:i:s'),
                        'late_fee_waived_by' => null,
                        'by_type' => 'agent_manager',
                        'by_code' => $agentCode,
                        'by_name' => $name,
                        'reason' => $reason,
                    ], JSON_UNESCAPED_UNICODE),
                    'ip_address' => $request->ip() === '::1' ? '127.0.0.1' : $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'description' => "ไม่คิดค่าปรับ{$short} {$locked->payment_code} โดย {$name} (ผู้บริหารโครงการ)".($reason ? " เหตุผล: {$reason}" : ''),
                    'module' => 'ค่าปรับล่าช้า',
                    'menu_name' => null,
                    'route_name' => 'agent.late-fees.waive',
                    'http_method' => 'POST',
                    'url' => $request->fullUrl(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $done->push($record);
            }
        });

        $skipped = array_filter([
            $charged ? "ข้าม {$charged} บิลที่ออกใบค่าปรับไปแล้ว (ไม่เก็บแล้ว ถอนใบที่แท็บออกใบค่าปรับแล้วก่อน)" : null,
            $already ? "{$already} บิลตั้งไม่คิดค่าปรับไว้แล้ว" : null,
        ]);
        if ($done->isEmpty()) {
            return $this->backToList()->with('error', 'ไม่ได้เปลี่ยนบิลใด · '.implode(' · ', $skipped));
        }

        $amount = (float) $done->sum(fn ($r) => LateFees::calculate($r, $r->booking)['amount']);
        $labels = $done->map(fn ($r) => $r->getBillLabel().' '.$r->booking->property->property_code);
        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'LateFee',
            action: 'UPDATE',
            description: 'ไม่คิดค่าปรับ '.$done->count().' บิล (ประมาณ ฿'.number_format($amount, 2).'): '
                .$labels->take(20)->implode(', ').($labels->count() > 20 ? ' และอีก '.($labels->count() - 20).' บิล' : '')
                .($reason ? ' | เหตุผล: '.$reason : '')
        );
        MenuCounts::forgetSlip($agentCode);

        $what = $done->count() === 1 ? $labels->first() : $done->count().' บิล';

        return $this->backToList()->with('success', "ไม่คิดค่าปรับ {$what} แล้ว (ค่าปรับโดยประมาณ ฿".number_format($amount).') · ดูได้ที่แท็บ "ไม่คิดค่าปรับ"'
            .($skipped ? ' · '.implode(' · ', $skipped) : ''));
    }

    /**
     * กลับมาคิดค่าปรับ (ผู้ใช้ 2026-12-18: "ไม่คิดค่าปรับ สามารถย้อนสถานะได้ เผื่อกรณีกลับมาคิด") ทีละบิล บิลที่เลือก ทั้งเดือน
     * หรือทั้งแท็บ · ทุกบิลที่ไม่คิดค่าปรับ ไม่ว่าคุณ ผู้บริหารคนอื่น หรือแอดมินตั้ง (= ปุ่มของแอดมิน) ประวัติบอกว่าใครกลับมาคิด
     * ids = ช่องเดียวคั่นด้วยจุลภาค เหมือน waive() · เหตุผล (ไม่บังคับ) เก็บในประวัติ
     * = LateFeeService::restoreSourceLateFee() ของ happyest ต่อบิล: ปลด late_fee_waived* (+ late_fee_deferred ถ้าไม่มีรายการค่าปรับจริง)
     * + hr_audit_logs *_late_fee.unwaive · บิลกลับไปแท็บตามสถานะการชำระ (มีใบค่าปรับเดิม = ออกใบค่าปรับแล้ว)
     */
    public function restoreWaive(Request $request)
    {
        $this->authorize();
        abort_if((bool) session('agent_sso_admin_id'), 403, 'แอดมินกลับมาคิดค่าปรับที่หน้าค่าปรับของระบบหลัก');
        $agentCode = (string) session('agent_code');

        $ids = $request->input('ids');
        $ids = is_string($ids) ? array_values(array_filter(array_map('trim', explode(',', $ids)), fn ($v) => $v !== '')) : $ids;
        $validator = Validator::make(['ids' => $ids] + $request->only('reason'), [
            'ids' => 'required|array|min:1|max:3000',
            'ids.*' => 'integer|min:1',
            'reason' => 'nullable|string|max:200',
        ], [
            'ids.required' => 'เลือกบิลที่จะกลับมาคิดค่าปรับก่อน',
            'ids.array' => 'เลือกบิลที่จะกลับมาคิดค่าปรับก่อน',
            'ids.min' => 'เลือกบิลที่จะกลับมาคิดค่าปรับก่อน',
            'ids.max' => 'กลับมาคิดได้ครั้งละไม่เกิน 3,000 บิล',
            'ids.*' => 'ไม่พบบิลที่เลือก โหลดหน้าใหม่แล้วลองอีกครั้ง',
            'reason.max' => 'เหตุผลยาวเกิน 200 ตัวอักษร',
        ]);
        if ($validator->fails()) {
            return $this->backToList()->with('error', $validator->errors()->first());
        }
        $data = $validator->validated();
        $reason = trim((string) ($data['reason'] ?? '')) ?: null;

        $records = $this->ownedBills($agentCode)->whereIn('id', array_unique(array_map('intval', $data['ids'])))->get();
        if ($records->isEmpty()) {
            return $this->backToList()->with('error', 'ไม่พบบิลที่เลือก อาจถูกเปลี่ยนไปแล้ว โหลดหน้าใหม่แล้วลองอีกครั้ง');
        }

        $name = (string) (session('agent_name') ?: $agentCode);
        $done = collect();
        $already = 0;
        DB::transaction(function () use ($records, $agentCode, $name, $reason, $request, &$done, &$already) {
            foreach ($records as $record) {
                $locked = HrPaymentRecord::whereKey($record->id)->lockForUpdate()->first();
                if (! $locked->late_fee_waived) {
                    $already++;

                    continue;
                }
                [, $prefix, $short] = LateFees::SOURCE_LABELS[$locked->payment_type];
                $fields = ['late_fee_waived', 'late_fee_waived_at', 'late_fee_waived_by', 'late_fee_deferred'];
                $old = $locked->only($fields);
                $changes = ['late_fee_waived' => false, 'late_fee_waived_at' => null, 'late_fee_waived_by' => null];
                if ($locked->late_fee_deferred && ! HrPaymentRecord::where('payment_type', 'late_fee')->where('source_payment_record_id', $locked->id)->exists()) {
                    $changes['late_fee_deferred'] = false;
                }
                $locked->update($changes);

                $now = now()->startOfSecond();
                DB::table('hr_audit_logs')->insert([
                    'user_id' => null,
                    'action' => "{$prefix}.unwaive",
                    'table_name' => 'hr_payment_records',
                    'record_id' => $locked->id,
                    'old_values' => json_encode($old, JSON_UNESCAPED_UNICODE),
                    'new_values' => json_encode($locked->only($fields) + [
                        'by_type' => 'agent_manager',
                        'by_code' => $agentCode,
                        'by_name' => $name,
                        'reason' => $reason,
                    ], JSON_UNESCAPED_UNICODE),
                    'ip_address' => $request->ip() === '::1' ? '127.0.0.1' : $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'description' => "กลับมาคิดค่าปรับ{$short} {$locked->payment_code} โดย {$name} (ผู้บริหารโครงการ)".($reason ? " เหตุผล: {$reason}" : ''),
                    'module' => 'ค่าปรับล่าช้า',
                    'menu_name' => null,
                    'route_name' => 'agent.late-fees.restore',
                    'http_method' => 'POST',
                    'url' => $request->fullUrl(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $record->setRawAttributes($locked->getAttributes(), true);
                $done->push($record);
            }
        });

        if ($done->isEmpty()) {
            return $this->backToList()->with('error', 'ไม่ได้เปลี่ยนบิลใด · บิลที่เลือกกลับมาอยู่ในรายการคิดค่าปรับแล้ว');
        }

        // บิลไปอยู่แท็บไหน (= LateFees::rows()): มีใบค่าปรับเดิม = ออกใบค่าปรับแล้ว · ไม่เลยกำหนด/ยังไม่ออกใบแจ้งหนี้ = ไม่อยู่ในรายการ
        // · ที่เหลือตามสถานะการชำระ
        $calcs = $done->mapWithKeys(fn ($r) => [$r->id => LateFees::calculate($r, $r->booking)]);
        $where = $done->map(fn ($r) => match (true) {
            (bool) $r->late_fee_deferred => 'charged',
            ! $calcs[$r->id]['is_late'] => 'none',
            ! LateFees::billed($r, $r->booking) => 'unbilled',
            $r->payment_status === 'pending_verification' => 'verify',
            $r->payment_status === 'paid' => 'paid',
            default => 'unpaid',
        });
        $amount = (float) $done->filter(fn ($r) => ! $r->late_fee_deferred && LateFees::billed($r, $r->booking))->sum(fn ($r) => $calcs[$r->id]['amount']);
        $labels = $done->map(fn ($r) => $r->getBillLabel().' '.$r->booking->property->property_code);
        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'LateFee',
            action: 'UPDATE',
            description: 'กลับมาคิดค่าปรับ '.$done->count().' บิล (ประมาณ ฿'.number_format($amount, 2).'): '
                .$labels->take(20)->implode(', ').($labels->count() > 20 ? ' และอีก '.($labels->count() - 20).' บิล' : '')
                .($reason ? ' | เหตุผล: '.$reason : '')
        );
        MenuCounts::forgetSlip($agentCode);

        $what = $done->count() === 1 ? $labels->first() : $done->count().' บิล';
        $tabs = $where->countBy()->filter(fn ($n, $key) => ! in_array($key, ['none', 'unbilled'], true));
        $notes = array_filter([
            $tabs->isNotEmpty() ? 'ดูได้ที่แท็บ '.$tabs->map(fn ($n, $key) => '"'.LateFees::TABS[$key].'"'.($tabs->count() > 1 ? " {$n} บิล" : ''))->implode(', ') : null,
            ($none = $where->filter(fn ($w) => $w === 'none')->count()) ? ($done->count() === 1 ? 'บิลนี้' : "{$none} บิล").'ไม่เลยกำหนด จึงไม่มีค่าปรับ' : null,
            ($unbilled = $where->filter(fn ($w) => $w === 'unbilled')->count()) ? ($done->count() === 1 ? 'บิลนี้' : "{$unbilled} บิล").'ยังไม่ได้ออกใบแจ้งหนี้ (ยังไม่ได้เรียกเก็บ) จึงยังไม่มีค่าปรับ' : null,
            $already ? "{$already} บิลอยู่ในรายการคิดค่าปรับอยู่แล้ว" : null,
        ]);

        return $this->backToList()->with('success', "กลับมาคิดค่าปรับ {$what} แล้ว".($amount > 0 ? ' (ค่าปรับโดยประมาณ ฿'.number_format($amount).')' : '')
            .($notes ? ' · '.implode(' · ', $notes) : ''));
    }

    /** ใครตั้งไม่คิดค่าปรับ (LateFees::waivers()) เป็นข้อความสั้นใน popup กลับมาคิดค่าปรับ */
    private function waivedBy(?array $w): ?string
    {
        if (! $w) {
            return null;
        }
        // = คำใน partials/fee ของแท็บไม่คิดค่าปรับ
        $by = match (true) {
            $w['mine'] => 'โดยคุณ',
            $w['by_manager'] => 'โดย '.($w['name'] ?: 'ผู้บริหารโครงการ'),
            default => 'โดยแอดมิน'.($w['name'] ? ' '.$w['name'] : ''),
        };

        return 'ไม่คิด'.$by.($w['at'] ? ' · '.ThaiDate::format($w['at'], 'j M y') : '');
    }

    /** บิลค่าเช่า/ค่าน้ำไฟของการจองในความดูแลที่หน้านี้แสดง (= LateFees::rows(): ไม่รวมการจองที่ยกเลิก/ถูกปฏิเสธ) */
    private function ownedBills(string $agentCode)
    {
        return HrPaymentRecord::query()
            ->whereIn('payment_type', array_keys(LateFees::SOURCE_LABELS))
            ->whereIn('booking_id', ManagedAssets::bookings($agentCode)->whereNotIn('hr_bookings.status', ['rejected', 'cancelled'])->select('hr_bookings.id'))
            ->with([
                'booking.property:id,property_code,title,property_group_id',
                'booking.invoices' => fn ($q) => $q->whereIn('invoice_type', ['monthly_rent', 'utility'])->whereNotIn('status', ['cancelled', 'voided']),
            ]);
    }

    /** กลับหน้ารายการเดิม (แท็บ เดือน คำค้น) แต่หน้าแรก: บิลที่ย้ายแท็บไปแล้วอาจทำให้หน้าเดิมว่าง */
    private function backToList()
    {
        $query = [];
        $previous = url()->previous();
        if (str_starts_with($previous, route('late-fees.index'))) {
            parse_str((string) parse_url($previous, PHP_URL_QUERY), $query);
        }

        return redirect()->route('late-fees.index', array_intersect_key($query, array_flip(['search', 'tab', 'check', 'month'])));
    }

    /**
     * แก้/ยืนยันวันที่โอนของสลิปรอบล่าสุด (ที่ผู้บริหารแนบ) ระหว่างรอทีมงานตรวจ: เขียน transfer_date ของรอบนั้น + paid_at
     * (= appendSlipBatch() ของ happyest: paid_at คือวันที่โอนของรอบล่าสุด) และจดประวัติไว้ในรอบ (transfer_date_checks)
     * วันเดิม = ยืนยันว่าถูกต้อง (บิลหายจาก "ต้องตรวจวันที่โอน")
     */
    public function updateTransferDate(Request $request, int $record)
    {
        $this->authorize();
        $agentCode = (string) session('agent_code');
        $payment = HrPaymentRecord::query()
            ->whereIn('payment_type', ['monthly_rent', 'utility'])
            ->whereIn('booking_id', ManagedAssets::bookings($agentCode)->select('hr_bookings.id'))
            ->with(['booking.property', 'booking.invoices'])
            ->findOrFail($record);

        // popup ปิดไปแล้วหลังโหลดหน้า: ข้อผิดพลาดขึ้นเป็นแถบแจ้งเตือนของหน้าแทนใต้ช่องวันที่
        $validator = Validator::make($request->all(), [
            'transfer_date' => 'required|date_format:Y-m-d|before_or_equal:today',
        ], [
            'transfer_date.required' => 'กรุณาเลือกวันที่โอนตามสลิป',
            'transfer_date.date_format' => 'วันที่โอนไม่ถูกต้อง',
            'transfer_date.before_or_equal' => 'วันที่โอนต้องไม่เกินวันนี้',
        ]);
        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }
        $to = $validator->validated()['transfer_date'];

        $error = null;
        $from = null;
        DB::transaction(function () use ($payment, $to, $agentCode, &$error, &$from) {
            $locked = HrPaymentRecord::whereKey($payment->id)->lockForUpdate()->first();
            if ($locked->payment_status !== 'pending_verification') {
                $error = 'ทีมงานตรวจสลิปของบิลนี้แล้ว แก้วันที่โอนที่นี่ไม่ได้ ถ้าวันที่ไม่ถูกต้องให้แจ้งแอดมิน';

                return;
            }
            if ($locked->late_fee_deferred || $locked->late_fee_waived) {
                $error = 'บิลนี้ออกใบค่าปรับหรือตั้งไม่คิดค่าปรับแล้ว ถ้าวันที่โอนไม่ถูกต้องให้แจ้งแอดมิน';

                return;
            }
            $batches = array_values($locked->payment_slip_batches ?? []);
            $last = array_key_last($batches);
            if ($last === null || ($batches[$last]['uploaded_by_type'] ?? null) !== 'agent_manager') {
                $error = 'แก้ได้เฉพาะสลิปที่ผู้บริหารโครงการแนบ สลิปที่ลูกค้าแนบเองให้แจ้งแอดมิน';

                return;
            }

            $from = substr((string) ($batches[$last]['transfer_date'] ?? $locked->paid_at?->toDateString()), 0, 10);
            $batches[$last]['transfer_date'] = $to;
            $batches[$last]['transfer_date_checks'] = array_merge($batches[$last]['transfer_date_checks'] ?? [], [[
                'from' => $from,
                'to' => $to,
                'by_type' => 'agent_manager',
                'by_name' => session('agent_name'),
                'by_code' => $agentCode,
                'at' => now()->toIso8601String(),
            ]]);
            $locked->update([
                'payment_slip_batches' => $batches,
                'paid_at' => Carbon::parse($to)->setTimeFrom($locked->paid_at ?? now()),
            ]);
        });

        if ($error) {
            return back()->with('error', $error);
        }

        $payment->refresh();
        $calc = LateFees::calculate($payment, $payment->booking);
        $changed = $from !== $to;
        $property = $payment->booking->property;

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'LateFee',
            action: 'UPDATE',
            description: ($changed ? 'แก้วันที่โอน' : 'ยืนยันวันที่โอน').": {$payment->getBillLabel()} - {$property->title}"
                .' | '.($from ? Carbon::parse($from)->format('d/m/Y') : '-').' → '.Carbon::parse($to)->format('d/m/Y')
        );
        MenuCounts::forgetSlip($agentCode);

        $date = ThaiDate::format($to, 'j M Y');
        $fee = $calc['is_late']
            ? 'ค่าปรับโดยประมาณ '.$calc['late_days'].' วัน ฿'.number_format($calc['amount'])
            : 'โอนภายในกำหนด ไม่มีค่าปรับ';

        return back()->with('success', ($changed ? "แก้วันที่โอน {$payment->getBillLabel()} เป็น {$date} แล้ว" : "ยืนยันวันที่โอน {$payment->getBillLabel()} {$date} แล้ว").' · '.$fee);
    }

    /**
     * ออกใบแจ้งหนี้ค่าปรับล่าช้าเอง (ผู้ใช้ 2026-12-17: "ทำได้เหมือนแอดมินเรื่องการทำใบแจ้งหนี้ค่าปรับ โดยที่ไม่ต้องรอบัญชีมาทำ")
     * ช่องเหมือน popup คิดค่าปรับของแอดมิน (AdminRentLateFeeController::apply): วันเริ่มคิด (ไม่บังคับ) วันสิ้นสุด ยอด
     * ใบออกที่ happyest (HappyestInvoiceBridge::issueLateFee) อนุมัติทันที ชื่อผู้จัดทำ = ผู้บริหารคนนี้ · ไม่สำเร็จ = เปิด popup เดิมให้แก้
     */
    public function issue(Request $request, int $record)
    {
        $this->authorize();
        // แอดมินที่เข้ามาแทน (SSO) ไม่ออกใบในนามผู้บริหาร - ออกในหน้าค่าปรับของแอดมินเอง (= หน้าต่อสัญญา)
        abort_if((bool) session('agent_sso_admin_id'), 403, 'แอดมินออกใบค่าปรับที่หน้าค่าปรับของระบบหลัก');
        abort_unless(LateFees::issueReady(), 403, 'ระบบหลักยังไม่พร้อมให้ออกใบค่าปรับ');

        $agentCode = (string) session('agent_code');
        $payment = HrPaymentRecord::query()
            ->whereIn('payment_type', ['monthly_rent', 'utility'])
            ->whereIn('booking_id', ManagedAssets::bookings($agentCode)->select('hr_bookings.id'))
            ->with(['booking.property', 'booking.invoices'])
            ->findOrFail($record);

        $back = fn (string $message) => back()->withInput()->with('error', $message)->with('late_fee_reopen', $payment->id);

        $sensible = function ($attribute, $value, $fail) {
            $year = (int) substr((string) $value, 0, 4);
            if ($year < 2020 || $year > (int) now()->year + 1) {
                $fail('ปีของวันที่เลือกไม่ถูกต้อง');
            }
        };
        $validator = Validator::make($request->all(), [
            'start_date' => ['nullable', 'date_format:Y-m-d', $sensible],
            'end_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', $sensible],
            'amount' => 'required|numeric|min:0.01|max:9999999',
        ], [
            'start_date.date_format' => 'วันที่เริ่มคิดค่าปรับไม่ถูกต้อง',
            'end_date.required' => 'เลือกวันสิ้นสุดค่าปรับ',
            'end_date.date_format' => 'วันสิ้นสุดค่าปรับไม่ถูกต้อง',
            'end_date.before_or_equal' => 'วันสิ้นสุดค่าปรับต้องไม่เกินวันนี้',
            'amount.required' => 'ใส่จำนวนค่าปรับ',
            'amount.numeric' => 'จำนวนค่าปรับต้องเป็นตัวเลข',
            'amount.min' => 'จำนวนค่าปรับต้องมากกว่า 0',
            'amount.max' => 'จำนวนค่าปรับมากเกินไป ตรวจตัวเลขอีกครั้ง',
        ]);
        if ($validator->fails()) {
            return $back($validator->errors()->first());
        }
        $data = $validator->validated();

        if ($payment->late_fee_waived || $payment->late_fee_waived_at) {
            return $back('บิลนี้ตั้งเป็นไม่คิดค่าปรับแล้ว');
        }
        if ($payment->late_fee_deferred) {
            return $back('บิลนี้ออกใบค่าปรับไปแล้ว');
        }
        if (in_array($payment->booking->status, LateFees::EXEMPT_BOOKING_STATUSES, true)) {
            return $back('การจองนี้ปิดแล้ว ไม่คิดค่าปรับ ถ้าต้องการเรียกเก็บให้แจ้งแอดมิน');
        }
        if (! LateFees::billed($payment, $payment->booking)) {
            return $back('บิลนี้ยังไม่ได้ออกใบแจ้งหนี้'.LateFees::SOURCE_LABELS[$payment->payment_type][0].' (ยังไม่ได้เรียกเก็บ) จึงไม่คิดค่าปรับ');
        }

        $calc = LateFees::calculate($payment, $payment->booking);
        // วันเริ่มคิด = ค่าเริ่มต้น (วันถัดจากวันผ่อนผัน) ไม่ต้องส่ง: ระบบหลักคิดแบบเดียวกับแอดมินที่ไม่ได้เปลี่ยนวันเริ่ม
        $start = ($data['start_date'] ?? null) && $data['start_date'] !== $calc['default_fee_from']?->toDateString() ? $data['start_date'] : null;
        $chosen = LateFees::calculate($payment, $payment->booking, null, Carbon::parse($data['end_date']), $start ? Carbon::parse($start) : null);
        if (! $chosen['is_late']) {
            return $back($start
                ? 'วันสิ้นสุด '.ThaiDate::format($chosen['end_date'], 'j M Y').' ต้องไม่ก่อนวันเริ่มคิดค่าปรับ '.ThaiDate::format($chosen['fee_from'], 'j M Y')
                : 'ถึงวันที่ '.ThaiDate::format($chosen['end_date'], 'j M Y').' ยังไม่เลยกำหนดชำระ เลือกวันสิ้นสุดตั้งแต่วันที่ '.ThaiDate::format($chosen['fee_from'], 'j M Y'));
        }
        $amount = round((float) $data['amount'], 2);

        // ยอดที่กรอกออกตามนั้น (= apply ของแอดมิน) ระบบหลักตรวจซ้ำ: คิดไปแล้ว / ไม่คิด / ยังไม่เลยกำหนด = ไม่ออก พร้อมเหตุผล
        $result = HappyestInvoiceBridge::issueLateFee($payment->id, $start, $data['end_date'], $amount);
        if (! $result['ok']) {
            return $back($result['message']);
        }

        $invoice = $result['invoice'];
        $property = $payment->booking->property;
        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'LateFee',
            action: 'CREATE',
            description: 'ออกใบค่าปรับ '.($invoice['code'] ?? '-').' ฿'.number_format($amount, 2).": {$payment->getBillLabel()} - {$property->title}"
                .' | '.$chosen['fee_from']->format('d/m/Y').' - '.$chosen['end_date']->format('d/m/Y').' '.$chosen['late_days'].' วัน'
        );
        MenuCounts::forgetSlip($agentCode);

        return redirect()->route('late-fees.index', array_filter(['tab' => 'charged', 'search' => $property->property_code]))
            ->with('late_fee_issued', [
                'id' => $invoice['id'] ?? null,
                'code' => $invoice['code'] ?? '',
                'amount' => $invoice['total'] ?? $amount,
                'label' => $payment->getBillLabel().' · '.$property->property_code,
            ]);
    }

    /** เฉพาะผู้บริหารโครงการ (ค่าเดียวกับที่ใช้ซ่อนเมนู) - กันพิมพ์ URL เข้าตรง */
    private function authorize(): void
    {
        if (! session('agent_is_manager')) {
            abort(403, 'หน้านี้สำหรับผู้บริหารโครงการเท่านั้น');
        }
    }
}
