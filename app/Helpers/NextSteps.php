<?php

namespace App\Helpers;

use App\Models\HrBooking;
use App\Models\HrPaymentRecord;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "เลขา" ของเมนูข้อมูลในความดูแล (/property-info + /bookings, ผู้ใช้ 2026-12-16 "ปรับให้ได้ 10/10"):
 * ทุกเรื่องที่ค้างบอกว่าตาใคร (คุณ / ผู้เช่า / แอดมิน / บัญชี) และต้องทำอะไรต่อ แทนการบอกแค่ "เลยกำหนด"
 *
 * กติกาอ่านจากข้อมูลที่ happyest เขียนเท่านั้น ไม่ตั้งกติกาเอง:
 * - ขั้นตอนของการจอง = แถบ "งานที่ต้องทำ" ในหน้าการจองของแอดมิน (admin/bookings/show `$bkGateStep`)
 * - หมดสัญญา/ใกล้หมด = Booking::contractCountdown() + renewalNotice() (ExpiringContracts) · ระบบปิดการจองเองเมื่อหมดสัญญา (bookings:auto-status)
 * - ใบงวดสุดท้ายที่ยังไม่ออก = BookingFinalInvoiceService::pending() (finalInvoices())
 * - บิลที่แนบสลิปได้ = HrPaymentRecord::canUploadSlip() + ใบแจ้งหนี้ที่อนุมัติแล้ว (เหมือนหน้าแนบสลิป) · ใบค่าเช่าออกล่วงหน้าทุกเดือน
 *   (invoices:generate-monthly) จึงถึงรอบแล้วไม่มีใบ = งานของแอดมิน ไม่ใช่ผู้เช่าค้าง
 * ยอดเงินมาจากใบแจ้งหนี้ (resolveInvoiceMatch) เหมือนหน้าแนบสลิป ไม่คำนวณเอง
 */
final class NextSteps
{
    /** ตาใคร: ป้ายเดียวกันทุกหน้า (ส้มสงวนไว้ให้ "ยังไม่ระบุ" แดงให้เงินค้าง จึงไม่ใช้สองสีนี้) */
    public const WHO = [
        'you' => ['label' => 'คุณต้องทำ', 'cls' => 'border-brand-600 bg-brand-600 text-white'],
        'tenant' => ['label' => 'รอผู้เช่า', 'cls' => 'border-sky-200 bg-sky-50 text-sky-800'],
        'admin' => ['label' => 'รอแอดมิน', 'cls' => 'border-indigo-200 bg-indigo-50 text-indigo-800'],
        'accounting' => ['label' => 'รอบัญชีตรวจ', 'cls' => 'border-blue-200 bg-blue-50 text-blue-800'],
    ];

    /**
     * เรื่องค้างของการจอง = ตัวกรอง ?need= ของหน้ารายการ เรียงตามที่ควรทำก่อน
     * (กล่อง "งานที่ต้องจัดการ" + ปุ่ม "งานของคุณ" บนแถบบนถูกตัดออก ผู้ใช้ 2026-12-17: "งง")
     * short = ป้ายในแถวของรายการ · unit = นับเป็นรายการบิล (bill) หรือการจอง (booking) · todo = ต้องทำอะไร เป็นคำพูดธรรมดา
     */
    public const NEEDS = [
        'rejected' => ['who' => 'you', 'label' => 'สลิปถูกปฏิเสธ ต้องแนบใหม่', 'short' => 'สลิปถูกปฏิเสธ', 'unit' => 'bill', 'todo' => 'ขอสลิปใหม่จากผู้เช่า แล้วแนบให้ถูกรายการ'],
        'chase' => ['who' => 'you', 'label' => 'ผู้เช่าค้างชำระ', 'short' => 'ค้างชำระ', 'unit' => 'bill', 'todo' => 'ออกใบแจ้งหนี้แล้วแต่ยังไม่จ่าย ทวงผู้เช่า ได้สลิปแล้วแนบให้ได้เลย'],
        'ended' => ['who' => 'you', 'label' => 'หมดสัญญาแล้ว แต่การจองยังไม่ปิด', 'short' => 'หมดสัญญาแล้ว', 'unit' => 'booking', 'todo' => 'เช็กว่าผู้เช่าออกแล้วหรือจะต่อ แล้วแจ้งแอดมิน'],
        'expiring' => ['who' => 'you', 'label' => 'สัญญาใกล้หมด ยังไม่ต่อสัญญา', 'short' => 'ยังไม่ต่อสัญญา', 'unit' => 'booking', 'todo' => 'คุยกับผู้เช่าเรื่องต่อสัญญา แล้วกดต่อสัญญา'],
        'deposit_late' => ['who' => 'you', 'label' => 'ผู้เช่าเลยกำหนดโอนเงินมัดจำ', 'short' => 'มัดจำเลยกำหนด', 'unit' => 'booking', 'todo' => 'ตามผู้เช่าให้โอน หรือแจ้งแอดมินยกเลิกการจอง'],
        'noinvoice' => ['who' => 'admin', 'label' => 'ถึงรอบแล้วแต่ยังไม่ออกใบแจ้งหนี้', 'short' => 'ยังไม่ออกใบแจ้งหนี้', 'unit' => 'bill', 'todo' => 'ส่งรายการให้แอดมินออกใบ ยังไม่ต้องทวงผู้เช่า'],
        'admin' => ['who' => 'admin', 'label' => 'รอแอดมินดำเนินการ', 'short' => 'รอแอดมิน', 'unit' => 'booking', 'todo' => 'แอดมินจะทำต่อ ถ้านานแล้วส่งรายการเตือนแอดมิน'],
        // สองเรื่องนี้เป็นของทรัพย์/ข้อมูล ไม่ได้มาจาก forManager(): หน้ารายการนับเอง (ตัวกรองข้อมูลไม่ครบใช้ ?incomplete=1 เหมือนเดิม)
        'unlisted' => ['who' => 'admin', 'label' => 'ทรัพย์ว่าง แต่ไม่ได้ประกาศบนเว็บ', 'short' => 'ว่างแต่ไม่ได้ประกาศ', 'unit' => 'property', 'todo' => 'แจ้งแอดมินให้ลงประกาศ'],
        'incomplete' => ['who' => 'admin', 'label' => 'ข้อมูลยังไม่ครบ', 'short' => 'ข้อมูลยังไม่ครบ', 'unit' => 'item', 'todo' => 'ส่งช่องที่ขาดให้แอดมินเติม'],
        'deposit' => ['who' => 'tenant', 'label' => 'รอผู้เช่าโอนเงินมัดจำ', 'short' => 'รอโอนมัดจำ', 'unit' => 'booking', 'todo' => 'ยังไม่ถึงกำหนดโอน ยังไม่ต้องทำอะไร'],
        'awaiting' => ['who' => 'tenant', 'label' => 'ออกใบแจ้งหนี้แล้ว รอผู้เช่าโอน', 'short' => 'รอผู้เช่าโอน', 'unit' => 'bill', 'todo' => 'ยังไม่ถึงกำหนดชำระ ยังไม่ต้องทำอะไร'],
        'verify' => ['who' => 'accounting', 'label' => 'แนบสลิปแล้ว รอบัญชีตรวจ', 'short' => 'รอตรวจสลิป', 'unit' => 'bill', 'todo' => 'บัญชีกำลังตรวจสลิป ไม่ต้องทำอะไร'],
    ];

