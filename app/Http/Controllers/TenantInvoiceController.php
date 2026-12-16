<?php

namespace App\Http\Controllers;

use App\Helpers\HappyestAdminPdf;
use App\Models\HrInvoice;
use App\Models\HrLineInvoiceSend;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

/**
 * ใบแจ้งหนี้ผู้เช่า ("ใบแจ้งหนี้ผู้เช่า") ฝั่งผู้บริหารโครงการ - ดูและดาวน์โหลดใบแจ้งหนี้ที่ออกให้
 * ผู้เช่าของทรัพย์ที่ตัวเองดูแล (manager_agent_code) เท่านั้น ไม่มีสิทธิ์แก้ไข/อนุมัติ (ควบคุมที่แอดมิน
 * เท่านั้น) - พอร์ตหลักการทำงานมาจาก happyest InvestorInvoiceController (ดูและดาวน์โหลดทั้งหมดของ
 * เจ้าของทรัพย์) แต่ขอบเขตข้อมูลเป็น "ทรัพย์ที่ตัวเองบริหาร" แทน "ทรัพย์ที่ตัวเองเป็นเจ้าของ"
 *
 * "ดาวน์โหลด" ไม่สร้าง PDF เองในแอปนี้อีกต่อไป (ของเดิมใช้ mPDF + Blade คัดลอกมาเองซึ่งเสี่ยงตกหล่นกฎภาษี/
 * รูปแบบที่ไม่ตรงของจริง) แต่ดึงไฟล์ PDF ตัวจริงจาก happyest ตรง ๆ ผ่าน
 * App\Helpers\HappyestAdminPdf::fetchInvoicePdf() (ยิง /admin/invoices/{id}/print?output=stream แบบ
 * server-to-server ด้วยบัญชีแอดมินบริการ) แล้วส่งต่อกลับพร้อม Content-Disposition: attachment (คนละ
 * endpoint กับ invoices.print เดิมที่ยังเป็นหน้าพิมพ์ HTML แบบ print-to-PDF สำหรับใช้งานจุดอื่นในแอปนี้
 * อยู่ - ไม่แตะ)
 *
 * แท็บ "ค่าน้ำ/ไฟ" (?kind=utility) ใช้ route/view ชุดเดียวกัน แต่แสดงเฉพาะ invoice_type='utility' และแท็บค่าเช่า
 * ตัดใบน้ำ/ไฟออก - happyest เองก็แยกเป็น 2 หน้า (AdminInvoiceController::index() กรอง utility ออก /
 * AdminUtilityInvoiceController) ดาวน์โหลดใช้ endpoint เดิมได้เลย เพราะ AdminInvoiceController::print() ไม่กรอง
 * ประเภท และ InvoicePdfService เลือก template ใบน้ำ/ไฟเองจาก invoice_type + billing_route (ได้ PDF ตัวเดียวกับ
 * ปุ่มในหน้า admin/utility-invoices)
 *
 * แท็บ "ค่าปรับล่าช้า" (?kind=late_fee) = ใบค่าปรับที่ฝ่ายบัญชีออก ทั้งค่าปรับค่าเช่าและค่าปรับน้ำ/ไฟ (invoice_type='late_fee'
 * แยกด้วย invoice_sub_type, happyest LateFeeService) รวมไว้แท็บเดียว จึงไม่อยู่ในแท็บค่าเช่าอีก
 *
 * "ดูรายงาน" (view()) = PDF ตัวเดียวกับดาวน์โหลด แต่เปิดดูในแท็บใหม่ (Content-Disposition: inline) เหมือนปุ่ม PDF ของแอดมิน
 */
class TenantInvoiceController extends Controller
{
    /** ค่าอื่นทั้งหมด (รวมไม่ส่งมา) = แท็บค่าเช่า */
    private function resolveKind(Request $request): string
    {
        $kind = $request->get('kind');

        return in_array($kind, ['utility', 'late_fee'], true) ? $kind : 'rent';
    }

