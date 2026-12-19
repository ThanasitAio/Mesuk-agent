<?php

namespace App\Helpers;

use App\Models\HrBooking;
use App\Models\HrPaymentRecord;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ค่าปรับล่าช้า (/late-fees, ผู้ใช้ 2026-12-17: "เมนูค่าปรับล่าช้า") - สำเนากติกาของ happyest App\Services\LateFeeService ที่หน้านี้อ่าน
 * ชื่อฟังก์ชันเดียวกัน: rentConfig() / utilityConfig(), calculateRentLateFee() / calculateUtilityLateFee() (ส่วนวันและยอด ไม่รวมหัวบิล/VAT
 * ยอดเท่ากันเพราะอัตราเป็นยอดรวม VAT แล้ว), rentLateFeeQuery() / utilityLateFeeQuery() + applyLateFeeState() + lateFeeRows()
 * เฉพาะทรัพย์ในความดูแลของผู้บริหารคนนี้ (ManagedAssets: ไม่รวมทรัพย์ทดสอบ) · happyest แก้กติกา = แก้ที่นี่ แล้วเทียบกับ lateFeeRows() ใหม่
 *
 * หน้านี้บอกว่าบิลไหนจะมีค่าปรับเท่าไร ให้แก้วันที่โอนที่แนบผิดระหว่างรอทีมงานตรวจ (ค่าปรับนับถึง paid_at = วันที่โอนที่ผู้บริหาร
 * กรอกตอนแนบสลิป แนบช้าแล้วไม่แก้วัน = ลูกค้าโดนปรับถึงวันที่แนบ) และออกใบค่าปรับเองได้เหมือนแอดมิน (ผู้ใช้ 2026-12-17) - ใบออกที่
 * happyest ผ่าน bridge (HappyestInvoiceBridge::issueLateFee()) ไม่สร้างใบในแอปนี้ · ยอดในหน้านี้ = ค่าที่ระบบคำนวณก่อนออกใบ
 * ตั้ง "ไม่คิดค่าปรับ" ได้ด้วย (ผู้ใช้ 2026-12-18, LateFeeController::waive() = waiveSourceLateFee() ของ happyest) ดูใครตั้งที่ waivers()
 */
final class LateFees
{
    /** = Setting late_fee.fixed_amount_per_day ค่าเริ่มต้น / LateFeeService::UTILITY_DEFAULT_AMOUNT */
    public const RENT_DEFAULT_AMOUNT = 500.0;

    public const UTILITY_DEFAULT_AMOUNT = 250.0;

    /** = LateFeeService::MODES */
    public const MODES = ['per_day' => 'ต่อวันที่เกินกำหนด', 'once' => 'ครั้งเดียวต่อบิล'];

    /** แท็บของหน้า: todo ของ happyest แยกตามการชำระ + charged + waived (ลำดับ = ลำดับบนหน้า) */
    public const TABS = [
        'verify' => 'รอทีมงานตรวจสลิป',
        'unpaid' => 'ยังไม่ชำระ',
        'paid' => 'ชำระแล้ว',
        'charged' => 'ออกใบค่าปรับแล้ว',
        'waived' => 'ไม่คิดค่าปรับ',
    ];

    /**
     * = Booking::LATE_FEE_EXEMPT_STATUSES: การจองที่ปิดแล้ว หน้าลูกค้าของ happyest ไม่แสดงค่าปรับ · หน้าค่าปรับของแอดมินยังคิดได้
     * แต่ผู้บริหารโครงการออกใบเองไม่ได้ (แถวบอกเหตุผล ให้แจ้งแอดมิน)
     */
    public const EXEMPT_BOOKING_STATUSES = ['cancelled', 'rejected', 'completed'];

    /**
     * สถานะการชำระของรายการค่าปรับที่ถอนใบไม่ได้ (= AdminRentLateFeeController::revert() / AdminUtilityLateFeeController::revert()
     * ของ happyest: ลูกค้าแนบสลิป/ชำระแล้ว ต้องย้อนสถานะการชำระที่หน้าตรวจสอบการชำระเงินของแอดมินก่อน)
     */
    public const WITHDRAW_LOCKED_STATUSES = ['paid', 'pending_verification', 'partially_paid'];

    /** = LateFeeService::SOURCE_LABELS: [ชื่อบิล, คำนำหน้า action ใน hr_audit_logs, ชื่อสั้นในคำอธิบาย] */
    public const SOURCE_LABELS = [
        'utility' => ['ค่าน้ำ/ไฟ', 'utility_late_fee', 'น้ำ/ไฟ'],
        'monthly_rent' => ['ค่าเช่า', 'rent_late_fee', 'ค่าเช่า'],
    ];

    /** @var Collection<string, object>|null แถว hr_settings ของค่าปรับ (อ่านครั้งเดียวต่อคำขอ) */
    private static ?Collection $settings = null;

    private static ?bool $issueReady = null;

    /**
     * ระบบหลักพร้อมให้ผู้บริหารโครงการออกใบค่าปรับเองแล้วไหม (งาน #331: bridge /api/agent-bridge/invoices/issue + คอลัมน์ผู้ออกใบ
     * hr_invoices.created_by_agent_id ที่ migration ของ happyest เพิ่ม) - ยังไม่พร้อม = ไม่แสดงปุ่ม อัปโหลดแอปนี้ก่อนได้ไม่พัง
     */
    public static function issueReady(): bool
    {
        return self::$issueReady ??= \Illuminate\Support\Facades\Schema::hasColumn('hr_invoices', 'created_by_agent_id');
    }

