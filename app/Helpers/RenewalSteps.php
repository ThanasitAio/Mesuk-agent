<?php

namespace App\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ต่อสัญญาให้ผู้เช่าเอง (ผู้ใช้ 2026-12-14: "สัญญาใกล้หมด สามารถทำใบเสนอราคา การจองและสัญญาเช่าได้เอง"):
 * แต่ละสัญญาที่ใกล้หมดมี 3 ขั้น ใบเสนอราคาต่อสัญญา → จองต่อสัญญา → สัญญาเช่า - หน้านี้อ่านอย่างเดียวว่าแต่ละขั้นถึงไหน
 * แล้วพาไปทำจริงที่หน้าตัวแทนของ happyest (ลิงก์เข้าสู่ระบบครั้งเดียว RenewalController::go)
 *
 * แอปนี้ไม่คิดเงิน/สร้างเอกสารเอง: ยอดต่อสัญญา (ค่าเช่าเดิม มัดจำส่วนต่าง ไม่มีค่าดำเนินการ เครดิตตัวแทนเดิม) อยู่ที่
 * happyest ManagerRenewalService + QuotationMath จุดเดียว
 *
 * กติกา "ต่อได้ไหม" = happyest ManagerRenewalService::resolve(): สัญญายืนยันแล้ว (RENEWAL_TENANCY_STATUSES) และยังเป็น
 * สัญญาล่าสุดของทรัพย์ (= Booking::renewalBaseFor) - เปลี่ยนที่ happyest ต้องเปลี่ยนที่นี่ด้วย
 */
final class RenewalSteps
{
    // = happyest Booking::RENEWAL_TENANCY_STATUSES
    public const RENEWAL_TENANCY_STATUSES = ['confirmed', 'deposit_confirmed', 'checked_in', 'checked_out', 'completed'];

    // = happyest LeaseContract::STATUS_LABELS
    public const CONTRACT_LABELS = [
        'draft' => 'ร่างสัญญา',
        'awaiting_tenant' => 'รอเซ็นสด',
        'awaiting_company' => 'รอทำต้นฉบับ/คู่ฉบับ',
        'completed' => 'เสร็จสมบูรณ์',
        'cancelled' => 'ยกเลิกแล้ว',
    ];

    /** สัญญาใกล้หมดของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล (ไม่ใช่ = null → 404) */
    public static function contractFor(string $agentCode, int $bookingId): ?object
    {
        return DB::table('hr_bookings as b')
            ->join('hr_properties as p', 'p.id', '=', 'b.property_id')
            ->leftJoin('hr_customer as c', 'c.id', '=', 'b.customer_id')
            ->leftJoin('hr_agents as a', 'a.id', '=', 'b.agent_id')
            ->where('b.id', $bookingId)
            ->where('p.manager_agent_code', $agentCode)
            ->whereNull('b.deleted_at')
            ->whereNull('p.deleted_at')
            ->first([
                'b.id', 'b.booking_code', 'b.property_id', 'b.customer_id', 'b.status', 'b.check_in', 'b.check_out',
                'b.monthly_rent', 'b.deposit', 'b.renter_type', 'b.agent_id',
                'p.property_code', 'p.title as property_title', 'p.slug as property_slug',
                'c.first_name', 'c.last_name', 'c.company_name', 'c.mobile', 'c.email',
                'a.agent_code as credit_agent_code', 'a.name as credit_agent_name',
            ]);
    }

