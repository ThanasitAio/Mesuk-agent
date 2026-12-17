<?php

namespace App\Http\Controllers;

use App\Helpers\HappyestInvoiceBridge;
use App\Helpers\ManagedAssets;
use App\Helpers\MenuCounts;
use App\Helpers\NextSteps;
use App\Helpers\RenewalSteps;
use App\Helpers\RentIncrease;
use App\Models\HrBooking;
use Illuminate\Http\Request;

/**
 * การจอง (/bookings) - การจองทุกสถานะของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล ให้ตรวจความถูกต้อง (ผู้ใช้ 2026-12-16)
 * ดูอย่างเดียว: ไม่มีเพิ่ม แก้ไข ลบ · ไม่ถูกต้องให้แจ้งแอดมินนอกระบบ
 * ยกเว้นแนบสลิป (ผู้ใช้ 2026-12-16): บิลที่ออกใบแจ้งหนี้แล้วแต่ยังไม่แนบ แนบจากหน้ารายละเอียดได้เลย ด้วย popup และ route เดียวกับ /properties
 */
class BookingInfoController extends Controller
{
    private const PER_PAGE = 15;

    /** แท็บของหน้ารายการ: กลุ่มสถานะ hr_bookings.status (ป้ายในแถวใช้ชื่อสถานะจริงของแอดมิน) */
    public const TABS = [
        'staying' => ['label' => 'เข้าใช้พื้นที่แล้ว', 'statuses' => ['checked_in']],
        'upcoming' => ['label' => 'รอเข้าใช้พื้นที่', 'statuses' => ['pending', 'deposit_confirmed', 'confirmed']],
        'ended' => ['label' => 'จบสัญญาแล้ว', 'statuses' => ['checked_out', 'completed']],
        'cancelled' => ['label' => 'ยกเลิก/ปฏิเสธ', 'statuses' => ['cancelled', 'rejected']],
    ];