    public static function rentConfig(): array
    {
        $groupAmounts = self::setting('late_fee.group_amounts', []);
        $mode = (string) self::setting('late_fee.mode', 'per_day');

        return [
            'amount' => (float) self::setting('late_fee.fixed_amount_per_day', self::RENT_DEFAULT_AMOUNT),
            'group_amounts' => array_map('floatval', is_array($groupAmounts) ? $groupAmounts : []),
            'mode' => array_key_exists($mode, self::MODES) ? $mode : 'per_day',
            'grace_period_days' => (int) self::setting('late_fee.grace_period_days', 5),
        ];
    }

    public static function utilityConfig(): array
    {
        $groupAmounts = self::setting('utility_late_fee.group_amounts', []);
        $mode = (string) self::setting('utility_late_fee.mode', 'per_day');

        return [
            'amount' => (float) self::setting('utility_late_fee.amount', self::UTILITY_DEFAULT_AMOUNT),
            'group_amounts' => array_map('floatval', is_array($groupAmounts) ? $groupAmounts : []),
            'mode' => array_key_exists($mode, self::MODES) ? $mode : 'per_day',
            'grace_period_days' => (int) self::setting('utility_late_fee.grace_period_days', self::setting('late_fee.grace_period_days', 5)),
        ];
    }

    public static function configFor(HrPaymentRecord $record): array
    {
        return $record->payment_type === 'utility' ? self::utilityConfig() : self::rentConfig();
    }

    /** = PaymentRecord::lateFeeInvoiceKey(): [sub_type ของใบค่าปรับ, เดือนของใบต้นทาง] ค่าน้ำ/ไฟเป็นของเดือนก่อนวันครบกำหนด */
    public static function invoiceKey(HrPaymentRecord $record): ?array
    {
        if (! $record->due_date) {
            return null;
        }

        return $record->payment_type === 'utility'
            ? ['utility', $record->due_date->copy()->subMonthNoOverflow()->format('Y-m')]
            : [null, $record->due_date->format('Y-m')];
    }

    /**
     * บิลนี้เรียกเก็บแล้วหรือยัง = มีใบแจ้งหนี้ค่าเช่า/ค่าน้ำไฟของงวดนั้นที่อนุมัติแล้ว (เดือนตาม invoiceKey())
     * ยังไม่ออกใบ = ยังไม่ได้เรียกเก็บ จึงไม่มีค่าปรับให้คิด (ผู้ใช้ 2026-12-19: "ถ้าไม่ได้ออกใบแจ้งหนี้ค่าเช่าหรือน้ำไฟแปลว่าไม่ได้เรียกเก็บ
     * ไม่ต้องแสดงให้ทำ ปิดเงื่อนไขนี้เลย") - กติกาเดียวกับ happyest LateFeeService::billsInvoiced() (bridge calculate ตอบ billed/is_late ตามนี้) · $booking ควรโหลด invoices มาแล้ว
     */
    public static function billed(HrPaymentRecord $record, ?HrBooking $booking = null): bool
    {
        $key = self::invoiceKey($record);
        if (! $key) {
            return false;
        }
        $booking ??= $record->booking;
        $type = $record->payment_type === 'utility' ? 'utility' : 'monthly_rent';

        return ($booking?->invoices ?? collect())
            ->contains(fn ($inv) => $inv->invoice_type === $type && $inv->status === 'approved' && $inv->billing_month === $key[1]);
    }

