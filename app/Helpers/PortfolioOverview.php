<?php

namespace App\Helpers;

use App\Models\HrBooking;
use App\Models\HrProperty;
use App\Models\HrPropertyStatus;
use App\Models\HrPropertyType;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * วิเคราะห์พอร์ตทรัพย์ของผู้บริหารโครงการ (/portfolio) - หน้าเดียวกับ happyest /host/portfolio ของเจ้าของทรัพย์ (CEO #228)
 * ต่างแค่ชุดทรัพย์: ทรัพย์ที่ประกาศอยู่ซึ่ง manager_agent_code = ผู้บริหารโครงการคนนี้ (ไม่ถูกลบ ไม่ใช่ทรัพย์ทดสอบ)
 *
 * ตัวเลขทุกจุดต้องเท่ากับ happyest PropertyOverviewService::build() ของทรัพย์ชุดเดียวกัน แอปนี้เรียกโค้ด happyest ไม่ได้
 * (คนละแอป และห้ามแก้ happyest) จึงคัดลอกกฎมาเฉพาะส่วนที่หน้าเจ้าของทรัพย์ใช้ ชื่อฟังก์ชัน/ลำดับเงื่อนไขตรงกับต้นทางทุกตัว:
 *   happyest app/Services/PropertyOverviewService.php: availability() closedEarly() followAreaStatus() row() poolOf()
 *     rateKnown() rateSqm() ratePct() pools() kpis() forecast() occupancyTrend() dataStartMonth() breakdowns() groupKey()
 *     barPart() statusCounts() leaseRunway() isSoon() isUpcoming() upcomingWindow() upcomingLabel() niceTop() rangeOf()
 *   happyest PropertyVacancyService::stayVacantSince() · PropertyStatsService::forProperties()/ready() · Property::loadRows() คอลัมน์
 * happyest เปลี่ยนกฎในไฟล์เหล่านั้น (กฎ: happyest .claude/rules/property-overview.md + owner-portfolio.md) = แก้ที่นี่ตาม
 * วิธีเทียบ: รัน build() ของทั้งสองแอปกับทรัพย์ชุดเดียวกัน (manager_agent_code เดียวกัน) แล้วเทียบ rows/kpis/forecast/trend/breakdowns
 * ไม่คิดส่วนที่หน้านี้ไม่แสดง (ราคาตลาด ข้อสังเกต ตารางรายเดือนย้อนหลัง Excel)
 */
class PortfolioOverview
{
    /** slug ของประเภท "ที่ดิน" (hr_property_types) - ที่ดินไม่นับในอัตราหลัก */
    public const LAND_TYPE_SLUG = 'land';

    /** จำนวนเดือนของกราฟทรัพย์ว่าง (นับเดือนนี้เป็นเดือนแรก) */
    public const FORECAST_MONTHS = 12;

    /** "จะว่างเร็วๆ นี้" = เริ่มเช่าได้ภายในกี่วัน */
    public const SOON_DAYS = 90;

    /** ช่วงในเดือน [ตั้งแต่วันที่, ถึงวันที่ (31 = สิ้นเดือน), ชื่อ] */
    public const RANGES = [
        [1, 10, 'ต้นเดือน'],
        [11, 20, 'กลางเดือน'],
        [21, 31, 'ปลายเดือน'],
    ];

    /** ทรัพย์ที่ยังไม่ได้ตั้งสถานะพื้นที่ (ไม่ใช่สถานะของระบบ - เป็นช่องว่าง) */
    public const STATUS_NONE = ['slug' => 'none', 'name' => 'ไม่ระบุสถานะ', 'color' => '#6c757d', 'icon' => 'bi-dash-circle'];

    /** จำนวนเดือนของช่วง "จะว่าง": เริ่มวันที่ 1 ของเดือนหน้า */
    public const UPCOMING_MONTHS = 4;

    /** กลุ่มการนับอัตรา (poolOf) */
    public const POOLS = ['core', 'deposit', 'project'];

    /** ค่าเช่า/ตร.ม. ที่ใช้คิดค่าเฉลี่ยได้ (ค่าเช่า ฿1 = ราคาทดลอง/ไม่จริง) */
    private const MIN_REAL_RENT = 100;

    /** hr_bookings.status (happyest Booking::STATUS_*) */
    private const ST_PENDING = 'pending';

    private const ST_CHECKED_IN = 'checked_in';

    private const ST_CHECKED_OUT = 'checked_out';

    private const ST_COMPLETED = 'completed';

    /** happyest Booking::AREA_HOLDING_STATUSES - การจองที่ยังครองพื้นที่ */
    private const AREA_HOLDING = ['pending', 'deposit_confirmed', 'confirmed', 'checked_in'];

    /** happyest PropertyVacancyService::STAY_ENDED - ใช้พื้นที่จริงแล้วจบ */
    private const STAY_ENDED = ['checked_out', 'completed'];

    private const STATS_TABLE = 'hr_property_daily_stats';

    private const THAI_MONTHS = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
        'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

    private const THAI_MONTHS_SHORT = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    // ───────────────────────── โหลดข้อมูล ─────────────────────────

    /**
     * ทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล: ประกาศอยู่ (status published - แบบที่ happyest นับทุกหน้า รวมที่ไม่แสดงบนเว็บ)
     * ไม่ถูกลบ ไม่ใช่ทรัพย์ทดสอบ (is_test) · คอลัมน์ชุดเดียวกับ happyest loadRows() · เรียงรหัสทรัพย์แบบเดียวกัน
     */
    public static function managerProperties(string $agentCode): Collection
    {
        $columns = ['id', 'property_code', 'title', 'slug', 'property_type_id', 'property_group_id', 'province', 'district',
            'area_sqm', 'price_per_month', 'property_status_id', 'move_in_available_date', 'published_at', 'created_at'];
        if (self::hasColumn('hr_properties', 'show_on_website')) {
            $columns[] = 'show_on_website';
        }

        return self::managerQuery($agentCode)
            ->where('status', 'published')
            ->when(self::hasColumn('hr_properties', 'is_test'), fn ($q) => $q->where(fn ($w) => $w->whereNull('is_test')->orWhere('is_test', '<>', 1)))
            ->orderBy('property_code')
            ->get($columns);
    }

    /** ทรัพย์ทุกหลังของผู้บริหารคนนี้ที่ยังไม่ถูกลบ (หน้าว่าง: มีทรัพย์ที่ยังไม่ประกาศไหม) */
    public static function managerQuery(string $agentCode): \Illuminate\Database\Eloquent\Builder
    {
        return HrProperty::query()->whereNull('deleted_at')->where('manager_agent_code', $agentCode);
    }

    /**
     * การจองของทรัพย์ชุดนี้ที่ไม่ใช่ยกเลิก/ปฏิเสธ (query เดียว) - happyest bookingsFor()
     *
     * @return Collection<int, Collection<int, HrBooking>> keyed by property id
     */
    public static function bookingsFor(array $propertyIds): Collection
    {
        if (! $propertyIds) {
            return collect();
        }

        $columns = ['id', 'property_id', 'booking_code', 'status', 'check_in', 'check_out', 'updated_at'];
        if (self::supportsAreaRelease()) {
            $columns[] = 'area_released_at';
        }

        return HrBooking::query()
            ->whereIn('property_id', $propertyIds)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->whereNotNull('check_in')
            ->whereNotNull('check_out')
            ->orderBy('check_in')
            ->get($columns)
            ->groupBy('property_id');
    }

    /**
     * "ไม่มีผู้เช่าใช้พื้นที่ตั้งแต่" ของหลายทรัพย์ (happyest PropertyVacancyService::stayVacantSince()) - ใช้คิด "ว่างมาแล้วกี่วัน"
     * มีผู้เช่าใช้พื้นที่อยู่ตอนนี้ = null · การจองทุกสถานะ (รวมยกเลิก/ปฏิเสธ) นับว่าเคยมีผู้เช่า · ไม่เคยมีการจองเลย = นับจากวันประกาศ
     *
     * @return array<int, ?Carbon> property id => วันที่
     */
    public static function stayVacantSince(array $propertyIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $propertyIds))));
        $in = fn (array $list) => implode(',', array_fill(0, count($list), '?'));
        // คืนพื้นที่แล้ว/เสร็จสิ้น: วันออก ≈ ค่าที่น้อยกว่าระหว่างวันสิ้นสุดสัญญากับวันที่เปลี่ยนสถานะ (ออกก่อนครบสัญญา)
        $stayEnd = 'LEAST(DATE(b.check_out), DATE(b.updated_at))';
        $listed = 'COALESCE(p.published_at, p.created_at)';
        $lastStay = 'MAX(CASE WHEN b.status IN ('.$in(self::STAY_ENDED).') THEN '.$stayEnd.' END)';

        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('hr_properties as p')
                ->leftJoin('hr_bookings as b', fn ($j) => $j->on('b.property_id', '=', 'p.id')->whereNull('b.deleted_at'))
                ->whereNull('p.deleted_at')
                ->whereIn('p.id', $chunk)
                ->groupBy('p.id', 'p.published_at', 'p.created_at')
                ->select(['p.id'])
                ->selectRaw('MAX('.$stayEnd.') as last_booking_end')
                ->selectRaw('SUM(CASE WHEN b.status = ? THEN 1 ELSE 0 END) as occupied_now', [self::ST_CHECKED_IN])
                ->selectRaw('COALESCE('.$lastStay.', '.$listed.') as stay_since', self::STAY_ENDED)
                ->get()
                ->each(function ($r) use (&$out) {
                    $since = $r->last_booking_end ?: $r->stay_since;
                    $out[(int) $r->id] = (int) $r->occupied_now > 0 || ! $since ? null : Carbon::parse($since);
                });
        }

        return $out;
    }

    /** ตารางสถิติรายวันของประกาศมีแล้วหรือยัง (happyest PropertyStatsService::ready()) */
    public static function statsReady(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        $cached = Cache::get('opf-stats-ready');
        if ($cached !== null) {
            return $ready = (bool) $cached;
        }
        $ready = Schema::hasTable(self::STATS_TABLE);
        Cache::put('opf-stats-ready', $ready, $ready ? 3600 : 60);

        return $ready;
    }

    /**
     * คนเห็นประกาศ/ติดต่อ ย้อนหลัง $days วัน (happyest PropertyStatsService::forProperties()) - ไม่มีแถว = 0 · ตารางยังไม่มี = []
     *
     * @return array<int, array{views: int, contacts: int}>
     */
    public static function statsFor(array $propertyIds, int $days = 30): array
    {
        $propertyIds = array_values(array_unique(array_map('intval', array_filter($propertyIds))));
        if (! $propertyIds || ! self::statsReady()) {
            return [];
        }

        $stats = array_fill_keys($propertyIds, ['views' => 0, 'contacts' => 0]);
        DB::table(self::STATS_TABLE)
            ->whereIn('property_id', $propertyIds)
            ->where('stat_date', '>=', now()->subDays(max(1, $days) - 1)->toDateString())
            ->groupBy('property_id')
            ->selectRaw('property_id, SUM(views) as views, SUM(contacts) as contacts')
            ->get()
            ->each(function ($row) use (&$stats) {
                $stats[(int) $row->property_id] = ['views' => (int) $row->views, 'contacts' => (int) $row->contacts];
            });

        return $stats;
    }

    // ───────────────────────── ประกอบหน้า ─────────────────────────

    /**
     * ทุกส่วนที่หน้านี้ใช้ (happyest build() ที่หน้าเจ้าของทรัพย์อ่าน): rows = ทรัพย์หลัก · all_rows = ทุกหลัง
     *
     * @param  array<int, ?Carbon>  $vacantSince  property id => ไม่มีผู้เช่าใช้พื้นที่ตั้งแต่ (stayVacantSince)
     * @param  array<int, array{views: int, contacts: int}>  $stats  property id => 30 วัน (statsFor)
     */
    public static function build(Collection $properties, Collection $bookings, array $vacantSince, array $stats, ?Carbon $now = null): array
    {
        $now = $now ?? now();
        $today = $now->copy()->startOfDay();
        $released = self::supportsAreaRelease();
        $types = HrPropertyType::query()->get(['id', 'name_th', 'slug', 'icon'])->keyBy('id');
        $statuses = HrPropertyStatus::query()->get(['id', 'name', 'slug', 'color', 'icon'])->keyBy('id');

        $all = [];
        foreach ($properties as $p) {
            $list = ($bookings->get($p->id) ?? collect())->map(fn (HrBooking $b) => [
                'id' => (int) $b->id,
                'code' => $b->booking_code,
                'status' => $b->status,
                'check_in' => $b->check_in->copy(),
                'check_out' => $b->check_out->copy(),
                'released' => $released && $b->status === self::ST_CHECKED_IN && $b->getAttribute('area_released_at') !== null,
            ])->all();
            $all[] = self::row($p, $list, $vacantSince[$p->id] ?? null, $stats[$p->id] ?? null, $types, $statuses, $today);
        }

        // ตัวเลขหลักทั้งหน้า = ทรัพย์หลักเท่านั้น · ที่ดิน/ทรัพย์ฝาก และโครงการในอนาคต อยู่ใน all_rows (ส่วน "ทรัพย์อื่นในพอร์ต")
        $rows = array_values(array_filter($all, fn ($r) => $r['pool'] === 'core'));

        return [
            'generated_at' => $now,
            'today' => $today,
            'rows' => $rows,
            'all_rows' => $all,
            'kpis' => self::kpis($rows, $today, self::pools($all)),
            'forecast' => self::forecast($rows, self::monthKeys($today), $today),
            'trend' => self::occupancyTrend($rows, $bookings, $today),
            'breakdowns' => self::breakdowns($rows, $today),
        ];
    }

    /**
     * วันเริ่มเช่าได้ของทรัพย์หนึ่งหลัง (กฎเดียวของหน้านี้ - happyest availability()) ไม่แตะฐานข้อมูล
     *
     * @param  array<int, array{code?: ?string, status: string, check_in: Carbon, check_out: Carbon, released?: bool}>  $bookings
     * @return array{state: string, available_from: ?Carbon, taken: bool, holder: ?array, current_end: ?Carbon, flags: list<string>}
     */
    public static function availability(array $bookings, ?string $areaSlug, ?Carbon $moveIn, Carbon $today): array
    {
        $today = $today->copy()->startOfDay();
        // + การจองที่ปิด "เสร็จสิ้น" ก่อนครบสัญญา (closedEarly) - ผู้เช่ายังอยู่ถึงวันสิ้นสุดสัญญา (#159)
        $holding = array_values(array_filter($bookings, fn ($b) => self::closedEarly($b, $today)
            || (in_array($b['status'], self::AREA_HOLDING, true)
                && ($b['status'] === self::ST_CHECKED_IN || $b['check_out']->copy()->startOfDay()->gte($today)))));
        usort($holding, fn ($a, $b) => $a['check_in'] <=> $b['check_in']);

        $flags = [];
        if ($areaSlug === 'future_project') {
            $flags[] = 'project';
        }
        $moveIn = $moveIn?->copy()->startOfDay();

        if (! $holding) {
            if (in_array($areaSlug, ['unavailable', 'booked'], true)) {
                $flags[] = 'no_contract';

                return ['state' => 'unknown', 'available_from' => null, 'taken' => false, 'holder' => null, 'current_end' => null, 'flags' => $flags];
            }
            if ($areaSlug === 'future_project' && ! $moveIn) {
                return ['state' => 'project', 'available_from' => null, 'taken' => false, 'holder' => null, 'current_end' => null, 'flags' => $flags];
            }
            $from = $moveIn && $moveIn->gt($today) ? $moveIn : $today;
            if ($from->gt($today)) {
                $flags[] = 'move_in';
            }

            return self::followAreaStatus([
                'state' => $from->gt($today) ? ($areaSlug === 'future_project' ? 'project' : 'preparing') : 'vacant',
                'available_from' => $from, 'taken' => false, 'holder' => null, 'current_end' => null, 'flags' => $flags,
            ], $areaSlug, $today);
        }

        // การจองที่จบช้าสุด = วันเริ่มเช่าได้ · การจองที่ครองวันนี้อยู่ (ถ้ามี) = ผู้เช่าปัจจุบัน
        $last = $holding[0];
        foreach ($holding as $b) {
            if ($b['check_out']->gt($last['check_out'])) {
                $last = $b;
            }
        }
        $current = null;
        foreach ($holding as $b) {
            if ($b['check_in']->copy()->startOfDay()->lte($today)) {
                $current = $b;
            }
        }
        $holder = $current ?? $holding[0];

        $end = $last['check_out']->copy()->startOfDay();
        $from = $end->copy()->addDay();
        if ($from->lt($today)) {
            $from = $today->copy();
        }
        if ($moveIn && $moveIn->gt($from)) {
            $from = $moveIn;
            $flags[] = 'move_in';
        }

        if ($last['status'] === self::ST_CHECKED_IN && $end->lt($today)) {
            $flags[] = 'ended_open';
        }
        if (! empty($last['released'])) {
            $flags[] = 'released';
        }
        if (self::closedEarly($last, $today)) {
            $flags[] = 'closed_early';
        }
        // จอง/ต่อสัญญารอบถัดไปไว้ล่วงหน้าแล้ว = การจองที่จบช้าสุดยังไม่เริ่ม
        if (count($holding) > 1 && $last['check_in']->copy()->startOfDay()->gt($today)) {
            $flags[] = 'next_booked';
        }

        $occupying = $current && $current['status'] === self::ST_CHECKED_IN;
        if ($from->lte($today)) {
            $state = 'vacant';
        } elseif ($occupying || ($current && $current['status'] !== self::ST_PENDING && $current['check_in']->copy()->startOfDay()->lte($today))) {
            $state = 'leased';
        } else {
            $state = 'booked';
        }

        return self::followAreaStatus([
            'state' => $state,
            'available_from' => $from,
            'taken' => $from->gt($today),
            'holder' => [
                'id' => $holder['id'] ?? null,
                'code' => $holder['code'] ?? null,
                'status' => $holder['status'],
                'check_in' => $holder['check_in'],
                'check_out' => $holder['check_out'],
            ],
            'current_end' => $end,
            'flags' => array_values(array_unique($flags)),
        ], $areaSlug, $today);
    }

    /** การจองที่ปิดเป็น "เสร็จสิ้น" ก่อนวันสิ้นสุดสัญญา = ผู้เช่ายังอยู่ถึงวันสิ้นสุดสัญญา (happyest closedEarly(), #159) */
    public static function closedEarly(array $b, Carbon $today): bool
    {
        return $b['status'] === self::ST_COMPLETED && $b['check_out']->copy()->startOfDay()->gte($today->copy()->startOfDay());
    }

    /** สถานะ = สถานะพื้นที่ในระบบ - สัญญาบอกแค่วันเริ่มเช่าได้ (happyest followAreaStatus()) */
    private static function followAreaStatus(array $a, ?string $slug, Carbon $today): array
    {
        $future = $a['available_from'] && $a['available_from']->gt($today);
        if ($slug === 'available') {
            $a['state'] = $future ? 'preparing' : 'vacant';
            $a['taken'] = false;
        } elseif ($slug === 'unavailable' || $slug === 'booked') {
            $open = $a['state'] !== 'unknown' && $future;
            $a['state'] = $open ? ($slug === 'unavailable' ? 'leased' : 'booked') : 'unknown';
            $a['taken'] = $open;
        } elseif ($slug === 'future_project') {
            $a['state'] = 'project';
            $a['taken'] = false;
        }

        return $a;
    }

    /** แถวของทรัพย์หนึ่งหลัง (happyest row() - ไม่มีช่องราคาตลาดของแอดมิน) */
    private static function row(HrProperty $p, array $bookings, ?Carbon $vacantSince, ?array $stat, Collection $types, Collection $statuses, Carbon $today): array
    {
        $status = $statuses->get($p->property_status_id);
        $type = $types->get($p->property_type_id);
        $slug = $status?->slug;
        $moveIn = $p->move_in_available_date ? Carbon::parse($p->move_in_available_date)->startOfDay() : null;
        $a = self::availability($bookings, $slug, $moveIn, $today);
        if ($p->getAttribute('show_on_website') !== null && ! $p->show_on_website) {
            $a['flags'][] = 'hidden_web';
        }

        $sqm = (float) ($p->area_sqm ?: 0);
        $rent = (float) ($p->price_per_month ?: 0);
        $from = $a['available_from'];
        $groupId = (int) ($p->property_group_id ?: 0);
        $days = null;
        if ($a['state'] === 'vacant' && $vacantSince) {
            $days = max(0, (int) $vacantSince->copy()->startOfDay()->diffInDays($today, false));
        }

        $row = [
            'id' => (int) $p->id,
            'code' => (string) $p->property_code,
            'title' => (string) $p->title,
            'slug' => $p->slug,
            'type_id' => (int) $p->property_type_id,
            'type_slug' => $type?->slug,
            'type' => $type?->name_th ?? 'ไม่ระบุประเภท',
            'type_icon' => self::iconClass($type?->icon, 'bi-house'),
            'group_id' => $groupId,
            'province' => trim((string) $p->province) ?: 'ไม่ระบุจังหวัด',
            'district' => trim((string) $p->district) ?: null,
            'sqm' => $sqm > 0 ? $sqm : null,
            'rent' => $rent > 0 ? $rent : null,
            'per_sqm' => ($sqm > 0 && $rent >= self::MIN_REAL_RENT) ? $rent / $sqm : null,
            'area_status' => $status ? ['name' => $status->name, 'slug' => $slug, 'color' => $status->color,
                'icon' => self::iconClass($status->icon, 'bi-circle-fill')] : null,
            'state' => $a['state'],
            'available_from' => $from,
            // ว่างวันนี้ = ยกมา · วันข้างหน้า = เดือนนั้น · วันผ่านไปแล้วแต่สถานะยังไม่ว่าง = ไม่อยู่ในกราฟ
            'month' => $a['state'] === 'vacant' ? 'now' : ($from && $from->gt($today) ? $from->format('Y-m') : null),
            'range' => $from ? self::rangeOf($from) : null,
            'taken' => $a['taken'],
            'holder' => $a['holder'],
            'current_end' => $a['current_end'],
            'flags' => array_values(array_unique($a['flags'])),
            'vacant_since' => $a['state'] === 'vacant' ? $vacantSince : null,
            'vacant_days' => $days,
            'views' => (int) ($stat['views'] ?? 0),
            'contacts' => (int) ($stat['contacts'] ?? 0),
        ];
        $row['pool'] = self::poolOf($row);

        return $row;
    }

    /** กลุ่มการนับ: โครงการในอนาคตก่อน แล้วที่ดิน/ไม่อยู่ในกลุ่มทรัพย์ = ทรัพย์ฝาก ที่เหลือ = ทรัพย์หลัก (happyest poolOf()) */
    public static function poolOf(array $r): string
    {
        if ($r['state'] === 'project') {
            return 'project';
        }
        if (($r['type_slug'] ?? null) === self::LAND_TYPE_SLUG || empty($r['group_id'])) {
            return 'deposit';
        }

        return 'core';
    }

    /** รู้พอจะนับในอัตราการเช่า: ไม่ใช่โครงการในอนาคต และไม่ใช่สถานะที่สัญญาในระบบไม่บอกวันว่าง */
    public static function rateKnown(array $r): bool
    {
        return ! in_array($r['state'], ['unknown', 'project'], true) || $r['taken'];
    }

    /** อัตราการเช่าคิดจากพื้นที่ ตร.ม. (การตลาด #145) - ไม่มีขนาดพื้นที่ = 0 */
    public static function rateSqm(array $r): float
    {
        return max(0.0, (float) ($r['sqm'] ?? 0));
    }

    /** ร้อยละ 1 ตำแหน่ง · ตัวหาร 0 = ไม่มีค่า */
    public static function ratePct(float $part, float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    /**
     * ตัวเลขของแต่ละกลุ่มการนับ (happyest pools()) - อัตราการเช่า = ตร.ม. ที่ไม่ว่าง/จอง ÷ ตร.ม. ของหลังที่รู้สถานะ
     *
     * @return array<string, array{count: int, taken: int, known: int, vacant: int, unknown: int, land: int, sqm: float, rent: float, known_sqm: float, taken_sqm: float, vacant_sqm: float, no_sqm: int, occupancy: ?float}>
     */
    public static function pools(array $rows): array
    {
        $out = [];
        foreach (self::POOLS as $key) {
            $out[$key] = ['count' => 0, 'taken' => 0, 'known' => 0, 'vacant' => 0, 'unknown' => 0, 'land' => 0, 'sqm' => 0.0, 'rent' => 0.0,
                'known_sqm' => 0.0, 'taken_sqm' => 0.0, 'vacant_sqm' => 0.0, 'no_sqm' => 0, 'occupancy' => null];
        }
        foreach ($rows as $r) {
            $p = &$out[$r['pool']];
            $p['count']++;
            $p['sqm'] += $r['sqm'] ?? 0;
            $p['rent'] += $r['rent'] ?? 0;
            $known = self::rateKnown($r);
            $sqm = self::rateSqm($r);
            $p['known'] += $known ? 1 : 0;
            $p['taken'] += $r['taken'] ? 1 : 0;
            $p['vacant'] += $r['state'] === 'vacant' ? 1 : 0;
            $p['unknown'] += $r['state'] === 'unknown' ? 1 : 0;
            $p['land'] += ($r['type_slug'] ?? null) === self::LAND_TYPE_SLUG ? 1 : 0;
            if ($known) {
                $p['known_sqm'] += $sqm;
                $p['taken_sqm'] += $r['taken'] ? $sqm : 0;
                $p['vacant_sqm'] += $r['state'] === 'vacant' ? $sqm : 0;
                $p['no_sqm'] += $sqm > 0 ? 0 : 1;
            }
            unset($p);
        }
        foreach ($out as &$p) {
            $p['occupancy'] = self::ratePct($p['taken_sqm'], $p['known_sqm']);
        }
        unset($p);

        return $out;
    }

    /** ตัวเลขหลักที่หน้านี้แสดง (happyest kpis() ช่องที่หน้าเจ้าของทรัพย์อ่าน) - $rows = ทรัพย์หลักเท่านั้น */
    private static function kpis(array $rows, Carbon $today, array $pools): array
    {
        [$upFrom, $upTo] = self::upcomingWindow($today);

        return [
            'upcoming' => count(array_filter($rows, fn ($r) => self::isUpcoming($r, $today))),
            'upcoming_from' => $upFrom,
            'upcoming_to' => $upTo,
            'total' => count($rows),
            'vacant' => count(array_filter($rows, fn ($r) => $r['state'] === 'vacant')),
            'rentable_sqm' => $pools['core']['known_sqm'],
            'taken_sqm' => $pools['core']['taken_sqm'],
            'pools' => $pools,
            'occupancy' => $pools['core']['occupancy'],
        ];
    }

    /**
     * ทรัพย์ว่างรายเดือน: ยกมา (ว่างอยู่แล้ว) + ว่างเพิ่มในเดือน (แยก 3 ช่วง) - happyest forecast()
     * (หน้าเจ้าของทรัพย์ใช้ช่วง "12 เดือนข้างหน้า" ซึ่ง monthlyReport() ของ happyest คืนผลเท่ากับฟังก์ชันนี้)
     */
    private static function forecast(array $rows, array $months, Carbon $today): array
    {
        $byMonth = array_fill_keys($months, ['new' => 0, 'ranges' => array_fill(0, count(self::RANGES), 0), 'rent' => 0.0, 'sqm' => 0.0]);
        $now = 0;
        $after = 0;
        $afterFirst = null;
        foreach ($rows as $r) {
            if ($r['month'] === null) {
                continue;
            }
            if ($r['month'] === 'now') {
                $now++;

                continue;
            }
            if (! isset($byMonth[$r['month']])) {
                $after++;
                $afterFirst = $afterFirst === null || $r['available_from']->lt($afterFirst) ? $r['available_from'] : $afterFirst;

                continue;
            }
            $byMonth[$r['month']]['new']++;
            $byMonth[$r['month']]['ranges'][$r['range']]++;
        }

        $carried = $now;
        $list = [];
        foreach ($months as $i => $ym) {
            $m = $byMonth[$ym];
            $date = Carbon::createFromFormat('Y-m-d', $ym.'-01');
            $list[] = [
                'ym' => $ym,
                'label' => self::monthLabel($date),
                'long' => self::thaiMonthYear($ym),
                'short' => self::shortMonth($date),
                'carried' => $carried,
                'new' => $m['new'],
                'ranges' => $m['ranges'],
                'total' => $carried + $m['new'],
                'is_current' => $i === 0,
                'is_past' => false,
            ];
            $carried += $m['new'];
        }

        // ความสูงกราฟ: เดือนนี้ = ว่างอยู่แล้ว + ว่างเพิ่ม · เดือนถัดไป = ว่างเพิ่มอย่างเดียว
        $scale = max(1, $list[0]['total'], ...array_map(fn ($m) => $m['new'], $list));

        return [
            'months' => $list,
            'now' => $now,
            'after' => $after,
            'after_from' => $afterFirst,
            'scale' => self::niceTop($scale),
        ];
    }

    /**
     * % พื้นที่ที่มีสัญญา/จองครอบ ณ สิ้นเดือน ย้อนหลังถึง 12 เดือน (ไม่ก่อนเดือนที่ระบบเริ่มมีสัญญา) + วันนี้ + ล่วงหน้า 12 เดือน
     * จุดวันนี้ = การ์ดอัตราการเช่าพอดี (happyest occupancyTrend(), #228)
     */
    private static function occupancyTrend(array $rows, Collection $bookings, Carbon $today): array
    {
        $sqmOf = [];
        $takenOf = [];
        foreach ($rows as $r) {
            if ($r['pool'] === 'core' && self::rateKnown($r) && self::rateSqm($r) > 0) {
                $sqmOf[$r['id']] = self::rateSqm($r);
                $takenOf[$r['id']] = (bool) $r['taken'];
            }
        }
        $ids = array_keys($sqmOf);
        $denominator = count($ids);
        $denominatorSqm = array_sum($sqmOf);
        $spans = [];
        foreach ($ids as $id) {
            foreach ($bookings->get($id) ?? [] as $b) {
                $start = $b->check_in->copy()->startOfDay();
                $end = $b->check_out->copy()->startOfDay();
                if (in_array($b->status, [self::ST_CHECKED_OUT, self::ST_COMPLETED], true) && $b->updated_at && $b->updated_at->copy()->startOfDay()->lt($end)) {
                    $end = $b->updated_at->copy()->startOfDay();
                }
                if ($b->status === self::ST_CHECKED_IN && $end->lt($today)) {
                    $end = $today->copy(); // เข้าใช้พื้นที่แล้วยังไม่ปิด = ยังครองพื้นที่ถึงวันนี้
                }
                // วันนี้ระบบถือว่าหลังนี้ไม่มีผู้เช่า (สถานะว่าง) = สัญญาที่ครอบวันนี้ตัดที่เมื่อวาน
                if (! $takenOf[$id] && $start->lte($today) && $end->gte($today)) {
                    $end = $today->copy()->subDay();
                    if ($end->lt($start)) {
                        continue;
                    }
                }
                $spans[$id][] = [$start, $end];
            }
        }

        $points = [];
        $start = $today->copy()->startOfMonth()->subMonthsNoOverflow(12);
        $dataStart = self::dataStartMonth();
        if ($dataStart && $dataStart->gt($start)) {
            $start = $dataStart->copy()->min($today->copy()->startOfMonth());
        }
        $count = (int) $start->diffInMonths($today->copy()->startOfMonth()) + 1 + 12;
        for ($i = 0; $i < $count; $i++) {
            $month = $start->copy()->addMonthsNoOverflow($i);
            $isNow = $month->isSameMonth($today);
            $at = $isNow ? $today->copy() : $month->copy()->endOfMonth()->startOfDay();
            $occupied = 0;
            $occupiedSqm = 0.0;
            if ($isNow) {
                foreach ($takenOf as $id => $taken) {
                    if ($taken) {
                        $occupied++;
                        $occupiedSqm += $sqmOf[$id];
                    }
                }
            }
            foreach ($isNow ? [] : $spans as $id => $list) {
                foreach ($list as [$s, $e]) {
                    if ($s->lte($at) && $e->gte($at)) {
                        $occupied++;
                        $occupiedSqm += $sqmOf[$id];
                        break;
                    }
                }
            }
            $points[] = [
                'ym' => $month->format('Y-m'),
                'label' => self::shortMonth($month),
                'year' => ($month->year + 543) % 100,
                'at' => $at,
                'occupied' => $occupied,
                'occupied_sqm' => $occupiedSqm,
                'pct' => self::ratePct($occupiedSqm, $denominatorSqm),
                'future' => $at->gt($today),
                'is_now' => $isNow,
            ];
        }

        return ['points' => $points, 'denominator' => $denominator, 'denominator_sqm' => $denominatorSqm, 'data_start' => $dataStart];
    }

    /** เดือนแรกที่มีการจองในระบบ (สร้างหรือนำเข้า รวมที่ถูกลบ) - ก่อนเดือนนี้ไม่มีประวัติสัญญาครบ */
    private static function dataStartMonth(): ?Carbon
    {
        $first = HrBooking::withTrashed()->min('created_at');

        return $first ? Carbon::parse($first)->startOfMonth() : null;
    }

    /** หลังนี้อยู่กลุ่มไหนของแต่ละแท็บ "แยกตาม" (ชื่อกลุ่ม = label ของแถวในกราฟ) - happyest groupKey() */
    public static function groupKey(string $dim, array $r): string
    {
        return match ($dim) {
            'district' => $r['district'] ? $r['district'].' · '.$r['province'] : 'ไม่ระบุเขต · '.$r['province'],
            'province' => $r['province'],
            'type' => $r['type'],
        };
    }

    /** แถบ 4 ส่วนของ "แยกตาม": vacant · soon (90 วัน) · later (ไม่ว่าง/จองนานกว่านั้น) · other - หลังหนึ่งอยู่สีเดียวเสมอ */
    public static function barPart(array $r, Carbon $today): string
    {
        if ($r['state'] === 'vacant') {
            return 'vacant';
        }
        if (self::isSoon($r, $today)) {
            return 'soon';
        }

        return $r['taken'] ? 'later' : 'other';
    }

    /** แยกตามเขต/อำเภอ จังหวัด ประเภท (happyest breakdowns() มิติที่หน้าเจ้าของทรัพย์แสดง) */
    private static function breakdowns(array $rows, Carbon $today): array
    {
        $out = [];
        foreach (['district', 'province', 'type'] as $dim) {
            $groups = [];
            foreach ($rows as $r) {
                $key = self::groupKey($dim, $r);
                if (! isset($groups[$key])) {
                    $groups[$key] = ['label' => $key, 'icon' => $dim === 'type' ? $r['type_icon'] : null, 'total' => 0,
                        'vacant' => 0, 'soon' => 0, 'later' => 0, 'other' => 0, 'taken' => 0, 'known' => 0, 'taken_sqm' => 0.0, 'known_sqm' => 0.0];
                }
                $g = &$groups[$key];
                $g['total']++;
                $g[self::barPart($r, $today)]++;
                // อัตราการเช่าของกลุ่ม = ทรัพย์หลักในกลุ่มนั้นเท่านั้น
                if ($r['pool'] === 'core' && self::rateKnown($r)) {
                    $g['known']++;
                    $g['taken'] += $r['taken'] ? 1 : 0;
                    $g['known_sqm'] += self::rateSqm($r);
                    $g['taken_sqm'] += $r['taken'] ? self::rateSqm($r) : 0;
                }
                unset($g);
            }
            foreach ($groups as &$g) {
                $g['occupancy'] = self::ratePct($g['taken_sqm'], $g['known_sqm']);
            }
            unset($g);
            $groups = array_values($groups);
            // เรียงตามจำนวน "ว่าง" มากไปน้อย - เท่ากันดูที่จะพร้อมใน 90 วัน แล้วจำนวนทั้งหมด
            usort($groups, fn ($a, $b) => [$b['vacant'], $b['soon'], $b['total'], $a['label']] <=> [$a['vacant'], $a['soon'], $a['total'], $b['label']]);
            $out[$dim] = [
                'rows' => $groups,
                'max' => max(1, ...array_map(fn ($g) => $g['total'], $groups ?: [['total' => 1]])),
            ];
        }

        return $out;
    }

    /**
     * จำนวนทรัพย์ต่อสถานะพื้นที่ในระบบ - ครบทุกสถานะตามลำดับ id + "ไม่ระบุสถานะ" เมื่อมี (happyest statusCounts())
     */
    public static function statusCounts(array $rows, Collection $statuses): array
    {
        $out = [];
        foreach ($statuses as $st) {
            $out[$st->slug] = ['slug' => $st->slug, 'name' => $st->name, 'color' => $st->color ?: self::STATUS_NONE['color'],
                'icon' => self::iconClass($st->icon, 'bi-circle-fill'), 'count' => 0];
        }
        foreach ($rows as $r) {
            $slug = $r['area_status']['slug'] ?? null;
            if ($slug === null || ! isset($out[$slug])) {
                $out['none'] ??= self::STATUS_NONE + ['count' => 0];
                $out['none']['count']++;

                continue;
            }
            $out[$slug]['count']++;
        }

        return $out;
    }

    /**
     * อายุสัญญาเช่าคงเหลือเฉลี่ย (WALE) ของทรัพย์หลักที่ไม่ว่าง/จอง ถ่วงด้วย ตร.ม. (happyest leaseRunway())
     *
     * @return array{months: ?float, count: int, renewed: int, sqm: float}
     */
    public static function leaseRunway(array $rows, Carbon $today): array
    {
        $today = $today->copy()->startOfDay();
        $taken = array_values(array_filter($rows, fn ($r) => ($r['pool'] ?? null) === 'core' && $r['taken'] && $r['available_from']));
        $left = [];
        $weighted = 0.0;
        $sqm = 0.0;
        foreach ($taken as $r) {
            $months = max(0, (int) $today->diffInDays($r['available_from'], false)) / 30.4375;
            $left[] = $months;
            $weighted += $months * self::rateSqm($r);
            $sqm += self::rateSqm($r);
        }

        return [
            'months' => $sqm > 0 ? round($weighted / $sqm, 1) : ($left ? round(array_sum($left) / count($left), 1) : null),
            'count' => count($taken),
            'renewed' => count(array_filter($taken, fn ($r) => in_array('next_booked', $r['flags'], true))),
            'sqm' => $sqm,
        ];
    }

    /** เริ่มเช่าได้ภายใน SOON_DAYS วัน (ไม่นับวันนี้) */
    public static function isSoon(array $r, Carbon $today): bool
    {
        return $r['available_from'] && $r['available_from']->gt($today) && $r['available_from']->lte($today->copy()->addDays(self::SOON_DAYS));
    }

    /** [วันที่ 1 ของเดือนหน้า, สิ้นเดือนที่ UPCOMING_MONTHS] เช่น วันนี้ 28 พ.ย. 69 → 1 ธ.ค. 69 - 31 มี.ค. 70 */
    public static function upcomingWindow(Carbon $today): array
    {
        $from = $today->copy()->startOfMonth()->addMonthNoOverflow();

        return [$from, $from->copy()->addMonthsNoOverflow(self::UPCOMING_MONTHS - 1)->endOfMonth()->startOfDay()];
    }

    /** "1/12/69-31/3/70" */
    public static function upcomingLabel(Carbon $from, Carbon $to): string
    {
        $f = fn (Carbon $d) => $d->day.'/'.$d->month.'/'.(($d->year + 543) % 100);

        return $f($from).'-'.$f($to);
    }

    /** วันเริ่มเช่าได้อยู่ในช่วง upcomingWindow() (นับวันแรกและวันสุดท้าย) */
    public static function isUpcoming(array $r, Carbon $today): bool
    {
        [$from, $to] = self::upcomingWindow($today);

        return $r['available_from'] && $r['available_from']->gte($from) && $r['available_from']->lte($to);
    }

    /** ช่วงในเดือนของวันที่ (0 = ต้นเดือน, 1 = กลางเดือน, 2 = ปลายเดือน) */
    public static function rangeOf(Carbon $date): int
    {
        foreach (self::RANGES as $i => [, $to]) {
            if ($date->day <= $to) {
                return $i;
            }
        }

        return count(self::RANGES) - 1;
    }

    /** ค่าบนสุดของแกนที่อ่านง่าย (5, 10, 20, 25, 50, 100 ...) */
    public static function niceTop(float $max): int
    {
        $max = max(1, $max);
        $pow = 10 ** floor(log10($max));
        foreach ([1, 2, 2.5, 5, 10] as $step) {
            if ($max <= $step * $pow) {
                return (int) max(4, ceil($step * $pow));
            }
        }

        return (int) ceil($max);
    }

    /** "พ.ย. 69" - เดือนย่อ + ปี พ.ศ. 2 หลัก */
    public static function monthLabel(Carbon $date): string
    {
        return self::shortMonth($date).' '.(($date->year + 543) % 100);
    }

    /** "พ.ย." - ชื่อเดือนสั้นไม่มีปี */
    public static function shortMonth(Carbon $date): string
    {
        return self::THAI_MONTHS_SHORT[$date->month - 1];
    }

    /** "25 มี.ค. 69" - แบบ thai_date_short() ของ happyest (ปี พ.ศ. 2 หลัก) */
    public static function thaiDateShort(Carbon|string $date): string
    {
        $d = $date instanceof Carbon ? $date : Carbon::parse($date);

        return $d->day.' '.self::THAI_MONTHS_SHORT[$d->month - 1].' '.(($d->year + 543) - 2500);
    }

    /** "2026-10" → "ตุลาคม 2569" - แบบ thai_month_year() ของ happyest */
    public static function thaiMonthYear(string $yearMonth): string
    {
        [$year, $month] = explode('-', $yearMonth);

        return self::THAI_MONTHS[(int) $month].' '.((int) $year + 543);
    }

    /** ไอคอนจากฐานข้อมูลบางแถวเป็น "bi bi-x" - เหลือชื่อคลาส bi-* ตัวเดียว ไม่งั้นใช้ไอคอนสำรอง */
    private static function iconClass(?string $icon, string $fallback): string
    {
        if ($icon && preg_match('/\bbi-[a-z0-9-]+/', $icon, $m)) {
            return $m[0];
        }

        return $fallback;
    }

    /** Y-m ของเดือนนี้ + 11 เดือนถัดไป */
    private static function monthKeys(Carbon $today, int $count = self::FORECAST_MONTHS): array
    {
        $keys = [];
        $m = $today->copy()->startOfMonth();
        for ($i = 0; $i < $count; $i++) {
            $keys[] = $m->format('Y-m');
            $m->addMonthNoOverflow();
        }

        return $keys;
    }

    /** happyest Booking::supportsAreaRelease() - คอลัมน์ "หาผู้เช่าใหม่" (area_released_at) */
    private static function supportsAreaRelease(): bool
    {
        return self::hasColumn('hr_bookings', 'area_released_at');
    }

    /** ตารางร่วมกับ happyest: คอลัมน์ที่ happyest เพิ่มทีหลังอาจยังไม่มี (ยังไม่กด Migrations) - เช็กครั้งเดียวต่อ 10 นาที */
    private static function hasColumn(string $table, string $column): bool
    {
        static $memo = [];
        $key = $table.'.'.$column;
        if (! isset($memo[$key])) {
            $memo[$key] = (bool) Cache::remember('opf-col:'.$key, 600, fn () => Schema::hasColumn($table, $column) ? 1 : 0);
        }

        return $memo[$key];
    }
}
