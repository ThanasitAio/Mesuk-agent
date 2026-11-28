<?php

namespace App\Helpers;

use App\Models\HrBooking;
use App\Models\HrProperty;
use App\Models\HrPropertyMeter;
use App\Models\MeterReading;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ (/meter-portfolio) - หน้าเดียวกับ happyest /meters (มิเตอร์น้ำ/ไฟของฉัน มุมเจ้าของทรัพย์)
 * ของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล (hr_properties.manager_agent_code) เท่านั้น · อ่านอย่างเดียว
 *
 * สำเนาของ happyest App\Services\CustomerMeterService (+ ค่าคงที่/monthLabel() ของ MeterOverviewService
 * + billingBookingsByMonth() ของ UtilityInvoiceBillingRowService) ชื่อฟังก์ชันเดียวกัน กติกาเดียวกันทุกข้อ
 * (กฎ: happyest .claude/rules/customer-meters.md) ต่างเฉพาะ:
 * - ชุดทรัพย์ = manager_agent_code ของผู้บริหารโครงการ แทน "ทรัพย์ที่เป็นเจ้าของ" (OwnerGroup) · ไม่มีฝั่งผู้เช่า
 *   (ผู้บริหารโครงการเห็นแบบเจ้าของทรัพย์: ทุกเดือน + แถบมีผู้เช่า/ว่าง + ค่าเฉลี่ยเทียบเฉพาะผู้เช่าคนเดียวกัน)
 * - hr_properties ในแอปนี้ไม่มี SoftDeletes จึงกรอง deleted_at เอง
 * happyest แก้กติกาเมื่อไร แก้ที่นี่ด้วย แล้วเทียบผลกับของ happyest อีกครั้ง (ดู CLAUDE.md หัวข้อวิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ)
 *
 * ส่วนที่อ่านฐานข้อมูลอยู่ด้านบน ส่วนสร้างข้อมูลแสดงผล (page()/latest()/projects()/เดือน) เป็นฟังก์ชัน pure รับ array คืน array
 */
class MeterPortfolio
{
    // ─────────────── ค่าคงที่ของ happyest MeterOverviewService (ต้องตรงกัน) ───────────────

    public const TYPE_META = [
        'electric' => ['label' => 'ไฟฟ้า', 'icon' => 'bi-lightning-charge-fill'],
        'water' => ['label' => 'น้ำ', 'icon' => 'bi-droplet-fill'],
    ];

    /** ย้อนดูประวัติยูนิตกี่เดือน (หาเดือนที่มีการจดมาเฉลี่ย) */
    public const HISTORY_MONTHS = 6;

    /** ค่าเฉลี่ยของยูนิต = เดือนก่อนหน้าที่มีการจด ล่าสุดไม่เกินกี่เดือน และต้องมีอย่างน้อยกี่เดือนถึงเทียบ */
    public const BASELINE_MONTHS = 3;

    public const MIN_BASELINE_MONTHS = 2;

    /** สูงกว่าค่าเฉลี่ยกี่ % ถึงขึ้น "สูงกว่าปกติ" */
    public const CHANGE_PERCENT = 50;

    /** ส่วนที่เกินต้องถึงกี่หน่วยถึงเตือน - กันเตือนกับตัวเลขเล็ก */
    public const MIN_DELTA = ['electric' => 100, 'water' => 10];

    /** กราฟรายเดือนกี่เดือน */
    public const UNIT_MONTHS = 12;

    private const MONTHS_TH = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

    // ─────────────── ค่าคงที่ของ happyest CustomerMeterService ───────────────

    /** เพดานจำนวนเดือนในตัวเลือกเดือน (กันข้อมูลผิดที่ย้อนไปไกลมาก) */
    public const MAX_MONTHS = 120;

    /** จำนวนเดือนของกราฟจิ๋วบนการ์ดหน้ารายการ */
    public const SPARK_MONTHS = 6;

    private const MONTHS_SHORT = [1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    // ─────────────────────────────── อ่านฐานข้อมูล ───────────────────────────────

    /**
     * ทรัพย์ในหน้ารายการ: ของผู้บริหารโครงการคนนี้ ที่เปิดระบบมิเตอร์ ไม่รวมที่ถูกลบ - ทุกหลังในหน้าเดียว (ไม่แบ่งหน้า)
     * เรียงตามโครงการ (ลำดับเดียวกับ projects(): ชื่อโครงการ ไม่อยู่ในโครงการไว้ท้าย) แล้วตามรหัส · แท็บรายหลังแบ่งหัวข้อตาม group_id
     */
    public static function listQuery(string $agentCode): Builder
    {
        return self::managed(HrProperty::query(), $agentCode)
            ->leftJoin('hr_property_group as pg', function ($j) {
                $j->on('pg.property_group_id', '=', 'hr_properties.property_group_id')->whereNull('pg.deleted_at');
            })
            ->where('hr_properties.is_utility_metering_enabled', true)
            ->orderByRaw('pg.property_group_id IS NULL')
            ->orderBy('pg.property_group_name')
            ->orderBy('hr_properties.property_code')
            ->orderBy('hr_properties.id')
            ->select(['hr_properties.id', 'hr_properties.property_code', 'hr_properties.title', 'pg.property_group_id as group_id', 'pg.property_group_name as group_name']);
    }

    /**
     * โครงการของทรัพย์ในหน้ารายการ (ชิปโครงการ + จำนวนหลังต่อโครงการ ของแท็บรายหลัง, query เดียว) เรียงแบบ listQuery()
     *
     * @return list<array{id: int, name: string, n: int}>
     */
    public static function listGroups(string $agentCode): array
    {
        return self::listQuery($agentCode)->reorder()->toBase()
            ->select([])
            ->selectRaw('COALESCE(pg.property_group_id, 0) AS gid, MAX(pg.property_group_name) AS gname, COUNT(*) AS n')
            ->groupByRaw('COALESCE(pg.property_group_id, 0)')
            ->get()
            ->map(fn ($g) => ['id' => (int) $g->gid, 'name' => self::projectName((int) $g->gid, (string) $g->gname), 'n' => (int) $g->n])
            ->sort(fn ($a, $b) => [$a['id'] === 0, mb_strtolower($a['name'])] <=> [$b['id'] === 0, mb_strtolower($b['name'])])
            ->values()
            ->all();
    }

    /** ชื่อโครงการที่แสดง (กลุ่มอสังหา) · 0 = ไม่อยู่ในโครงการ · ชื่อว่าง = "โครงการ #id" */
    public static function projectName(int $groupId, string $name): string
    {
        $name = trim($name);

        return $groupId === 0 ? 'ไม่อยู่ในโครงการ' : ($name !== '' ? $name : 'โครงการ #'.$groupId);
    }

    /**
     * สิทธิ์ดูมิเตอร์ของทรัพย์หนึ่ง: เป็นผู้บริหารโครงการของทรัพย์นี้ และทรัพย์ยังไม่ถูกลบ - null = ไม่มีสิทธิ์/ไม่มีทรัพย์ (404)
     * role 'owner' = มุมเจ้าของทรัพย์ของ happyest (เห็นทุกเดือน) - ไม่ขึ้นกับการเปิดระบบมิเตอร์ แบบ happyest access()
     *
     * @return array{role: string, unit: array{id: int, code: string, title: string}, bookings: array}|null
     */
    public static function access(string $agentCode, int $propertyId): ?array
    {
        $property = self::managed(HrProperty::query(), $agentCode)
            ->where('hr_properties.id', $propertyId)
            ->first(['hr_properties.id', 'hr_properties.property_code', 'hr_properties.title']);
        if ($property === null) {
            return null;
        }

        return [
            'role' => 'owner',
            'unit' => ['id' => (int) $property->id, 'code' => $property->property_code ?: '#'.$property->id, 'title' => (string) $property->title],
            'bookings' => [],
        ];
    }

    /** มิเตอร์ย่อยของทรัพย์: ids = id ต่อประเภท (รวมที่ปิด ไว้ตั้งชื่อ "มิเตอร์ 1/2") · active = ประเภทที่มีมิเตอร์เปิดอยู่ */
    public static function meters(int $propertyId): array
    {
        $rows = HrPropertyMeter::query()
            ->where('property_id', $propertyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'meter_type', 'is_active']);

        $ids = [];
        $active = [];
        foreach ($rows as $m) {
            $ids[$m->meter_type][] = (int) $m->id;
            if ($m->is_active) {
                $active[$m->meter_type] = true;
            }
        }

        return ['ids' => $ids, 'active' => array_keys($active)];
    }

