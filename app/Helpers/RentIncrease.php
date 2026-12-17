<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ค่าเช่าที่ขึ้นเพราะ "จองล่วงหน้า" (user 2026-12-14: "สัญญาที่อัพราคาขึ้น 3% ... ให้มองออกว่าราคามันอัพขึ้นเพราะ 2 เดือนก่อนหมดสัญญา")
 *
 * กติกาของ happyest (Property::preLeaseRebookInfo(), BookingCreationService): ช่วง WINDOW_MONTHS เดือนสุดท้ายก่อนสัญญาผู้เช่าปัจจุบันหมด
 * ทรัพย์เปิดให้ลูกค้ารายใดก็ได้ (ผู้เช่าเดิมด้วย) จองรอบถัดไป ราคา = ค่าเช่าเดิม + 3% และเงินประกันคิดจากราคาใหม่
 * การจองนั้นเก็บ original_monthly_rent (ค่าเช่าเดิม) + previous_booking_id (สัญญาเดิม) ไว้
 *
 * ต่อสัญญาของผู้บริหารโครงการ (happyest ManagerRenewalService::markupRate(), user 2026-12-14 "ไปหน้าใบเสนอราคามันไม่ขึ้นให้"):
 * ออกใบตอนสัญญาเดิมเหลือไม่เกิน WINDOW_MONTHS เดือน = ค่าเช่าเดิม +3% (ก่อนหน้านั้น = ค่าเช่าเดิม) - renewalPrice() เป็นสำเนากติกานี้
 * การจองที่ได้จากใบนั้นเก็บ original_monthly_rent แต่ไม่มี previous_booking_id (= ต่อสัญญา ไม่ใช่จองล่วงหน้า)
 * แอดมินต่อสัญญาเองตั้งค่าเช่าในฟอร์มเอง (ไม่บวกอัตโนมัติ)
 *
 * อ่านอย่างเดียว ใช้แสดงผล - ค่าเช่าที่เทียบ = ราคาที่ตกลง (happyest Booking::listedMonthlyRent(): ราคารวมหัก ณ ที่จ่าย = listed_monthly_rent)
 */
class RentIncrease
{
    /** = happyest Property::PRE_LEASE_REBOOK_MARKUP_RATE */
    public const RATE = 0.03;

    /** = happyest Property::PRE_LEASE_REBOOK_WINDOW_MONTHS */
    public const WINDOW_MONTHS = 2;

    /** = happyest PropertyPriceTerms::BASIS_GROSS */
    private const BASIS_GROSS = 'gross';

    /** ประโยคเดียวที่ใช้ทุกหน้า: ทำไมค่าเช่าขึ้น */
    public const RULE = 'จองหรือต่อสัญญาในช่วง 2 เดือนก่อนสัญญาเดิมหมด ค่าเช่า = ค่าเช่าเดิม +3%';

    private static ?bool $supported = null;

    /**
     * การจองที่ค่าเช่าขึ้นจากจองล่วงหน้า (เฉพาะที่ขึ้นจริง) keyed by booking id
     *
     * @param  array<int|string|null>  $ids
     * @return array<int, array{old: float, new: float, diff: float, pct: float, pct_text: string, same_tenant: bool, previous_code: ?string, who: string, chip: string, text: string}>
     */
    public static function forBookings(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === [] || ! self::supported()) {
            return [];
        }

        $columns = ['b.id', 'b.customer_id', 'b.monthly_rent', 'b.original_monthly_rent', 'b.previous_booking_id',
            'pb.booking_code as previous_code', 'pb.customer_id as previous_customer_id'];
        foreach (['listed_monthly_rent', 'rent_wht_basis'] as $col) {
            if (self::hasColumn($col)) {
                $columns[] = 'b.'.$col;
            }
        }

        // การจองต่อสัญญาจากใบที่ +3% ไม่มี previous_booking_id: เลขสัญญาเดิมอยู่ในใบ (pricing.renewal.booking_code)
        if (Schema::hasTable('hr_quotations')) {
            $columns[] = DB::raw('(select q.pricing from hr_quotations q where q.booking_id = b.id order by q.id desc limit 1) as quote_pricing');
        }

        $rows = DB::table('hr_bookings as b')
            ->leftJoin('hr_bookings as pb', 'pb.id', '=', 'b.previous_booking_id')
            ->whereIn('b.id', $ids)
            ->where('b.original_monthly_rent', '>', 0)
            ->get($columns);

        $out = [];
        foreach ($rows as $row) {
            if ($info = self::describe($row)) {
                $out[(int) $row->id] = $info;
            }
        }