    /**
     * = calculateRentLateFee() / calculateUtilityLateFee(): นับจากวันครบกำหนด (ใบงวดนั้นออกหลังวันครบกำหนด = วันที่ออกใบล่าสุด)
     * + ระยะผ่อนผัน ถึง $endDate (null = วันที่โอนถ้าชำระแล้ว/รอตรวจ ไม่งั้นวันนี้) · $booking ควรโหลด invoices + property มาแล้ว
     */
    public static function calculate(HrPaymentRecord $record, ?HrBooking $booking = null, ?array $config = null, ?Carbon $endDate = null, ?Carbon $startDate = null): array
    {
        $config ??= self::configFor($record);
        $booking ??= $record->booking;
        $isUtility = $record->payment_type === 'utility';
        $month = self::invoiceKey($record)[1] ?? null;

        $bills = ($booking?->invoices ?? collect())
            ->where('invoice_type', $isUtility ? 'utility' : 'monthly_rent')
            ->where('billing_month', $month)
            ->whereNotIn('status', ['cancelled', 'voided']);

        $due = $record->due_date?->copy()->startOfDay();
        $issuedAt = $bills->map(fn ($i) => $i->issued_date)->filter()->sort()->last();
        $issuedAt = $issuedAt ? Carbon::parse($issuedAt)->startOfDay() : null;
        $start = ($due && $issuedAt && $issuedAt->gt($due)) ? $issuedAt : $due;
        $graceEnd = $start?->copy()->addDays($config['grace_period_days']);
        // = applyStartDate(): เลือกวันเริ่มคิดค่าปรับเอง (popup ออกใบค่าปรับ) = วันก่อนหน้าเป็นวันสุดท้ายที่ไม่มีค่าปรับ
        $defaultFeeFrom = $graceEnd?->copy()->addDay();
        $startSource = 'default';
        if ($startDate !== null) {
            $graceEnd = $startDate->copy()->startOfDay()->subDay();
            $startSource = 'chosen';
        }

        $endSource = 'chosen';
        if ($endDate === null) {
            if (in_array($record->payment_status, ['paid', 'pending_verification'], true) && $record->paid_at) {
                $endDate = $record->paid_at;
                $endSource = 'paid';
            } else {
                $endDate = now();
                $endSource = 'today';
            }
        }
        $end = $endDate->copy()->startOfDay();

        $lateDays = ($graceEnd && $end->gt($graceEnd)) ? (int) $graceEnd->diffInDays($end) : 0;
        $rate = (float) ($config['group_amounts'][(string) $booking?->property?->property_group_id] ?? $config['amount']);
        $amount = match (true) {
            $lateDays <= 0 => 0.0,
            $config['mode'] === 'once' => $rate,
            default => $lateDays * $rate,
        };

        return [
            'due_date' => $due,
            'issued_date' => $issuedAt,
            'counted_from_issue' => $start && $due && $start->ne($due),
            'grace_period_days' => $config['grace_period_days'],
            'grace_end' => $graceEnd,
            'fee_from' => $graceEnd?->copy()->addDay(),
            'default_fee_from' => $defaultFeeFrom,
            'start_source' => $startSource,
            'end_date' => $end,
            'end_source' => $endSource,
            'late_days' => $lateDays,
            'is_late' => $lateDays > 0,
            'mode' => $config['mode'],
            'rate' => $rate,
            'amount' => round($amount, 2),
        ];
    }