    /** เดือนที่มีการจดที่ยืนยันแล้ว ['Y-m' => true] (query เดียว) */
    public static function recordedMonths(int $propertyId): array
    {
        return MeterReading::query()
            ->where('property_id', $propertyId)
            ->where('status', 'confirmed')
            ->distinct()
            ->get(['billing_year', 'billing_month'])
            ->mapWithKeys(fn ($r) => [sprintf('%04d-%02d', $r->billing_year, $r->billing_month) => true])
            ->all();
    }

    /**
     * แถวการจดของทรัพย์ในช่วงเดือน (ทุกสถานะ - ไว้รู้ว่าเดือนไหนยังเป็นฉบับร่าง) property_id => [แถว] (query เดียว)
     *
     * @param  int[]  $propertyIds
     */
    public static function readings(array $propertyIds, string $fromYm, string $toYm): array
    {
        if ($propertyIds === []) {
            return [];
        }

        $out = [];
        MeterReading::query()
            ->whereIn('property_id', $propertyIds)
            ->whereRaw('billing_year * 100 + billing_month BETWEEN ? AND ?', [(int) str_replace('-', '', $fromYm), (int) str_replace('-', '', $toYm)])
            ->orderBy('reading_date')
            ->orderBy('id')
            ->get(['id', 'property_id', 'property_meter_id', 'meter_type', 'billing_year', 'billing_month', 'reading_date',
                'previous_reading', 'current_reading', 'units_used', 'status', 'image_path', 'meter_changed'])
            ->each(function (MeterReading $r) use (&$out) {
                $out[(int) $r->property_id][] = [
                    'id' => (int) $r->id,
                    'meter_id' => (int) $r->property_meter_id,
                    'type' => (string) $r->meter_type,
                    'ym' => sprintf('%04d-%02d', $r->billing_year, $r->billing_month),
                    'date' => $r->reading_date?->toDateString(),
                    'prev' => $r->previous_reading !== null ? (float) $r->previous_reading : null,
                    'cur' => (float) $r->current_reading,
                    'units' => (float) $r->units_used,
                    'confirmed' => $r->status === 'confirmed',
                    'image' => (bool) $r->image_path,
                    'changed' => (bool) $r->meter_changed,
                ];
            });

        return $out;
    }

    /**
     * ยูนิตของผู้บริหารโครงการ (ที่เปิดระบบมิเตอร์) พร้อมกลุ่มอสังหา = โครงการ ไว้ทำกราฟหน่วยรวมรายโครงการบนหน้ารายการ
     * = happyest ownedProjectUnits() · ไม่มีกลุ่ม (หรือกลุ่มถูกลบ) = group_id 0
     *
     * @return list<array{id: int, group_id: int, group: string}>
     */
    public static function managerProjectUnits(string $agentCode): array
    {
        return self::managed(HrProperty::query(), $agentCode)
            ->leftJoin('hr_property_group as pg', function ($j) {
                $j->on('pg.property_group_id', '=', 'hr_properties.property_group_id')->whereNull('pg.deleted_at');
            })
            ->where('hr_properties.is_utility_metering_enabled', true)
            ->select(['hr_properties.id', 'pg.property_group_id as group_id', 'pg.property_group_name as group_name'])
            ->toBase()
            ->get()
            ->map(fn ($p) => ['id' => (int) $p->id, 'group_id' => (int) $p->group_id, 'group' => trim((string) $p->group_name)])
            ->all();
    }

    /**
     * ข้อมูลกราฟรายโครงการ (3 query): rows = หน่วยรวมต่อยูนิต/ประเภท/เดือน + มีฉบับร่างไหม · first = เดือนแรกที่ยูนิตเริ่มจด
     * ประเภทนั้น (ทุกเวลา) · active = ยูนิตที่มีมิเตอร์ประเภทนั้นเปิดอยู่ - สองอย่างหลังไว้นับว่าเดือนนั้นควรมีกี่ยูนิต
     *
     * @param  int[]  $propertyIds
     * @return array{rows: list<array{id: int, type: string, ym: string, units: float, draft: bool}>,
     *               first: array<string, array<int, string>>, active: array<string, array<int, true>>}
     */
    public static function projectReadings(array $propertyIds, string $fromYm, string $toYm): array
    {
        $out = ['rows' => [], 'first' => [], 'active' => []];
        if ($propertyIds === []) {
            return $out;
        }

        MeterReading::query()->toBase()
            ->whereIn('property_id', $propertyIds)
            ->whereRaw('billing_year * 100 + billing_month BETWEEN ? AND ?', [(int) str_replace('-', '', $fromYm), (int) str_replace('-', '', $toYm)])
            ->groupBy('property_id', 'meter_type', 'billing_year', 'billing_month')
            ->selectRaw("property_id, meter_type, billing_year, billing_month, SUM(units_used) AS units, SUM(CASE WHEN status = 'confirmed' THEN 0 ELSE 1 END) AS drafts")
            ->get()
            ->each(function ($r) use (&$out) {
                $out['rows'][] = [
                    'id' => (int) $r->property_id,
                    'type' => (string) $r->meter_type,
                    'ym' => sprintf('%04d-%02d', $r->billing_year, $r->billing_month),
                    'units' => (float) $r->units,
                    'draft' => (int) $r->drafts > 0,
                ];
            });

        MeterReading::query()->toBase()
            ->whereIn('property_id', $propertyIds)
            ->groupBy('property_id', 'meter_type')
            ->selectRaw('property_id, meter_type, MIN(billing_year * 100 + billing_month) AS first_ym')
            ->get()
            ->each(function ($r) use (&$out) {
                $out['first'][(string) $r->meter_type][(int) $r->property_id] = substr((string) $r->first_ym, 0, 4).'-'.substr((string) $r->first_ym, 4, 2);
            });

        HrPropertyMeter::query()->toBase()
            ->whereIn('property_id', $propertyIds)
            ->where('is_active', true)
            ->distinct()
            ->get(['property_id', 'meter_type'])
            ->each(function ($m) use (&$out) {
                $out['active'][(string) $m->meter_type][(int) $m->property_id] = true;
            });

        return $out;
    }

