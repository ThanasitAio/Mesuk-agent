<?php

namespace App\Http\Controllers;

use App\Helpers\PortfolioCoverPhoto;
use App\Helpers\PortfolioOverview;
use App\Models\HrPropertyStatus;

/**
 * วิเคราะห์พอร์ตทรัพย์ (/portfolio) - หน้าเดียวกับ happyest /host/portfolio ของเจ้าของทรัพย์ (CEO #228) ในมุมผู้บริหารโครงการ
 * ทรัพย์ว่างและวันเริ่มเช่าได้ แยกตามเดือนและทำเล ของทรัพย์ที่ตัวเองเป็นผู้บริหารโครงการ (hr_properties.manager_agent_code) เท่านั้น
 * ตัวเลขทุกจุดคิดด้วยกฎชุดเดียวกับ happyest PropertyOverviewService::build() (App\Helpers\PortfolioOverview) · อ่านอย่างเดียว
 */
class PortfolioController extends Controller
{
    public function index()
    {
        $agentCode = (string) session('agent_code');
        $properties = PortfolioOverview::managerProperties($agentCode);
        $ids = $properties->pluck('id')->map(fn ($id) => (int) $id)->all();
        $data = PortfolioOverview::build(
            $properties,
            PortfolioOverview::bookingsFor($ids),
            PortfolioOverview::stayVacantSince($ids),
            PortfolioOverview::statsFor($ids, 30),
        );

        // ยังไม่มีทรัพย์ที่ประกาศอยู่: แยก "มีทรัพย์ที่ยังไม่ประกาศ" กับ "ยังไม่มีทรัพย์ในความดูแลเลย" (หน้าว่างพูดคนละอย่าง)
        $unpublished = $ids ? 0 : PortfolioOverview::managerQuery($agentCode)->count();

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Portfolio',
            action: 'VIEW',
            description: 'Agent viewed property portfolio analysis'
        );

        return view('portfolio.index', [
            'managerName' => trim((string) session('agent_name')) ?: $agentCode,
            'data' => $data,
            'runway' => PortfolioOverview::leaseRunway($data['rows'], $data['today']),
            // ป้ายสถานะนับเฉพาะทรัพย์ให้เช่า (ชุดเดียวกับตัวเลข/กราฟ) · สี/ชื่อ/ไอคอนจาก hr_property_statuses
            'statusCounts' => PortfolioOverview::statusCounts($data['rows'],
                HrPropertyStatus::query()->orderBy('id')->get(['id', 'name', 'slug', 'color', 'icon'])),
            'statsReady' => PortfolioOverview::statsReady(),
            'unpublished' => $unpublished,
            // รูปการ์ดทรัพย์ = ภาพถ่ายอาคารรูปแรก ไม่ใช่ผังโครงการ (ไม่มีรูปเลย = หน้าวาดตึกแทน)
            'photos' => PortfolioCoverPhoto::pick(array_column($data['rows'], 'id')),
        ]);
    }
}