    /**
     * แถวของหน้า /late-fees = lateFeeRows() ของ happyest (ค่าเช่า + ค่าน้ำ/ไฟ, todo/charged/waived) ของทรัพย์ในความดูแล
     * + สลิปรอบล่าสุด (วันที่โอนที่กรอก วันที่แนบ ใครแนบ วันที่ธนาคารยืนยันจาก hr_slip_checks) และธงให้ตรวจวันที่โอน
     * $forMenu = เฉพาะบิลรอคิดค่าปรับ (ยังไม่ออกใบค่าปรับ/ไม่ได้ตั้งไม่คิด, ตัวเลขหลังเมนู ไม่ต้องโหลดบิลที่จบแล้ว)
     *
     * @return list<array>
     */
    public static function rows(string $agentCode, bool $forMenu = false): array
    {
        $configs = ['monthly_rent' => self::rentConfig(), 'utility' => self::utilityConfig()];
        $today = now()->toDateString();

        // = whereTracksOutstanding() (ไม่นับการจองที่ถูกปฏิเสธ) แต่ตัดการจองที่ยกเลิกแล้วทั้งหมด แม้ยกเลิกหลังยืนยัน
        // (ผู้ใช้ 2026-12-17: "ถ้ายกเลิกแล้วไม่ต้องแสดงรายการเลย ปรับฝั่งแอดมินด้วย" - ฝั่ง happyest = งาน ADMIN ใน rent/utilityLateFeeQuery())
        $bookingIds = ManagedAssets::bookings($agentCode)
            ->whereNotIn('hr_bookings.status', ['rejected', 'cancelled'])
            ->select('hr_bookings.id');

        $records = HrPaymentRecord::query()
            ->whereIn('payment_type', array_keys($configs))
            ->where('is_hidden', false)
            ->whereNotNull('due_date')
            ->whereIn('booking_id', $bookingIds)
            ->when($forMenu, fn ($q) => $q->where('late_fee_deferred', false)->where('late_fee_waived', false))
            // = applyLateFeeState(): todo (ยังไม่คิด/ไม่ยกเว้น และเลยวันผ่อนผัน) · charged · waived
            ->where(function ($q) use ($configs, $today) {
                $q->where('late_fee_waived', true)
                    ->orWhere(fn ($c) => $c->where('late_fee_deferred', true)->where('late_fee_waived', false))
                    ->orWhere(function ($t) use ($configs, $today) {
                        $t->where('late_fee_deferred', false)->where('late_fee_waived', false)
                            ->where(function ($types) use ($configs, $today) {
                                foreach ($configs as $type => $config) {
                                    $grace = $config['grace_period_days'];
                                    $types->orWhere(fn ($one) => $one->where('payment_type', $type)->where(function ($s) use ($grace, $today) {
                                        $s->where(fn ($q2) => $q2->whereIn('payment_status', ['pending', 'partially_paid', 'failed'])
                                            ->whereRaw('DATE_ADD(due_date, INTERVAL ? DAY) < ?', [$grace, $today]))
                                            ->orWhere(fn ($q2) => $q2->whereIn('payment_status', ['pending_verification', 'paid'])
                                                ->whereNotNull('paid_at')
                                                ->whereRaw('DATE(paid_at) > DATE_ADD(due_date, INTERVAL ? DAY)', [$grace]));
                                    }));
                                }
                            });
                    });
            })
            ->with([
                'booking.customer',
                'booking.property:id,property_code,title,property_group_id',
                'booking.invoices' => fn ($q) => $q->whereIn('invoice_type', ['monthly_rent', 'utility', 'late_fee'])->whereNotIn('status', ['cancelled', 'voided']),
            ])
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $chargedIds = $records->filter(fn ($r) => $r->late_fee_deferred && ! $r->late_fee_waived)->pluck('id');
        $lateRecords = $chargedIds->isNotEmpty()
            ? HrPaymentRecord::where('payment_type', 'late_fee')->whereIn('source_payment_record_id', $chargedIds)
                ->orderByDesc('id')->get()->groupBy('source_payment_record_id')
            : collect();

        $bankDates = self::bankDates($records);
        $waivers = self::waivers($records, $agentCode);

        $rows = [];
        foreach ($records as $record) {
            $booking = $record->booking;
            // ค่าเช่าของการจองที่ยังรอมัดจำ (ยังไม่มีสัญญา) ไม่อยู่ในคิวค่าปรับ (= rentLateFeeQuery)
            if (! $booking?->property || ($record->payment_type === 'monthly_rent' && $booking->status === 'pending')) {
                continue;
            }
            $state = $record->late_fee_waived ? 'waived' : ($record->late_fee_deferred ? 'charged' : 'todo');
            $calc = self::calculate($record, $booking, $configs[$record->payment_type]);
            // รอคิดค่าปรับต้องเลยกำหนดและเรียกเก็บแล้ว (มีใบแจ้งหนี้ค่าเช่า/น้ำไฟที่อนุมัติ, billed()) · ออกใบค่าปรับแล้ว/ไม่คิด = ประวัติ แสดงต่อ
            if ($state === 'todo' && (! $calc['is_late'] || ! self::billed($record, $booking))) {
                continue;
            }

            $key = self::invoiceKey($record);
            $lateInvoice = $booking->invoices->where('invoice_type', 'late_fee')
                ->first(fn ($inv) => ($inv->invoice_sub_type === 'utility') === ($key[0] === 'utility') && $inv->billing_month === $key[1]);
            $slip = self::slipInfo($record, $bankDates);

            $tab = match (true) {
                $state !== 'todo' => $state,
                $record->payment_status === 'pending_verification' => 'verify',
                $record->payment_status === 'paid' => 'paid',
                default => 'unpaid',
            };
            // ใช้วันที่ธนาคารแทน = ค่าปรับเท่าไร (เฉพาะที่วันไม่ตรง)
            $bankCalc = ($slip['bank'] && $slip['bank'] !== $slip['typed'])
                ? self::calculate($record, $booking, $configs[$record->payment_type], Carbon::parse($slip['bank']))
                : null;
            $editable = $tab === 'verify' && $slip['by_manager'];
            // ต้องตรวจวันที่โอน: ธนาคารบอกวันอื่น หรือวันที่โอนตรงกับวันที่แนบ (ค่าเริ่มต้นเดิมของช่อง) และยังไม่ได้ยืนยัน
            $needsCheck = $editable && ($slip['bank_mismatch'] || ($slip['same_day'] && ! $slip['bank'] && ! $slip['checked']));

            // ออกใบค่าปรับเองไม่ได้เพราะอะไร (แสดงในแถว): การจองปิดแล้ว (= สถานะการจอง) / ต้องตรวจวันที่โอนก่อน (check)
            $issueBlock = match (true) {
                $state !== 'todo' => null,
                in_array($booking->status, self::EXEMPT_BOOKING_STATUSES, true) => $booking->status,
                $needsCheck => 'check',
                default => null,
            };

            $lateRecord = ($lateRecords[$record->id] ?? collect())->first();
            // ถอนใบค่าปรับได้ (ผู้ใช้ 2026-12-19: "เมื่อเปิดใบแจ้งหนี้ค่าปรับแล้ว สามารถถอนใบแจ้งหนี้ค่าปรับได้") = revert ของแอดมิน:
            // มีรายการค่าปรับ และลูกค้ายังไม่แนบสลิป/ชำระ (withdraw_block = สถานะการชำระที่ห้าม) · ใครออกใบก็ได้ (issued = issuer())
            $withdrawBlock = ($state === 'charged' && $lateRecord && in_array($lateRecord->payment_status, self::WITHDRAW_LOCKED_STATUSES, true))
                ? $lateRecord->payment_status : null;

            $rows[] = [
                'record' => $record,
                'booking' => $booking,
                'state' => $state,
                'tab' => $tab,
                'calc' => $calc,
                'bank_calc' => $bankCalc,
                'late_invoice' => $lateInvoice,
                'late_record' => $lateRecord,
                'withdrawable' => $state === 'charged' && $lateRecord && $withdrawBlock === null,
                'withdraw_block' => $withdrawBlock,
                'issued' => null,
                'slip' => $slip,
                'editable' => $editable,
                'needs_check' => $needsCheck,
                // ออกใบค่าปรับเองได้ (= apply ของแอดมิน): รอคิดค่าปรับ, การจองยังไม่ปิด (Booking::LATE_FEE_EXEMPT_STATUSES),
                // วันที่โอนที่ต้องตรวจ = ตรวจก่อน ไม่งั้นค่าปรับนับถึงวันที่อาจผิด
                'issuable' => $state === 'todo' && $issueBlock === null,
                'issue_block' => $issueBlock,
                // ไม่คิดค่าปรับได้ (ผู้ใช้ 2026-12-18: "เพิ่มปุ่มไม่คิดค่าปรับบางรายการ และทั้งหมดของเดือนนั้น") = ทุกบิลที่รอคิดค่าปรับ
                // (= waive ของแอดมิน: ห้ามแค่บิลที่ออกใบค่าปรับแล้ว) · ไม่คิดแล้ว = ใครตั้ง เมื่อไร (waivers())
                'waivable' => $state === 'todo',
                // กลับมาคิดค่าปรับได้ (ผู้ใช้ 2026-12-18: "ไม่คิดค่าปรับ สามารถย้อนสถานะได้ เผื่อกรณีกลับมาคิด") = ทุกบิลที่ไม่คิดค่าปรับ
                // ใครตั้งก็ได้ ทั้งคุณ ผู้บริหารคนอื่น และแอดมิน (= restoreSourceLateFee ของแอดมิน)
                'restorable' => $state === 'waived',
                'waiver' => $state === 'waived' ? ($waivers[$record->id] ?? null) : null,
            ];
        }

        // ใครเปิดใบค่าปรับ เมื่อไร (ผู้ใช้ 2026-12-19: "เพิ่มการแสดงผลวันที่เปิดใบแจ้งหนี้ และผู้เปิด รวมถึงแอดมินเปิดเองก็ต้องแสดง")
        $charged = array_filter($rows, fn ($r) => $r['state'] === 'charged');
        if ($charged) {
            $invoices = array_map(fn ($r) => $r['late_invoice']?->getAttributes() ?? [], $charged);
            [$admins, $agents] = self::people($invoices);
            foreach ($charged as $i => $r) {
                $rows[$i]['issued'] = self::issuer($invoices[$i], $r['late_record'], $admins, $agents, $agentCode);
            }
        }

        return $rows;
    }