    /**
     * สัญญาที่ใบแจ้งหนี้น้ำ/ไฟเรียกเก็บของแต่ละเดือน ของทรัพย์เดียว (query เดียว) - happyest
     * UtilityInvoiceBillingRowService::billingBookingsByMonth() ทุกประการ: สัญญาที่ไม่ถูกยกเลิก/ปฏิเสธ มีลูกค้า เริ่มก่อนสิ้นงวด
     * เลือกตามลำดับ เข้าใช้พื้นที่อยู่ + คาบเกี่ยวงวด > คาบเกี่ยวงวด > อื่นๆ (เท่ากันเอาที่เริ่มล่าสุด - sortBy ของ PHP 8 คงลำดับเดิม)
     *
     * @param  array<string, array{0: int, 1: int}>  $months  'Y-m' => [ปี, เดือน]
     * @return array<string, ?HrBooking> 'Y-m' => สัญญา (null = ไม่มีสัญญาที่เริ่มก่อนสิ้นงวด)
     */
    public static function billingBookingsByMonth(int $propertyId, array $months): array
    {
        if ($months === []) {
            return [];
        }

        $ends = array_map(fn ($ym) => Carbon::create($ym[0], $ym[1], 1)->endOfMonth(), $months);
        $bookings = HrBooking::query()
            ->where('property_id', $propertyId)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->whereNotNull('customer_id')
            ->where('check_in', '<=', max($ends))
            ->orderByDesc('check_in')
            ->orderByDesc('id')
            ->get(['id', 'property_id', 'customer_id', 'status', 'check_in', 'check_out']);

        $result = [];
        foreach ($months as $key => [$year, $month]) {
            $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
            $result[$key] = $bookings
                ->filter(fn ($b) => $b->check_in !== null && $b->check_in->lte($ends[$key]))
                ->values()
                ->sortBy(fn (HrBooking $b) => self::billingPriority($b, $periodStart))
                ->first();
        }

        return $result;
    }

    /** ลำดับการเลือกสัญญาของงวด: 0 = เข้าใช้พื้นที่แล้ว + คาบเกี่ยวงวด · 1 = คาบเกี่ยวงวด · 2 = อื่นๆ */
    private static function billingPriority(HrBooking $booking, Carbon $periodStart): int
    {
        $overlaps = $booking->check_out === null || $booking->check_out->gte($periodStart);

        return match (true) {
            $booking->status === 'checked_in' && $overlaps => 0,
            $overlaps => 1,
            default => 2,
        };
    }

    /** ทรัพย์ของผู้บริหารโครงการคนนี้ที่ยังไม่ถูกลบ (รหัสว่าง = ไม่มีทรัพย์) */
    private static function managed(Builder $query, string $agentCode): Builder
    {
        return $query->whereNull('hr_properties.deleted_at')
            ->when($agentCode === '', fn ($q) => $q->whereRaw('1 = 0'), fn ($q) => $q->where('hr_properties.manager_agent_code', $agentCode));
    }

    // ─────────────────────────────── เดือน (pure) ───────────────────────────────

    /** สัญญาเป็น array ธรรมดา */
    public static function bookingRow(HrBooking $b): array
    {
        return [
            'customer_id' => (int) $b->customer_id,
            'check_in' => $b->check_in?->toDateString(),
            'check_out' => $b->check_out?->toDateString(),
        ];
    }

    /** 'Y-m' => [ปี, เดือน] ตั้งแต่ $fromYm ถึง $toYm เก่า → ใหม่ (ไม่เกิน MAX_MONTHS เดือนล่าสุด) */
    public static function monthRange(string $fromYm, string $toYm): array
    {
        $end = Carbon::createFromFormat('!Y-m', $toYm);
        $start = Carbon::createFromFormat('!Y-m', $fromYm);
        if ($start->gt($end)) {
            return [];
        }
        $floor = $end->copy()->subMonthsNoOverflow(self::MAX_MONTHS - 1);
        if ($start->lt($floor)) {
            $start = $floor;
        }

        $months = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonthNoOverflow()) {
            $months[$m->format('Y-m')] = [$m->year, $m->month];
        }

