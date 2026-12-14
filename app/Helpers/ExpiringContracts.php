<?php

namespace App\Helpers;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * สัญญาใกล้หมดของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล (การ์ดบนหน้าหลัก + ชิปแจ้งเตือนบนแถบบนทุกหน้า)
 *
 * กติกาเดียวกับ happyest Booking::scopeContractExpiringSoon() / AdminFlowService::expiringContracts():
 * สถานะที่ยังครองพื้นที่ (Booking::AREA_HOLDING_STATUSES) + check_out (วันสุดท้ายของสัญญา) ตั้งแต่วันนี้ถึง N เดือนข้างหน้า
 * (addMonthsNoOverflow) · ไม่นับทรัพย์ทดสอบ (is_test) เหมือนแอดมิน · ไม่นับทรัพย์ที่ถูกลบ
 * ต่างจากแอดมินแค่ N: แอดมิน 2 เดือน ผู้บริหารโครงการ 3 เดือน (ผู้ใช้ 2026-11-30: แจ้งเตือน 3 เดือน
 * เดือนแรกผู้บริหารโครงการติดต่อผู้เช่าเรื่องต่อสัญญา อีก 2 เดือนแอดมินทำการตลาด)
 *
 * ป้ายต่อสัญญา = happyest Booking::renewalNotice() / nextContract() / attachNextContracts() (งาน #158) -
 * "ยังไม่ต่อสัญญา" (needs_talk) = ยังไม่มีสัญญาถัดไปที่ยืนยันแล้ว (ต่อแล้ว / ผู้เช่าใหม่ยืนยันแล้ว = ไม่นับ)
 * ตัวเลขแจ้งเตือน (ชิปแถบบน + ตัวเลขใหญ่บนการ์ด) = จำนวนที่ยังไม่ต่อสัญญา
 */
final class ExpiringContracts
{
    public const WITHIN_MONTHS = 3;

    // = happyest Booking::EXPIRING_WITHIN_MONTHS (เหลือไม่เกินเท่านี้ = ช่วงแอดมินทำการตลาด)
    public const ADMIN_WITHIN_MONTHS = 2;

    // = happyest หน้าแดชบอร์ดแอดมิน: เหลือไม่เกิน 30 วัน = สีแดง
    public const URGENT_DAYS = 30;

    // = happyest Booking::AREA_HOLDING_STATUSES
    private const HOLDING_STATUSES = ['pending', 'deposit_confirmed', 'confirmed', 'checked_in'];

    // = happyest Booking::RENEWAL_TENANCY_STATUSES (ไม่อยู่ในชุดนี้ = ยังรอชำระมัดจำ)
    private const RENEWAL_TENANCY_STATUSES = ['confirmed', 'deposit_confirmed', 'checked_in', 'checked_out', 'completed'];

    private const ALERT_CACHE_SECONDS = 300;

    /**
     * ทุกสัญญาที่ใกล้หมด เรียงวันสิ้นสุดใกล้สุดก่อน + ตัวเลขสรุป (ตัวเลขแจ้งเตือนของแถบบนอัปเดตตามไปด้วย)
     *
     * @return array{rows: list<array>, total: int, needs_talk: int, handled: int, urgent: int, buckets: array{urgent: int, admin: int, early: int}, rent_at_stake: float, overdue_contracts: int}
     */
    public static function forManager(string $agentCode): array
    {
        $today = today();
        $adminUntil = $today->copy()->addMonthsNoOverflow(self::ADMIN_WITHIN_MONTHS);
        $hasReleased = self::hasColumn('hr_bookings', 'area_released_at');

        $bookings = self::query($agentCode)
            ->leftJoin('hr_customer as c', 'c.id', '=', 'b.customer_id')
            ->orderBy('b.check_out')->orderBy('b.id')
            ->get(array_merge([
                'b.id', 'b.booking_code', 'b.property_id', 'b.customer_id', 'b.status', 'b.check_in', 'b.check_out', 'b.monthly_rent',
                'p.property_code', 'p.title as property_title',
                'c.first_name', 'c.last_name', 'c.company_name', 'c.mobile',
            ], $hasReleased ? ['b.area_released_at'] : [], RentIncrease::listedColumns('b.')));

        $next = self::nextContracts($bookings);
        $overdue = self::overdueByBooking($bookings->pluck('id')->all());
        // ค่าเช่าที่ขึ้น 3% เพราะจองล่วงหน้า (สัญญานี้เอง / สัญญาถัดไป) - แสดงผลเท่านั้น ไม่มีผลกับตัวนับ
        $rentUp = RentIncrease::forBookings(array_merge(
            $bookings->pluck('id')->all(),
            array_map(fn ($n) => $n->id, array_filter($next)),
        ));

        $rows = [];
        $buckets = ['urgent' => 0, 'admin' => 0, 'early' => 0];
        foreach ($bookings as $b) {
            $end = Carbon::parse($b->check_out)->startOfDay();
            $days = (int) $today->diffInDays($end);
            $bucket = $days <= self::URGENT_DAYS ? 'urgent' : ($end->lte($adminUntil) ? 'admin' : 'early');
            $notice = self::renewalNotice($b, $next[$b->id] ?? null);
            $needsTalk = $notice === null || $notice['pending'];
            $buckets[$bucket]++;

            $rows[] = [
                'id' => (int) $b->id,
                'code' => (string) $b->booking_code,
                'property_id' => (int) $b->property_id,
                'property_code' => (string) ($b->property_code ?? ''),
                'property' => trim((string) ($b->property_title ?? '')) ?: '-',
                'customer' => trim(($b->first_name ?? '').' '.($b->last_name ?? '')) ?: (trim((string) ($b->company_name ?? '')) ?: '-'),
                'mobile' => trim((string) ($b->mobile ?? '')),
                'rent' => (float) ($b->monthly_rent ?? 0),
                'released' => $hasReleased && $b->status === 'checked_in' && $b->area_released_at !== null,
                'end' => $end,
                'days' => $days,
                'left' => $days === 0 ? 'หมดสัญญาวันนี้' : 'เหลือ '.self::monthsDaysBetween($today, $end),
                'bucket' => $bucket,
                'notice' => $notice,
                // การจองถัดไปของทรัพย์ (ต่อสัญญา/ผู้เช่าใหม่) - RenewalSteps::progressFor() ดูสัญญาเช่าของการจองนี้
                'next_id' => isset($next[$b->id]) ? (int) $next[$b->id]->id : null,
                'rent_up' => $rentUp[$b->id] ?? null,
                // ค่าเช่าถ้าผู้บริหารโครงการออกใบต่อสัญญาวันนี้ (เหลือไม่ถึง 2 เดือน = +3%) - happyest ManagerRenewalService
                'renew_price' => RentIncrease::renewalPrice($b->id, $b->check_out, RentIncrease::listedOf($b)),
                'next_rent_up' => isset($next[$b->id]) ? ($rentUp[$next[$b->id]->id] ?? null) : null,
                'needs_talk' => $needsTalk,
                'overdue' => (int) ($overdue[$b->id]->cnt ?? 0),
                'overdue_since' => isset($overdue[$b->id]) ? Carbon::parse($overdue[$b->id]->since) : null,
            ];
        }

        $talk = array_filter($rows, fn ($r) => $r['needs_talk']);
        $needsTalk = count($talk);
        $urgent = count(array_filter($talk, fn ($r) => $r['bucket'] === 'urgent'));

        Cache::put(self::alertKey($agentCode), ['needs_talk' => $needsTalk, 'urgent' => $urgent], self::ALERT_CACHE_SECONDS);

        return [
            'rows' => $rows,
            'total' => count($rows),
            'needs_talk' => $needsTalk,
            'handled' => count($rows) - $needsTalk,
            'urgent' => $urgent,
            'buckets' => $buckets,
            // ค่าเช่าต่อเดือน (hr_bookings.monthly_rent) ของสัญญาที่ยังไม่ต่อ = ที่จะหายไปถ้าไม่ต่อ
            'rent_at_stake' => array_sum(array_column($talk, 'rent')),
            'overdue_contracts' => count(array_filter($talk, fn ($r) => $r['overdue'] > 0)),
        ];
    }

    /**
     * รายการค้างชำระต่อสัญญา = happyest PaymentRecord::isOverdue(): pending / partially_paid ที่เลย due_date แล้ว
     * (ไม่ซ่อน ไม่ลบ · สัญญาที่ยังครองพื้นที่ tracksOutstanding() เสมอ) - นับจำนวนรายการ ไม่รวมยอดเงิน เพราะยอดค้างจริง
     * มาจากใบแจ้งหนี้ (VAT/หัก ณ ที่จ่าย, remaining_balance) ซึ่งคิดทีละรายการ - ยอดเงินดูได้ที่หน้าทรัพย์ (ลิงก์ของแถว)
     *
     * @return array<int, object{cnt: int, since: string}>
     */
    private static function overdueByBooking(array $bookingIds): array
    {
        if (! $bookingIds) {
            return [];
        }

        return DB::table('hr_payment_records')
            ->whereIn('booking_id', $bookingIds)
            ->whereNull('deleted_at')
            ->where('is_hidden', 0)
            ->whereIn('payment_status', ['pending', 'partially_paid'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', today())
            ->groupBy('booking_id')
            ->selectRaw('booking_id, COUNT(*) as cnt, MIN(due_date) as since')
            ->get()
            ->keyBy('booking_id')
            ->all();
    }

    /**
     * ตัวเลขสำหรับชิปแจ้งเตือนบนแถบบน (ทุกหน้า) - cache 5 นาทีต่อคน · ฐานข้อมูลมีปัญหา = null (ไม่แสดงชิป หน้ายังเปิดได้)
     *
     * @return array{needs_talk: int, urgent: int}|null
     */
    public static function alertFor(?string $agentCode): ?array
    {
        if (! $agentCode) {
            return null;
        }

        try {
            return Cache::remember(self::alertKey($agentCode), self::ALERT_CACHE_SECONDS, function () use ($agentCode) {
                $d = self::forManager($agentCode);

                return ['needs_talk' => $d['needs_talk'], 'urgent' => $d['urgent']];
            });
        } catch (\Throwable) {
            return null;
        }
    }

    private static function alertKey(string $agentCode): string
    {
        return 'ag-expiring:'.$agentCode.':'.today()->toDateString();
    }

    private static function query(string $agentCode)
    {
        $today = today();

        return DB::table('hr_bookings as b')
            ->join('hr_properties as p', 'p.id', '=', 'b.property_id')
            ->where('p.manager_agent_code', $agentCode)
            ->whereNull('p.deleted_at')
            ->when(self::hasColumn('hr_properties', 'is_test'), fn ($q) => $q->where(fn ($w) => $w->whereNull('p.is_test')->orWhere('p.is_test', '<>', 1)))
            ->whereNull('b.deleted_at')
            ->whereIn('b.status', self::HOLDING_STATUSES)
            ->whereDate('b.check_out', '>=', $today)
            ->whereDate('b.check_out', '<=', $today->copy()->addMonthsNoOverflow(self::WITHIN_MONTHS));
    }

    /**
     * สัญญาถัดไปของทรัพย์เดียวกันต่อแถว ใน query เดียว = happyest Booking::attachNextContracts()
     * (การจองที่เริ่มหลังวันเริ่มของสัญญานี้ ไม่นับยกเลิก/ปฏิเสธ/ลบ เรียง check_in แล้ว id)
     *
     * @return array<int, object>
     */
    private static function nextContracts($bookings): array
    {
        $targets = $bookings->filter(fn ($b) => $b->property_id && $b->check_in);
        if ($targets->isEmpty()) {
            return [];
        }

        $byProperty = DB::table('hr_bookings')
            ->whereIn('property_id', $targets->pluck('property_id')->unique()->values())
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->whereNotNull('check_in')
            ->orderBy('check_in')->orderBy('id')
            ->get(['id', 'property_id', 'customer_id', 'booking_code', 'check_in', 'status'])
            ->groupBy('property_id');

        $out = [];
        foreach ($targets as $b) {
            $start = Carbon::parse($b->check_in)->toDateString();
            $out[$b->id] = ($byProperty[$b->property_id] ?? collect())
                ->first(fn ($o) => (int) $o->id !== (int) $b->id && Carbon::parse($o->check_in)->toDateString() > $start);
        }

        return $out;
    }

    /**
     * = happyest Booking::renewalNotice(): ผู้เช่าเดิมต่อ / ผู้เช่าเดิมจองต่อแต่ยังไม่ชำระมัดจำ / ผู้เช่าใหม่ต่อ
     *
     * @return array{state: string, label: string, tone: string, code: string, start: Carbon, pending: bool}|null
     */
    private static function renewalNotice(object $booking, ?object $next): ?array
    {
        if (! $next) {
            return null;
        }

        $sameTenant = (int) $next->customer_id === (int) $booking->customer_id;
        $pending = ! in_array($next->status, self::RENEWAL_TENANCY_STATUSES, true);

        [$state, $label, $tone] = match (true) {
            $sameTenant && ! $pending => ['renewed', 'ต่อสัญญาแล้ว', 'success'],
            $sameTenant => ['renewal_pending', 'ต่อสัญญา · รอชำระมัดจำ', 'warning'],
            ! $pending => ['next_tenant', 'มีผู้เช่าใหม่ต่อแล้ว', 'info'],
            default => ['next_tenant', 'มีผู้จองต่อ · รอชำระมัดจำ', 'warning'],
        };

        return ['state' => $state, 'label' => $label, 'tone' => $tone, 'code' => (string) $next->booking_code, 'start' => Carbon::parse($next->check_in), 'pending' => $pending];
    }

    /** = happyest Booking::monthsDaysBetween(): "1 เดือน 12 วัน" / "20 วัน" นับเดือนแบบไม่ล้นเดือน */
    private static function monthsDaysBetween(CarbonInterface $from, CarbonInterface $to): string
    {
        $months = max(0, (int) $from->diffInMonths($to)) + 1;
        while ($months > 0 && $from->copy()->addMonthsNoOverflow($months)->gt($to)) {
            $months--;
        }
        $days = (int) $from->copy()->addMonthsNoOverflow($months)->diffInDays($to);

        if ($months === 0) {
            return "{$days} วัน";
        }

        return $days > 0 ? "{$months} เดือน {$days} วัน" : "{$months} เดือน";
    }

    private static function hasColumn(string $table, string $column): bool
    {
        static $memo = [];
        $key = $table.'.'.$column;
        if (! isset($memo[$key])) {
            $memo[$key] = (bool) Cache::remember('ag-col:'.$key, 600, fn () => Schema::hasColumn($table, $column) ? 1 : 0);
        }

        return $memo[$key];
    }
}