    /**
     * ผู้เปิดใบค่าปรับ = Invoice::issuerLabel() ของ happyest: แอดมินที่ออก (created_by) → ผู้บริหารโครงการที่ออกเอง (created_by_agent_id,
     * งาน #331) → ใบเก่าที่ไม่มีทั้งสอง: ชื่อในรายการค่าปรับ (created_by_type/created_by_name ของ applyLateFee()) · ไม่มีใบ = รายการค่าปรับ
     * $invoice = คอลัมน์ของ hr_invoices (getAttributes() หรือ original_data ของถังขยะ) · at = เวลาที่เปิดใบ
     *
     * @return array{by: string, name: ?string, at: ?Carbon}  by = mine | manager | admin | system
     */
    public static function issuer(array $invoice, ?HrPaymentRecord $late, Collection $admins, Collection $agents, string $agentCode): array
    {
        $at = $invoice['created_at'] ?? $invoice['issued_date'] ?? $late?->late_fee_applied_at ?? $late?->created_at;
        $at = $at ? Carbon::parse($at)->timezone(config('app.timezone')) : null;
        $agent = ! empty($invoice['created_by_agent_id']) ? ($agents[(int) $invoice['created_by_agent_id']] ?? null) : null;
        $adminId = (int) ($invoice['created_by'] ?? 0) ?: (int) ($invoice['approved_by'] ?? 0);

        [$by, $name] = match (true) {
            ! empty($invoice['created_by_agent_id']) => [
                $agent && (string) $agent->agent_code === $agentCode ? 'mine' : 'manager',
                $agent ? self::agentName($agent) : $late?->created_by_name,
            ],
            $adminId > 0 => ['admin', $admins[$adminId] ?? null],
            $late?->created_by_type === 'agent' => [$late->created_by_name ? 'manager' : 'system', $late->created_by_name],
            $late?->created_by_type === 'admin' => ['admin', $late->created_by_name],
            default => ['system', null],
        };

        return ['by' => $by, 'name' => $name ?: null, 'at' => $at];
    }

    /** "โดยคุณ" / "โดย <ผู้บริหารโครงการ>" / "โดยแอดมิน <ชื่อ>" / "โดยระบบ" (คำเดียวกับผู้ตั้งไม่คิดค่าปรับใน partials/fee) */
    public static function byLabel(?array $who): ?string
    {
        if (! $who) {
            return null;
        }

        return match ($who['by']) {
            'mine' => 'โดยคุณ',
            'manager' => 'โดย '.($who['name'] ?: 'ผู้บริหารโครงการ'),
            'admin' => 'โดยแอดมิน'.($who['name'] ? ' '.$who['name'] : ''),
            default => 'โดยระบบ',
        };
    }

    /**
     * ชื่อแอดมิน (id => name) และผู้บริหารโครงการ (id => แถว hr_agents) ที่ออกใบเหล่านี้ อ่านครั้งเดียว
     *
     * @param  iterable<array>  $invoices  คอลัมน์ของ hr_invoices
     * @return array{0: Collection, 1: Collection}
     */
    public static function people(iterable $invoices): array
    {
        $invoices = collect($invoices);
        $adminIds = $invoices->flatMap(fn ($i) => [$i['created_by'] ?? null, $i['approved_by'] ?? null])->filter()->map('intval')->unique()->values();
        $agentIds = $invoices->pluck('created_by_agent_id')->filter()->map('intval')->unique()->values();

        return [
            $adminIds->isEmpty() ? collect() : DB::table('hr_admins')->whereIn('id', $adminIds->all())->pluck('name', 'id'),
            $agentIds->isEmpty() ? collect() : DB::table('hr_agents')->whereIn('id', $agentIds->all())->get(['id', 'agent_code', 'prefix', 'name'])->keyBy('id'),
        ];
    }