    public function index(Request $request)
    {
        $agentCode = (string) session('agent_code');
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $tab = is_string($request->query('tab')) && isset(self::TABS[$request->query('tab')]) ? $request->query('tab') : 'all';
        $incomplete = $request->query('incomplete') === '1';
        // NextSteps: ตัวกรอง ?need= (ลิงก์จากหน้าหลัก) + ป้ายตาใครในแถว
        $todo = NextSteps::forManager($agentCode);
        NextSteps::rememberSummary($agentCode, $todo); // ตัวเลขค้างชำระบนหน้าหลักให้ตรงกับหน้านี้
        $need = is_string($request->query('need')) && isset($todo['counts'][$request->query('need')]) ? $request->query('need') : '';

        // ช่อง "ยังไม่ระบุ" ต่อการจอง = กติกาเดียวกับหน้ารายละเอียด: นับเฉพาะการจองที่ยังครองพื้นที่ (จบ/ยกเลิกแล้วไม่ต้องตาม)
        $missing = ManagedAssets::bookings($agentCode)->whereIn('status', ManagedAssets::HOLDING_STATUSES)
            ->with(['customer', 'property.owner', 'property.subleaseOwner'])->get()
            ->mapWithKeys(fn ($b) => [$b->id => count(ManagedAssets::missingBookingFields($b))])
            ->filter();
        $incompleteIds = $missing->keys()->all();
        // ปุ่ม "ต้องจัดการ" (?todo=1) = ตัวเลขหลังเมนูการจอง (MenuCounts): เรื่องที่ผู้บริหารต้องทำ ไม่รวมบิลที่รอแนบในเมนูแนบสลิป
        $menuTodo = MenuCounts::bookingTodo($todo, MenuCounts::slip($agentCode), $incompleteIds);
        MenuCounts::putBooking($agentCode, $menuTodo);
        $todoOnly = $request->query('todo') === '1';

        $scoped = ManagedAssets::bookings($agentCode)->when($search !== '', function ($q) use ($search) {
            $like = ManagedAssets::like($search);
            $q->where(fn ($w) => $w->where('booking_code', 'like', $like)
                ->orWhereHas('property', fn ($p) => $p->where('property_code', 'like', $like)->orWhere('title', 'like', $like))
                ->orWhereHas('customer', fn ($c) => $c->whereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like])
                    ->orWhere('company_name', 'like', $like)->orWhere('mobile', 'like', $like)));
        });

        // ตัวเลขบนปุ่ม "ข้อมูลยังไม่ครบ": นับตามคำค้นและแท็บที่เลือกอยู่ · กดแล้วตัวเลขบนแท็บนับเฉพาะที่ข้อมูลยังไม่ครบ
        $incompleteCount = (clone $scoped)
            ->when($tab !== 'all', fn ($q) => $q->whereIn('status', self::TABS[$tab]['statuses']))
            ->whereIn('id', $incompleteIds)->count();
        $todoCount = (clone $scoped)
            ->when($tab !== 'all', fn ($q) => $q->whereIn('status', self::TABS[$tab]['statuses']))
            ->whereIn('id', $menuTodo['ids'])->count();
        $scoped->when($incomplete, fn ($q) => $q->whereIn('id', $incompleteIds));
        $scoped->when($todoOnly, fn ($q) => $q->whereIn('id', $menuTodo['ids'] ?: [0]));
        // ?need=: เฉพาะการจองของเรื่องนั้น เรียงเลยกำหนดนานสุดก่อน
        $needIds = $need !== '' ? collect($todo['counts'][$need]['bookings'])
            ->sortByDesc(fn ($id) => $todo['bookings'][$id]['late'] ?? 0)->values()->all() : [];
        $order = $needIds ?: ($todoOnly ? $menuTodo['ids'] : []);
        $scoped->when($need !== '', fn ($q) => $q->whereIn('id', $needIds ?: [0]));

        $countIn = fn ($byStatus) => ['all' => $byStatus->sum()]
            + array_map(fn ($t) => $byStatus->only($t['statuses'])->sum(), self::TABS);
        $byStatus = fn ($query) => $query->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        $bookings = (clone $scoped)
            ->when($tab !== 'all', fn ($q) => $q->whereIn('status', self::TABS[$tab]['statuses']))
            ->with(['customer', 'property'])
            ->when($order, fn ($q) => $q->orderByRaw('FIELD(id, '.implode(',', array_map('intval', $order)).')'))
            ->orderByDesc('booking_code')->orderByDesc('id') // ลำดับเดียวกับหน้าการจองของแอดมิน
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        $ids = $bookings->pluck('id')->all();

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Booking',
            action: 'VIEW',
            description: 'ดูรายการจองของทรัพย์ในความดูแล'
        );

        return view('bookings.index', [
            'bookings' => $bookings,
            'pay' => ManagedAssets::paySummary($ids),
            'rentUp' => RentIncrease::forBookings($ids),
            'counts' => $countIn($byStatus(clone $scoped)),
            'totals' => $countIn($byStatus(ManagedAssets::bookings($agentCode))),
            'search' => $search,
            'tab' => $tab,
            'missing' => $missing,
            'incomplete' => $incomplete,
            'incompleteCount' => $incompleteCount,
            'missingTotal' => count($incompleteIds),
            'todo' => $todo,
            'need' => $need,
            'todoOnly' => $todoOnly,
            'todoCount' => $todoCount,
            'todoTotal' => count($menuTodo['ids']),
        ]);
    }

    public function show(int $booking)
    {
        $booking = ManagedAssets::bookings((string) session('agent_code'))
            ->with(['customer', 'agent', 'property.propertyStatus', 'property.owner', 'property.subleaseOwner', 'paymentRecords', 'invoices'])
            ->findOrFail($booking);
        // resolveInvoiceMatch() อ่าน booking ของแต่ละรายการ - ผูกไว้ก่อน กัน query ซ้ำทีละแถว
        $link = fn () => $booking->paymentRecords->each(fn ($r) => $r->setRelation('booking', $booking));
        $link();

        $tracks = ManagedAssets::tracksOutstanding($booking);
        // แนบสลิปจากหน้านี้ได้ = ออกใบแจ้งหนี้แล้ว + ยังไม่แนบ (หรือถูกปฏิเสธ ต้องแนบใหม่) + ผ่านกติกาเดียวกับหน้าแนบสลิป
        $canAttach = fn ($r) => NextSteps::canAttach($r, $booking);
        // งาน #81: หน้าที่แนบสลิปได้ต้องให้ระบบหลักตรวจ/อัปเดตใบแจ้งหนี้ก่อนแสดงยอด (ไม่มีบิลให้แนบ = ไม่เรียก)
        $invoiceCheck = HappyestInvoiceBridge::prepareSlip($booking->id, $booking->paymentRecords->filter($canAttach)->pluck('id')->all(), 'view');
        if ($invoiceCheck['refreshed']) {
            $booking->load(['paymentRecords', 'invoices']);
            $link();
        }

        $soon = now()->addMonthNoOverflow()->endOfMonth();
        // ยอดต่อรายการ = กติกาเดียวกับหน้าแนบสลิป (PropertyBillingController::buildRecordMeta()):
        // ชำระแล้ว = ยอดที่ตรวจไว้ · ยังไม่ชำระ = ยอดตามใบแจ้งหนี้ที่อนุมัติ ไม่มีใบ = ยอดที่ใบจะออก
        $payments = $booking->paymentRecords->sortBy([['due_date', 'asc'], ['id', 'asc']])->values()->map(function ($r) use ($tracks, $soon, $canAttach, $invoiceCheck) {
            $match = $r->resolveInvoiceMatch(approvedOnly: true);
            $open = in_array($r->payment_status, ['pending', 'partially_paid'], true);
            $block = $invoiceCheck['blocked'][$r->id] ?? null;
            $attach = ! $block && $canAttach($r);

            return [
                'record' => $r,
                'amount' => $r->payment_status === 'paid' || $match['net_total'] === null ? (float) $r->amount : (float) $match['net_total'],
                'invoices' => $match['invoices'],
                'slips' => count($r->payment_slips ?? []) ?: ($r->payment_slip_path ? 1 : 0),
                'overdue' => $tracks && $open && $r->due_date && $r->due_date->lt(today()),
                'attach' => $attach,
                'block' => $block,
                // งวดล่วงหน้า (ครบกำหนดหลังสิ้นเดือนหน้า ยังไม่มีการชำระ) พับไว้ สัญญายาวมีหลายสิบงวด · แนบสลิปได้แล้ว = ไม่พับ
                'future' => ! $attach && $r->payment_status === 'pending' && $r->due_date && $r->due_date->gt($soon),
            ];
        });

        // ตาใคร + ทำอะไรต่อ: ขั้นตอนของการจอง + บิลที่ต้องดู (NextSteps) - คิดสดจากรายการเดียวกับที่แสดงในหน้า
        $todo = NextSteps::forBooking(
            $booking,
            (string) session('agent_code'),
            $payments->mapWithKeys(fn ($p) => [$p['record']->id => $p['attach']])->all(),
            $invoiceCheck['blocked'] ?? [],
        );
        $billNeeds = collect($todo['items'])->keyBy(fn ($i) => $i['record']->id);
        // การจองที่ยังรอมัดจำ: งวดค่าเช่า/น้ำไฟยังไม่เริ่มเก็บ ไม่ขึ้นแดงว่าเลยกำหนด (ขั้นตอนมัดจำบอกเรื่องนี้แล้ว)
        $payments = $payments->map(fn ($p) => $p + [
            'need' => $billNeeds[$p['record']->id] ?? null,
            'waitDeposit' => $booking->status === 'pending' && ! in_array($p['record']->payment_type, HrBooking::initialPaymentTypes(), true),
        ]);

        logSystem(
            userType: 'agent',
            userId: session('agent_id'),
            module: 'Booking',
            action: 'VIEW',
            description: "ดูข้อมูลการจอง {$booking->booking_code} ทรัพย์ {$booking->property->property_code}"
        );

        return view('bookings.show', [
            'booking' => $booking,
            'property' => $booking->property,
            'payments' => $payments,
            'pay' => ManagedAssets::paySummary([$booking->id])->get($booking->id),
            'tracks' => $tracks,
            'invoiceCheck' => $invoiceCheck,
            'attachedId' => session('attached_record'),
            'lease' => ManagedAssets::leaseContract($booking->id),
            'rentUp' => RentIncrease::forBooking($booking->id),
            'renewal' => $this->renewal($booking),
            'todo' => $todo,
            'files' => array_values(array_filter(array_map(
                fn ($f) => is_array($f) && ! empty($f['path']) ? ($f['original_name'] ?? basename($f['path'])) : null,
                (array) json_decode((string) $booking->contract_files, true),
            ))),
        ]);
    }

    /**
     * ปุ่ม "ต่อสัญญา" บนหัวหน้า (ผู้ใช้ 2026-12-17: ต่อสัญญาได้จากหน้าการจอง ไม่ต้องรอเข้าช่วงสัญญาใกล้หมด 3 เดือน)
     * = แถบ "ต่อสัญญาเช่า" ในหน้าการจองของแอดมิน happyest (admin/bookings/partials/renewal-action) + กติกา
     * ManagerRenewalService::resolve() ผ่าน RenewalSteps::build() (ไม่จำกัดเวลาที่เหลือ) · ไปที่หน้า /renewals/{booking} เดิม
     * แสดงเฉพาะการจองที่ยังไม่ปิด (สัญญาเก่าที่เสร็จสิ้นแล้วไม่ต้องมีปุ่ม) · ต่อไม่ได้ (ยังไม่ยืนยันมัดจำ มีผู้เช่าใหม่จองต่อแล้ว ฯลฯ) = ไม่มีปุ่ม
     *
     * @return array{label: string, url: string}|null
     */
    private function renewal(HrBooking $b): ?array
    {
        if (! session('agent_is_manager')
            || ! in_array($b->status, ['deposit_confirmed', 'confirmed', 'checked_in', 'checked_out'], true)
            || ($b->property->listing_type ?? null) === 'sale') {
            return null;
        }
        $contract = RenewalSteps::contractFor((string) session('agent_code'), (int) $b->id);
        if (! $contract) {
            return null;
        }
        $r = RenewalSteps::build($contract, (int) session('agent_id'));
        if ($r['blocked']) {
            return null;
        }

        // ป้าย = ขั้นถัดไปที่ผู้บริหารโครงการทำได้จริง (มีปุ่มในหน้าต่อสัญญา) · จองต่อแล้วแต่ไม่มีอะไรให้ทำ
        // (เช่น แอดมินจองสัญญาถัดไปไว้ล่วงหน้าหลายปี) = แค่ดู ไม่ขึ้นเป็นงาน
        $links = $r['links'];

        return [
            'label' => match (true) {
                $r['renewalBooking'] !== null => isset($links['contract-new']) ? 'ทำสัญญาเช่า' : 'ดูการต่อสัญญา',
                $r['quoteState'] === 'active' && isset($links['quote']) => 'จองต่อสัญญา',
                default => 'ต่อสัญญา',
            },
            'url' => route('renewals.show', ['booking' => $b->id, 'from' => 'booking']),
        ];
    }
}
