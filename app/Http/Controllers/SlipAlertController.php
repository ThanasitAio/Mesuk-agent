<?php

namespace App\Http\Controllers;

use App\Helpers\SlipAlerts;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * ป๊อปอัป "แนบสลิปเข้ามาใหม่" (ผู้เช่า/แอดมินแนบ) (layouts/partials/slip-alerts) ถามที่นี่ทุก 15 วินาทีขณะเปิดหน้าอยู่
 * อ่านอย่างเดียว - การรับทราบเก็บในเบราว์เซอร์ของผู้ใช้ (แยกเครื่อง/เบราว์เซอร์) ไม่ได้เปลี่ยนข้อมูลที่ server
 *
 * history() = หน้าประวัติการแจ้งเตือนสลิป (ปุ่มกระดิ่งบนแถบบน, ผู้ใช้ 2026-12-19: "เพิ่มปุ่มประวัติการแจ้งเตือนสลิปทั้งหมด
 * เผื่อผู้บริหารโครงการ ดูย้อนหลัง ... ดูแล้วเข้าใจง่ายโดยไม่ต้องมาถามแอดมิน") - เหตุการณ์ชุดเดียวกับป๊อปอัป ย้อนหลังตามช่วงที่เลือก
 */
class SlipAlertController extends Controller
{
    private const PER_PAGE = 40;

    /** แท็บ → ชื่อ (แนบสลิป / อนุมัติ = ชนิดเหตุการณ์ · รอตรวจ / ไม่ผ่าน = สลิปที่แนบซึ่งตอนนี้อยู่ในสถานะนั้น) */
    public const TABS = [
        'all' => 'ทั้งหมด',
        'upload' => 'มีคนแนบสลิป',
        'approved' => 'อนุมัติแล้ว',
        'pending' => 'รอทีมงานตรวจ',
        'rejected' => 'ไม่ผ่านการตรวจ',
    ];

    public function index(): JsonResponse
    {
        $alerts = session('agent_is_manager') ? SlipAlerts::forManager((string) session('agent_code')) : [];

        return response()->json(['alerts' => $alerts])
            ->header('Cache-Control', 'no-store');
    }

    public function history(Request $request): View
    {
        if (! session('agent_is_manager')) {
            abort(403, 'หน้านี้สำหรับผู้บริหารโครงการเท่านั้น');
        }

        $range = (int) $request->query('range', (string) SlipAlerts::HISTORY_DEFAULT);
        if (! array_key_exists($range, SlipAlerts::HISTORY_RANGES)) {
            $range = SlipAlerts::HISTORY_DEFAULT;
        }
        $tab = (string) $request->query('tab', 'all');
        if (! array_key_exists($tab, self::TABS)) {
            $tab = 'all';
        }
        $search = trim((string) $request->query('search', ''));

        $events = collect(SlipAlerts::history((string) session('agent_code'), $range));

        // ตัวเลขบนหัวหน้า = ทั้งช่วงที่เลือก (ไม่ขึ้นกับคำค้น/แท็บ)
        $stats = [
            'upload' => $events->where('kind', 'upload')->count(),
            'approved' => $events->where('kind', 'approved')->count(),
            'pending' => $events->where('kind', 'upload')->where('state', 'pending')->count(),
            'rejected' => $events->where('kind', 'upload')->where('state', 'rejected')->count(),
        ];

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $events = $events->filter(fn ($a) => str_contains(
                mb_strtolower(implode(' ', [$a['code'], $a['property'], $a['tenant'], $a['bill'], $a['by']])),
                $needle
            ));
        }

        $match = [
            'all' => fn ($a) => true,
            'upload' => fn ($a) => $a['kind'] === 'upload',
            'approved' => fn ($a) => $a['kind'] === 'approved',
            'pending' => fn ($a) => $a['kind'] === 'upload' && $a['state'] === 'pending',
            'rejected' => fn ($a) => $a['kind'] === 'upload' && $a['state'] === 'rejected',
        ];
        $counts = collect($match)->map(fn ($fn) => $events->filter($fn)->count())->all();

        $tz = config('app.timezone');
        $list = $events->filter($match[$tab])->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator($list->forPage($page, self::PER_PAGE)->values(), $list->count(), self::PER_PAGE, $page, [
            'path' => route('slip-alerts.history'),
            'query' => array_filter([
                'search' => $search,
                'tab' => $tab === 'all' ? null : $tab,
                'range' => $range === SlipAlerts::HISTORY_DEFAULT ? null : (string) $range,
            ], fn ($v) => $v !== null && $v !== ''),
        ]);

        // แบ่งตามวัน (ใหม่สุดก่อน) · จำนวนต่อวัน = ทั้งวันในแท็บนี้ ไม่ใช่เฉพาะหน้านี้
        $dayOf = fn ($a) => Carbon::createFromTimestamp($a['ts'], $tz)->toDateString();
        $dayTotals = $list->countBy($dayOf);
        $days = collect($paginator->items())->groupBy($dayOf);

        return view('slip-alerts.history', [
            'range' => $range,
            'tab' => $tab,
            'search' => $search,
            'stats' => $stats,
            'counts' => $counts,
            'paginator' => $paginator,
            'days' => $days,
            'dayTotals' => $dayTotals,
            'tz' => $tz,
        ]);
    }
}