    /** "คำนำหน้า ชื่อ" = Invoice::agentIssuerName() ของ happyest */
    private static function agentName(object $agent): string
    {
        return trim(($agent->prefix ? $agent->prefix.' ' : '').$agent->name) ?: (string) $agent->agent_code;
    }

    /**
     * ประวัติการถอนใบค่าปรับ (ผู้ใช้ 2026-12-19: "เพิ่มประวัติการถอนใบแจ้งหนี้หรือการลบเพื่อให้ทราบ") ของการจองในความดูแล
     * (เหมือน rows(): ไม่รวมการจองที่ยกเลิก/ถูกปฏิเสธ) ถอนล่าสุดก่อน
     * ที่มา = ถังขยะของ happyest (hr_trash_records ของ hr_invoices ที่เหตุผลขึ้นต้น "ถอนค่าปรับ" = LateFeeService::revertLateFee() ของแอดมิน
     * และ LateFeeController::withdraw() ของแอปนี้) original_data = ใบตอนถูกถอน แถวยังอยู่แม้ลบถาวร (purged_at) · กู้คืนใบ = แถวหาย
     * ใครถอน: ผู้บริหารโครงการ = hr_audit_logs "deleted" ของใบนั้นที่ new_values.by_type = agent_manager · ไม่ใช่ = แอดมิน (deleted_by)
     *
     * @return list<array>
     */
    public static function history(string $agentCode): array
    {
        $bookingIds = ManagedAssets::bookings($agentCode)
            ->whereNotIn('hr_bookings.status', ['rejected', 'cancelled'])
            ->pluck('hr_bookings.id')->flip();
        if ($bookingIds->isEmpty()) {
            return [];
        }

        $trash = DB::table('hr_trash_records')
            ->where('table_name', 'hr_invoices')
            ->where('reason', 'like', 'ถอนค่าปรับ%')
            ->orderByDesc('deleted_at')->orderByDesc('id')
            ->get(['id', 'trashable_id', 'original_data', 'deleted_by', 'reason', 'deleted_at'])
            ->map(function ($t) {
                $t->invoice = json_decode((string) $t->original_data, true) ?: [];

                return $t;
            })
            ->filter(fn ($t) => ($t->invoice['invoice_type'] ?? null) === 'late_fee' && $bookingIds->has((int) ($t->invoice['booking_id'] ?? 0)))
            ->unique('trashable_id')
            ->values();
        if ($trash->isEmpty()) {
            return [];
        }

        $bookings = HrBooking::query()->whereIn('id', $trash->map(fn ($t) => (int) $t->invoice['booking_id'])->unique()->values())
            ->with(['customer', 'property:id,property_code,title,property_group_id'])->get()->keyBy('id');

        // รายการค่าปรับที่ถูกถอน (รหัสอยู่ในเหตุผล "ถอนค่าปรับ PAY-...") → บิลต้นทาง · ไม่พบ = บิลของการจองที่ตรงกับเดือนของใบ (invoiceKey())
        $codes = $trash->map(fn ($t) => preg_match('/^ถอนค่าปรับ (\S+)/u', (string) $t->reason, $m) ? $m[1] : null)->filter()->unique()->values();
        $lateByCode = $codes->isEmpty() ? collect() : HrPaymentRecord::withTrashed()->where('payment_type', 'late_fee')
            ->whereIn('payment_code', $codes->all())->get(['id', 'payment_code', 'booking_id', 'source_payment_record_id', 'amount', 'created_by_type', 'created_by_name', 'late_fee_applied_at', 'created_at'])
            ->keyBy('payment_code');
        $sources = HrPaymentRecord::query()->whereIn('booking_id', $bookings->keys())->whereIn('payment_type', array_keys(self::SOURCE_LABELS))
            ->orderBy('due_date')->orderBy('id')->get()->groupBy('booking_id');

        $managerLogs = DB::table('hr_audit_logs')
            ->where('table_name', 'hr_invoices')->where('action', 'deleted')
            ->whereIn('record_id', $trash->map(fn ($t) => (string) $t->trashable_id)->all()) // record_id เป็น varchar: ส่งเป็นข้อความ
            ->where('new_values', 'like', '%agent_manager%')
            ->orderByDesc('id')->get(['record_id', 'new_values'])
            ->unique('record_id')
            ->mapWithKeys(fn ($l) => [(int) $l->record_id => json_decode((string) $l->new_values, true) ?: []]);

        [$admins, $agents] = self::people($trash->map(fn ($t) => $t->invoice));
        $deleters = DB::table('hr_admins')->whereIn('id', $trash->pluck('deleted_by')->filter()->unique()->all())->pluck('name', 'id');

        $out = [];
        foreach ($trash as $t) {
            $inv = $t->invoice;
            $booking = $bookings[(int) $inv['booking_id']] ?? null;
            if (! $booking?->property) {
                continue;
            }
            $utility = ($inv['invoice_sub_type'] ?? null) === 'utility';
            $late = preg_match('/^ถอนค่าปรับ (\S+)/u', (string) $t->reason, $m) ? ($lateByCode[$m[1]] ?? null) : null;
            $source = $late?->source_payment_record_id
                ? ($sources[$booking->id] ?? collect())->firstWhere('id', $late->source_payment_record_id)
                : null;
            $source ??= ($sources[$booking->id] ?? collect())->first(fn ($s) => ($s->payment_type === 'utility') === $utility
                && (self::invoiceKey($s)[1] ?? null) === ($inv['billing_month'] ?? null));
            // เดือนของบิล (= รอบเดือนของหน้า: เดือนครบกำหนด) · ไม่พบบิล: ค่าน้ำ/ไฟครบกำหนดเดือนถัดจากเดือนของใบ
            $month = $source?->due_date?->format('Y-m')
                ?? (! empty($inv['billing_month']) ? ($utility ? Carbon::parse($inv['billing_month'].'-01')->addMonthNoOverflow()->format('Y-m') : $inv['billing_month']) : null);
            if (! $month) {
                continue;
            }

            $log = $managerLogs[(int) $t->trashable_id] ?? null;
            $withdrawn = $log
                ? ['by' => (string) ($log['by_code'] ?? '') === $agentCode ? 'mine' : 'manager', 'name' => $log['by_name'] ?? null]
                : ($t->deleted_by ? ['by' => 'admin', 'name' => $deleters[$t->deleted_by] ?? null] : ['by' => 'system', 'name' => null]);
            // เหตุผล: ผู้บริหารพิมพ์ (บันทึกของเรา) · แอดมิน = ข้อความหลัง " · เหตุผล: " ในถังขยะ (InvoiceTraceService::deleteReasonOf()) ไม่มี = ไม่แสดง
            $reason = $log['reason'] ?? null;
            if (! $log && ($pos = mb_strpos((string) $t->reason, ' · เหตุผล: ')) !== false) {
                $reason = trim(mb_substr((string) $t->reason, $pos + mb_strlen(' · เหตุผล: '))) ?: null;
            }

            $out[] = [
                'trash_id' => $t->id,
                'invoice_id' => (int) $t->trashable_id,
                'code' => (string) ($inv['invoice_code'] ?? '-'),
                'amount' => (float) ($inv['total_amount'] ?? $late?->amount ?? 0),
                'type_label' => $utility ? 'ค่าปรับค่าน้ำ/ไฟ' : 'ค่าปรับค่าเช่า',
                'late_code' => $late?->payment_code,
                'month' => $month,
                'record' => $source,
                'booking' => $booking,
                'issued' => self::issuer($inv, $late, $admins, $agents, $agentCode),
                'withdrawn' => $withdrawn + ['at' => $t->deleted_at ? Carbon::parse($t->deleted_at) : null],
                'reason' => $reason,
            ];
        }

        return $out;
    }