    /**
     * ทุกอย่างที่หน้าต่อสัญญาแสดง: ผู้เช่า สัญญาเดิม ต่อได้ไหม ใบ/การจอง/สัญญาที่มีแล้ว ขั้นปัจจุบัน และปลายทางของปุ่ม
     *
     * @return array<string, mixed>
     */
    public static function build(object $b, int $managerAgentId): array
    {
        $end = Carbon::parse($b->check_out)->startOfDay();
        $start = $end->copy()->addDay();
        $today = today();

        $next = self::nextContract($b);
        $sameTenantNext = $next && (int) $next->customer_id === (int) $b->customer_id;
        $rentUps = RentIncrease::forBookings([$b->id, $next?->id]);
        $renewalBooking = $sameTenantNext ? $next : null;
        $quote = self::latestQuote($b);
        $contract = $renewalBooking ? self::contractOf((int) $renewalBooking->id) : null;

        $blocked = match (true) {
            $next && ! $sameTenantNext => 'มีผู้เช่าใหม่จองต่อจากสัญญานี้แล้ว ('.$next->booking_code.') จึงต่อสัญญาให้ผู้เช่าเดิมไม่ได้',
            $renewalBooking !== null => null,
            ! in_array($b->status, self::RENEWAL_TENANCY_STATUSES, true) => 'สัญญานี้ยังไม่ได้ยืนยัน (ผู้เช่ายังไม่ชำระมัดจำ) จึงยังต่อสัญญาไม่ได้ ติดตามการชำระก่อน',
            ! self::isLatestTenancy($b) => 'สัญญานี้ไม่ใช่สัญญาล่าสุดของทรัพย์แล้ว ติดต่อทีมงาน',
            $b->customer_id === null => 'สัญญานี้ไม่มีข้อมูลผู้เช่า ติดต่อทีมงาน',
            default => null,
        };

        $quoteState = $quote ? self::quoteState($quote, $today) : null;
        $quoteMine = $quote && ((int) $quote->created_by_agent_id === $managerAgentId || (int) $quote->agent_id === $managerAgentId);
        $bookingMine = $renewalBooking && (int) ($renewalBooking->created_by_agent_id ?? 0) === $managerAgentId;
        $contractMine = $contract && ((int) $contract->created_by_agent_id === $managerAgentId || (int) $contract->agent_id === $managerAgentId);

        // ปลายทางของปุ่ม (path หน้าตัวแทนของ happyest) - RenewalController::go รับเฉพาะชื่อที่อยู่ในนี้
        $links = [];
        if (! $blocked && ! $renewalBooking) {
            $links['quote-new'] = '/agent/quotations/'.$b->property_id.'/create?renew='.$b->id;
        }
        if ($quote && $quoteMine) {
            $links['quote'] = '/agent/quotations/'.$quote->id;
        }
        if ($renewalBooking && $bookingMine) {
            $links['booking'] = '/agent/bookings?search='.rawurlencode((string) $renewalBooking->booking_code);
            if (! $contract) {
                // หน้าใบที่จองแล้วมีปุ่ม "ทำสัญญาเช่า" ของการจองนี้ · ไม่มีใบ (แอดมินจอง) = หน้ารายการสัญญาที่มีการจองรอทำสัญญา
                $links['contract-new'] = ($quote && $quoteMine && $quoteState === 'converted' && (int) $quote->booking_id === (int) $renewalBooking->id)
                    ? '/agent/quotations/'.$quote->id
                    : '/agent/contracts';
            }
        }
        if ($contract && $contractMine) {
            $links['contract'] = '/agent/contracts/'.$contract->id;
        }

        // ขั้นปัจจุบัน 1 ใบเสนอราคา · 2 จอง · 3 สัญญา · 4 เสร็จ
        $step = match (true) {
            $contract && $contract->status === 'completed' => 4,
            $renewalBooking !== null => 3,
            $quoteState === 'active' => 2,
            default => 1,
        };

        return [
            'booking' => $b,
            'tenant' => trim(($b->first_name ?? '').' '.($b->last_name ?? '')) ?: (trim((string) ($b->company_name ?? '')) ?: '-'),
            'company' => trim((string) ($b->company_name ?? '')),
            'mobile' => trim((string) ($b->mobile ?? '')),
            'tel' => preg_replace('/[^0-9+]/', '', (string) ($b->mobile ?? '')),
            'property' => trim(($b->property_code ? $b->property_code.' · ' : '').($b->property_title ?? '')),
            'end' => $end,
            'start' => $start,
            'days' => (int) $today->diffInDays($end, false),
            'rent' => (float) ($b->monthly_rent ?? 0),
            'credit' => $b->credit_agent_code ? trim($b->credit_agent_code.' '.$b->credit_agent_name) : 'ไม่มีตัวแทน (รหัสบริษัท)',
            'blocked' => $blocked,
            'step' => $step,
            'quote' => $quote,
            'quoteState' => $quoteState,
            'quoteUrl' => $quote ? self::publicQuoteUrl($quote) : null,
            'renewalBooking' => $renewalBooking,
            'bookingLabel' => $renewalBooking ? self::bookingLabel($renewalBooking) : null,
            'contract' => $contract,
            'contractLabel' => $contract ? (self::CONTRACT_LABELS[$contract->status] ?? $contract->status) : null,
            'links' => $links,
            'nextTenant' => $next && ! $sameTenantNext ? $next : null,
            // ค่าเช่าขึ้น 3% จากจองล่วงหน้า: สัญญานี้ / สัญญาถัดไป (ผู้เช่าเดิมจองเองผ่านเว็บ หรือผู้เช่าใหม่)
            'rentUp' => $rentUps[$b->id] ?? null,
            'nextRentUp' => $next ? ($rentUps[$next->id] ?? null) : null,
            // ค่าเช่าถ้าออกใบต่อสัญญาวันนี้ (สัญญาเดิมเหลือไม่ถึง 2 เดือน = +3%) - สำเนากติกา happyest ManagerRenewalService
            'price' => RentIncrease::renewalPrice($b->id, $b->check_out),
        ];
    }

