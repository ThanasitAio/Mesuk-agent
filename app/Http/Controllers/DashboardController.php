<?php

namespace App\Http\Controllers;

use App\Helpers\ExpiringContracts;
use App\Helpers\MenuCounts;
use App\Helpers\RenewalSteps;
use App\Helpers\RentIncrease;
use App\Models\HrPaymentRecord;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $isManager = (bool) session('agent_is_manager');

        if (! $isManager) {
            return view('dashboard.index', ['isManager' => false]);
        }

        $agentCode = session('agent_code');

        // Properties managed by this agent
        $managedPropIds = DB::table('hr_properties')
            ->where('manager_agent_code', $agentCode)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->all();

        // Bookings for those properties
        $bookingIds = collect();
        if (!empty($managedPropIds)) {
            $bookingIds = DB::table('hr_bookings')
                ->whereIn('property_id', $managedPropIds)
                ->whereNull('deleted_at')
                ->pluck('id');
        }

        $totalBookings = $bookingIds->count();

        $paymentStats = DB::table('hr_payment_records')
            ->whereIn('booking_id', $bookingIds)
            ->whereNull('deleted_at')
            ->where('is_hidden', 0)
            ->selectRaw('payment_status, COUNT(*) as cnt, SUM(amount) as total')
            ->groupBy('payment_status')
            ->get()
            ->keyBy('payment_status');

        $paidAmount = (float) ($paymentStats->get('paid')?->total ?? 0);
        $pendingVerificationCount = (int) ($paymentStats->get('pending_verification')?->cnt ?? 0);

        // ค้างชำระ = กติกาเดียวกับหน้าการจอง (NextSteps): ออกใบแจ้งหนี้แล้วผู้เช่ายังไม่จ่าย · เลยกำหนดแต่ยังไม่ออกใบ = รอแอดมิน แยกบอก
        $tasks = \App\Helpers\NextSteps::summaryFor((string) $agentCode);
        $overdueCount = (int) ($tasks['lines']['chase']['n'] ?? 0);
        $overdueAmount = (float) ($tasks['lines']['chase']['amount'] ?? 0);
        $waitInvoiceCount = (int) ($tasks['lines']['noinvoice']['n'] ?? 0);

        // ยังไม่แนบสลิปค่าปรับ = ค่าปรับที่ออกใบแจ้งหนี้แล้วในตัวเลขเมนู "แนบสลิป" (MenuCounts::slip, กติกาเดียวกับ /properties)
        $lateFeeIds = array_keys(MenuCounts::slip((string) $agentCode)['late_fees'] ?? []);
        $lateFeeSlips = $lateFeeIds
            ? HrPaymentRecord::whereIn('id', $lateFeeIds)->whereIn('payment_status', ['pending', 'failed'])
                ->with(['booking.property', 'booking.customer', 'booking.paymentRecords'])
                ->orderBy('due_date')->orderBy('id')->get()
                ->filter(fn ($r) => $r->booking?->property)->values()
            : collect();

        // Monthly paid amounts - last 6 months
        $monthlyData = DB::table('hr_payment_records')
            ->whereIn('booking_id', $bookingIds)
            ->whereNull('deleted_at')
            ->where('is_hidden', 0)
            ->where('payment_status', 'paid')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', now()->subMonths(5)->startOfMonth())
            ->selectRaw('DATE_FORMAT(paid_at, "%Y-%m") as ym, SUM(amount) as total')
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->keyBy('ym');

        $thaiMonths = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
        $chartMonths = [];
        $chartAmounts = [];
        for ($i = 5; $i >= 0; $i--) {
            $d = now()->subMonths($i);
            $chartMonths[] = $thaiMonths[$d->month - 1];
            $chartAmounts[] = (float) ($monthlyData->get($d->format('Y-m'))?->total ?? 0);
        }

        // Donut - payment status breakdown by count
        $statusConfig = [
            'pending'              => ['label' => 'รอชำระ',     'color' => '#F59E0B'],
            'pending_verification' => ['label' => 'รออนุมัติ',  'color' => '#3B82F6'],
            'paid'                 => ['label' => 'ชำระแล้ว',   'color' => '#22C55E'],
            'failed'               => ['label' => 'ไม่ผ่าน',    'color' => '#EF4444'],
            'refunded'             => ['label' => 'คืนเงิน',    'color' => '#94A3B8'],
        ];
        $donutLabels = [];
        $donutCounts = [];
        $donutColors = [];
        foreach ($statusConfig as $key => $cfg) {
            $cnt = (int) ($paymentStats->get($key)?->cnt ?? 0);
            $donutLabels[] = $cfg['label'];
            $donutCounts[] = $cnt;
            $donutColors[] = $cfg['color'];
        }

        $recentSlips = DB::table('hr_payment_records as p')
            ->join('hr_bookings as b', 'p.booking_id', '=', 'b.id')
            ->leftJoin('hr_customer as c', 'b.customer_id', '=', 'c.id')
            ->whereIn('p.booking_id', $bookingIds)
            ->whereNull('p.deleted_at')
            ->where('p.payment_status', 'pending_verification')
            ->where('p.is_hidden', 0)
            ->select(
                'p.id', 'p.payment_type', 'p.amount', 'p.due_date', 'p.created_at',
                'b.booking_code', 'c.first_name', 'c.last_name'
            )
            ->orderByDesc('p.created_at')
            ->limit(5)
            ->get();

        // Total distinct customers
        $totalCustomers = DB::table('hr_customer as c')
            ->join('hr_bookings as b', 'b.customer_id', '=', 'c.id')
            ->whereIn('b.id', $bookingIds)
            ->whereNull('c.deleted_at')
            ->distinct()
            ->count('c.id');

        // Recent customers linked to this agent's bookings
        $recentCustomers = DB::table('hr_customer as c')
            ->join('hr_bookings as b', 'b.customer_id', '=', 'c.id')
            ->whereIn('b.id', $bookingIds)
            ->whereNull('c.deleted_at')
            ->select('c.id', 'c.first_name', 'c.last_name', 'c.mobile', 'c.photo', 'c.avatar', 'c.provider_id',
                     'b.id as booking_id', 'b.booking_code', 'b.status as booking_status', 'b.monthly_rent', 'b.created_at')
            ->orderByDesc('b.created_at')
            ->limit(6)
            ->get();

        // ป้ายสถานะแบบหน้าแอดมิน (รวม "เข้าใช้พื้นที่ · หาผู้เช่าใหม่" / "ริบมัดจำ") - อ่านคอลัมน์เฉพาะที่มีใน DB
        $extraCols = array_values(array_filter(['area_released_at', 'deposit_forfeited_at'],
            fn ($col) => \Illuminate\Support\Facades\Schema::hasColumn('hr_bookings', $col)));
        $extra = $extraCols ? DB::table('hr_bookings')->whereIn('booking_code', $recentCustomers->pluck('booking_code'))
            ->get(array_merge(['booking_code'], $extraCols))->keyBy('booking_code') : collect();
        // ค่าเช่าขึ้น 3% เพราะจองล่วงหน้า (ป้ายใต้ราคา)
        $recentRentUps = RentIncrease::forBookings($recentCustomers->pluck('booking_id')->all());
        foreach ($recentCustomers as $row) {
            $row->rent_up = $recentRentUps[$row->booking_id] ?? null;
            $row->booking_status_label = (new \App\Models\HrBooking)
                ->forceFill(array_merge(['status' => $row->booking_status], (array) ($extra->get($row->booking_code) ?? [])))
                ->getStatusLabel();
        }

        // Upcoming dues in next 14 days (automation alerts)
        $upcomingDues = DB::table('hr_payment_records as p')
            ->join('hr_bookings as b', 'p.booking_id', '=', 'b.id')
            ->leftJoin('hr_customer as c', 'b.customer_id', '=', 'c.id')
            ->whereIn('p.booking_id', $bookingIds)
            ->whereNull('p.deleted_at')
            ->where('p.is_hidden', 0)
            ->where('p.payment_status', 'pending')
            ->whereNotNull('p.due_date')
            ->whereRaw('DATE(p.due_date) >= CURDATE()')
            ->whereRaw('DATE(p.due_date) <= DATE_ADD(CURDATE(), INTERVAL 14 DAY)')
            ->select('p.id', 'p.payment_type', 'p.amount', 'p.due_date', 'b.booking_code', 'c.first_name', 'c.last_name')
            ->orderBy('p.due_date')
            ->limit(7)
            ->get();

        // Booking status breakdown (3rd chart)
        $bookingStatusData = DB::table('hr_bookings')
            ->whereIn('property_id', $managedPropIds)
            ->whereNull('deleted_at')
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        // ชื่อสถานะ = HrBooking::statusLabels() (คำเดียวกับหน้าแอดมิน happyest)
        $bookingStatusConfig = [
            'pending'           => ['color' => '#F59E0B'],
            'deposit_confirmed' => ['color' => '#3B82F6'],
            'confirmed'         => ['color' => '#8B5CF6'],
            'checked_in'        => ['color' => '#EF4444'],
            'checked_out'       => ['color' => '#94A3B8'],
            'completed'         => ['color' => '#10B981'],
            'cancelled'         => ['color' => '#EF4444'],
            'rejected'          => ['color' => '#6B7280'],
        ];
        $statusNames = \App\Models\HrBooking::statusLabels();
        $bookingStatusLabels = [];
        $bookingStatusCounts = [];
        $bookingStatusColors = [];
        foreach ($bookingStatusConfig as $key => $cfg) {
            $cnt = (int)($bookingStatusData->get($key)?->cnt ?? 0);
            $bookingStatusLabels[] = $statusNames[$key];
            $bookingStatusCounts[] = $cnt;
            $bookingStatusColors[] = $cfg['color'];
        }

        // สัญญาใกล้หมด 3 เดือน (กติกาแอดมิน happyest: เดือนแรกติดต่อผู้เช่า อีก 2 เดือนแอดมินทำการตลาด) - ดู ExpiringContracts
        $expiring = ExpiringContracts::forManager((string) $agentCode);
        // ต่อสัญญาเอง: ขั้นถัดไปของแต่ละสัญญา (ใบเสนอราคา → จอง → สัญญาเช่า) สำหรับป้าย/ปุ่มบนการ์ด
        $renewProgress = RenewalSteps::progressFor($expiring['rows']);
        // ป้าย "ค้างชำระ" บนการ์ด = กติกาเดียวกับหน้าการจอง (NextSteps): นับเฉพาะบิลที่ออกใบแล้วผู้เช่ายังไม่จ่าย
        // เลยกำหนดแต่ยังไม่ออกใบ/ใบรออนุมัติ = held (ป้ายม่วง "รอแอดมิน") ไม่ให้โทรทวงผู้เช่าที่ยังไม่ได้รับบิล
        $nextRows = \App\Helpers\NextSteps::forManager((string) $agentCode)['bookings'];
        foreach ($expiring['rows'] as $i => $row) {
            $late = collect($nextRows[$row['id']]['items'] ?? [])->where('overdue', true);
            $chase = $late->where('need', 'chase');
            $expiring['rows'][$i]['overdue'] = $chase->count();
            $expiring['rows'][$i]['overdue_since'] = $chase->isNotEmpty() ? \Carbon\Carbon::parse($chase->min('due')) : null;
            $expiring['rows'][$i]['held'] = $late->where('who', 'admin')->count();
        }
        $expiring['overdue_contracts'] = count(array_filter($expiring['rows'], fn ($r) => $r['needs_talk'] && $r['overdue'] > 0));

        return view('dashboard.index', compact(
            'isManager',
            'expiring',
            'renewProgress',
            'totalBookings',
            'totalCustomers',
            'paidAmount',
            'pendingVerificationCount',
            'overdueCount',
            'overdueAmount',
            'waitInvoiceCount',
            'lateFeeSlips',
            'chartMonths',
            'chartAmounts',
            'donutLabels',
            'donutCounts',
            'donutColors',
            'bookingStatusLabels',
            'bookingStatusCounts',
            'bookingStatusColors',
            'recentSlips',
            'recentCustomers',
            'upcomingDues'
        ));
    }
}
