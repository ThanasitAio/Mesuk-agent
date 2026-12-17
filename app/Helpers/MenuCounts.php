<?php

namespace App\Helpers;

use App\Models\HrBooking;
use App\Models\HrPaymentRecord;
use App\Models\HrProperty;
use Illuminate\Support\Facades\Cache;

/**
 * ตัวเลขงานค้างหลังเมนู ทรัพย์ / การจอง / แนบสลิป (ผู้ใช้ 2026-12-17 "เพิ่มการแสดงจำนวนที่ต้องเข้ามาดูเพื่อไม่ให้มีค้าง")
 *
 * เรื่องเดียวกันนับที่เมนูเดียว และกดเข้าไปแล้วเห็นจำนวนเดียวกันในหน้า:
 * - แนบสลิป = สัญญาที่มีบิลถึงรอบแล้วยังไม่แนบ/ถูกปฏิเสธ = แถบ "ยังไม่แนบสลิป N อสังหา" ของ /properties
 * - การจอง = ปุ่ม "ต้องจัดการ N" ของ /bookings (?todo=1): เรื่องที่ผู้บริหารต้องทำ (NextSteps who = you) ที่ไม่ได้นับในแนบสลิปแล้ว + ข้อมูลการจองไม่ครบ
 * - ทรัพย์ = ปุ่ม "ข้อมูลทรัพย์ยังไม่ครบ" + "ว่างแต่ไม่ได้ประกาศ" ของ /property-info
 *
 * cache 5 นาทีต่อคน · หน้ารายการคิดสดแล้วเขียนทับ (put*) · แนบ/ยกเลิกสลิป = forgetSlip()
 */
final class MenuCounts
{
    private const CACHE_SECONDS = 300;

    /** @return array{slip: ?array, booking: ?array, property: ?array}  แต่ละเมนู = [n, urgent, title] · null = ไม่มีค้างหรืออ่านไม่ได้ (ไม่แสดงตัวเลข) */
    public static function forMenu(?string $agentCode): array
    {
        $out = ['slip' => null, 'booking' => null, 'property' => null];
        if (! $agentCode) {
            return $out;
        }
        try {
            $slip = self::slip($agentCode);
            if ($slip['bookings']) {
                $out['slip'] = ['n' => count($slip['bookings']), 'urgent' => $slip['overdue'],
                    'title' => 'ยังไม่แนบสลิป '.count($slip['bookings']).' สัญญา'];
            }
            $booking = self::remember('booking', $agentCode, fn () => self::bookingTodo(
                NextSteps::forManager($agentCode), $slip, self::incompleteBookings($agentCode)));
            if ($booking['ids']) {
                $out['booking'] = ['n' => count($booking['ids']), 'urgent' => $booking['urgent'],
                    'title' => 'การจองที่ต้องจัดการ '.count($booking['ids']).' รายการ'];
            }
            $property = self::remember('property', $agentCode, function () use ($agentCode) {
                $all = ManagedAssets::properties($agentCode)->with(['propertyType', 'propertyGroup', 'owner', 'subleaseOwner', 'meters', 'propertyStatus'])->get();

                return self::propertyTodo(array_keys(array_filter(ManagedAssets::missingFields($all))), $all->filter(fn ($p) => NextSteps::unlisted($p))->pluck('id')->all());
            });
            if ($property['n']) {
                $out['property'] = ['n' => $property['n'], 'urgent' => false, 'title' => implode(' · ', array_filter([
                    $property['missing'] ? 'ข้อมูลทรัพย์ยังไม่ครบ '.$property['missing'].' ทรัพย์' : null,
                    $property['unlisted'] ? 'ว่างแต่ไม่ได้ประกาศ '.$property['unlisted'].' ทรัพย์' : null,
                ]))];
            }
        } catch (\Throwable) {
            // ฐานข้อมูล/cache มีปัญหา = ไม่แสดงตัวเลข หน้ายังเปิดได้
        }

        return $out;
    }

    /**
     * บิลที่หน้าแนบสลิปนับว่า "ยังไม่แนบ" ต่อสัญญา: booking id => [payment record id]
     *
     * @return array{bookings: array<int, list<int>>, overdue: bool}
     */
    public static function slip(string $agentCode): array
    {
        return self::remember('slip', $agentCode, function () use ($agentCode) {
            // เฉพาะการจองที่มีบิลรอแนบถึงรอบ (ไม่ต้องโหลดทุกงวดของทุกสัญญา) ที่เหลือ = query เดียวกับ PropertyBillingController::index()
            $ids = HrPaymentRecord::query()->whereIn('payment_status', ['pending', 'failed'])
                ->where(fn ($q) => $q->whereNull('due_date')->orWhere('due_date', '<=', now()->endOfMonth()))
                ->whereIn('booking_id', HrBooking::query()->select('id')
                    ->whereIn('property_id', HrProperty::where('manager_agent_code', $agentCode)->select('id')))
                ->distinct()->pluck('booking_id');

            return self::slipOf(HrProperty::where('manager_agent_code', $agentCode)
                ->whereHas('activeBookings', fn ($q) => $q->whereIn('id', $ids))
                ->with(['propertyStatus', 'activeBookings' => fn ($q) => $q->whereIn('id', $ids), 'activeBookings.paymentRecords', 'activeBookings.invoices'])
                ->get());
        });
    }