    /**
     * ป้ายความคืบหน้าบนการ์ด "สัญญาใกล้หมด" ทีละแถว ใน query ชุดเดียว
     *
     * จองต่อแล้วแต่ทีมงานเป็นผู้จอง = ผู้บริหารโครงการทำสัญญาเช่าเองไม่ได้ (หน้าต่อสัญญาไม่มีปุ่ม) → "ดูการต่อสัญญา" + รอทีมงาน
     * ไม่ขึ้นเป็นงานของผู้บริหารโครงการ (ผู้ใช้ 2026-12-17) · กติกาเดียวกับ build() ($bookingMine → links['contract-new'])
     *
     * @param  list<array>  $rows  ExpiringContracts::forManager()['rows']
     * @return array<int, array{action: string, chip: ?string, tone: string}>
     */
    public static function progressFor(array $rows, ?int $managerAgentId = null): array
    {
        if (! $rows) {
            return [];
        }
        $managerAgentId ??= (int) session('agent_id');
        $nextIds = array_filter(array_map(fn ($r) => $r['next_id'] ?? null, $rows));
        $creators = $nextIds
            ? DB::table('hr_bookings')->whereIn('id', $nextIds)->pluck('created_by_agent_id', 'id')
            : collect();

        $quotes = self::available('hr_quotations')
            ? DB::table('hr_quotations')
                ->whereIn('property_id', array_unique(array_column($rows, 'property_id')))
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->get(['id', 'property_id', 'customer_id', 'status', 'valid_until', 'pricing'])
            : collect();
        $contracts = self::available('hr_lease_contracts')
            ? DB::table('hr_lease_contracts')
                ->whereIn('booking_id', array_filter(array_map(fn ($r) => $r['next_id'] ?? null, $rows)) ?: [0])
                ->whereNull('deleted_at')
                ->where('status', '!=', 'cancelled')
                ->orderByDesc('id')
                ->get(['id', 'booking_id', 'status'])
                ->unique('booking_id')
                ->keyBy('booking_id')
            : collect();

        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $notice = $r['notice'];
            if ($notice && $notice['state'] === 'next_tenant') {
                $out[$id] = ['action' => '', 'chip' => null, 'tone' => 'muted'];

                continue;
            }

            if ($notice && ! empty($r['next_id'])) {
                $contract = $contracts[$r['next_id']] ?? null;
                $out[$id] = match (true) {
                    $contract && $contract->status === 'completed' => ['action' => 'ดูการต่อสัญญา', 'chip' => 'สัญญาเช่าเสร็จสมบูรณ์', 'tone' => 'success'],
                    $contract !== null => ['action' => 'ดูสัญญาเช่า', 'chip' => 'สัญญาเช่า: '.(self::CONTRACT_LABELS[$contract->status] ?? $contract->status), 'tone' => 'info'],
                    (int) ($creators[$r['next_id']] ?? 0) !== $managerAgentId => ['action' => 'ดูการต่อสัญญา', 'chip' => 'รอทีมงานทำสัญญาเช่า', 'tone' => 'info'],
                    default => ['action' => 'ทำสัญญาเช่า', 'chip' => 'ยังไม่ทำสัญญาเช่า', 'tone' => 'warning'],
                };

                continue;
            }

            $quote = $quotes->first(fn ($q) => (int) $q->property_id === (int) $r['property_id'] && self::renewalOf($q) === $id);
            $state = $quote ? self::quoteState($quote, today()) : null;
            $out[$id] = match ($state) {
                'active' => ['action' => 'จองต่อสัญญา', 'chip' => 'ออกใบเสนอราคาต่อสัญญาแล้ว', 'tone' => 'info'],
                'expired' => ['action' => 'ต่อสัญญา', 'chip' => 'ใบเสนอราคาหมดอายุ', 'tone' => 'warning'],
                default => ['action' => 'ต่อสัญญา', 'chip' => null, 'tone' => 'brand'],
            };
        }