    /**
     * ตัวเลขหลังเมนู = บิลรอคิดค่าปรับทั้งหมด (state todo: ยังไม่ออกใบค่าปรับ ไม่ได้ตั้งไม่คิด, ผู้ใช้ 2026-12-18 "ยังไม่ชำระเกินกำหนด
     * และยังไม่เปิดใบแจ้งหนี้ค่าปรับ" + "ต้องรวมกับชำระแล้ว") = แท็บรอทีมงานตรวจ + ยังไม่ชำระ + ชำระแล้ว ทุกเดือน = "บิลรอคิดค่าปรับ"
     * บนหัวหน้า · รวมรอตรวจด้วย ไม่งั้นแนบสลิปแล้วบิลหายจากตัวเลข ตรวจเสร็จกลับมาใหม่ · ต้องตรวจวันที่โอน (check) อยู่ในรอตรวจ จึงไม่บวกซ้ำ
     * urgent = มีบิลยังไม่ชำระ (เลยกำหนดแล้ว) หรือวันที่โอนไม่ตรงกับธนาคาร
     */
    public static function checkSummary(array $rows): array
    {
        $todo = array_filter($rows, fn ($r) => $r['state'] === 'todo');
        $check = array_filter($rows, fn ($r) => $r['needs_check']);
        $tab = fn (string $key) => count(array_filter($todo, fn ($r) => $r['tab'] === $key));
        $checkUrgent = (bool) array_filter($check, fn ($r) => $r['slip']['bank_mismatch']);

        return [
            'n' => count($todo),
            'unpaid' => $tab('unpaid'),
            'verify' => $tab('verify'),
            'paid' => $tab('paid'),
            'check' => count($check),
            'urgent' => $tab('unpaid') > 0 || $checkUrgent,
            'check_urgent' => $checkUrgent,
        ];
    }

