{{-- สรุปการชำระของการจอง: จำนวนรายการที่ชำระแล้ว + เรื่องเงินที่ค้าง บรรทัดละเรื่องเป็นประโยคธรรมดา - $b = HrBooking, $p = แถวจาก ManagedAssets::paySummary()|null
     $t = แถวของ NextSteps::forManager()['bookings'] (ถ้ามี): แยก "ค้างชำระ" (ออกใบแล้ว ผู้เช่ายังไม่จ่าย) ออกจาก "รอแอดมินออกใบ" (เลยกำหนดแต่ผู้เช่ายังไม่ได้รับบิล)
     ช่องนี้เป็นที่เดียวที่บอกเรื่องเงินในแถว (ผู้ใช้ 2026-12-17: ป้าย "คุณต้องทำ" ในช่องสถานะซ้ำกับช่องนี้ "ดูสถานะแล้วงง") --}}
@php
    $t = $t ?? null;
    $items = collect($t['items'] ?? []);
    $lateItems = $items->where('overdue', true);
    $chaseLate = $lateItems->where('need', 'chase')->count();
    $chaseAmount = (float) ($t['chase'] ?? 0);
    $rejected = $items->where('need', 'rejected')->count();
    $adminLate = $lateItems->where('who', 'admin')->count();
    $otherLate = $p ? max(0, (int) $p->overdue_count - $chaseLate - $adminLate) : 0;
    // การจองที่ยังรอมัดจำ: ไม่นับงวดค่าเช่าที่ "เลยกำหนด" (ยังไม่เริ่มเก็บ) บอกแค่ว่ามัดจำเลยกำหนดหรือไม่
    $pendingDeposit = $t && $b->status === 'pending';
    if ($pendingDeposit) {
        $otherLate = ($t['step']['need'] ?? null) === 'deposit_late' ? 1 : 0;
    }
@endphp
@if(! $p)
    <p class="text-xs text-gray-500">ยังไม่มีรายการชำระ</p>
@elseif(! \App\Helpers\ManagedAssets::tracksOutstanding($b))
    <p class="text-xs text-gray-500" title="ยกเลิกก่อนยืนยันมัดจำ รายการที่ค้างไม่นับเป็นยอดค้าง">ไม่นับยอดค้าง</p>
@else
    @php $pct = $p->total_count > 0 ? (int) round($p->paid_count / $p->total_count * 100) : 0; @endphp
    <p class="text-xs font-semibold text-gray-700 tabular-nums whitespace-nowrap">ชำระแล้ว {{ $p->paid_count }}/{{ $p->total_count }}</p>
    <span class="my-1 block h-1.5 w-full max-w-28 rounded-full bg-gray-200 overflow-hidden" aria-hidden="true"><span class="block h-full rounded-full bg-brand-500" style="width: {{ $pct }}%"></span></span>
    <div class="space-y-0.5 text-xs leading-5">
        @if($chaseLate > 0)
            <p class="font-semibold text-red-700" title="ออกใบแจ้งหนี้แล้ว ผู้เช่ายังไม่จ่าย">ค้างชำระ {{ $chaseLate }} รายการ @if($chaseAmount > 0)<span class="whitespace-nowrap tabular-nums">฿{{ \App\Helpers\PriceTerms::money($chaseAmount) }}</span>@endif</p>
        @endif
        @if($rejected > 0)
            <p class="font-semibold text-red-700">สลิปถูกปฏิเสธ {{ $rejected }} รายการ</p>
        @endif
        @if($otherLate > 0)
            <p class="font-semibold text-red-700 whitespace-nowrap">{{ $pendingDeposit ? 'มัดจำเลยกำหนด' : 'เลยกำหนด '.$otherLate.' รายการ' }}</p>
        @endif
        @if($adminLate > 0)
            <p class="font-semibold text-indigo-700" title="ครบกำหนดแล้วแต่แอดมินยังไม่ได้ออก/อนุมัติใบแจ้งหนี้ ผู้เช่าจึงยังไม่ได้รับบิล ยังไม่ต้องทวงผู้เช่า">รอแอดมินออกใบ {{ $adminLate }} รายการ</p>
        @endif
        @if($p->verifying_count > 0)
            <p class="font-semibold text-blue-700 whitespace-nowrap">รอตรวจสลิป {{ $p->verifying_count }} รายการ</p>
        @endif
        @if($p->overdue_count == 0 && $p->verifying_count == 0 && $rejected === 0 && $p->next_due_date && in_array($b->status, \App\Helpers\ManagedAssets::HOLDING_STATUSES, true))
            <p class="text-gray-500 whitespace-nowrap">ถัดไป {{ \App\Helpers\ThaiDate::format($p->next_due_date, 'j M y') }}</p>
        @endif
    </div>
@endif