        return $out;
    }

    /** ใบเสนอราคาต่อสัญญาล่าสุดของสัญญานี้ (pricing.renewal.booking_id = สัญญานี้) ไม่นับใบที่ยกเลิก */
    private static function latestQuote(object $b): ?object
    {
        if (! self::available('hr_quotations')) {
            return null;
        }

        return DB::table('hr_quotations')
            ->where('property_id', $b->property_id)
            ->where('customer_id', $b->customer_id)
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')
            ->get(['id', 'quotation_no', 'public_token', 'status', 'valid_until', 'check_in', 'rental_months', 'listed_monthly_rent', 'deposit', 'grand_total', 'booking_id', 'agent_id', 'created_by_agent_id', 'pricing'])
            ->first(fn ($q) => self::renewalOf($q) === (int) $b->id);
    }

    private static function renewalOf(object $quote): ?int
    {
        $pricing = is_string($quote->pricing) ? json_decode($quote->pricing, true) : (array) $quote->pricing;
        $id = $pricing['renewal']['booking_id'] ?? null;

        return $id ? (int) $id : null;
    }

    /** = happyest Quotation::TABS (issued + valid_until = ยังยืนราคา / หมดอายุ) */
    private static function quoteState(object $quote, Carbon $today): string
    {
        return match (true) {
            $quote->status === 'converted' => 'converted',
            $quote->status === 'cancelled' => 'cancelled',
            Carbon::parse($quote->valid_until)->startOfDay()->lt($today) => 'expired',
            default => 'active',
        };
    }

    /** = ExpiringContracts::nextContracts() ทีละสัญญา: การจองถัดไปของทรัพย์เดียวกันที่เริ่มหลังสัญญานี้ */
    private static function nextContract(object $b): ?object
    {
        return DB::table('hr_bookings')
            ->where('property_id', $b->property_id)
            ->where('id', '!=', $b->id)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->whereDate('check_in', '>', Carbon::parse($b->check_in)->toDateString())
            ->orderBy('check_in')->orderBy('id')
            ->first(['id', 'booking_code', 'customer_id', 'status', 'check_in', 'check_out', 'deposit', 'monthly_rent', 'created_by_agent_id']);
    }

    /** = happyest Booking::renewalBaseFor(): สัญญาที่ยืนยันแล้วล่าสุดของทรัพย์ (เรียงวันสิ้นสุด) คือสัญญานี้ */
    private static function isLatestTenancy(object $b): bool
    {
        $latest = DB::table('hr_bookings')
            ->where('property_id', $b->property_id)
            ->whereNull('deleted_at')
            ->whereIn('status', self::RENEWAL_TENANCY_STATUSES)
            ->orderByDesc('check_out')
            ->value('id');

        return (int) $latest === (int) $b->id;
    }

    private static function contractOf(int $bookingId): ?object
    {
        if (! self::available('hr_lease_contracts')) {
            return null;
        }

        return DB::table('hr_lease_contracts')
            ->where('booking_id', $bookingId)
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')
            ->first(['id', 'contract_no', 'status', 'agent_id', 'created_by_agent_id', 'completed_at']);
    }

    private static function bookingLabel(object $booking): string
    {
        $label = \App\Models\HrBooking::statusLabels()[$booking->status] ?? $booking->status;

        return $booking->status === 'pending' && (float) $booking->deposit > 0
            ? 'รอผู้เช่าโอนเงินประกันส่วนเพิ่ม ฿'.number_format((float) $booking->deposit)
            : $label;
    }

    /** ลิงก์ใบที่ผู้เช่าเปิดดูได้โดยไม่ต้องล็อกอิน (happyest /q/{token}) */
    private static function publicQuoteUrl(object $quote): string
    {
        return self::happyestBase().'/q/'.$quote->public_token;
    }

    /** หน้าเว็บ happyest (HAPPYEST_APP_URL อาจลงท้าย /public) - แบบเดียวกับ CommissionLedger::adminUrl() */
    public static function happyestBase(): string
    {
        return preg_replace('#/public/?$#', '', rtrim((string) env('HAPPYEST_APP_URL', 'http://127.0.0.1/happyest'), '/'));
    }

    private static function available(string $table): bool
    {
        static $memo = [];

        return $memo[$table] ??= Schema::hasTable($table);
    }
}