    /** กติกาเดียวกับ $slipNeeded ใน properties/index.blade.php · $properties โหลด propertyStatus + activeBookings.paymentRecords/invoices มาแล้ว */
    private static function slipOf(iterable $properties): array
    {
        $until = now()->endOfMonth();
        $bookings = [];
        $overdue = false;
        foreach ($properties as $p) {
            foreach ($p->activeBookings as $b) {
                $eligible = $p->propertyStatus?->slug !== 'available' && $b->status !== 'deposit_confirmed';
                foreach ($b->paymentRecords as $r) {
                    if (in_array($r->slipUiState($b, $eligible, $until), ['needed', 'rejected'], true)) {
                        $bookings[(int) $b->id][] = (int) $r->id;
                        $overdue = $overdue || ($r->due_date && $r->due_date->lt(today()));
                    }
                }
            }
        }

        return ['bookings' => $bookings, 'overdue' => $overdue];
    }

    /**
     * การจองที่ต้องจัดการ = เรื่องของผู้บริหาร (NextSteps who = you) ยกเว้นบิลที่นับในแนบสลิปแล้ว + การจองที่ข้อมูลไม่ครบ
     *
     * @param  array  $todo  NextSteps::forManager()
     * @param  array  $slip  slip()
     * @param  list<int>  $incompleteIds
     * @return array{ids: list<int>, urgent: bool}  เรียงเลยกำหนดนานสุดก่อน
     */
    public static function bookingTodo(array $todo, array $slip, array $incompleteIds): array
    {
        $late = [];
        $urgent = false;
        foreach ($todo['bookings'] as $id => $t) {
            $inSlip = $slip['bookings'][$id] ?? [];
            $needs = collect($t['items'])->reject(fn ($i) => in_array($i['record_id'], $inSlip, true))->pluck('need');
            // สลิปมัดจำถูกปฏิเสธ = แนบใหม่ที่หน้าแนบสลิป
            if (($t['step']['need'] ?? null) && ! ($t['step']['key'] === 'deposit_rejected' && $inSlip)) {
                $needs->push($t['step']['need']);
            }
            $needs = $needs->filter(fn ($n) => NextSteps::NEEDS[$n]['who'] === 'you');
            if ($needs->isNotEmpty()) {
                $late[(int) $id] = $t['late'];
                $urgent = $urgent || $needs->intersect(['rejected', 'chase', 'ended', 'deposit_late'])->isNotEmpty();
            }
        }
        arsort($late);

        return ['ids' => array_values(array_unique([...array_keys($late), ...array_map('intval', $incompleteIds)])), 'urgent' => $urgent];
    }

    /** การจองที่ยังครองพื้นที่และมีช่อง "ยังไม่ระบุ" (กติกาเดียวกับปุ่ม "ข้อมูลการจองยังไม่ครบ") @return list<int> */
    private static function incompleteBookings(string $agentCode): array
    {
        return ManagedAssets::bookings($agentCode)->whereIn('status', ManagedAssets::HOLDING_STATUSES)
            ->with(['customer', 'property.owner', 'property.subleaseOwner'])->get()
            ->filter(fn ($b) => ManagedAssets::missingBookingFields($b))->pluck('id')->all();
    }

    private static function propertyTodo(array $missingIds, array $unlistedIds): array
    {
        return ['n' => count(array_unique([...$missingIds, ...$unlistedIds])), 'missing' => count($missingIds), 'unlisted' => count($unlistedIds)];
    }

    /** หน้าแนบสลิปโหลดครบแล้ว: ตัวเลขบนเมนูตรงกับในหน้าทันที */
    public static function putSlip(string $agentCode, iterable $properties): void
    {
        self::put('slip', $agentCode, self::slipOf($properties));
    }

    public static function putBooking(string $agentCode, array $bookingTodo): void
    {
        self::put('booking', $agentCode, $bookingTodo);
    }

    public static function putProperty(string $agentCode, array $missingIds, array $unlistedIds): void
    {
        self::put('property', $agentCode, self::propertyTodo($missingIds, $unlistedIds));
    }

    /** แนบ/ยกเลิกสลิปแล้ว: ตัวเลขลดทันทีในหน้าถัดไป (ตัวเลขการจองเปลี่ยนตามเฉพาะบิลที่หน้าแนบสลิปไม่ได้นับ จึงล้างคู่กัน) */
    public static function forgetSlip(?string $agentCode): void
    {
        try {
            Cache::forget(self::key('slip', (string) $agentCode));
            Cache::forget(self::key('booking', (string) $agentCode));
        } catch (\Throwable) {
        }
    }

    /** อ่าน/เขียน cache ไม่ได้ = คิดสด */
    private static function remember(string $menu, string $agentCode, \Closure $make): array
    {
        try {
            $cached = Cache::get(self::key($menu, $agentCode));
        } catch (\Throwable) {
            $cached = null;
        }
        if (is_array($cached)) {
            return $cached;
        }
        $value = $make();
        self::put($menu, $agentCode, $value);

        return $value;
    }

    private static function put(string $menu, string $agentCode, array $value): void
    {
        try {
            Cache::put(self::key($menu, $agentCode), $value, self::CACHE_SECONDS);
        } catch (\Throwable) {
        }
    }

    private static function key(string $menu, string $agentCode): string
    {
        return 'ag-menu:'.$menu.':'.$agentCode.':'.today()->toDateString();
    }
}