    /** คำสั้นใต้สถานะของแถวในหัวข้อการชำระเงิน: ตาใครทำอะไร */
    public const HINTS = [
        'chase' => 'ติดตามผู้เช่า',
        'rejected' => 'แนบสลิปใหม่',
        'noinvoice' => 'รอแอดมินออกใบ',
        'invoice_pending' => 'รอแอดมินอนุมัติใบ',
        'locked' => 'รอแอดมินยืนยันมัดจำ',
        'reissue' => 'รอแอดมินออกใบใหม่',
        'awaiting' => 'รอผู้เช่าโอน',
        'partial' => 'รอผู้เช่าโอนส่วนที่เหลือ',
        'verify' => 'รอบัญชีตรวจ',
    ];

    /** บิลที่ครบกำหนดภายในกี่วันนับว่า "ถึงรอบ" (ใบค่าเช่าออกล่วงหน้าราววันที่ 25 ของเดือนก่อน) */
    public const SOON_DAYS = 7;

    /** ใบงวดสุดท้ายที่ยังไม่ออก นับในกล่องสรุปของหน้ารายการเมื่อสัญญาจบไม่เกินกี่เดือน */
    public const FINAL_RECENT_MONTHS = 2;

    /** cache ของ forManager() (key เปลี่ยนเองเมื่อข้อมูลเปลี่ยน อายุนี้กันเฉพาะใบเสนอราคา/สัญญาต่อสัญญาที่ไม่อยู่ใน key) */
    private const CACHE_SECONDS = 120;

    /** = happyest Booking::AUTO_COMPLETE_STATUSES */
    private const OPEN_AFTER_END = ['deposit_confirmed', 'confirmed', 'checked_in', 'checked_out'];

    /** แนบสลิปจากหน้าการจองได้ = ออกใบแจ้งหนี้ (อนุมัติ) แล้ว + ยังไม่แนบ/ถูกปฏิเสธ + ผ่าน canUploadSlip() เหมือนหน้าแนบสลิป */
    public static function canAttach(HrPaymentRecord $r, HrBooking $b): bool
    {
        $r->setRelation('booking', $b);

        return ManagedAssets::tracksOutstanding($b)
            && in_array($r->payment_status, ['pending', 'failed'], true)
            && $r->canUploadSlip($b)
            && self::match($r)['invoices']->isNotEmpty();
    }

    /** resolveInvoiceMatch() ครั้งเดียวต่อรายการ (คิดยอดตามใบทุกครั้งที่เรียก หน้ารายการเรียกหลายร้อยบิล) */
    public static function match(HrPaymentRecord $r, bool $approvedOnly = true): array
    {
        static $memo = null;
        $memo ??= new \WeakMap;
        $key = $approvedOnly ? 'approved' : 'all';
        $cached = $memo[$r] ?? [];
        if (! isset($cached[$key])) {
            $cached[$key] = $r->resolveInvoiceMatch(approvedOnly: $approvedOnly);
            $memo[$r] = $cached;
        }

        return $cached[$key];
    }

    /** ยอดที่ยังต้องโอน: ตามใบแจ้งหนี้ที่อนุมัติ (ไม่มีใบ = ยอดที่ใบจะออก) · ชำระบางส่วน = ส่วนที่เหลือ */
    public static function outstanding(HrPaymentRecord $r): float
    {
        $full = self::match($r)['net_total'] ?? (float) $r->amount;

        return $r->payment_status === 'partially_paid' ? $r->remainingAfterPartial((float) $full) : (float) $full;
    }

    /**
     * บิล 1 รายการ: ตาใคร + ทำอะไรต่อ · null = ไม่มีอะไรต้องทำ (ชำระแล้ว / ยังไม่ถึงรอบ / ไม่นับยอดค้าง / ขั้นตอนการจองบอกแทนแล้ว)
     * $attach = แนบสลิปที่หน้าการจองได้ (canAttach) · $block = ใบต้องออกใหม่ก่อน (HappyestInvoiceBridge, หน้าการจองเท่านั้น)
     *
     * @return array{key: string, need: string, who: string, label: string, record: HrPaymentRecord, bill: string, due: ?Carbon, overdue: bool, days: int, attach: bool}|null
     */
    public static function bill(HrPaymentRecord $r, HrBooking $b, ?bool $attach = null, ?array $block = null): ?array
    {
        $r->setRelation('booking', $b);
        $status = $r->payment_status;
        if ($r->is_hidden || ! ManagedAssets::tracksOutstanding($b)
            || ! in_array($status, ['pending', 'failed', 'partially_paid', 'pending_verification'], true)) {
            return null;
        }
        // มัดจำ/ค่าดำเนินการของการจองที่ยังรอมัดจำ และบิลที่รอแอดมินส่งสัญญา: ขั้นตอนของการจอง (step()) บอกเรื่องเดียวกันแล้ว
        $initial = in_array($r->payment_type, HrBooking::initialPaymentTypes(), true) && ! $r->isPhase2Deposit();
        $waitingContract = ! $initial && ! $b->isContractSent() && ! $b->allow_pay_before_contract;
        // การจองที่ยังรอมัดจำ: ค่าเช่า/น้ำไฟยังไม่ใช่เรื่องที่ต้องตาม (ขั้นตอนมัดจำมาก่อน) ยกเว้นสลิปที่รอบัญชีตรวจ
        if (($b->status === 'pending' && ($initial || $status !== 'pending_verification')) || ($waitingContract && $status !== 'pending_verification')) {
            return null;
        }

        $today = today();
        $due = $r->due_date?->copy()->startOfDay();
        // = ManagedAssets::paySummary() overdue_count / happyest PaymentRecord::isOverdue()
        $overdue = in_array($status, ['pending', 'partially_paid'], true) && $due && $due->lt($today);
        $soon = $overdue || ($due !== null && $due->lte($today->copy()->addDays(self::SOON_DAYS)));
        $hadSlip = $status === 'failed' && (filled($r->rejection_reason) || $r->payment_slip_path || ! empty($r->payment_slips));
        // งวดที่ยังไม่ถึงรอบ (สัญญายาวมีหลายสิบงวด) ไม่มีอะไรต้องทำ - ตัดก่อนเช็กแนบสลิปซึ่งคิดยอดตามใบแจ้งหนี้
        if (in_array($status, ['pending', 'failed'], true) && ! $soon && ! $hadSlip && $block === null) {
            return null;
        }
        $attach ??= self::canAttach($r, $b);

        $state = match (true) {
            $status === 'pending_verification' => ['verify', 'verify', 'accounting', 'แนบสลิปแล้ว รอบัญชีตรวจ'],
            $status === 'partially_paid' => $overdue
                ? ['chase', 'chase', 'you', 'ชำระบางส่วนแล้ว ยังค้างส่วนที่เหลือ']
                : ['partial', 'awaiting', 'tenant', 'ชำระบางส่วนแล้ว รอส่วนที่เหลือ'],
            $block !== null => ['reissue', 'admin', 'admin', 'ใบแจ้งหนี้ต้องออกใหม่ก่อนแนบสลิป'],
            $attach && $hadSlip => ['rejected', 'rejected', 'you', 'สลิปถูกปฏิเสธ ต้องแนบใหม่'],
            $attach && $overdue => ['chase', 'chase', 'you', 'ผู้เช่าค้างชำระ'],
            $attach => $soon ? ['awaiting', 'awaiting', 'tenant', 'ออกใบแจ้งหนี้แล้ว รอผู้เช่าโอน'] : null,
            ! $soon => null,
            $initial => null,
            default => self::stuck($r, $b, $overdue),
        };
        if ($state === null) {
            return null;
        }
        [$key, $need, $who, $label] = $state;

        return [
            'key' => $key,
            'need' => $need,
            'who' => $who,
            'label' => $label,
            'hint' => self::HINTS[$key] ?? null,
            'record' => $r,
            'bill' => $r->payment_type === 'deposit' ? $r->getTypeLabel() : $r->getBillLabel(),
            'due' => $due,
            'overdue' => $overdue,
            'days' => $overdue ? (int) $due->diffInDays($today) : 0,
            'attach' => $attach,
        ];
    }

