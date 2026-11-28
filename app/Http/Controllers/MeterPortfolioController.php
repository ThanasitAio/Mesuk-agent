<?php

namespace App\Http\Controllers;

use App\Helpers\MeterPortfolio;
use App\Models\HrBooking;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ (/meter-portfolio) - หน้าเดียวกับ happyest /meters (CustomerMeterController มุมเจ้าของทรัพย์)
 * ของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล (hr_properties.manager_agent_code) เท่านั้น · อ่านอย่างเดียว · ไม่มีสิทธิ์ = 404
 * ตัวเลขทุกจุดจาก App\Helpers\MeterPortfolio (สำเนา CustomerMeterService) · รูปเลขมิเตอร์ใช้ route meters.image เดิม
 * (ตรวจ manager_agent_code แล้ว) · หน่วยเท่านั้น ยอดเงินอยู่ที่ใบแจ้งหนี้ผู้เช่า
 */
class MeterPortfolioController extends Controller
{
    /** รายการทรัพย์ในความดูแล (แท็บ รายโครงการ | รายหลัง) - มีหลังเดียว = ไปหน้าทรัพย์นั้นเลย */
    public function index(Request $request)
    {
        $agentCode = (string) session('agent_code');
        // แท็บรายหลัง เลือกดูทีละโครงการได้ (?project=id, 0 = ไม่อยู่ในโครงการ) · ค่าที่ไม่อยู่ในรายการ = ทุกโครงการ
        $groups = MeterPortfolio::listGroups($agentCode);
        $asked = $request->query('project');
        $project = is_string($asked) && ctype_digit($asked) && in_array((int) $asked, array_column($groups, 'id'), true) ? (int) $asked : null;

        // ทุกหลังอยู่ในหน้าเดียว ไม่แบ่งหน้า · ชิปโครงการสลับในเบราว์เซอร์ (index.blade ซ่อนโครงการอื่นไว้ก่อน)
        $properties = MeterPortfolio::listQuery($agentCode)->get();
        if ($properties->count() === 1) {
            return redirect()->route('meter-portfolio.show', $properties->first()->id);
        }

        $ids = $properties->pluck('id')->map(fn ($id) => (int) $id)->all();
        $months = MeterPortfolio::windowMonths(now()->year, now()->month);
        $readings = MeterPortfolio::readings($ids, array_key_first($months), array_key_last($months));

        $cards = $properties->map(fn ($p) => [
            'id' => (int) $p->id,
            'code' => $p->property_code ?: '#'.$p->id,
            'title' => (string) $p->title,
            'group_id' => (int) $p->group_id,
            'latest' => MeterPortfolio::latest($readings[(int) $p->id] ?? [], null),
        ])->all();

        // กราฟหน่วยรวมรายโครงการ + ยอดรวมทุกหลังบนหัวหน้า
        $projects = null;
        $units = MeterPortfolio::managerProjectUnits($agentCode);
        if ($units !== []) {
            $type = is_string($request->query('type')) ? $request->query('type') : null;
            $projects = MeterPortfolio::projects(
                $units,
                MeterPortfolio::projectReadings(array_column($units, 'id'), array_key_first($months), array_key_last($months)),
                $type,
                now()->year,
                now()->month,
            );
        }

        // แท็บ รายโครงการ | รายหลัง เมื่อมีอย่างน้อย 1 โครงการจริง (ไม่ใช่แค่ "ไม่อยู่ในโครงการ") · เริ่มที่รายโครงการ
        $tabs = $projects !== null && $projects['types'] !== [] && collect($projects['items'])->contains(fn ($p) => $p['id'] > 0);
        // ?project= มีความหมายเฉพาะแท็บรายหลังเมื่อมีโครงการ - ไม่มีแท็บ = รายการเต็ม
        if (! $tabs && $project !== null) {
            return redirect($request->fullUrlWithQuery(['project' => null, 'page' => null]));
        }
        $view = $tabs && $request->query('view') !== 'units' && ! $request->has('page') && $project === null ? 'projects' : 'units';

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'MeterPortfolio',
            action: 'VIEW',
            description: 'ดูวิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ ('.($view === 'projects' ? 'รายโครงการ' : 'รายหลัง').')'
        );