        return $out;
    }

    public static function forBooking(int|string|null $id): ?array
    {
        $id = (int) $id;

        return $id > 0 ? (self::forBookings([$id])[$id] ?? null) : null;
    }

    /**
     * ค่าเช่าถ้าผู้บริหารโครงการออกใบต่อสัญญาวันนี้ (= happyest ManagerRenewalService::markupRate()/newRent())
     * + วันแรกที่ค่าเช่าต่อสัญญาขึ้น 3% (= happyest Property::preLeaseRebookOpening(): วันแรกที่วันนั้น + 2 เดือน (ไม่ล้นเดือน) ถึงวันหมดสัญญา)
     *
     * @return array{old: float, new: float, up: bool, opens_at: \Carbon\Carbon, pct_text: string}|null
     */
    public static function renewalPrice(int|string|null $bookingId, mixed $checkOut, ?float $listedRent = null): ?array
    {
        if (! $checkOut) {
            return null;
        }
        $old = $listedRent !== null && $listedRent > 0 ? $listedRent : self::listedRentOf($bookingId);
        if ($old === null) {
            return null;
        }

        $end = \Carbon\Carbon::parse($checkOut)->startOfDay();
        $up = $end->lte(today()->addMonthsNoOverflow(self::WINDOW_MONTHS));
        $opensAt = $end->copy()->subMonthsNoOverflow(self::WINDOW_MONTHS);
        while ($opensAt->copy()->addMonthsNoOverflow(self::WINDOW_MONTHS)->lt($end)) {
            $opensAt->addDay();
        }

        return [
            'old' => $old,
            'new' => round($old * (1 + self::RATE)),
            'up' => $up,
            'opens_at' => $opensAt,
            'pct_text' => rtrim(rtrim(number_format(self::RATE * 100, 1), '0'), '.').'%',
        ];
    }

    /**
     * ราคาจองล่วงหน้า +3% ที่หน้าเว็บ happyest แสดงอยู่ตอนนี้ ของหลายทรัพย์ในครั้งเดียว (user 2026-12-17: "ต้องแสดงราคาที่บวก 3% เหมือนหน้าเว็บ
     * ผู้บริหารโครงการจะได้รู้ว่าราคาบวกแล้วเพราะไม่ไปรีบคุยกับผู้เช่าต่อสัญญาเอง")
     * = happyest Property::preLeaseRebookInfo() (ทรัพย์ "ไม่ว่าง" + latestActiveBooking = การจองไม่ยกเลิกที่ check_out ช้าสุด หมดภายใน
     * WINDOW_MONTHS เดือน) + isEligibleForPreLeaseRebook() (ยังไม่มีการจองอื่นที่ไม่ยกเลิกเริ่มตั้งแต่วันถัดจากสัญญาเดิมหมด) = การ์ดทรัพย์บนเว็บ
     * แสดง new แทนราคาปกติ · ส่งคืนเฉพาะทรัพย์ที่เว็บแสดงราคา +3% อยู่จริง
     *
     * @param  iterable<\App\Models\HrProperty>  $properties  ที่โหลด propertyStatus ไว้แล้ว
     * @return array<int, array{booking_id: int, old: float, new: float, old_deposit: float, new_deposit: float, end: \Carbon\Carbon, days: int, pct_text: string}> keyed by property id
     */
    public static function webPrices(iterable $properties): array
    {
        $props = collect($properties)->filter(fn ($p) => $p->propertyStatus?->slug === 'unavailable')->keyBy('id');
        if ($props->isEmpty()) {
            return [];
        }

        $byProperty = \App\Models\HrBooking::query()
            ->whereIn('property_id', $props->keys())
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('check_out')
            ->get(array_merge(['id', 'property_id', 'check_in', 'check_out', 'monthly_rent'], self::listedColumns()))
            ->groupBy('property_id');

        $today = today();
        $out = [];
        foreach ($byProperty as $pid => $rows) {
            $tenancy = $rows->first();
            if (! $tenancy->check_out) {
                continue;
            }
            $end = \Carbon\Carbon::parse($tenancy->check_out)->startOfDay();
            if ($end->lt($today) || $end->gt($today->copy()->addMonthsNoOverflow(self::WINDOW_MONTHS))) {
                continue;
            }
            $earliest = $end->copy()->addDay()->toDateString();
            $taken = $rows->contains(fn ($b) => $b->id !== $tenancy->id && $b->check_in
                && \Carbon\Carbon::parse($b->check_in)->toDateString() >= $earliest);
            if ($taken) {
                continue;
            }

            $old = self::listedOf($tenancy) ?: (float) $props[$pid]->price_per_month;
            $new = round($old * (1 + self::RATE));
            $pctText = rtrim(rtrim(number_format(self::RATE * 100, 1), '0'), '.').'%';
            $out[(int) $pid] = [
                'booking_id' => (int) $tenancy->id,
                'old' => $old,
                'new' => $new,
                // = happyest Property::depositForRent(): ค่าเช่า x DEPOSIT_MONTHS ปัดเป็นบาท
                'old_deposit' => (float) round($old * PriceTerms::DEPOSIT_MONTHS),
                'new_deposit' => (float) round($new * PriceTerms::DEPOSIT_MONTHS),
                'end' => $end,
                'days' => max(0, (int) $today->diffInDays($end, false)),
                'pct_text' => $pctText,
                // ประโยคเต็ม (คำอธิบายใต้ราคา / title)
                'text' => 'ค่าเช่าเดิม ฿'.number_format($old).' ขึ้น '.$pctText.' เป็น ฿'.number_format($new).' เพราะสัญญาผู้เช่าหมด '.ThaiDate::format($end, 'j M y')
                    .' เหลือไม่ถึง '.self::WINDOW_MONTHS.' เดือนแล้วยังไม่ต่อสัญญา · ผู้เช่าเดิมต่อตอนนี้ก็ +'.$pctText,
            ];
        }

        return $out;
    }

    /** = happyest Booking::listedMonthlyRent() บนแถวที่มี monthly_rent (+ listed_monthly_rent, rent_wht_basis ถ้ามี) */
    public static function listedOf(object $row): float
    {
        return (($row->rent_wht_basis ?? null) === self::BASIS_GROSS && ($row->listed_monthly_rent ?? null) !== null)
            ? (float) $row->listed_monthly_rent
            : (float) ($row->monthly_rent ?? 0);
    }

    /** คอลัมน์ที่ listedOf() ใช้ ที่ตาราง hr_bookings มีจริง (prefix = ชื่อเล่นตาราง เช่น 'b.') */
    public static function listedColumns(string $prefix = ''): array
    {
        $out = [];
        foreach (['listed_monthly_rent', 'rent_wht_basis'] as $col) {
            if (self::hasColumn($col)) {
                $out[] = $prefix.$col;
            }
        }

        return $out;
    }

    private static function listedRentOf(int|string|null $bookingId): ?float
    {
        $columns = ['monthly_rent'];
        foreach (['listed_monthly_rent', 'rent_wht_basis'] as $col) {
            if (self::hasColumn($col)) {
                $columns[] = $col;
            }
        }
        $row = DB::table('hr_bookings')->where('id', (int) $bookingId)->first($columns);
        if (! $row) {
            return null;
        }
        $listed = (($row->rent_wht_basis ?? null) === self::BASIS_GROSS && ($row->listed_monthly_rent ?? null) !== null)
            ? (float) $row->listed_monthly_rent
            : (float) $row->monthly_rent;

        return $listed > 0 ? $listed : null;
    }

    private static function describe(object $row): ?array
    {
        $old = (float) $row->original_monthly_rent;
        $new = (($row->rent_wht_basis ?? null) === self::BASIS_GROSS && ($row->listed_monthly_rent ?? null) !== null)
            ? (float) $row->listed_monthly_rent
            : (float) $row->monthly_rent;
        if ($old <= 0 || $new - $old < 0.01) {
            return null;
        }

        $pct = round(($new / $old - 1) * 100, 1);
        $pctText = rtrim(rtrim(number_format($pct, 1), '0'), '.').'%';
        $quoteRenewal = null;
        if (! $row->previous_booking_id && ! empty($row->quote_pricing)) {
            $pricing = json_decode((string) $row->quote_pricing, true);
            $quoteRenewal = is_array($pricing['renewal'] ?? null) ? $pricing['renewal'] : null;
        }
        $renewal = ! $row->previous_booking_id; // original_monthly_rent ไม่มีสัญญาก่อน = ต่อสัญญาจากใบที่ +3%
        $sameTenant = $renewal || ($row->previous_customer_id !== null && (int) $row->previous_customer_id === (int) $row->customer_id);
        $who = $renewal ? 'ต่อสัญญา' : ($sameTenant ? 'ผู้เช่าเดิมจองต่อเอง' : 'ผู้เช่าใหม่จองล่วงหน้า');
        $prevCode = $row->previous_code ?: ($quoteRenewal['booking_code'] ?? null);
        $prev = $prevCode ? ' '.$prevCode : '';

        return [
            'old' => $old,
            'new' => $new,
            'diff' => $new - $old,
            'pct' => $pct,
            'pct_text' => $pctText,
            'same_tenant' => $sameTenant,
            'previous_code' => $prevCode ? (string) $prevCode : null,
            'renewal' => $renewal,
            'who' => $who,
            // ป้ายสั้นข้างค่าเช่า
            'chip' => 'ขึ้น '.$pctText.' · '.($renewal ? 'ต่อ' : 'จอง').'ช่วง '.self::WINDOW_MONTHS.' เดือนก่อนสัญญาเดิมหมด',
            // ประโยคเต็ม
            'text' => 'ค่าเช่าขึ้น '.$pctText.' จาก ฿'.number_format($old).' เป็น ฿'.number_format($new).'/เดือน เพราะ'.$who
                .'ในช่วง '.self::WINDOW_MONTHS.' เดือนก่อนสัญญาเดิม'.$prev.' หมด ('.($renewal ? 'ต่อสัญญาในช่วงนี้' : 'ราคาจองล่วงหน้า').' = ค่าเช่าเดิม +3%)',
        ];
    }

    private static function supported(): bool
    {
        return self::$supported ??= self::hasColumn('original_monthly_rent') && self::hasColumn('previous_booking_id');
    }

    private static function hasColumn(string $column): bool
    {
        static $cache = [];

        return $cache[$column] ??= Schema::hasColumn('hr_bookings', $column);
    }
}