    /** ถึงรอบแล้วแต่แนบสลิปไม่ได้: ยังไม่มีใบ / ใบรออนุมัติ / ติดขั้นตอนมัดจำ */
    private static function stuck(HrPaymentRecord $r, HrBooking $b, bool $overdue): array
    {
        if (self::match($r)['invoices']->isEmpty()) {
            return self::match($r, false)['invoices']->isNotEmpty()
                ? ['invoice_pending', 'admin', 'admin', 'ใบแจ้งหนี้รอแอดมินอนุมัติ']
                : ['noinvoice', 'noinvoice', 'admin', $overdue ? 'เลยกำหนดแล้วแต่ยังไม่ออกใบแจ้งหนี้' : 'ใกล้ครบกำหนดแต่ยังไม่ออกใบแจ้งหนี้'];
        }

        return ['locked', 'admin', 'admin', 'แนบสลิปไม่ได้จนกว่าแอดมินยืนยันเงินมัดจำ'];
    }

    /**
     * ทุกบิลที่ต้องดูของการจอง (โหลด paymentRecords + invoices มาแล้ว) เรียงตามวันครบกำหนด
     *
     * @param  array<int, bool>  $attach  record id => แนบได้ (หน้าการจองคำนวณไว้แล้ว)
     * @param  array<int, array>  $blocked  record id => เหตุที่ต้องออกใบใหม่
     * @return list<array>
     */
    public static function bills(HrBooking $b, array $attach = [], array $blocked = []): array
    {
        $out = [];
        foreach ($b->paymentRecords->sortBy([['due_date', 'asc'], ['id', 'asc']]) as $r) {
            $item = self::bill($r, $b, $attach[$r->id] ?? null, $blocked[$r->id] ?? null);
            if ($item) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * ขั้นตอนตอนนี้ของการจอง 1 เรื่อง = แถบงานที่ต้องทำในหน้าการจองของแอดมิน แต่เขียนให้ผู้บริหารโครงการ · null = ไม่มีเรื่อง
     * $ctx: expiring = แถวของ ExpiringContracts::forManager() · progress = RenewalSteps::progressFor() ของแถวนั้น
     *       next = สัญญาถัดไป (ExpiringContracts::nextContracts()) · final = finalInvoices() ของการจองนี้
     *
     * @return array{key: string, need: ?string, who: ?string, tone: string, title: string, text: ?string, actions: list<array>, copy: ?string}|null
     */
    public static function step(HrBooking $b, array $ctx = []): ?array
    {
        $today = today();
        $make = fn (string $key, ?string $need, ?string $who, string $tone, string $title, ?string $text = null, array $actions = [], ?string $copy = null) => compact('key', 'need', 'who', 'tone', 'title', 'text', 'actions', 'copy');
        $date = fn ($d) => ThaiDate::format($d, 'j M y');
        $final = $ctx['final'] ?? [];

        // = ลำดับของ $bkGateStep: ใบงวดสุดท้ายมาก่อนริบมัดจำ
        if ($final && in_array($b->status, ['checked_out', 'completed'], true)) {
            $list = implode(' · ', array_map(fn ($f) => ($f['type'] === 'rent' ? 'ค่าเช่า ' : 'น้ำ/ไฟ ').self::monthLabel($f['month']), $final));
            // คืนพื้นที่ก่อนครบสัญญาแต่วันสิ้นสุดยังเป็นของเดิม = หน้าแอดมินบอกให้แก้วันที่สัญญาก่อน (ตัดงวดค่าเช่าที่เหลือ)
            $early = $b->check_out && $b->check_out->copy()->startOfDay()->gt($today);

            return $make('final', 'admin', 'admin', 'blue', 'ยังไม่ออกใบแจ้งหนี้งวดสุดท้าย: '.$list,
                $early
                    ? 'การจองปิดแล้ว แต่วันสิ้นสุดสัญญายังเป็น '.$date($b->check_out).' ถ้าผู้เช่าออกก่อนกำหนด แอดมินต้องแก้วันที่สัญญาเพื่อตัดงวดค่าเช่าที่เหลือ'
                    : 'สัญญาจบแล้ว แต่ใบงวดสุดท้ายยังไม่ออก ผู้เช่ายังไม่ได้รับบิลนี้',
                [], self::reference($b)."\nยังไม่ออกใบแจ้งหนี้งวดสุดท้าย: ".$list
                    .($early ? "\nการจองปิดแล้วแต่วันสิ้นสุดสัญญายังเป็น ".$date($b->check_out).' รบกวนตรวจวันที่สัญญา' : ''));
        }
        if (in_array($b->status, ['cancelled', 'rejected', 'checked_out', 'completed'], true) || $b->deposit_forfeited_at !== null) {
            return null;
        }

        if ($b->status === 'pending') {
            $initial = $b->paymentRecords->filter(fn ($r) => ! $r->is_hidden
                && in_array($r->payment_type, HrBooking::initialPaymentTypes(), true) && ! $r->isPhase2Deposit());
            if ($b->hasInitialPaymentsConfirmed()) {
                return $make('deposit_confirm', 'admin', 'admin', 'blue', 'ผู้เช่าชำระเงินมัดจำครบแล้ว รอแอดมินยืนยันเงินมัดจำ',
                    'ยืนยันแล้วแอดมินทำสัญญาต่อ', [], self::reference($b)."\nผู้เช่าชำระเงินมัดจำครบแล้ว รบกวนยืนยันเงินมัดจำ");
            }
            if ($b->hasInitialPaymentsUploaded()) {
                return $make('deposit_verify', 'verify', 'accounting', 'blue', 'แนบสลิปเงินมัดจำแล้ว รอบัญชีตรวจ', 'ตรวจแล้วแอดมินยืนยันเงินมัดจำต่อ');
            }
            $rejected = $initial->first(fn ($r) => $r->payment_status === 'failed' && (filled($r->rejection_reason) || $r->payment_slip_path || ! empty($r->payment_slips)));
            $open = $initial->whereIn('payment_status', ['pending', 'failed']);
            $due = $open->pluck('due_date')->filter()->min();
            $names = $open->map(fn ($r) => $r->getTypeLabel())->unique()->implode(' และ');
            $attachUrl = $open->contains(fn ($r) => $r->canUploadSlip($b)) && $b->property?->propertyStatus?->slug !== 'available'
                ? route('properties.show', ['property' => $b->property_id, 'booking' => $b->id]) : null;
            $actions = $attachUrl ? [['href' => $attachUrl, 'label' => $rejected ? 'แนบสลิปใหม่' : 'แนบสลิปมัดจำ']] : [];
            if ($rejected) {
                return $make('deposit_rejected', 'rejected', 'you', 'red', 'สลิป'.$rejected->getTypeLabel().'ถูกปฏิเสธ ต้องแนบใหม่',
                    filled($rejected->rejection_reason) ? 'เหตุผล: '.$rejected->rejection_reason : null, $actions);
            }
            $late = $due && $due->copy()->startOfDay()->lt($today);

            $when = $due ? 'ครบกำหนด '.$date($due) : null;

            $how = $attachUrl ? 'ได้รับสลิปจากผู้เช่าแล้วแนบให้ได้ หรือผู้เช่าแนบเองที่เว็บไซต์' : 'ผู้เช่าแนบสลิปเองที่เว็บไซต์';
            if ($late) {
                // เลยกำหนดแล้วระบบไม่ยกเลิกให้ = ตาผู้บริหาร: ตามผู้เช่า หรือแจ้งแอดมินยกเลิกเพื่อเปิดพื้นที่ให้คนอื่นจอง
                $days = (int) $due->copy()->startOfDay()->diffInDays($today);

                return $make('deposit', 'deposit_late', 'you', 'red', 'ผู้เช่ายังไม่โอน'.($names ?: 'เงินมัดจำ').' เลยกำหนดมา '.$days.' วัน',
                    'ระบบไม่ยกเลิกการจองเอง ติดตามผู้เช่า ('.$how.') ถ้าผู้เช่าไม่เช่าแล้ว แจ้งแอดมินยกเลิกการจองเพื่อเปิดพื้นที่ให้คนอื่นจอง',
                    $actions, self::reference($b)."\nผู้เช่ายังไม่โอน".($names ?: 'เงินมัดจำ').' ครบกำหนด '.$date($due).' (เลยมา '.$days.' วัน) ผู้เช่าไม่เช่าแล้ว รบกวนยกเลิกการจอง');
            }

            return $make('deposit', 'deposit', 'tenant', 'blue', 'รอผู้เช่าโอน'.($names ?: 'เงินมัดจำ'), implode(' · ', array_filter([$when, $how])), $actions);
        }

        $left = ManagedAssets::countdown($b);
        if ($left && $left['ended']) {
            return self::endedStep($b, $left, $ctx['next'] ?? null, $make);
        }

        if (! $b->isContractSent() && ! $b->allow_pay_before_contract) {
            return $make('contract', 'admin', 'admin', 'blue', 'รอแอดมินทำสัญญาและเปิดระบบชำระเงิน',
                'ระบบออกใบแจ้งหนี้ค่าเช่าให้หลังแอดมินเปิดระบบชำระเงินแล้ว', [],
                self::reference($b)."\nรบกวนทำสัญญาและเปิดระบบชำระเงิน");
        }

        if ($row = $ctx['expiring'] ?? null) {
            return self::expiringStep($b, $row, $ctx['progress'] ?? null, $make);
        }

        if (in_array($b->status, ['deposit_confirmed', 'confirmed'], true) && $b->check_in) {
            $start = $b->check_in->copy()->startOfDay();
            if ($start->gt($today)) {
                return $make('move_in', null, null, 'blue', 'รอเข้าใช้พื้นที่ '.$date($start).' (อีก '.ExpiringContracts::monthsDaysBetween($today, $start).')',
                    'ระบบเปลี่ยนเป็น "เข้าใช้พื้นที่แล้ว" ให้เอง เมื่อถึงวันเริ่มและผู้เช่าชำระค่าเช่าเดือนแรกแล้ว');
            }
            $firstPaid = $b->paymentRecords->contains(fn ($r) => $r->payment_type === 'monthly_rent' && (int) $r->month_number === 1 && $r->payment_status === 'paid');

            return $firstPaid
                ? $make('move_in', null, null, 'blue', 'ถึงวันเริ่มสัญญาแล้ว', 'ระบบจะเปลี่ยนเป็น "เข้าใช้พื้นที่แล้ว" ให้เองภายใน 15 นาที')
                : $make('move_in', null, 'tenant', 'blue', 'ถึงวันเริ่มสัญญาแล้ว รอผู้เช่าชำระค่าเช่าเดือนแรก',
                    'ระบบเปลี่ยนเป็น "เข้าใช้พื้นที่แล้ว" ให้เองเมื่อชำระแล้ว · ดูบิลในหัวข้อการชำระเงิน');
        }

        return null;
    }

    private static function endedStep(HrBooking $b, array $left, ?object $next, \Closure $make): array
    {
        $notice = $next ? ExpiringContracts::renewalNotice($b, $next) : null;
        $ended = 'สัญญาสิ้นสุด '.ThaiDate::format($b->check_out, 'j M y');
        if ($notice) {
            $actions = [['href' => route('bookings.show', $next->id), 'label' => 'ดูการจองใหม่']];

            return $notice['pending']
                ? $make('ended_next', null, 'tenant', 'blue', $left['label'].' · '.$notice['label'],
                    $ended.' · การจองใหม่ '.$notice['code'].' เริ่ม '.ThaiDate::format($notice['start'], 'j M y').' รอผู้เช่าชำระมัดจำ', $actions)
                : $make('ended_next', null, null, 'green', $left['label'].' · '.$notice['label'],
                    $ended.' · การจองใหม่ '.$notice['code'].' เริ่ม '.ThaiDate::format($notice['start'], 'j M y').' · การจองเดิมระบบปิดเป็นเสร็จสิ้นให้เอง', $actions);
        }

        $text = $b->area_released_at !== null
            ? 'แอดมินเปิดหาผู้เช่าใหม่แล้ว · ผู้เช่าออกแล้ว: แจ้งแอดมินปิดการจอง · ยังอยู่ต่อ: ต่อสัญญาได้เอง'
            : 'ปกติระบบปิดการจองให้เองเมื่อหมดสัญญา · ถามผู้เช่าว่าอยู่ต่อหรือออก: อยู่ต่อ = ต่อสัญญาได้เอง · ออกแล้ว = แจ้งแอดมินปิดการจอง';

        return $make('ended', 'ended', 'you', 'red', $left['label'].' แต่การจองยังไม่ปิด', $ended.' · '.$text,
            [['href' => route('renewals.show', $b->id), 'label' => 'ต่อสัญญา']],
            self::reference($b)."\n".$ended.' ผู้เช่าออกจากพื้นที่แล้ว รบกวนปิดการจอง');
    }

    private static function expiringStep(HrBooking $b, array $row, ?array $prog, \Closure $make): array
    {
        $title = 'สัญญาจะหมด '.ThaiDate::format($b->check_out, 'j M y').' ('.$row['left'].')';
        $notice = $row['notice'];
        $renewUrl = route('renewals.show', $b->id);
        if (! $row['needs_talk']) {
            // ต่อแล้ว / มีผู้เช่าใหม่: บอกสถานะ ไม่ใช่งานค้าง
            $text = $notice['code'].' เริ่ม '.ThaiDate::format($notice['start'], 'j M y').(($prog['chip'] ?? null) ? ' · '.$prog['chip'] : '');
            $actions = ($prog['action'] ?? '') !== '' ? [['href' => $renewUrl, 'label' => $prog['action']]] : [];

            return $make('expiring_done', null, null, 'green', $title.' · '.$notice['label'], $text, $actions);
        }

        if ($notice) {
            // จองต่อแล้วแต่ยังไม่ชำระมัดจำ (ผู้เช่าเดิม หรือผู้เช่าใหม่)
            return $make('expiring', 'expiring', 'tenant', 'blue', $title.' · '.$notice['label'],
                $notice['code'].' เริ่ม '.ThaiDate::format($notice['start'], 'j M y').' · ยังไม่นับว่าต่อจนกว่าผู้เช่าชำระมัดจำ',
                ($prog['action'] ?? '') !== '' ? [['href' => $renewUrl, 'label' => $prog['action']]] : []);
        }

        $rp = $row['renew_price'];
        $price = $rp ? ($rp['up']
            ? 'ต่อตอนนี้ค่าเช่า ฿'.number_format($rp['new']).'/เดือน (ค่าเช่าเดิม +'.$rp['pct_text'].')'
            : 'ต่อก่อน '.ThaiDate::format($rp['opens_at'], 'j M y').' ใช้ค่าเช่าเดิม ฿'.number_format($rp['old']).'/เดือน') : null;
        $phase = $row['bucket'] === 'early'
            ? 'ช่วงนี้เป็นงานของคุณ: คุยกับผู้เช่าเรื่องต่อสัญญา'
            : 'ช่วง 2 เดือนสุดท้าย แอดมินทำการตลาดหาผู้เช่าใหม่ไปพร้อมกัน';

        return $make('expiring', 'expiring', 'you', $row['bucket'] === 'urgent' ? 'red' : 'blue', $title.' · ยังไม่ต่อสัญญา',
            implode(' · ', array_filter([$phase, $price, ($prog['chip'] ?? null)])),
            [['href' => $renewUrl, 'label' => ($prog['action'] ?? '') !== '' ? $prog['action'] : 'ต่อสัญญา']]);
    }

    /**
     * ใบงวดสุดท้ายที่ยังไม่ออกของการจองที่ปิดแล้ว (คืนพื้นที่แล้ว/เสร็จสิ้น) = happyest BookingFinalInvoiceService::pending()
     * ค่าเช่า: งวดสุดท้ายที่ไม่ซ่อน ยังไม่มีใบค่าเช่าของเดือนครบกำหนดนั้น · น้ำ/ไฟ: เดือนของวันสิ้นสุดสัญญา (เริ่มแล้ว) ทรัพย์เปิดระบบมิเตอร์
     * + มีมิเตอร์ที่ใช้งาน + ยังไม่มีใบน้ำ/ไฟของทรัพย์งวดนั้น + แอดมินไม่ได้กด "ไม่เรียกเก็บ" (hr_utility_billing_waivers)
     *
     * @param  iterable<HrBooking>  $bookings
     * @return array<int, list<array{type: string, month: string}>> booking id => รายการ (ไม่มีค้าง = ไม่มี key)
     */
    public static function finalInvoices(iterable $bookings): array
    {
        $closed = collect($bookings)->filter(fn ($b) => in_array($b->status, ['checked_out', 'completed'], true))->keyBy('id');
        if ($closed->isEmpty()) {
            return [];
        }
        $ids = $closed->keys()->all();
        $propertyIds = $closed->pluck('property_id')->unique()->values()->all();

        $lastRent = DB::table('hr_payment_records')
            ->whereIn('booking_id', $ids)->whereNull('deleted_at')->where('is_hidden', 0)
            ->where('payment_type', 'monthly_rent')->whereNotNull('due_date')
            ->get(['booking_id', 'month_number', 'due_date'])
            ->groupBy('booking_id')
            ->map(fn ($g) => $g->sortBy([['month_number', 'desc'], ['due_date', 'desc']])->first());
        $rentInvoiced = DB::table('hr_invoices')
            ->whereIn('booking_id', $ids)->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'voided'])->where('invoice_type', 'monthly_rent')
            ->get(['booking_id', 'billing_month'])
            ->mapWithKeys(fn ($i) => [$i->booking_id.'|'.$i->billing_month => true]);

        $metered = DB::table('hr_properties as p')
            ->whereIn('p.id', $propertyIds)->where('p.is_utility_metering_enabled', 1)
            ->whereExists(fn ($q) => $q->from('hr_property_meters as m')->whereColumn('m.property_id', 'p.id')->where('m.is_active', 1))
            ->pluck('p.id')->flip();
        $utilityInvoiced = $metered->isEmpty() ? collect() : DB::table('hr_invoices')
            ->whereIn('property_id', $metered->keys())->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'voided'])->where('invoice_type', 'utility')
            ->get(['property_id', 'billing_month'])
            ->mapWithKeys(fn ($i) => [$i->property_id.'|'.$i->billing_month => true]);
        $waived = $metered->isEmpty() ? collect() : DB::table('hr_utility_billing_waivers')
            ->whereIn('property_id', $metered->keys())->whereNull('revoked_at')
            ->get(['property_id', 'rent_year', 'rent_month'])
            ->mapWithKeys(fn ($w) => [$w->property_id.'|'.(int) $w->rent_year.'|'.(int) $w->rent_month => true]);

        $nowMonth = now()->format('Y-m');
        $out = [];
        foreach ($closed as $id => $b) {
            $items = [];
            if ($rent = $lastRent[$id] ?? null) {
                $month = Carbon::parse($rent->due_date)->format('Y-m');
                if (! isset($rentInvoiced[$id.'|'.$month])) {
                    $items[] = ['type' => 'rent', 'month' => $month];
                }
            }
            if ($b->check_out && isset($metered[$b->property_id])) {
                $month = $b->check_out->format('Y-m');
                if ($month <= $nowMonth
                    && ! isset($utilityInvoiced[$b->property_id.'|'.$month])
                    && ! isset($waived[$b->property_id.'|'.$b->check_out->year.'|'.$b->check_out->month])) {
                    $items[] = ['type' => 'utility', 'month' => $month];
                }
            }
            if ($items) {
                $out[$id] = $items;
            }
        }

        return $out;
    }

    /**
     * ทุกเรื่องค้างของการจองในความดูแลของผู้บริหารคนนี้ ใช้ทำกล่องสรุป ตัวกรอง ?need= และป้ายในหน้ารายการ (array ล้วน ไม่มี model)
     * cache 2 นาทีต่อคน และ key รวมเวลาแก้ไขล่าสุดของการจอง/รายการชำระ/ใบแจ้งหนี้ไว้ด้วย: แนบสลิปหรือแอดมินแก้อะไรก็ตาม = คิดใหม่ทันที
     *
     * @return array{bookings: array<int, array{property_id: int, items: list<array>, step: ?array, needs: array<string, int>, top: ?string, chase: float, late: int}>, counts: array<string, array{n: int, bookings: array<int, int>, properties: array<int, int>, amount: float, labels: list<string>, copy: list<string>}>}
     */
    public static function forManager(string $agentCode): array
    {
        $ids = ManagedAssets::bookings($agentCode)->pluck('hr_bookings.id');
        if ($ids->isEmpty()) {
            return ['bookings' => [], 'counts' => []];
        }
        $stamp = fn (string $table, string $column) => (array) DB::table($table)->whereIn($column, $ids)->selectRaw('MAX(updated_at) AS u, COUNT(*) AS n')->first();
        $key = 'ag-next:'.$agentCode.':'.md5(json_encode([
            today()->toDateString(),
            $stamp('hr_bookings', 'id'),
            $stamp('hr_payment_records', 'booking_id'),
            $stamp('hr_invoices', 'booking_id'),
        ]));

        try {
            return \Illuminate\Support\Facades\Cache::remember($key, self::CACHE_SECONDS, fn () => self::build($agentCode));
        } catch (\Throwable) {
            return self::build($agentCode);
        }
    }

    /** สรุปให้หน้าหลัก (ผู้เช่าค้างชำระ / ยังไม่ออกใบ): cache 5 นาทีต่อวัน · หน้ารายการคิด forManager() อยู่แล้วจึงเขียนทับให้ (rememberSummary) */
    public const SUMMARY_SECONDS = 300;

    /**
     * you = จำนวนการจองที่คุณต้องทำ · urgent = มีเรื่องเลยกำหนด
     * lines = need => [n, bookings, amount, kinds] เรียงตาม NEEDS
     *
     * @return array{you: int, urgent: bool, lines: array<string, array>}|null
     */
    public static function summaryFor(?string $agentCode): ?array
    {
        if (! $agentCode) {
            return null;
        }
        try {
            return \Illuminate\Support\Facades\Cache::remember(self::summaryKey($agentCode), self::SUMMARY_SECONDS, fn () => self::summarize(self::forManager($agentCode)));
        } catch (\Throwable) {
            return null;
        }
    }

    /** หน้าที่คิด forManager() แล้วเขียนสรุปทับ ให้ตัวเลขบนหน้าหลักตรงกับหน้ารายการทันที */
    public static function rememberSummary(string $agentCode, array $todo): void
    {
        try {
            \Illuminate\Support\Facades\Cache::put(self::summaryKey($agentCode), self::summarize($todo), self::SUMMARY_SECONDS);
        } catch (\Throwable) {
        }
    }

    private static function summaryKey(string $agentCode): string
    {
        return 'ag-next-sum:'.$agentCode.':'.today()->toDateString();
    }

    private static function summarize(array $todo): array
    {
        $lines = [];
        $you = [];
        foreach (self::NEEDS as $need => $def) {
            if (! $c = $todo['counts'][$need] ?? null) {
                continue;
            }
            $lines[$need] = ['n' => $c['n'], 'bookings' => count($c['bookings']), 'amount' => round($c['amount'], 2), 'kinds' => $c['kinds'] ?? []];
            if ($def['who'] === 'you') {
                $you += $c['bookings'];
            }
        }

        return [
            'you' => count($you),
            'urgent' => (bool) array_intersect_key($lines, array_flip(['rejected', 'chase', 'ended', 'deposit_late'])),
            'lines' => $lines,
        ];
    }

    private static function build(string $agentCode): array
    {
        $soon = today()->addDays(self::SOON_DAYS);
        $bookings = ManagedAssets::bookings($agentCode)
            ->where('hr_bookings.status', '<>', 'rejected')
            ->with(['customer', 'property.propertyStatus'])
            ->get();
        if ($bookings->isEmpty()) {
            return ['bookings' => [], 'counts' => []];
        }

        // โหลดรายการชำระเฉพาะการจองที่มีบิลถึงรอบ หรือยังอยู่ขั้นมัดจำ/รอเข้าใช้ (ไม่ต้องโหลดทุกงวดของทุกสัญญา)
        $withBills = HrPaymentRecord::query()
            ->whereIn('booking_id', $bookings->pluck('id'))
            ->whereNull('deleted_at')->where('is_hidden', false)
            ->whereIn('payment_status', ['pending', 'failed', 'partially_paid', 'pending_verification'])
            ->where(fn ($q) => $q->whereNull('due_date')->orWhereDate('due_date', '<=', $soon))
            ->distinct()->pluck('booking_id')->flip();
        $bookings->filter(fn ($b) => isset($withBills[$b->id]) || in_array($b->status, ['pending', 'deposit_confirmed', 'confirmed'], true))
            ->load(['paymentRecords', 'invoices']);

        $expiring = ExpiringContracts::forManager($agentCode);
        $rows = collect($expiring['rows'])->keyBy('id');
        $progress = RenewalSteps::progressFor($expiring['rows']);
        $ended = $bookings->filter(fn ($b) => in_array($b->status, self::OPEN_AFTER_END, true) && $b->check_out && $b->check_out->copy()->startOfDay()->lt(today()));
        $next = ExpiringContracts::nextContracts($ended);
        $final = self::finalInvoices($bookings);
        $finalSince = today()->subMonthsNoOverflow(self::FINAL_RECENT_MONTHS);

        $out = [];
        $counts = [];
        foreach ($bookings as $b) {
            if (! $b->relationLoaded('paymentRecords')) {
                $b->setRelation('paymentRecords', new \Illuminate\Database\Eloquent\Collection);
            }
            $items = self::bills($b);
            $step = self::step($b, [
                'expiring' => $rows[$b->id] ?? null,
                'progress' => $progress[$b->id] ?? null,
                'next' => $next[$b->id] ?? null,
                'final' => $final[$b->id] ?? [],
            ]);

            $needs = [];
            $chase = 0.0;
            $add = function (string $need, string $label, string $line, float $amount = 0.0, ?string $kind = null) use (&$counts, &$needs, $b) {
                $c = $counts[$need] ?? ['n' => 0, 'bookings' => [], 'properties' => [], 'amount' => 0.0, 'labels' => [], 'copy' => [], 'kinds' => []];
                if ($kind) {
                    $c['kinds'][$kind] = ($c['kinds'][$kind] ?? 0) + 1;
                }
                $c['n']++;
                $c['bookings'][$b->id] = (int) $b->id;
                $c['properties'][$b->property_id] = (int) $b->property_id;
                $c['amount'] += $amount;
                $c['labels'][$label] = $label;
                $c['copy'][] = $line;
                $counts[$need] = $c;
                $needs[$need] = ($needs[$need] ?? 0) + 1;
            };
            $light = [];
            foreach ($items as $item) {
                $amount = $item['need'] === 'chase' ? self::outstanding($item['record']) : 0.0;
                $chase += $amount;
                $add($item['need'], $item['label'], '- '.self::shortRef($b).': '.$item['bill'].' ครบกำหนด '.ThaiDate::format($item['due'], 'j M y'), $amount, self::ADMIN_KINDS[$item['key']] ?? null);
                $light[] = ['key' => $item['key'], 'need' => $item['need'], 'who' => $item['who'], 'label' => $item['label'], 'bill' => $item['bill'],
                    'due' => $item['due']?->toDateString(), 'overdue' => $item['overdue'], 'days' => $item['days'], 'record_id' => (int) $item['record']->id];
            }
            // ใบงวดสุดท้าย: นับในกล่องสรุปเฉพาะสัญญาที่จบไม่เกิน FINAL_RECENT_MONTHS (ของเก่าก่อนมีบิลน้ำ/ไฟในระบบยังขึ้นที่หน้าการจองเหมือนแอดมิน)
            if ($step && $step['need'] && ($step['key'] !== 'final' || ($b->check_out && $b->check_out->gte($finalSince)))) {
                $add($step['need'], $step['title'], '- '.self::shortRef($b).': '.$step['title'], 0.0, self::ADMIN_KINDS[$step['key']] ?? null);
            }
            if (! $needs) {
                continue;
            }

            $out[$b->id] = [
                'property_id' => (int) $b->property_id,
                'items' => $light,
                'step' => $step,
                'needs' => $needs,
                'top' => collect(array_keys(self::NEEDS))->first(fn ($k) => isset($needs[$k])),
                'chase' => round($chase, 2),
                // ใช้เรียงในตัวกรอง: เลยกำหนดนานสุดก่อน
                'late' => (int) collect($light)->max('days'),
            ];
        }

        foreach ($counts as $need => $c) {
            $counts[$need]['labels'] = array_values($c['labels']);
            $counts[$need]['amount'] = round($c['amount'], 2);
        }
        uksort($counts, fn ($a, $b) => array_search($a, array_keys(self::NEEDS), true) <=> array_search($b, array_keys(self::NEEDS), true));

        return ['bookings' => $out, 'counts' => $counts];
    }

    /**
     * บิล + ขั้นตอนของการจอง 1 รายการ คิดสดทุกครั้ง (หน้าการจอง / ผู้เช่าปัจจุบันในหน้าทรัพย์)
     * ต้องโหลด paymentRecords + invoices + property.propertyStatus + customer มาแล้ว
     *
     * @return array{items: list<array>, step: ?array}
     */
    public static function forBooking(HrBooking $b, string $agentCode, array $attach = [], array $blocked = []): array
    {
        $ctx = ['final' => self::finalInvoices([$b])[$b->id] ?? []];
        $left = ManagedAssets::countdown($b);
        if ($left && ! $left['ended']) {
            $row = collect(ExpiringContracts::forManager($agentCode)['rows'])->firstWhere('id', (int) $b->id);
            if ($row) {
                $ctx['expiring'] = $row;
                $ctx['progress'] = RenewalSteps::progressFor([$row])[$b->id] ?? null;
            }
        } elseif ($left) {
            $ctx['next'] = ExpiringContracts::nextContracts(collect([$b]))[$b->id] ?? null;
        }

        return ['items' => self::bills($b, $attach, $blocked), 'step' => self::step($b, $ctx)];
    }

    /**
     * รายการในกล่อง "เรื่องที่ควรดูก่อน" (x-attention) จากขั้นตอน + บิลของการจอง 1 รายการ เรียงตามที่ควรทำก่อน
     * $here = true: อยู่หน้าการจอง ปุ่มเลื่อนไปที่บิล · false: หน้าทรัพย์ ปุ่มไปหน้าการจองที่บิลนั้น
     *
     * @return list<array>
     */
    public static function attention(HrBooking $b, array $items, ?array $step, bool $here = true): array
    {
        $money = fn ($v) => '฿'.PriceTerms::money($v);
        $date = fn ($d) => ThaiDate::format($d, 'j M y');
        $go = fn (array $item, string $label, bool $primary = false) => [
            'href' => ($here ? '' : route('bookings.show', $b->id)).'#pay-'.$item['record']->id, 'label' => $label, 'primary' => $primary,
        ];
        $late = fn (array $item) => $item['overdue'] ? ' เลยกำหนด '.$item['days'].' วัน' : ' ครบกำหนด '.$date($item['due']);
        $mobile = trim((string) $b->customer?->mobile);
        $email = $mobile === '' ? ManagedAssets::email($b->customer) : '';
        // ไม่มีเบอร์ในระบบ = ปุ่มอีเมลแทน (ผู้เช่าที่นำเข้าจากระบบเก่าหลายรายมีแต่อีเมล)
        $tel = $mobile !== '' ? ['href' => 'tel:'.preg_replace('/[^0-9+]/', '', $mobile), 'label' => 'โทรหาผู้เช่า '.$mobile]
            : ($email !== '' ? ['href' => 'mailto:'.$email, 'label' => 'อีเมลหาผู้เช่า'] : null);
        $order = array_flip(array_keys(self::NEEDS));
        $out = [];

        foreach (collect($items)->groupBy('key') as $key => $group) {
            $group = $group->values();
            $n = $group->count();
            $first = $group->first();
            $attachable = $group->firstWhere('attach', true);
            $sum = fn () => $group->sum(fn ($i) => self::outstanding($i['record']));
            $item = match ($key) {
                'rejected' => [
                    'tone' => 'red', 'title' => 'สลิปถูกปฏิเสธ ต้องแนบใหม่ '.$n.' รายการ',
                    'lines' => $group->map(fn ($i) => $i['bill'].(filled($i['record']->rejection_reason) ? ': '.$i['record']->rejection_reason : ''))->all(),
                    'actions' => [$go($first, 'ไปแนบสลิปใหม่', true)],
                ],
                'chase' => [
                    'tone' => 'red', 'title' => 'ผู้เช่าค้างชำระ '.$n.' รายการ · '.$money($sum()),
                    'text' => 'ออกใบแจ้งหนี้แล้วแต่ยังไม่ได้รับเงิน ติดตามผู้เช่า ได้สลิปแล้วแนบให้ได้ทันที',
                    'lines' => $group->map(fn ($i) => $i['bill'].' '.$money(self::outstanding($i['record'])).$late($i))->all(),
                    'actions' => array_values(array_filter([$attachable ? $go($attachable, 'ไปแนบสลิป', true) : null, $tel])),
                    'copy' => self::tenantMessage($b, $group->all()), 'copy_label' => 'คัดลอกข้อความถึงผู้เช่า',
                ],
                'noinvoice' => [
                    'tone' => 'blue', 'title' => 'ยังไม่ออกใบแจ้งหนี้ '.$n.' รายการ ทั้งที่ถึงรอบแล้ว',
                    'text' => 'ผู้เช่าอาจยังไม่ได้รับบิล ยังไม่ต้องติดตามผู้เช่า ส่งรายการนี้ให้แอดมินออกใบ',
                    'lines' => $group->map(fn ($i) => $i['bill'].$late($i))->all(),
                    'copy' => self::reference($b)."\nยังไม่ออกใบแจ้งหนี้:\n".$group->map(fn ($i) => '- '.$i['bill'].' ครบกำหนด '.$date($i['due']))->implode("\n"),
                    'copy_label' => 'คัดลอกส่งแอดมิน',
                ],
                'invoice_pending', 'locked', 'reissue' => [
                    'tone' => 'blue', 'title' => $first['label'].' '.$n.' รายการ',
                    'lines' => $group->map(fn ($i) => $i['bill'].$late($i))->all(),
                    'copy' => self::reference($b)."\n".$first['label'].":\n".$group->map(fn ($i) => '- '.$i['bill'])->implode("\n"),
                    'copy_label' => 'คัดลอกส่งแอดมิน',
                ],
                'awaiting', 'partial' => [
                    'tone' => 'blue', 'title' => $first['label'].' '.$n.' รายการ · '.$money($sum()),
                    'lines' => $group->map(fn ($i) => $i['bill'].' '.$money(self::outstanding($i['record'])).$late($i))->all(),
                    'actions' => $attachable ? [$go($attachable, 'แนบสลิปเมื่อได้รับ')] : [],
                    'copy' => self::tenantMessage($b, $group->all()), 'copy_label' => 'คัดลอกข้อความแจ้งยอด',
                ],
                'verify' => [
                    'tone' => 'blue', 'title' => 'แนบสลิปแล้ว รอบัญชีตรวจ '.$n.' รายการ',
                    'text' => 'ไม่ต้องทำอะไร ตรวจแล้วสถานะเปลี่ยนเป็นชำระแล้วเอง',
                    'lines' => $group->map(fn ($i) => $i['bill'])->all(),
                    'actions' => [$go($first, 'ดูรายการ')],
                ],
                default => null,
            };
            if ($item) {
                $out[] = $item + ['who' => $first['who'], 'rank' => $order[$first['need']] ?? 50];
            }
        }

        if ($step) {
            $out[] = [
                'tone' => $step['tone'], 'who' => $step['who'], 'title' => $step['title'], 'text' => $step['text'],
                'actions' => array_map(fn ($a, $i) => $a + ['primary' => $i === 0 && $step['who'] === 'you'],
                    $acts = array_values(array_filter(array_merge($step['actions'], [$step['need'] === 'deposit_late' ? $tel : null]))), array_keys($acts)),
                'copy' => $step['copy'],
                'copy_label' => ['ended' => 'คัดลอกแจ้งแอดมินว่าผู้เช่าออกแล้ว', 'deposit_late' => 'คัดลอกแจ้งแอดมินยกเลิกการจอง'][$step['need'] === 'deposit_late' ? 'deposit_late' : $step['key']] ?? 'คัดลอกส่งแอดมิน',
                'rank' => $step['need'] ? ($order[$step['need']] ?? 50) : 90,
            ];
        }

        usort($out, fn ($x, $y) => $x['rank'] <=> $y['rank']);

        return $out;
    }

    /**
     * รวมเรื่องค้างของทุกการจองเป็นรายทรัพย์ (หน้ารายการทรัพย์) + เรื่องของทรัพย์เอง ($extra เช่น ว่างแต่ไม่ได้ประกาศ)
     *
     * @param  array<int, array>  $rows  forManager()['bookings']
     * @param  array<int, array<string, int>>  $extra  property id => [need => จำนวน]
     * @return array<int, array{needs: array<string, int>, chase: float, late: int, top: ?string, step: ?array, bookings: list<int>}>
     */
    public static function byProperty(array $rows, array $extra = []): array
    {
        $blank = ['needs' => [], 'chase' => 0.0, 'late' => 0, 'top' => null, 'step' => null, 'steps' => [], 'bookings' => []];
        $out = [];
        foreach ($rows as $id => $t) {
            $o = $out[$t['property_id']] ?? $blank;
            foreach ($t['needs'] as $need => $n) {
                $o['needs'][$need] = ($o['needs'][$need] ?? 0) + $n;
            }
            $o['chase'] += $t['chase'];
            $o['late'] = max($o['late'], $t['late']);
            $o['bookings'][] = (int) $id;
            if ($t['step'] && $t['step']['need']) {
                $o['steps'][$t['step']['need']] ??= $t['step'];
            }
            $out[$t['property_id']] = $o;
        }
        foreach ($extra as $pid => $needs) {
            $o = $out[$pid] ?? $blank;
            foreach ($needs as $need => $n) {
                $o['needs'][$need] = ($o['needs'][$need] ?? 0) + $n;
            }
            $out[$pid] = $o;
        }
        foreach ($out as $pid => $o) {
            $top = collect(array_keys(self::NEEDS))->first(fn ($k) => isset($o['needs'][$k]));
            $out[$pid]['top'] = $top;
            $out[$pid]['step'] = $o['steps'][$top] ?? null;
            unset($out[$pid]['steps']);
        }

        return $out;
    }

    /** งานที่แอดมินต้องทำ (ขั้นตอน / บิล ที่ need = admin): คำสั้นในกล่องสรุปและป้ายในแถว */
    public const ADMIN_KINDS = [
        'deposit_confirm' => 'ยืนยันมัดจำ',
        'locked' => 'ยืนยันมัดจำ',
        'contract' => 'ทำสัญญา/เปิดระบบชำระเงิน',
        'final' => 'ออกใบงวดสุดท้าย',
        'invoice_pending' => 'อนุมัติใบแจ้งหนี้',
        'reissue' => 'ออกใบแจ้งหนี้ใหม่',
    ];

    /**
     * ประโยคสั้นในแถวของหน้ารายการ: เรื่องที่ควรทำก่อนของการจอง/ทรัพย์ เป็นคำพูดธรรมดา (บอกในคำว่ารอใคร)
     * ไม่มีป้าย "คุณต้องทำ" / "อีก N เรื่อง" แล้ว (ผู้ใช้ 2026-12-17: "ดูสถานะแล้วงง") เรื่องอื่นดูในหน้ารายละเอียด
     *
     * @param  array{needs: array<string, int>, top: ?string, chase: float, step: ?array}  $t  แถวของ forManager()['bookings'] (หรือที่รวมต่อทรัพย์)
     * @return array{need: string, text: string}|null
     */
    public static function rowLabel(array $t): ?array
    {
        $top = $t['top'] ?? null;
        if (! $top) {
            return null;
        }
        $n = $t['needs'][$top];
        $kind = $top === 'admin'
            ? (self::ADMIN_KINDS[($t['step']['need'] ?? null) === 'admin' ? $t['step']['key'] : ''] ?? (self::ADMIN_KINDS[collect($t['items'] ?? [])->firstWhere('need', 'admin')['key'] ?? ''] ?? null))
            : null;
        $text = match (true) {
            $kind !== null => 'รอแอดมิน'.$kind,
            $top === 'noinvoice' => 'รอแอดมินออกใบแจ้งหนี้',
            $top === 'deposit' => 'รอผู้เช่าโอนมัดจำ',
            $top === 'verify' => 'รอบัญชีตรวจสลิป',
            default => self::NEEDS[$top]['short'],
        };
        if (self::NEEDS[$top]['unit'] === 'bill' && $n > 1) {
            $text .= ' '.$n.' รายการ';
        }
        if ($top === 'chase' && ($t['chase'] ?? 0) > 0) {
            $text .= ' ฿'.PriceTerms::money($t['chase']);
        }
        return ['need' => $top, 'text' => $text];
    }

    /**
     * ทรัพย์ว่างแต่ผู้เช่าใหม่หาไม่เจอบนเว็บ: เหตุผลสั้น ๆ · null = ประกาศปกติ / ไม่ว่าง / เก็บถาวร (ตั้งใจเลิกให้เช่า)
     * ต้องโหลด propertyStatus มาแล้ว · ชื่อสถานะประกาศ = ManagedAssets::LISTING_STATUSES
     */
    public static function unlisted(object $property): ?string
    {
        if ($property->propertyStatus?->slug !== 'available' || $property->status === 'archived') {
            return null;
        }

        return match (true) {
            $property->status !== 'published' => 'ประกาศ'.(ManagedAssets::LISTING_STATUSES[$property->status]['label'] ?? $property->status),
            $property->show_on_website === 0 => 'ตั้งไว้ไม่แสดงบนเว็บ',
            default => null,
        };
    }

    /** ชื่อเรื่องที่กรองอยู่ (?need=): "รอแอดมิน" บอกว่าแอดมินต้องทำอะไร (แอดมินต้องออกใบงวดสุดท้าย · ยืนยันมัดจำ) ไม่ใส่จำนวน เพราะหน้าทรัพย์นับเป็นหลัง */
    public static function briefLabel(string $need, array $count): string
    {
        if ($need !== 'admin' || empty($count['kinds'])) {
            return self::NEEDS[$need]['label'];
        }

        return 'แอดมินต้อง'.implode(' · ', array_keys($count['kinds']));
    }

    /** ข้อความถึงผู้เช่า: แจ้งยอดค้างตามใบแจ้งหนี้ (เฉพาะบิลที่ออกใบแล้ว) */
    public static function tenantMessage(HrBooking $b, array $items): string
    {
        $lines = [];
        $total = 0.0;
        foreach ($items as $item) {
            $amount = self::outstanding($item['record']);
            $total += $amount;
            $codes = self::match($item['record'])['invoices']->pluck('invoice_code')->filter()->implode(', ');
            $lines[] = '- '.$item['bill'].' ฿'.PriceTerms::money($amount)
                .($codes !== '' ? ' (ใบแจ้งหนี้ '.$codes.')' : '')
                .' ครบกำหนด '.ThaiDate::format($item['due'], 'j M Y');
        }

        return 'เรียน '.ManagedAssets::tenantName($b)."\n"
            .'แจ้งยอดค้างชำระ '.ManagedAssets::propertyName($b->property)."\n"
            .implode("\n", $lines)."\n"
            .(count($lines) > 1 ? 'รวม ฿'.PriceTerms::money($total)."\n" : '')
            .'รบกวนชำระและส่งสลิปกลับมาที่ช่องทางนี้ ขอบคุณ';
    }

    /** ข้อความอ้างอิงการจองให้แอดมินค้นเจอทันที */
    public static function reference(HrBooking $b): string
    {
        return 'การจอง '.$b->booking_code.' ทรัพย์ '.ManagedAssets::propertyName($b->property).' ผู้เช่า '.ManagedAssets::tenantName($b);
    }

    private static function shortRef(HrBooking $b): string
    {
        return $b->booking_code.' '.($b->property?->property_code ?: '').' '.ManagedAssets::tenantName($b);
    }

    /** "2026-12" → "ธ.ค. 69" */
    public static function monthLabel(string $month): string
    {
        return ThaiDate::format(Carbon::createFromFormat('Y-m-d', $month.'-01'), 'M y');
    }
}