    /**
     * ใครตั้ง "ไม่คิดค่าปรับ" ของบิลเหล่านี้ (เฉพาะบิลที่ late_fee_waived อยู่): ผู้บริหารโครงการ = บันทึก hr_audit_logs ล่าสุด
     * *_late_fee.waive ที่ LateFeeController::waive() เขียน (new_values.by_type agent_manager) และเวลาตรงกับ late_fee_waived_at
     * ของบิล (แอดมินกลับมาคิดแล้วตั้งใหม่ = ไม่ใช่ของผู้บริหารแล้ว) · ไม่ใช่ = แอดมิน (late_fee_waived_by = แอดมิน)
     * mine = ผู้บริหารคนนี้ตั้งเอง (แสดง "โดยคุณ" · กลับมาคิดค่าปรับได้ทุกบิล ไม่ว่าใครตั้ง)
     *
     * @return array<int, array{by_manager: bool, mine: bool, name: ?string, reason: ?string, at: ?Carbon}>
     */
    public static function waivers(iterable $records, string $agentCode): array
    {
        $waived = collect($records)->filter(fn ($r) => (bool) $r->late_fee_waived)->keyBy('id');
        if ($waived->isEmpty()) {
            return [];
        }

        $logs = DB::table('hr_audit_logs')
            ->where('table_name', 'hr_payment_records')
            ->whereIn('action', array_map(fn ($l) => $l[1].'.waive', self::SOURCE_LABELS))
            ->whereIn('record_id', $waived->keys()->map(fn ($id) => (string) $id)->all()) // record_id เป็น varchar (มีรหัสอย่าง BK-...): ส่งตัวเลขแล้ว MySQL เทียบแบบ DOUBLE ไม่ใช้ index
            ->orderByDesc('id')
            ->get(['record_id', 'new_values'])
            ->unique('record_id')
            ->keyBy('record_id');
        $admins = DB::table('hr_admins')->whereIn('id', $waived->pluck('late_fee_waived_by')->filter()->unique()->all())->pluck('name', 'id');

        $out = [];
        foreach ($waived as $id => $record) {
            $at = $record->late_fee_waived_at ? Carbon::parse($record->late_fee_waived_at) : null;
            $new = json_decode((string) ($logs[$id]->new_values ?? ''), true) ?: [];
            $byManager = ($new['by_type'] ?? null) === 'agent_manager' && $at
                && ! empty($new['late_fee_waived_at']) && Carbon::parse($new['late_fee_waived_at'])->equalTo($at);

            $out[$id] = [
                'by_manager' => $byManager,
                'mine' => $byManager && (string) ($new['by_code'] ?? '') === $agentCode,
                'name' => $byManager ? ($new['by_name'] ?? null) : ($admins[$record->late_fee_waived_by] ?? null),
                'reason' => $byManager ? ($new['reason'] ?? null) : null,
                'at' => $at,
            ];
        }

        return $out;
    }

    /**
     * สลิปรอบล่าสุดของบิล (paid_at = วันที่โอนของรอบล่าสุด เหมือน appendSlipBatch()/removeSlipBatchAt() ของ happyest)
     *
     * @param  array<string, string>  $bankDates  file_path => วันที่ (Y-m-d) ที่ธนาคารยืนยัน
     */
    public static function slipInfo(HrPaymentRecord $record, array $bankDates): array
    {
        $batches = array_values($record->payment_slip_batches ?? []);
        $batch = $batches ? end($batches) : null;
        $typed = $batch['transfer_date'] ?? null;
        $typed = $typed ? substr((string) $typed, 0, 10) : $record->paid_at?->toDateString();
        $uploaded = ! empty($batch['uploaded_at']) ? Carbon::parse($batch['uploaded_at'])->timezone(config('app.timezone'))->toDateString() : null;
        $bank = collect($batch['paths'] ?? [])->map(fn ($p) => $bankDates[$p] ?? null)->filter()->max();
        $byManager = ($batch['uploaded_by_type'] ?? null) === 'agent_manager';

        return [
            'has_slip' => (bool) $batch,
            'batch_index' => $batch ? count($batches) - 1 : null,
            'typed' => $typed,
            'uploaded' => $uploaded,
            'by_manager' => $byManager,
            'by_name' => $batch['uploaded_by_name'] ?? null,
            'bank' => $bank,
            'bank_mismatch' => $bank && $typed && $bank !== $typed,
            'same_day' => $byManager && $typed && $typed === $uploaded,
            'checked' => ! empty($batch['transfer_date_checks']),
            'checks' => $batch['transfer_date_checks'] ?? [],
        ];
    }

    /** วันที่โอนที่ธนาคารยืนยัน (Slip2Go, hr_slip_checks status ok) ของไฟล์สลิปทุกไฟล์ของบิลเหล่านี้ @return array<string, string> */
    public static function bankDates(iterable $records): array
    {
        $paths = collect($records)->flatMap(fn ($r) => collect($r->payment_slip_batches ?? [])->flatMap(fn ($b) => $b['paths'] ?? []))
            ->filter()->unique()->values();
        if ($paths->isEmpty()) {
            return [];
        }

        return $paths->chunk(500)->flatMap(fn ($chunk) => DB::table('hr_slip_checks')
            ->whereIn('file_path', $chunk->all())->where('status', 'ok')->whereNotNull('slip_at')
            ->pluck('slip_at', 'file_path'))
            ->map(fn ($at) => Carbon::parse($at)->toDateString())
            ->all();
    }

    /** = Setting::get(): ไม่มีแถว = ค่าเริ่มต้น · json แปลงเป็น array */
    private static function setting(string $key, mixed $default): mixed
    {
        self::$settings ??= DB::table('hr_settings')
            ->where(fn ($q) => $q->where('key', 'like', 'late_fee.%')->orWhere('key', 'like', 'utility_late_fee.%'))
            ->get(['key', 'value', 'type'])
            ->keyBy('key');

        $row = self::$settings[$key] ?? null;
        if (! $row) {
            return $default;
        }
        if ($row->value === null) {
            return null;
        }

        return in_array($row->type, ['json', 'array'], true) ? json_decode($row->value, true) : $row->value;
    }
}