        return view('meter-portfolio.index', [
            'cards' => $cards,
            'projects' => $tabs ? $projects : null,
            // ยอดรวมทุกหลังที่ดูแลบนหัวหน้า (ผู้บริหารที่ไม่มีโครงการก็มี)
            'summary' => $projects !== null && $projects['types'] !== [] ? $projects['summary'] : null,
            'view' => $view,
            // รายหลังแบ่งหัวข้อตามโครงการ (เฉพาะเมื่อมีแท็บ): id => [name, n = จำนวนหลังทั้งหมดของโครงการ]
            'groups' => $tabs ? array_column($groups, null, 'id') : [],
            'project' => $project,
        ]);
    }

    /** มิเตอร์ของทรัพย์หนึ่ง: การ์ดเดือนที่ดู → กราฟ 12 เดือน → ประวัติการจด (เห็นทุกเดือนแบบเจ้าของทรัพย์) */
    public function show(Request $request, int $property)
    {
        $agentCode = (string) session('agent_code');
        $access = MeterPortfolio::access($agentCode, $property);
        abort_if($access === null, 404);

        $today = now()->format('Y-m');
        $recorded = MeterPortfolio::recordedMonths($property);
        $candidates = MeterPortfolio::monthRange($recorded !== [] ? min(array_keys($recorded)) : $today, $today);

        // ตัวเลือกเดือน ใหม่ → เก่า · เดือนใน URL ที่ไม่อยู่ในตัวเลือก = เดือนล่าสุดที่มีข้อมูล (ไม่มีเลย = เดือนล่าสุด)
        $options = [];
        foreach (array_reverse(array_keys($candidates)) as $ym) {
            $options[$ym] = ['label' => MeterPortfolio::monthLabel((int) substr($ym, 0, 4), (int) substr($ym, 5, 2)), 'has' => isset($recorded[$ym])];
        }
        // ?ym=2026-10 จากกล่องเลือกเดือน หรือ ?year=&month= จากลูกศร/แท่งกราฟ
        $asked = is_string($request->query('ym')) ? $request->query('ym') : sprintf('%04d-%02d', (int) $request->query('year'), (int) $request->query('month'));
        $ym = isset($options[$asked]) ? $asked : (array_key_first(array_filter($options, fn ($o) => $o['has'])) ?? array_key_first($options));
        $type = (string) $request->query('type', '');
        $type = array_key_exists($type, MeterPortfolio::TYPE_META) ? $type : null;

        $page = null;
        if ($ym !== null) {
            [$year, $month] = [(int) substr($ym, 0, 4), (int) substr($ym, 5, 2)];
            $window = MeterPortfolio::windowMonths($year, $month);
            $from = Carbon::createFromFormat('!Y-m', array_key_first($window))->subMonthsNoOverflow(MeterPortfolio::HISTORY_MONTHS)->format('Y-m');
            $page = MeterPortfolio::page([
                'unit' => $access['unit'],
                'role' => $access['role'],
                'visible' => null,
                // ผู้เช่าของแต่ละเดือน (query เดียว): แถบมีผู้เช่า/ว่าง + ค่าเฉลี่ยเทียบเฉพาะผู้เช่าคนเดียวกัน
                'tenancy' => MeterPortfolio::tenancyMonths($this->billed($property, MeterPortfolio::monthRange($from, $ym))),
                'readings' => MeterPortfolio::readings([$property], $from, $ym)[$property] ?? [],
                'meters' => MeterPortfolio::meters($property),
                'type' => $type,
                'year' => $year,
                'month' => $month,
            ]);
        }

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'MeterPortfolio',
            action: 'VIEW',
            description: "ดูวิเคราะห์มิเตอร์น้ำ/ไฟ {$access['unit']['code']} เดือน {$ym}"
        );

        return view('meter-portfolio.show', [
            'unit' => $access['unit'],
            'ym' => $ym,
            'type' => $type,
            'options' => $options,
            'page' => $page,
            'hasMany' => MeterPortfolio::listQuery($agentCode)->limit(2)->count() > 1,
        ]);
    }

    /** สัญญาที่ใบแจ้งหนี้น้ำ/ไฟเรียกเก็บของแต่ละเดือน เป็น array ธรรมดา 'Y-m' => ?bookingRow (query เดียว) */
    private function billed(int $propertyId, array $months): array
    {
        return array_map(
            fn (?HrBooking $b) => $b !== null ? MeterPortfolio::bookingRow($b) : null,
            MeterPortfolio::billingBookingsByMonth($propertyId, $months),
        );
    }
}