    /** ชื่อเรียกใบแจ้งหนี้ของแท็บ ใช้ในประวัติการใช้งาน */
    private function kindLabel(string $kind): string
    {
        return match ($kind) {
            'utility' => 'ใบแจ้งหนี้น้ำ/ไฟ',
            'late_fee' => 'ใบแจ้งหนี้ค่าปรับล่าช้า',
            default => 'ใบแจ้งหนี้ผู้เช่า',
        };
    }

    private function ownedInvoiceQuery(string $agentCode, string $kind)
    {
        return HrInvoice::approved()
            ->whereHas('property', fn ($q) => $q->where('manager_agent_code', $agentCode))
            ->when(
                $kind === 'rent',
                fn ($q) => $q->whereNotIn('invoice_type', ['utility', 'late_fee']),
                fn ($q) => $q->where('invoice_type', $kind)
            );
    }

    /**
     * โฟลเดอร์แยกตาม "วันที่เปิดใบแจ้งหนี้" (issued_date) ไม่ใช่ billing_month (งวดที่เรียกเก็บ)
     * ใบเก่าก่อนมีคอลัมน์นี้เป็น null จึง fallback ไปที่ created_at - เหมือนฝั่ง happyest ทุกประการ
     */
    private function issuedMonthExpr(): string
    {
        return "DATE_FORMAT(COALESCE(issued_date, created_at), '%Y-%m')";
    }

    /**
     * ใบน้ำ/ไฟแยกโฟลเดอร์ตาม "งวดใช้งาน" (billing_month) แทนวันที่เปิดใบ - เหมือนตัวเลือกเดือนของ happyest
     * admin/utility-invoices และงวดในหน้าบันทึกมิเตอร์ (ใบน้ำ/ไฟงวด ส.ค. ปกติออกใน ก.ย. หลังยืนยันมิเตอร์
     * แต่ยังอยู่โฟลเดอร์ ส.ค.)
     */
    private function folderMonthExpr(string $kind): string
    {
        return $kind === 'utility' ? 'billing_month' : $this->issuedMonthExpr();
    }

    private function resolveMonth(Request $request): string
    {
        $month = $request->get('month');

        return preg_match('/^\d{4}-\d{2}$/', (string) $month) ? $month : now()->format('Y-m');
    }

    private function monthLabel(string $ym): string
    {
        $thaiMonths = [
            1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม',
            4 => 'เมษายน', 5 => 'พฤษภาคม', 6 => 'มิถุนายน',
            7 => 'กรกฎาคม', 8 => 'สิงหาคม', 9 => 'กันยายน',
            10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
        ];
        [$year, $month] = explode('-', $ym);

        return $thaiMonths[(int) $month].' '.((int) $year + 543);
    }

    /**
     * หน้าแรกแสดงเป็น "โฟลเดอร์" ตามเดือนที่มีใบแจ้งหนี้จริงเท่านั้น (เหมือน Google Drive) กดเข้าไปดู
     * รายการของเดือนนั้นใน show() - แนวคิดเดียวกับ happyest investor.invoices.index
     */
    public function index(Request $request)
    {
        $agentCode = session('agent_code');
        $kind = $this->resolveKind($request);

        $months = $this->ownedInvoiceQuery($agentCode, $kind)
            ->selectRaw($this->folderMonthExpr($kind).' as issue_month, COUNT(*) as invoice_count')
            ->groupBy('issue_month')
            ->orderByDesc('issue_month')
            ->get()
            // billing_month เป็นคอลัมน์ string ธรรมดา (ไม่ได้ผ่าน DATE_FORMAT แบบฝั่งค่าเช่า) - ตัดค่าที่ไม่ใช่ YYYY-MM
            // (เช่น null) ทิ้งก่อน กัน monthLabel()/route show พัง
            ->filter(fn ($row) => preg_match('/^\d{4}-\d{2}$/', (string) $row->issue_month))
            ->values()
            ->map(fn ($row) => [
                'month' => $row->issue_month,
                'label' => $this->monthLabel($row->issue_month),
                'invoice_count' => $row->invoice_count,
            ]);

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'TenantInvoice',
            action: 'VIEW',
            description: 'ดูรายการโฟลเดอร์'.$this->kindLabel($kind)
        );

