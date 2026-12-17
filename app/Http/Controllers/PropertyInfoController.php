<?php

namespace App\Http\Controllers;

use App\Helpers\ManagedAssets;
use App\Helpers\MenuCounts;
use App\Helpers\NextSteps;
use App\Helpers\PortfolioOverview;
use App\Helpers\PriceTerms;
use App\Helpers\RentIncrease;
use App\Models\HrPropertyGroup;
use App\Models\HrPropertyMedia;
use App\Models\HrPropertyStatus;
use App\Models\HrPropertyType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ทรัพย์ (/property-info) - ข้อมูลทั้งหมดของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล ให้ตรวจความถูกต้อง (ผู้ใช้ 2026-12-16)
 * ดูอย่างเดียว: ไม่มีเพิ่ม แก้ไข ลบ · ไม่ถูกต้องให้แจ้งแอดมินนอกระบบ · ข้อมูลและชื่อเรียกตามหน้าทรัพย์ของแอดมิน happyest
 */
class PropertyInfoController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request)
    {
        $agentCode = (string) session('agent_code');
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $id = fn (string $key) => ctype_digit($text($key)) ? (int) $text($key) : null;
        $filters = array_filter([
            'search' => $text('search'),
            'group' => $id('group'),
            'type' => $id('type'),
            'listing' => isset(ManagedAssets::LISTING_STATUSES[$text('listing')]) ? $text('listing') : '',
        ], fn ($v) => $v !== '' && $v !== null);
        $status = $id('status');
        $incomplete = $text('incomplete') === '1';
        $needKey = $text('need');

        // ตัวเลือกในตัวกรอง = เฉพาะที่มีในทรัพย์ของผู้บริหารคนนี้
        $all = ManagedAssets::properties($agentCode)->with(['propertyType', 'propertyGroup', 'owner', 'subleaseOwner', 'meters', 'propertyStatus'])->get();
        $missing = ManagedAssets::missingFields($all);

        // NextSteps รวมเป็นรายทรัพย์ (ป้ายตาใครในแถว + ตัวกรอง ?need=) + ทรัพย์ว่างที่ไม่ได้ประกาศบนเว็บ
        $todo = NextSteps::forManager($agentCode);
        NextSteps::rememberSummary($agentCode, $todo); // ตัวเลขค้างชำระบนหน้าหลักให้ตรงกับหน้านี้
        $unlisted = $all->mapWithKeys(fn ($p) => [$p->id => NextSteps::unlisted($p)])->filter();
        MenuCounts::putProperty($agentCode, array_keys(array_filter($missing)), $unlisted->keys()->all()); // ตัวเลขหลังเมนูทรัพย์ตรงกับหน้านี้ทันที
        $byProperty = NextSteps::byProperty($todo['bookings'], $unlisted->map(fn () => ['unlisted' => 1])->all());
        $propCounts = [];
        foreach ($byProperty as $pid => $o) {
            foreach ($o['needs'] as $k => $n) {
                $propCounts[$k]['properties'][] = $pid;
                $propCounts[$k]['n'] = ($propCounts[$k]['n'] ?? 0) + $n;
                $propCounts[$k]['amount'] = ($propCounts[$k]['amount'] ?? 0) + ($k === 'chase' ? $o['chase'] : 0);
            }
        }
        $need = isset($propCounts[$needKey]) ? $needKey : '';
        $needIds = $need !== '' ? collect($propCounts[$need]['properties'])->sortByDesc(fn ($pid) => $byProperty[$pid]['late'])->values()->all() : [];
        $groups = HrPropertyGroup::whereIn('property_group_id', $all->pluck('property_group_id')->filter()->unique())
            ->orderBy('property_group_name')->pluck('property_group_name', 'property_group_id');
        $types = HrPropertyType::whereIn('id', $all->pluck('property_type_id')->filter()->unique())->pluck('name_th', 'id');

        $scoped = ManagedAssets::properties($agentCode)
            ->when($filters['search'] ?? null, function ($q, $search) {
                $like = ManagedAssets::like($search);
                $q->where(fn ($w) => $w->where('property_code', 'like', $like)->orWhere('title', 'like', $like)
                    ->orWhere('address', 'like', $like)->orWhere('subdistrict', 'like', $like)
                    ->orWhere('district', 'like', $like)->orWhere('province', 'like', $like));
            })
            ->when($filters['group'] ?? null, fn ($q, $v) => $q->where('property_group_id', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('property_type_id', $v))
            ->when($filters['listing'] ?? null, fn ($q, $v) => $q->where('status', $v));

        // ตัวเลขบนแท็บสถานะพื้นที่ และบนปุ่ม "ข้อมูลยังไม่ครบ": นับตามตัวกรองอื่นที่เลือกอยู่
        $incompleteIds = array_keys(array_filter($missing));
        $incompleteCount = (clone $scoped)->when($status, fn ($q, $v) => $q->where('property_status_id', $v))->whereIn('id', $incompleteIds)->count();
        $scoped->when($incomplete, fn ($q) => $q->whereIn('id', $incompleteIds));
        $scoped->when($need !== '', fn ($q) => $q->whereIn('id', $needIds ?: [0]));
        $statusCounts = (clone $scoped)->selectRaw('property_status_id, COUNT(*) AS n')->groupBy('property_status_id')->pluck('n', 'property_status_id');

        $properties = $scoped
            ->when($status, fn ($q, $v) => $q->where('property_status_id', $v))
            ->with(['propertyStatus', 'propertyType', 'propertyGroup', 'owner', 'subleaseOwner', 'primaryImageMedia'])
            ->when($needIds, fn ($q) => $q->orderByRaw('FIELD(id, '.implode(',', array_map('intval', $needIds)).')'))
            ->orderByRaw("COALESCE(property_code, '') = ''")->orderBy('property_code')->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'PropertyInfo',
            action: 'VIEW',
            description: 'ดูรายการทรัพย์ในความดูแล'
        );

        return view('property-info.index', [
            'properties' => $properties,
            'current' => ManagedAssets::currentBookings($properties->pluck('id')->all()),
            // ราคา +3% ที่หน้าเว็บแสดงอยู่ (สัญญาผู้เช่าเหลือไม่ถึง 2 เดือน ยังไม่มีใครจองรอบถัดไป) = การ์ดทรัพย์บนเว็บ happyest
            'webPrices' => RentIncrease::webPrices($properties->getCollection()),
            'areas' => ManagedAssets::areaLabels($properties),
            'statuses' => HrPropertyStatus::query()->orderBy('id')->get(),
            'statusCounts' => $statusCounts,
            'totals' => $all->countBy('property_status_id'),
            'total' => $all->count(),
            'listings' => $all->countBy('status'),
            'groups' => $groups,
            'types' => $types,
            'filters' => $filters,
            'status' => $status,
            'missing' => $missing,
            'incomplete' => $incomplete,
            'incompleteCount' => $incompleteCount,
            'missingTotal' => count($incompleteIds),
            'todo' => $todo,
            'byProperty' => $byProperty,
            'propCounts' => $propCounts,
            'unlisted' => $unlisted,
            'need' => $need,
            // ว่างมาตั้งแต่ (ชุดเดียวกับวิเคราะห์พอร์ตทรัพย์) เฉพาะทรัพย์ในหน้านี้ที่ไม่มีผู้เช่า
            'vacantSince' => PortfolioOverview::stayVacantSince($properties->getCollection()->pluck('id')->all()),
        ]);
    }

    public function show(int $property)
    {
        $property = ManagedAssets::properties((string) session('agent_code'))
            ->with(['propertyStatus', 'propertyType', 'propertyGroup', 'owner', 'subleaseOwner', 'landOwner', 'creatorAgent', 'manager', 'meters'])
            ->findOrFail($property);

        $media = HrPropertyMedia::where('property_id', $property->id)
            ->orderByDesc('is_cover')->orderBy('sort_order')->orderBy('id')->get();

        $bookings = $property->bookings()
            ->with(['customer', 'agent'])
            ->orderByDesc('check_in')->orderByDesc('id')->get();

        // ตาใคร + ทำอะไรต่อ (NextSteps): ผู้เช่าปัจจุบันคิดสด · การจองอื่นของทรัพย์นี้ที่ยังมีเรื่องค้าง (เช่น ยอดค้างของสัญญาที่จบแล้ว) จากชุดเดียวกับหน้ารายการ
        $agentCode = (string) session('agent_code');
        // เก็บถาวร / โครงการในอนาคต = ไม่แสดงผู้เช่าปัจจุบัน (เรื่องค้างของการจองยังขึ้นในแถบ "ตาใคร" ผ่าน $others)
        $hideTenant = ManagedAssets::hidesTenant($property);
        // เก็บถาวร / โครงการในอนาคต = ไม่แสดง "ข้อมูลยังไม่ระบุ" (x-missing ขึ้น "-" แทนป้ายส้ม ทั้งในแถวของ x-info-row และที่อื่นในหน้า)
        $hideMissing = ManagedAssets::hidesMissing($property);
        view()->share('hideMissing', $hideMissing);
        $current = $hideTenant ? null : (ManagedAssets::currentBookings([$property->id])[$property->id] ?? null);
        $todo = null;
        if ($current) {
            $current->setRelation('property', $property);
            $current->load(['paymentRecords', 'invoices']);
            $todo = NextSteps::forBooking($current, $agentCode);
        }
        $todoRows = collect(NextSteps::forManager($agentCode)['bookings'])->filter(fn ($t) => $t['property_id'] === (int) $property->id);
        $others = $todoRows->except([$current?->id ?? 0]);
        // ว่างอยู่: ว่างมานานเท่าไร + คนเห็น/ติดต่อประกาศ 30 วัน (ชุดเดียวกับวิเคราะห์พอร์ตทรัพย์)
        $vacancy = ! $hideTenant && ! $current && $property->propertyStatus?->slug === 'available' ? [
            'since' => PortfolioOverview::stayVacantSince([$property->id])[$property->id] ?? null,
            'stats' => PortfolioOverview::statsFor([$property->id], 30)[$property->id] ?? null,
        ] : null;

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'PropertyInfo',
            action: 'VIEW',
            description: "ดูข้อมูลทรัพย์ {$property->property_code} {$property->title}"
        );

        return view('property-info.show', [
            'property' => $property,
            'area' => ManagedAssets::areaLabels([$property])[$property->id],
            'missing' => ManagedAssets::missingFields([$property])[$property->id],
            'zoning' => ManagedAssets::zoning($property),
            'amenities' => DB::table('hr_property_amenity as pa')->join('hr_amenities as a', 'a.id', '=', 'pa.amenity_id')
                ->where('pa.property_id', $property->id)->orderBy('a.id')->pluck('a.name_th'),
            'images' => $media->where('media_type', 'image')->whereNotNull('file_path')->values(),
            'videos' => $media->whereIn('media_type', ['video', 'embed'])->values(),
            'terms' => PriceTerms::forProperty($property),
            'current' => $current,
            'hideTenant' => $hideTenant,
            'todo' => $todo,
            'others' => $others,
            'todoRows' => $todoRows,
            'vacancy' => $vacancy,
            'bookings' => $bookings,
            'pay' => ManagedAssets::paySummary($bookings->pluck('id')->all()),
            'rentUp' => RentIncrease::forBookings($bookings->pluck('id')->all()),
            'webPrice' => RentIncrease::webPrices([$property])[$property->id] ?? null,
        ]);
    }
}