        return $months;
    }

    /**
     * ผู้เช่าของแต่ละเดือน 'Y-m' => id สมาชิกที่สัญญาคาบเกี่ยวเดือนนั้น · null = ว่าง
     * ใช้ทำแถบมีผู้เช่า/ว่าง (ไม่แสดงชื่อ/รหัสสัญญา) และให้ค่าเฉลี่ยเทียบเฉพาะเดือนของผู้เช่าคนเดียวกัน
     *
     * @param  array<string, ?array>  $billed  'Y-m' => bookingRow() ของ billingBookingsByMonth()
     */
    public static function tenancyMonths(array $billed): array
    {
        $tenancy = [];
        foreach ($billed as $ym => $b) {
            $tenancy[$ym] = $b !== null && ($b['check_out'] === null || $b['check_out'] >= $ym.'-01') ? $b['customer_id'] : null;
        }

        return $tenancy;
    }

    /** UNIT_MONTHS เดือน จบที่เดือนที่ดู เก่า → ใหม่ */
    public static function windowMonths(int $year, int $month): array
    {
        $end = Carbon::create($year, $month, 1);

        return self::monthRange($end->copy()->subMonthsNoOverflow(self::UNIT_MONTHS - 1)->format('Y-m'), $end->format('Y-m'));
    }

    /** "พฤศจิกายน 2569" (happyest MeterOverviewService::monthLabel()) */
    public static function monthLabel(int $year, int $month): string
    {
        return self::MONTHS_TH[$month].' '.($year + 543);
    }

    // ─────────────────────────────── ข้อมูลแสดงผล (pure) ───────────────────────────────

    /**
     * การ์ดหน้ารายการ: เดือนล่าสุดที่เห็นและยืนยันครบแล้ว ต่อประเภท + กราฟจิ๋ว SPARK_MONTHS เดือนที่จบที่เดือนนั้น
     * value = หน่วยดิบไว้เรียง "ใช้มากสุด" บนหน้ารายการ
     *
     * @param  array<string, true>|null  $visible  null = เห็นทุกเดือน (ผู้บริหารโครงการส่ง null เสมอ)
     * @return array<int, array{key: string, label: string, icon: string, units: string, value: float, month: string, spark: list<array>}>
     */
    public static function latest(array $readings, ?array $visible): array
    {
        $grouped = self::group($readings);
        krsort($grouped);
        $out = [];
        foreach (self::TYPE_META as $t => $meta) {
            foreach ($grouped as $ym => $byType) {
                if (($visible !== null && ! isset($visible[$ym])) || ! isset($byType[$t])) {
                    continue;
                }
                $s = self::stat($grouped, $t, $ym);
                if ($s['units'] !== null) {
                    $out[] = ['key' => $t, 'label' => $meta['label'], 'icon' => $meta['icon'],
                        'units' => self::trimNumber(round($s['units'], 2)), 'value' => (float) $s['units'],
                        'month' => self::monthTag($ym), 'spark' => self::spark($grouped, $t, $ym, $visible)];
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * กราฟจิ๋วของการ์ด: SPARK_MONTHS เดือนจบที่ $ym (เดือนล่าสุดที่ยืนยันแล้ว) ความสูงเทียบเดือนที่มากที่สุดในชุด
     * ตัดเดือนต้นชุดที่ยังไม่มีการจด/มองไม่เห็นออก (ยูนิตใหม่ไม่ขึ้นแท่งว่าง 5 แท่ง) · เดือนกลางชุดที่ไม่มีข้อมูล = ขีดเตี้ย
     *
     * @return list<array{state: string, h: float, now: bool, title: string}>
     */
    private static function spark(array $grouped, string $t, string $ym, ?array $visible): array
    {
        $end = Carbon::createFromFormat('!Y-m', $ym);
        $bars = [];
        for ($i = self::SPARK_MONTHS - 1; $i >= 0; $i--) {
            $m = $end->copy()->subMonthsNoOverflow($i)->format('Y-m');
            $seen = $visible === null || isset($visible[$m]);
            $s = $seen && isset($grouped[$m][$t]) ? self::stat($grouped, $t, $m) : null;
            $state = match (true) {
                $s === null => 'none',
                $s['units'] !== null => 'ok',
                default => 'pending',
            };
            if ($bars === [] && $state === 'none') {
                continue;
            }
            $label = self::monthLabel((int) substr($m, 0, 4), (int) substr($m, 5, 2));
            $bars[] = [
                'state' => $state,
                'units' => $state === 'ok' ? (float) $s['units'] : 0.0,
                'now' => $m === $ym,
                'title' => $label.' · '.match ($state) {
                    'ok' => self::trimNumber(round($s['units'], 2)).' หน่วย',
                    'pending' => 'รอยืนยันเลขมิเตอร์',
                    default => 'ยังไม่มีการจด',
                },
            ];
        }
        $max = max(array_column($bars, 'units') ?: [0]);

        return array_map(function ($b) use ($max) {
            // แท่งที่มีหน่วยแต่น้อยมากยังเห็นเป็นแท่ง (ไม่ต่ำกว่า 8%) · 0 หน่วย = ขีดเตี้ยเหมือนเดือนที่ไม่มีข้อมูล
            $b['h'] = $max > 0 && $b['units'] > 0 ? max(8, round($b['units'] / $max * 100, 1)) : 0;
            unset($b['units']);

            return $b;
        }, $bars);
    }

    /**
     * กราฟหน่วยรวมรายโครงการ (หน้ารายการ): 1 โครงการ = 1 การ์ด
     * $type null = ทั้งหมด (ไฟฟ้า + น้ำ คนละกราฟในการ์ดเดียว ไม่บวกรวมกัน เพราะหน่วยต่างกัน) · หรือเฉพาะประเภทที่เลือก
     * UNIT_MONTHS เดือนจบที่เดือนที่ดู · ทุกกราฟเริ่มเดือนเดียวกัน (เดือนแรกที่มีการจดของทุกโครงการ) วางเทียบกันได้
     * - หน่วยของเดือน = ผลรวมของยูนิตที่ยืนยันเลขแล้ว (ยูนิตที่ยังเป็นฉบับร่าง/ยังไม่จด ไม่นับ - กติกาเดียวกับหน้ายูนิต)
     * - ยูนิตที่ควรมีในเดือนนั้น = จดแล้ว หรือมีมิเตอร์เปิดอยู่และเริ่มจดตั้งแต่เดือนนั้นหรือก่อน · นับไม่ครบ = แท่งลาย "จดยังไม่ครบ"
     *   (ยอดรวมของเดือนนั้นยังขาดบางยูนิต จึงไม่ใช้ในค่าเฉลี่ยและการเทียบเดือนก่อน)
     *
     * @param  list<array{id: int, group_id: int, group: string}>  $units  managerProjectUnits()
     * @param  array  $data  projectReadings() ของช่วง windowMonths($year, $month)
     */
    public static function projects(array $units, array $data, ?string $type, int $year, int $month): array
    {
        $rows = [];
        foreach ($data['rows'] as $r) {
            $rows[$r['type']][$r['ym']][$r['id']] = $r;
        }
        $types = array_values(array_filter(array_keys(self::TYPE_META), fn ($t) => ! empty($rows[$t]) || ! empty($data['active'][$t])));
        $type = in_array($type, $types, true) ? $type : null;
        $shown = $type !== null ? [$type] : $types;

        // เดือนต้นช่วงที่ยังไม่มีโครงการไหนจด (ประเภทที่แสดง) ไม่ต้องแสดงเป็นแท่งว่าง
        $full = self::windowMonths($year, $month);
        $trim = function (array $types) use ($full, $rows): array {
            $window = $full;
            foreach (array_keys($window) as $m) {
                if ($m === array_key_last($window) || collect($types)->contains(fn ($t) => isset($rows[$t][$m]))) {
                    break;
                }
                unset($window[$m]);
            }

            return $window;
        };
        $window = $trim($shown);
        $first = array_key_first($window);
        $last = array_key_last($window);
        $allIds = array_column($units, 'id');
        $allWindow = $trim($types);

        $groups = [];
        foreach ($units as $u) {
            $gid = $u['group_id'];
            $groups[$gid]['id'] = $gid;
            $groups[$gid]['name'] = self::projectName($gid, $u['group']);
            $groups[$gid]['ids'][] = $u['id'];
        }
        // โครงการเรียงตามชื่อ · ยูนิตที่ไม่อยู่ในโครงการไว้ท้ายสุด
        usort($groups, fn ($a, $b) => [$a['id'] === 0, mb_strtolower($a['name'])] <=> [$b['id'] === 0, mb_strtolower($b['name'])]);

        return [
            'types' => $types,
            'type' => $type,
            'shown' => $shown,
            'range' => $first === $last ? self::monthTag($last) : self::monthTag($first).' ถึง '.self::monthTag($last),
            'empty' => ! collect($shown)->contains(fn ($t) => ! empty($rows[$t])),
            // ยอดรวมทุกหลังที่ดูแล ทุกประเภท (หัวหน้ารายการ) - กติกาเดียวกับการ์ดโครงการ ไม่ขึ้นกับแท็บประเภทที่เลือก
            'summary' => [
                'units' => count($allIds),
                'types' => array_map(fn ($t) => self::project($allIds, $t, $allWindow, $rows[$t] ?? [], $data['first'][$t] ?? [], $data['active'][$t] ?? []), $types),
            ],
            'items' => array_map(fn ($g) => [
                'id' => $g['id'],
                'name' => $g['name'],
                'units' => count($g['ids']),
                'types' => array_map(fn ($t) => self::project($g['ids'], $t, $window, $rows[$t] ?? [], $data['first'][$t] ?? [], $data['active'][$t] ?? []), $shown),
            ], $groups),
        ];
    }

    /** กราฟ + ตัวเลขเดือนล่าสุดของ 1 โครงการ 1 ประเภท (ดู projects()) · $ids = ยูนิตของโครงการ */
    private static function project(array $ids, string $t, array $window, array $rows, array $first, array $active): array
    {
        $months = [];
        foreach ($window as $m => [$y, $mo]) {
            $x = ['year' => $y, 'month' => $mo, 'expected' => 0, 'done' => 0, 'pending' => 0, 'total' => 0.0];
            foreach ($ids as $id) {
                $r = $rows[$m][$id] ?? null;
                if ($r !== null) {
                    $x['expected']++;
                    if ($r['draft']) {
                        $x['pending']++;
                    } else {
                        $x['done']++;
                        $x['total'] += $r['units'];
                    }
                } elseif (isset($active[$id], $first[$id]) && $first[$id] <= $m) {
                    $x['expected']++;
                }
            }
            $x['state'] = match (true) {
                $x['done'] === 0 => $x['pending'] > 0 ? 'pending' : 'none',
                $x['done'] < $x['expected'] => 'partial',
                default => 'ok',
            };
            $months[$m] = $x;
        }

        $label = self::TYPE_META[$t]['label'];
        $hasMeter = collect($ids)->contains(fn ($id) => isset($active[$id]));
        $base = ['key' => $t, 'label' => $label, 'icon' => self::TYPE_META[$t]['icon']];
        if (! collect($months)->contains(fn ($x) => $x['expected'] > 0)) {
            return $base + ['chart' => null, 'latest' => null,
                'empty' => $hasMeter ? 'ยังไม่มีการจด'.$label.'ในช่วงนี้' : 'ไม่มีมิเตอร์'.$label.'ในโครงการนี้'];
        }

        $recorded = array_filter($months, fn ($x) => $x['done'] > 0);
        $complete = array_filter($months, fn ($x) => $x['state'] === 'ok');
        $top = self::niceTop($recorded ? max(array_column($recorded, 'total')) : 0);
        $avg = count($complete) >= 2 ? array_sum(array_column($complete, 'total')) / count($complete) : null;
        // เดือนที่เน้น + ตัวเลขหัวการ์ด = เดือนล่าสุดที่มีการจด · ถ้าเดือนนั้นจดได้น้อยกว่าเดือนก่อน = ยังจดไม่ครบ ใช้เดือนก่อนแทน (แท่งเดือนนั้นยังแสดงเป็นลาย)
        $recordedKeys = array_keys($recorded);
        $nowYm = $recordedKeys !== [] ? $recordedKeys[count($recordedKeys) - 1] : null;
        $recording = null;
        if ($nowYm !== null && count($recordedKeys) > 1 && $months[$nowYm]['state'] === 'partial'
            && $months[$nowYm]['done'] < $months[$recordedKeys[count($recordedKeys) - 2]]['done']) {
            $recording = ['month' => self::monthTag($nowYm), 'coverage' => 'จดแล้ว '.$months[$nowYm]['done'].' จาก '.$months[$nowYm]['expected'].' หลัง'];
            $nowYm = $recordedKeys[count($recordedKeys) - 2];
        }

        $columns = [];
        $i = 0;
        foreach ($months as $m => $x) {
            $coverage = $x['expected'] > 0
                ? ($x['done'] === $x['expected'] ? 'จดครบ '.$x['expected'].' หลัง' : 'จดแล้ว '.$x['done'].' จาก '.$x['expected'].' หลัง')
                : null;
            $columns[] = [
                'ym' => $m,
                'year_num' => $x['year'],
                'month_num' => $x['month'],
                'label' => self::MONTHS_SHORT[$x['month']],
                'year' => $i++ === 0 || $x['month'] === 1 ? substr((string) ($x['year'] + 543), -2) : null,
                'now' => $m === $nowYm,
                'state' => $x['state'],
                'value' => $x['done'] > 0 ? self::compact($x['total']) : null,
                'h' => $top > 0 && $x['done'] > 0 ? round($x['total'] / $top * 100, 2) : 0,
                'occupied' => null,
                'link' => false,
                'title' => implode(' · ', array_filter([
                    self::monthLabel($x['year'], $x['month']),
                    match (true) {
                        $x['done'] > 0 => 'รวม '.self::trimNumber(round($x['total'], 2)).' หน่วย',
                        $x['pending'] > 0 => 'รอยืนยันเลขมิเตอร์',
                        default => 'ยังไม่มีการจด',
                    },
                    $coverage,
                ])),
            ];
        }

        $latest = null;
        if ($nowYm !== null) {
            $x = $months[$nowYm];
            $keys = array_keys($months);
            $prevYm = $keys[array_search($nowYm, $keys, true) - 1] ?? null;
            $prev = $prevYm !== null ? $months[$prevYm] : null;
            // เทียบเดือนก่อนเฉพาะเมื่อจดครบทั้งสองเดือน (ยอดที่ขาดบางยูนิตจะดูเหมือนใช้ลดลง)
            $change = $x['state'] === 'ok' && $prev !== null && $prev['state'] === 'ok' && $prev['total'] > 0
                ? ($x['total'] - $prev['total']) / $prev['total'] * 100 : null;
            $perUnit = $x['total'] / $x['done'];
            $latest = [
                'month' => self::monthTag($nowYm),
                'units' => self::trimNumber(round($x['total'], 2)),
                'total' => round($x['total'], 2),
                'per_unit' => self::trimNumber(round($perUnit, $perUnit >= 100 ? 0 : 1)),
                'per_unit_value' => round($perUnit, 1),
                'complete' => $x['state'] === 'ok',
                'coverage' => 'จดแล้ว '.$x['done'].' จาก '.$x['expected'].' หลัง',
                'recording' => $recording,
                'step' => $change !== null ? [
                    'dir' => abs($change) < 0.05 ? 'flat' : ($change > 0 ? 'up' : 'down'),
                    'text' => abs($change) < 0.05 ? 'เท่าเดือนก่อน' : ($change > 0 ? '▲ ' : '▼ ').self::pct(abs($change)).' จากเดือนก่อน',
                    'short' => abs($change) < 0.05 ? 'เท่าเดิม' : ($change > 0 ? '▲ ' : '▼ ').self::pct(abs($change)),
                ] : null,
            ];
        }

        return $base + [
            'empty' => null,
            'latest' => $latest,
            'chart' => [
                'key' => $t,
                'label' => $label,
                'icon' => self::TYPE_META[$t]['icon'],
                'bar_label' => 'หน่วยรวมของโครงการ',
                'ticks' => $top > 0 ? [['at' => 100, 'text' => self::compact($top)], ['at' => 50, 'text' => self::compact($top / 2)], ['at' => 0, 'text' => '0']] : [],
                'avg_at' => $avg !== null && $top > 0 ? round($avg / $top * 100, 2) : null,
                'avg_text' => $avg !== null ? 'เฉลี่ย '.count($complete).' เดือนที่จดครบ '.self::trimNumber(round($avg, $avg >= 100 ? 0 : 1)).' หน่วย' : null,
                'has_high' => false,
                'occupancy' => false,
                'columns' => $columns,
            ],
        ];
    }

    /**
     * หน้ามิเตอร์ของทรัพย์หนึ่ง: การ์ดเดือนที่ดู → กราฟ UNIT_MONTHS เดือน → ประวัติการจด
     *
     * @param  array{unit: array, role: string, visible: ?array, tenancy: array, readings: array, meters: array,
     *               type: ?string, year: int, month: int}  $in  readings + tenancy ต้องครอบคลุมย้อนหลัง HISTORY_MONTHS
     *                                                          ก่อนเดือนแรกของกราฟ · role 'owner' = เห็นทุกเดือน + แถบมีผู้เช่า/ว่าง
     */
    public static function page(array $in): array
    {
        $ym = sprintf('%04d-%02d', $in['year'], $in['month']);
        $visible = $in['visible'];
        $sees = fn (string $m) => $visible === null || isset($visible[$m]);
        // ค่าเฉลี่ยเทียบเฉพาะเดือนที่ผู้เช่าคนเดียวกัน (หรือว่างเหมือนกัน) - แบบเดียวกับรายงานแอดมินที่ไม่เทียบข้ามผู้เช่า
        $tenancy = $in['role'] === 'owner' ? $in['tenancy'] : null;
        $same = fn (string $a, string $b) => $tenancy === null || ($tenancy[$a] ?? null) === ($tenancy[$b] ?? null);
        $grouped = self::group($in['readings']);

        // กราฟ: UNIT_MONTHS เดือน · ผู้เช่าเริ่มที่เดือนแรกที่เห็น
        $window = self::windowMonths($in['year'], $in['month']);
        foreach (array_keys($window) as $m) {
            if ($sees($m) || $m === $ym) {
                break;
            }
            unset($window[$m]);
        }

        // ประเภทที่แสดง: มีมิเตอร์เปิดอยู่ หรือมีการจดในเดือนที่เห็นของช่วงนี้
        $types = array_values(array_filter(array_keys(self::TYPE_META), function ($t) use ($in, $grouped, $window, $sees) {
            return in_array($t, $in['meters']['active'], true)
                || collect(array_keys($window))->contains(fn ($m) => $sees($m) && isset($grouped[$m][$t]));
        }));
        $shown = $in['type'] !== null ? array_values(array_intersect($types, [$in['type']])) : $types;

        // เดือนต้นช่วงที่ยังไม่มีการจดเลย (ก่อนเริ่มระบบมิเตอร์) ไม่ต้องแสดงเป็นแท่งว่าง
        foreach (array_keys($window) as $m) {
            if ($m === $ym || ($sees($m) && collect($shown)->contains(fn ($t) => isset($grouped[$m][$t])))) {
                break;
            }
            unset($window[$m]);
        }

        $months = [];
        foreach ($window as $m => [$y, $mo]) {
            $months[$m] = ['year' => $y, 'month' => $mo, 'visible' => $sees($m), 'types' => []];
            foreach ($shown as $t) {
                $months[$m]['types'][$t] = $sees($m) ? self::analyse($grouped, $t, $m, fn (string $p) => $sees($p) && $same($p, $m)) : null;
            }
        }

        $first = array_key_first($months);

        return [
            'month_label' => self::monthLabel($in['year'], $in['month']),
            'range' => $first === $ym ? self::monthTag($ym) : self::monthTag($first).' ถึง '.self::monthTag($ym),
            'types' => $types,
            'empty' => $types === [],
            'cards' => array_map(fn ($t) => self::card($months, $ym, $t, $in['meters']['active']), $shown),
            'charts' => array_map(fn ($t) => self::chart($months, $ym, $t, $tenancy !== null ? array_map(fn ($id) => $id !== null, $tenancy) : null), $shown),
            'logs' => array_map(fn ($t) => self::log($months, $ym, $t, $in['meters']), $shown),
        ];
    }

    /**
     * ตัวเลขของ 1 ประเภท 1 เดือน + ค่าเฉลี่ยของเดือนก่อนหน้า (สูงสุด BASELINE_MONTHS ย้อนดูไม่เกิน HISTORY_MONTHS)
     * $comparable = เดือนก่อนหน้าที่ใช้เฉลี่ยได้ (เห็นได้ + ผู้เช่าคนเดียวกัน)
     */
    private static function analyse(array $grouped, string $t, string $ym, callable $comparable): array
    {
        $s = self::stat($grouped, $t, $ym);
        $values = [];
        $cursor = Carbon::createFromFormat('!Y-m', $ym);
        for ($i = 1; $i <= self::HISTORY_MONTHS && count($values) < self::BASELINE_MONTHS; $i++) {
            $m = $cursor->copy()->subMonthsNoOverflow($i)->format('Y-m');
            if ($comparable($m) && ($units = self::stat($grouped, $t, $m)['units']) !== null) {
                $values[] = $units;
            }
        }
        $baseline = $values ? array_sum($values) / count($values) : null;
        $change = $s['units'] !== null && $baseline !== null && $baseline > 0 ? ($s['units'] - $baseline) / $baseline * 100 : null;
        // "สูงกว่าปกติ" เกณฑ์เดียวกับรายงานแอดมินของ happyest (+50% และเกิน MIN_DELTA หน่วย เทียบอย่างน้อย 2 เดือน)
        $high = $change !== null && count($values) >= self::MIN_BASELINE_MONTHS
            && $change >= self::CHANGE_PERCENT
            && self::MIN_DELTA[$t] <= $s['units'] - $baseline;

        return $s + [
            'baseline' => $baseline,
            'baseline_n' => count($values),
            'change' => $change !== null ? round($change, 1) : null,
            'high' => $high,
            'per_day' => $s['units'] !== null && $s['days'] ? $s['units'] / $s['days'] : null,
        ];
    }

    /** แถวของเดือน/ประเภท: หน่วย = ผลรวมเมื่อยืนยันครบทุกแถว · มีฉบับร่าง = pending · วัน = จากวันที่จดเดือนก่อน */
    private static function stat(array $grouped, string $t, string $ym): array
    {
        $rows = $grouped[$ym][$t] ?? [];
        $pending = $rows !== [] && in_array(false, array_column($rows, 'confirmed'), true);
        $date = $rows !== [] ? max(array_filter(array_column($rows, 'date')) ?: [null]) : null;
        $prevYm = Carbon::createFromFormat('!Y-m', $ym)->subMonthNoOverflow()->format('Y-m');
        $prevRows = $grouped[$prevYm][$t] ?? [];
        $prevDate = $prevRows !== [] ? max(array_filter(array_column($prevRows, 'date')) ?: [null]) : null;
        $days = $date !== null && $prevDate !== null ? (int) round(Carbon::parse($prevDate)->diffInDays(Carbon::parse($date))) : null;
        $units = $rows !== [] && ! $pending ? array_sum(array_column($rows, 'units')) : null;

        return [
            'rows' => $rows,
            'units' => $units,
            'pending' => $pending,
            'date' => $units !== null ? $date : null,
            'days' => $units !== null && $days > 0 ? $days : null,
        ];
    }

    /** การ์ดเดือนที่ดูของ 1 ประเภท */
    private static function card(array $months, string $ym, string $t, array $active): array
    {
        $a = $months[$ym]['types'][$t];
        $keys = array_keys($months);
        $prevYm = $keys[array_search($ym, $keys, true) - 1] ?? null;
        $prev = $prevYm !== null ? ($months[$prevYm]['types'][$t]['units'] ?? null) : null;
        $step = $a['units'] !== null && $prev !== null ? round($a['units'] - $prev, 2) : null;
        $hasMeter = in_array($t, $active, true);

        return [
            'key' => $t,
            'label' => self::TYPE_META[$t]['label'],
            'icon' => self::TYPE_META[$t]['icon'],
            'state' => self::state($a),
            'status' => match (true) {
                $a['high'] => ['icon' => 'bi-exclamation-circle-fill', 'text' => 'สูงกว่าปกติ'],
                $a['units'] !== null => ['icon' => 'bi-check-circle-fill', 'text' => 'จดแล้ว'],
                $a['pending'] => ['icon' => 'bi-hourglass-split', 'text' => 'รอยืนยันเลข'],
                default => ['icon' => 'bi-dash-circle', 'text' => $hasMeter ? 'ยังไม่จด' : 'ไม่มีมิเตอร์'],
            },
            'units' => $a['units'] !== null ? self::trimNumber(round($a['units'], 2)) : null,
            'empty' => match (true) {
                $a['pending'] => 'รอยืนยันเลขมิเตอร์',
                $hasMeter => 'ยังไม่จด',
                default => 'ไม่มีมิเตอร์',
            },
            'step' => $step !== null ? [
                'dir' => abs($step) < 0.01 ? 'flat' : ($step > 0 ? 'up' : 'down'),
                'text' => (abs($step) < 0.01 ? 'เท่าเดือนก่อน' : ($step > 0 ? '▲ ' : '▼ ').self::trimNumber(abs($step)).' หน่วยจากเดือนก่อน'),
            ] : null,
            'baseline' => $a['baseline'] !== null ? self::trimNumber(round($a['baseline'], $a['baseline'] >= 100 ? 0 : 1)) : null,
            'baseline_n' => $a['baseline_n'],
            'change' => $a['change'] !== null ? ['text' => ($a['change'] > 0 ? '+' : '').self::pct($a['change']), 'high' => $a['high']] : null,
            'per_day' => $a['per_day'] !== null ? self::trimNumber(round($a['per_day'], $a['per_day'] >= 100 ? 0 : 1)) : null,
            'date' => self::dateText($a['date'], $a['days']),
            'note' => $a['high']
                ? 'เดือนนี้ใช้มากกว่าค่าเฉลี่ย '.$a['baseline_n'].' เดือนก่อน '.self::pct($a['change']).' ลองตรวจดู'
                    .($t === 'water' ? 'ท่อหรือก๊อกน้ำรั่ว ชักโครกที่น้ำไหลไม่หยุด' : 'เครื่องใช้ไฟฟ้าที่เปิดทิ้งไว้ หรือเครื่องที่กินไฟมากขึ้น')
                    .' หากไม่แน่ใจติดต่อทีมงานได้'
                : null,
        ];
    }

    /** กราฟหน่วยรายเดือนของ 1 ประเภท - เส้นประ = ค่าเฉลี่ยของเดือนที่มีข้อมูล · แถบใต้เดือน = มีผู้เช่า/ว่าง */
    private static function chart(array $months, string $ym, string $t, ?array $occupied): array
    {
        $values = [];
        foreach ($months as $row) {
            if (($row['types'][$t]['units'] ?? null) !== null) {
                $values[] = $row['types'][$t]['units'];
            }
        }
        $top = self::niceTop($values ? max($values) : 0);
        $avg = count($values) >= 2 ? array_sum($values) / count($values) : null;

        $columns = [];
        $i = 0;
        foreach ($months as $m => $row) {
            $a = $row['types'][$t];
            $columns[] = [
                'ym' => $m,
                'year_num' => $row['year'],
                'month_num' => $row['month'],
                'label' => self::MONTHS_SHORT[$row['month']],
                'year' => $i++ === 0 || $row['month'] === 1 ? substr((string) ($row['year'] + 543), -2) : null,
                'now' => $m === $ym,
                'state' => $a === null ? 'hidden' : self::state($a),
                'value' => $a !== null && $a['units'] !== null ? self::compact($a['units']) : null,
                'h' => $top > 0 && $a !== null && $a['units'] !== null ? round($a['units'] / $top * 100, 2) : 0,
                'occupied' => $occupied !== null ? (bool) ($occupied[$m] ?? false) : null,
                'link' => $a !== null && $m !== $ym,
                'title' => implode(' · ', array_filter([
                    self::monthLabel($row['year'], $row['month']),
                    match (true) {
                        $a === null => 'ไม่อยู่ในช่วงสัญญาของคุณ',
                        $a['units'] !== null => self::trimNumber(round($a['units'], 2)).' หน่วย',
                        $a['pending'] => 'รอยืนยันเลขมิเตอร์',
                        default => 'ยังไม่มีการจด',
                    },
                    $a !== null ? self::dateText($a['date'], $a['days']) : null,
                    $a !== null && $a['per_day'] !== null ? self::trimNumber(round($a['per_day'], 1)).' หน่วย/วัน' : null,
                    $a !== null && $a['high'] ? 'สูงกว่าปกติ' : null,
                    $occupied !== null ? (($occupied[$m] ?? false) ? 'มีผู้เช่า' : 'ว่าง') : null,
                ])),
            ];
        }

        return [
            'key' => $t,
            'label' => self::TYPE_META[$t]['label'],
            'icon' => self::TYPE_META[$t]['icon'],
            'ticks' => $top > 0 ? [['at' => 100, 'text' => self::compact($top)], ['at' => 50, 'text' => self::compact($top / 2)], ['at' => 0, 'text' => '0']] : [],
            'avg_at' => $avg !== null && $top > 0 ? round($avg / $top * 100, 2) : null,
            'avg_text' => $avg !== null ? 'เฉลี่ย '.count($values).' เดือน '.self::trimNumber(round($avg, $avg >= 100 ? 0 : 1)).' หน่วย' : null,
            'has_high' => in_array('high', array_column($columns, 'state'), true),
            'occupancy' => $occupied !== null,
            'columns' => $columns,
        ];
    }

    /** ประวัติการจดของ 1 ประเภท ใหม่ → เก่า (เฉพาะเดือนที่เห็น · ข้ามเดือนก่อนเริ่มจด) */
    private static function log(array $months, string $ym, string $t, array $meters): array
    {
        $ids = $meters['ids'][$t] ?? [];
        $hasMeter = in_array($t, $meters['active'], true);
        $started = false;
        $rows = [];
        foreach ($months as $m => $row) {
            $a = $row['types'][$t];
            if ($a === null) {
                continue;
            }
            $started = $started || $a['rows'] !== [];
            if ($a['rows'] === [] && $m !== $ym && (! $started || ! $hasMeter)) {
                continue;
            }
            $rows[] = [
                'ym' => $m,
                'year_num' => $row['year'],
                'month_num' => $row['month'],
                'month' => self::monthLabel($row['year'], $row['month']),
                'now' => $m === $ym,
                'state' => self::state($a),
                'date' => $a['date'] !== null ? self::thaiDateShort($a['date']) : null,
                'days' => $a['days'],
                // เลขมิเตอร์แสดงเมื่อยืนยันครบแล้วเท่านั้น (ฉบับร่างอาจยังแก้)
                'readings' => $a['units'] !== null ? array_map(fn ($r) => [
                    'meter' => count($ids) > 1 && ($n = array_search($r['meter_id'], $ids, true)) !== false ? 'มิเตอร์ '.($n + 1) : null,
                    'prev' => $r['prev'] !== null ? self::fmtMoney($r['prev']) : '-',
                    'cur' => self::fmtMoney($r['cur']),
                    'units' => self::fmtMoney($r['units']),
                    'changed' => $r['changed'],
                    'image_id' => $r['image'] ? $r['id'] : null,
                ], $a['rows']) : [],
                'units' => $a['units'] !== null ? self::fmtMoney($a['units']) : null,
                'empty' => $a['pending'] ? 'รอยืนยัน' : ($hasMeter ? 'ยังไม่จด' : '-'),
                'per_day' => $a['per_day'] !== null ? self::trimNumber(round($a['per_day'], $a['per_day'] >= 100 ? 0 : 1)) : null,
                'change' => $a['change'] !== null ? ($a['change'] > 0 ? '+' : '').self::pct($a['change']) : null,
                'high' => $a['high'],
            ];
        }

        return [
            'key' => $t,
            'label' => self::TYPE_META[$t]['label'],
            'icon' => self::TYPE_META[$t]['icon'],
            'rows' => array_reverse($rows),
        ];
    }

    // ─────────────────────────────── ตัวช่วย ───────────────────────────────

    /** แถว → 'Y-m' => type => [แถว] */
    private static function group(array $readings): array
    {
        $grouped = [];
        foreach ($readings as $r) {
            $grouped[$r['ym']][$r['type']][] = $r;
        }

        return $grouped;
    }

    private static function state(array $a): string
    {
        return match (true) {
            $a['high'] => 'high',
            $a['units'] !== null => 'ok',
            $a['pending'] => 'pending',
            default => 'none',
        };
    }

    /** "ต.ค. 69" จาก 'Y-m' */
    private static function monthTag(string $ym): string
    {
        return self::MONTHS_SHORT[(int) substr($ym, 5, 2)].' '.substr((string) ((int) substr($ym, 0, 4) + 543), -2);
    }

    /** "จด 5 ต.ค. 69 · 30 วัน" */
    private static function dateText(?string $date, ?int $days): ?string
    {
        if ($date === null) {
            return null;
        }

        return 'จด '.self::thaiDateShort($date).($days !== null ? ' · '.$days.' วัน' : '');
    }

    /** ค่าสูงสุดของแกนที่ปัดเป็นเลขสวย (แบบเดียวกับกราฟแอดมิน) */
    private static function niceTop(float $max): float
    {
        if ($max <= 0) {
            return 0;
        }
        $mag = 10 ** floor(log10($max));
        foreach ([1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $f) {
            if ($f * $mag >= $max) {
                return $f * $mag;
            }
        }

        return 10 * $mag;
    }

    private static function compact(float $value): string
    {
        $fmt = fn (float $v, string $suffix) => rtrim(rtrim(number_format($v, 1), '0'), '.').$suffix;

        return match (true) {
            $value >= 1_000_000 => $fmt($value / 1_000_000, 'M'),
            $value >= 10_000 => $fmt($value / 1_000, 'k'),
            default => self::trimNumber(round($value, $value >= 100 ? 0 : 1)),
        };
    }

    private static function trimNumber(float $value): string
    {
        $text = self::fmtMoney($value, $value == floor($value) ? 0 : 2);

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    private static function pct(float $value): string
    {
        $text = number_format(abs($value), abs($value) >= 10 ? 0 : 1);

        return ($value < 0 ? '-' : '').preg_replace('/\.0$/', '', $text).'%';
    }

    /** happyest fmt_money(): ทศนิยม 2 ตำแหน่งเฉพาะเมื่อมีเศษ */
    private static function fmtMoney(mixed $value, int $decimals = 0): string
    {
        $f = (float) $value;
        $rounded = round($f, 2);
        if ($decimals >= 1) {
            return number_format($rounded, $decimals);
        }

        return ($rounded != floor($rounded)) ? number_format($rounded, 2) : number_format((int) round($f));
    }

    /** happyest thai_date_short(): "5 ต.ค. 69" */
    private static function thaiDateShort(string $date): string
    {
        $d = Carbon::parse($date);

        return $d->day.' '.self::MONTHS_SHORT[$d->month].' '.(($d->year + 543) - 2500);
    }
}