        return view('tenant-invoices.folders', compact('months', 'kind'));
    }

    /**
     * ใบแจ้งหนี้ทั้งหมดของผู้บริหารโครงการในเดือนนี้ที่ตรงกับคำค้นหา พร้อม pay_summary - แคชไว้ในตัว
     * ใช้ร่วมกันทั้ง show() (แบ่งหน้า) และ bulkList() (เลือกทั้งหมดข้ามหน้า) เพื่อให้ผลลัพธ์ตรงกันเป๊ะ -
     * กรองสถานะการชำระที่ระดับ SQL ไม่ได้เพราะมาจาก HrInvoice::paymentSummary() (จับคู่
     * hr_payment_records ผ่าน booking ไม่ใช่คอลัมน์ตรงๆ) จึงดึงมาทั้งเดือนแล้วกรองใน PHP แทน
     */
    private function matchingInvoices(string $agentCode, string $kind, string $month, string $search)
    {
        $query = $this->ownedInvoiceQuery($agentCode, $kind)->whereRaw($this->folderMonthExpr($kind).' = ?', [$month]);

        if ($search !== '') {
            $query->where(function ($outer) use ($search) {
                $outer->where('invoice_code', 'like', "%{$search}%")
                    ->orWhereHas('property', fn ($q) => $q->where('property_code', 'like', "%{$search}%"))
                    ->orWhereHas('customer', function ($q) use ($search) {
                        $q->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
            });
        }

        $all = $query->with([
            'property:id,property_code,title',
            'booking:id,booking_code',
            'booking.paymentRecords:id,booking_id,payment_type,source_payment_record_id,deposit_phase,payment_status,due_date,paid_at,payment_slip_batches,verified_at,verified_by',
            'booking.paymentRecords.verifiedBy:id,name',
            'customer:id,first_name,last_name,company_name',
        ])
            ->orderByRaw('COALESCE(issued_date, created_at) DESC')
            ->get();

        // ใบน้ำ/ไฟของงวดเดียวกันมักออกพร้อมกันเป็นชุด - เรียงตามรหัสทรัพย์เหมือนหน้า happyest admin/utility-invoices
        // ให้ใบน้ำ/ไฟ/ส่วนกลาง (separate_utility_invoice) ของทรัพย์เดียวกันอยู่ติดกัน
        if ($kind === 'utility') {
            $all = $all->sortBy(fn (HrInvoice $invoice) => sprintf(
                '%s|%010d',
                $invoice->snapshot_property['property_code'] ?? $invoice->property?->property_code ?? '',
                $invoice->id
            ))->values();
        }

        $all->each(fn (HrInvoice $invoice) => $invoice->setAttribute('pay_summary', $invoice->paymentSummary()));

        $lineSent = $this->lineSentByInvoice($all->pluck('id'));
        $all->each(fn (HrInvoice $invoice) => $invoice->setAttribute('line_sent', $lineSent[$invoice->id] ?? null));

        return $all;
    }

    /**
     * ใบที่ happyest ส่งถึงไลน์ของผู้เช่าแล้ว (งาน #53, แชทส่วนตัวตั้งแต่งาน #90) - ผู้บริหารโครงการเห็นว่าไม่ต้องดาวน์โหลดไปส่งเอง
     * ตารางเป็นของ happyest: ยังไม่ได้กด รัน Migrations ที่นั่น (ไม่มีตาราง) = ไม่แสดงอะไร ไม่ error
     *
     * @return array<int, array{sent_at: \Carbon\Carbon, groups: array<int, string>, opened: int}>
     */
    private function lineSentByInvoice($invoiceIds): array
    {
        if ($invoiceIds->isEmpty() || ! Schema::hasTable('hr_line_invoice_sends')) {
            return [];
        }

        return HrLineInvoiceSend::with('group:id,name')
            ->whereIn('invoice_id', $invoiceIds)
            ->where('status', 'sent')
            ->orderBy('sent_at')
            ->get(['id', 'invoice_id', 'line_group_id', 'sent_at', 'open_count'])
            ->groupBy('invoice_id')
            ->map(fn ($rows) => [
                'sent_at' => $rows->first()->sent_at,
                'groups' => $rows->map(fn ($row) => $row->group?->name ?: 'ไลน์ของผู้เช่า')->unique()->values()->all(),
                'opened' => (int) $rows->sum('open_count'),
            ])
            ->all();
    }

    private function filterByPayStatus($invoices, string $payFilter)
    {
        return (match ($payFilter) {
            'paid' => $invoices->filter(fn ($i) => $i->pay_summary['status'] === 'paid'),
            'unpaid' => $invoices->filter(fn ($i) => $i->pay_summary['status'] === null),
            default => $invoices,
        })->values();
    }

    public function show(Request $request, string $month)
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $month), 404);

        $agentCode = session('agent_code');
        $kind = $this->resolveKind($request);
        $search = trim((string) $request->get('q'));
        $payFilter = in_array($request->get('pay_status'), ['paid', 'unpaid'], true) ? $request->get('pay_status') : 'all';

        $all = $this->matchingInvoices($agentCode, $kind, $month, $search);

        $payCounts = [
            'all' => $all->count(),
            'paid' => $all->filter(fn ($i) => $i->pay_summary['status'] === 'paid')->count(),
            'unpaid' => $all->filter(fn ($i) => $i->pay_summary['status'] === null)->count(),
        ];

        $filtered = $this->filterByPayStatus($all, $payFilter);

        $perPage = 15;
        $currentPage = max(1, (int) $request->get('page', 1));
        $invoices = new LengthAwarePaginator(
            $filtered->slice(($currentPage - 1) * $perPage, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $currentPage,
            ['path' => route('tenant-invoices.show', $month), 'query' => $request->except('page')]
        );

        $monthLabel = $this->monthLabel($month);

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'TenantInvoice',
            action: 'VIEW',
            description: "ดูรายการ{$this->kindLabel($kind)} งวด {$monthLabel}"
        );

        return view('tenant-invoices.index', [
            'invoices' => $invoices, 'month' => $month, 'monthLabel' => $monthLabel, 'kind' => $kind,
            'search' => $search, 'payFilter' => $payFilter, 'payCounts' => $payCounts,
        ]);
    }

    /**
     * รายการ id/รหัส/ลิงก์ดาวน์โหลดของใบแจ้งหนี้ทั้งหมดที่ตรงกับตัวกรองปัจจุบัน (q + pay_status) - ใช้ตอน
     * ติ๊ก "เลือกทั้งหมด" (ต้องเลือกครบทุกหน้า ไม่ใช่แค่หน้าที่เห็น) ต้องรับ kind/q/pay_status แบบเดียวกับ
     * show() เพื่อให้ผลลัพธ์ตรงกับสิ่งที่ผู้ใช้กำลังกรองอยู่จริง
     */
    public function bulkList(Request $request)
    {
        $agentCode = session('agent_code');
        $kind = $this->resolveKind($request);
        $month = $this->resolveMonth($request);
        $search = trim((string) $request->get('q'));
        $payFilter = in_array($request->get('pay_status'), ['paid', 'unpaid'], true) ? $request->get('pay_status') : 'all';

        $all = $this->matchingInvoices($agentCode, $kind, $month, $search);
        $filtered = $this->filterByPayStatus($all, $payFilter);

        $items = $filtered->sortBy('id')->values()
            ->map(fn (HrInvoice $invoice) => [
                'invoice_id' => $invoice->id,
                'invoice_code' => $invoice->invoice_code,
                'property_code' => $invoice->snapshot_property['property_code'] ?? '',
                'customer_name' => $invoice->snapshot_customer['name'] ?? '',
                'download_url' => route('tenant-invoices.download', $invoice->id),
            ])
            ->values();

        return response()->json(['ok' => true, 'month' => $month, 'items' => $items]);
    }

    /**
     * ดาวน์โหลดใบแจ้งหนี้ผู้เช่า 1 ใบเป็นไฟล์ PDF ตัวจริงจาก happyest (Content-Disposition: attachment)
     * - format (customer-company-investor / customer-investor-company) resolve เหมือน happyest
     * InvestorInvoiceController::download() ทุกประการ เพื่อให้ลำดับบริษัท/เจ้าของทรัพย์บนใบตรงกับที่แอดมิน
     * เห็นจริง - หน้ารายการ (tenant-invoices/index.blade.php) เรียก route นี้ทีละใบทั้งตอนกดดาวน์โหลด
     * รายการเดียวและตอนดาวน์โหลดหลายใบพร้อมกัน (fetch+blob วนทีละไฟล์ เหมือนฝั่ง happyest investor.invoices)
     */
    public function download(HrInvoice $invoice)
    {
        $this->authorizeInvoice($invoice);

        try {
            $content = HappyestAdminPdf::fetchInvoicePdf($invoice->id, $this->resolvePrintFormat($invoice));
        } catch (\Throwable $e) {
            // ส่งสาเหตุกลับไปให้หน้ารายการแสดงใน alert แทน error 500 เปล่าๆ ที่บอกแค่ "สร้าง PDF ไม่สำเร็จ" - ข้อความ
            // RuntimeException ของ HappyestAdminPdf เขียนเองทั้งหมด (ไม่มีข้อมูลลับ) ส่วน exception อื่นใช้ข้อความกลาง
            report($e);

            return response(
                $e instanceof \RuntimeException ? $e->getMessage() : 'เชื่อมต่อ happyest ไม่สำเร็จ',
                502,
                ['Content-Type' => 'text/plain; charset=UTF-8']
            );
        }

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'TenantInvoice',
            action: 'VIEW',
            description: "ดาวน์โหลดใบแจ้งหนี้ผู้เช่า {$invoice->invoice_code}"
        );

        return $this->pdfResponse($content, $invoice, 'attachment');
    }

    /**
     * ปุ่ม "ดูรายงาน": เปิด PDF ตัวจริงจาก happyest ในแท็บใหม่ (inline) ไม่ดาวน์โหลด - ไฟล์เดียวกับ download()
     * ดึงไม่สำเร็จ = หน้า errors/502 ที่มีปุ่มลองใหม่ (ผู้ใช้อยู่ในแท็บใหม่ ไม่มี alert ของหน้ารายการให้เห็น)
     */
    public function view(HrInvoice $invoice)
    {
        $this->authorizeInvoice($invoice);

        try {
            $content = HappyestAdminPdf::fetchInvoicePdf($invoice->id, $this->resolvePrintFormat($invoice));
        } catch (\Throwable $e) {
            report($e);
            abort(502, $e instanceof \RuntimeException ? $e->getMessage() : 'เชื่อมต่อ happyest ไม่สำเร็จ');
        }

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'TenantInvoice',
            action: 'VIEW',
            description: "ดูรายงานใบแจ้งหนี้ผู้เช่า {$invoice->invoice_code}"
        );

        return $this->pdfResponse($content, $invoice, 'inline');
    }

    /** เฉพาะใบที่อนุมัติแล้ว ของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล */
    private function authorizeInvoice(HrInvoice $invoice): void
    {
        abort_if($invoice->property?->manager_agent_code !== session('agent_code'), 403, 'คุณไม่มีสิทธิ์เข้าถึงใบแจ้งหนี้นี้');
        abort_if($invoice->status !== 'approved', 403, 'ใบแจ้งหนี้นี้ยังไม่ได้รับการอนุมัติ');
    }

    private function pdfResponse(string $content, HrInvoice $invoice, string $disposition)
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $this->buildContentDisposition($invoice, $disposition),
            'Content-Length' => strlen($content),
        ]);
    }

    /**
     * ผู้รับเงิน (company/investor) resolve จาก snapshot_property.payment_condition (มัดจำ/ค่าดำเนินการ
     * ใช้ deposit_payment_route แทน) - พอร์ตมาจาก happyest InvestorInvoiceController::download()/
     * AdminInvoiceController::print() ทุกประการ เพื่อให้ format ที่ส่งให้ happyest ตรงกับที่ควรเป็นจริง
     * ไม่ปล่อยให้ endpoint นั้น fallback เป็นค่า default (customer-company-investor) เสมอ
     */
    private function resolvePrintFormat(HrInvoice $invoice): string
    {
        $snapshotCondition = $invoice->snapshot_property['payment_condition'] ?? null;
        $snapshotDepositRoute = $invoice->snapshot_property['deposit_payment_route'] ?? null;
        $effectiveRoute = in_array($invoice->invoice_type, ['deposit', 'service_fee'])
            ? ($snapshotDepositRoute ?? $snapshotCondition)
            : $snapshotCondition;

        return $effectiveRoute === 'customer_investor_company'
            ? 'customer-investor-company'
            : 'customer-company-investor';
    }

    /**
     * ชื่อไฟล์ (ไม่รวม .pdf) - พอร์ตมาจาก happyest InvoicePdfService::buildDisplayName() ทุกเงื่อนไข เพื่อให้ชื่อไฟล์
     * ที่ผู้บริหารโครงการเห็นตรงกับที่แอดมิน/เจ้าของทรัพย์ได้จาก happyest และไม่ซ้ำกันในกรณีที่ happyest แยกไว้แล้ว
     * (มัดจำ 2 งวด, ค่าเช่า/ค่าภาษีที่ดินที่แยกใบตามผู้รับเงิน) - ถ้ายังชนกันได้อีก (เคสที่ happyest เองก็ชน) หน้ารายการ
     * ต่อท้าย " (2)" ให้ตอนดาวน์โหลดหลายไฟล์ ดู uniqueFilename() ใน tenant-invoices/index.blade.php
     */
    private function buildDisplayName(HrInvoice $invoice): string
    {
        $propCode = $invoice->snapshot_property['property_code'] ?? $invoice->property?->property_code ?? '';
        $custName = $invoice->snapshot_customer['name'] ?? $invoice->customer?->full_name ?? '';

        $typeLabel = match (true) {
            ($invoice->invoice_sub_type ?? null) === 'land_tax' => 'ภาษีที่ดิน',
            ($invoice->invoice_sub_type ?? null) === 'rent' => 'ค่าเช่า',
            ($invoice->invoice_sub_type ?? null) === 'stamp_duty' => 'อากรแสตมป์',
            ($invoice->invoice_sub_type ?? null) === 'side_area' => 'ค่าเช่าพื้นที่ด้านข้าง',
            // ทรัพย์ที่ตั้ง separate_utility_invoice ออกใบน้ำ/ไฟ/ส่วนกลางแยกกันในงวดเดียวกัน - ต้องใช้ป้าย sub-type
            // ไม่งั้นชื่อไฟล์ซ้ำกันแล้วดาวน์โหลดหลายใบลงโฟลเดอร์เดียวจะทับกัน (ตรงกับ happyest)
            $invoice->invoice_type === 'utility' && ($invoice->invoice_sub_type ?? null) === 'water' => 'ค่าน้ำ',
            $invoice->invoice_type === 'utility' && ($invoice->invoice_sub_type ?? null) === 'electric' => 'ค่าไฟ',
            $invoice->invoice_type === 'utility' && ($invoice->invoice_sub_type ?? null) === 'common_fee' => 'ค่าส่วนกลาง',
            $invoice->invoice_type === 'utility' => 'ค่าน้ำไฟ',
            $invoice->isUtilityLateFee() => 'ค่าปรับน้ำไฟ',
            // งวดที่N เฉพาะมัดจำแบบแบ่ง 2 งวดจริง (booking->deposit_type=half) - ใบมัดจำจ่ายครั้งเดียวบางใบมี
            // deposit_phase ค้างเป็น 1 จากบั๊กเก่าของ happyest ตอนสร้าง (เงื่อนไขเดียวกับ happyest)
            $invoice->invoice_type === 'deposit' => ($invoice->booking?->isHalfDeposit() && $invoice->deposit_phase)
                ? "ค่ามัดจำงวดที่{$invoice->deposit_phase}"
                : 'ค่ามัดจำ',
            $invoice->invoice_type === 'service_fee' => 'ค่าดำเนินการ',
            $invoice->invoice_type === 'monthly_rent' => $this->monthlyRentFilenameLabel($invoice),
            default => $invoice->invoice_type_label ?: 'ใบแจ้งหนี้',
        };

        // billing_month_short() ของ happyest คืน "ด.8/69" - "/" เป็น path separator จริง เขียนเป็นชื่อไฟล์
        // ตรงๆ ไม่ได้ แทนด้วย "-" ธรรมดา
        $monthPart = '';
        if ($invoice->billing_month) {
            [$byr, $bmo] = explode('-', $invoice->billing_month);
            $monthPart = ' ด.'.ltrim($bmo, '0').'-'.(((int) $byr + 543) - 2500);
        }

        $name = trim("{$propCode}({$typeLabel})ใบแจ้งหนี้ {$custName}{$monthPart}");

        // กัน HTTP header injection (CR/LF) + อักขระต้องห้ามของชื่อไฟล์ Windows/Unix
        $name = trim(preg_replace('/[\/\\\\:*?"<>|\r\n]+/u', '-', $name) ?? $name);

        return $name !== '' ? $name : ($invoice->invoice_code ?: 'invoice');
    }

    /**
     * ใบค่าเช่าที่แยกตามผู้รับเงิน (บริษัท/เจ้าของทรัพย์) มี invoice_type='monthly_rent' และ sub_type=null เหมือนกัน
     * ป้าย 'ค่าเช่า' ตายตัวทำให้ชื่อไฟล์ 2 ใบซ้ำกัน - อ่านจากรายการแรกของ billing_items ของใบนั้นจริงแทน
     * (พอร์ตจาก happyest InvoicePdfService::monthlyRentFilenameLabel())
     */
    private function monthlyRentFilenameLabel(HrInvoice $invoice): string
    {
        $items = $invoice->billing_items;
        $firstLabel = is_array($items) ? ($items[0]['label'] ?? null) : null;

        return str_contains((string) $firstLabel, 'ภาษีที่ดิน') ? 'ค่าภาษีที่ดิน' : 'ค่าเช่า';
    }

    /**
     * RFC 5987/6266 Content-Disposition: filename* (UTF-8 percent-encoded ชื่อไทยจริง) เป็นตัวหลักที่
     * เบราว์เซอร์สมัยใหม่ทุกตัวอ่าน, filename="" (ASCII-only invoice-{code}.pdf) เป็น fallback -
     * เหมือน happyest InvestorInvoiceController::buildContentDisposition() ทุกประการ
     */
    private function buildContentDisposition(HrInvoice $invoice, string $disposition): string
    {
        $filename = $this->buildDisplayName($invoice).'.pdf';
        $asciiFallback = "invoice-{$invoice->invoice_code}.pdf";

        return sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $disposition,
            $asciiFallback,
            rawurlencode($filename)
        );
    }
}
