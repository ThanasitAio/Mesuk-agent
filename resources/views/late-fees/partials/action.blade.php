{{-- ปุ่มของแถว ($block = เต็มความกว้างในการ์ดมือถือ, $canIssue จาก LateFeeController::index):
     ออกใบค่าปรับ (รอคิดค่าปรับ ออกเองได้) + แก้/ตรวจวันที่โอน (สลิปที่ผู้บริหารแนบ รอทีมงานตรวจ) หรือแนบสลิป (ยังไม่ชำระ)
     · ดูใบค่าปรับ + ถอนใบค่าปรับ (ออกใบแล้ว ลูกค้ายังไม่แนบสลิปค่าปรับ, $withdrawRows, partials/withdraw-modal) · ไม่คิดค่าปรับ (รอคิดค่าปรับ, $canWaive) · กลับมาคิดค่าปรับ (ทุกบิลที่ไม่คิด ใครตั้งก็ได้) · ดูการจอง
     ไม่คิด / กลับมาคิด เปิด popup เดียวกับเลือกหลายบิล (openLateFeeBulk ใน partials/waive-modal) --}}
@php
    $b = $r['booking'];
    $btn = 'tap-target-y inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold whitespace-nowrap transition-colors '.($block ? 'w-full' : '');
    $issue = $canIssue && $r['issuable'];
    $waive = $canWaive && $r['waivable'];
    $restore = $canWaive && $r['restorable'];
    $withdraw = isset($withdrawRows[$r['record']->id]);
    // ปุ่มที่สอง (แก้วันที่โอน / แนบสลิป / ดูใบค่าปรับ / กลับมาคิดค่าปรับ / ดูการจอง) มีไหม - การ์ดมือถือ: 2 ปุ่มขึ้นไป = 2 คอลัมน์ 3 ปุ่ม = ไม่คิดค่าปรับเต็มแถว
    $second = $r['editable'] || $r['tab'] === 'unpaid' || ($r['state'] === 'charged' && $r['late_invoice']) || $restore || (! $issue && ! $waive);
    $count = (int) $issue + (int) $second + (int) $waive + (int) $withdraw;
    $calendar = '<svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>';
@endphp
<div class="{{ $block ? 'grid gap-2 '.($count >= 2 ? 'grid-cols-2' : 'grid-cols-1') : 'inline-flex flex-col items-stretch gap-1.5' }}">
    @if($issue)
        <button type="button" onclick="openLateFeeIssue({{ $r['record']->id }})"
                class="{{ $btn }} bg-brand-600 hover:bg-brand-700 text-white shadow-sm">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
            ออกใบค่าปรับ
        </button>
    @endif
    @if($r['editable'])
        <button type="button" onclick="openTransferDate({{ $r['record']->id }})"
                class="{{ $btn }} {{ $r['needs_check'] ? 'bg-brand-600 hover:bg-brand-700 text-white shadow-sm' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">
            {!! $calendar !!}
            {{ $r['needs_check'] ? 'ตรวจวันที่โอน' : 'แก้วันที่โอน' }}
        </button>
    @elseif($r['tab'] === 'unpaid')
        <a href="{{ route('properties.show', ['property' => $b->property_id, 'booking' => $b->id]) }}"
           class="{{ $btn }} border border-brand-300 bg-white text-brand-700 hover:bg-brand-50">แนบสลิป</a>
    @elseif($r['state'] === 'charged' && $r['late_invoice'])
        <a href="{{ route('tenant-invoices.view', $r['late_invoice']->id) }}" target="_blank" rel="noopener"
           class="{{ $btn }} border border-brand-300 bg-white text-brand-700 hover:bg-brand-50">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
            ดูใบค่าปรับ
        </a>
    @elseif($restore)
        <button type="button" onclick="openLateFeeBulk([{{ $r['record']->id }}])"
                class="{{ $btn }} border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a5 5 0 015 5v2M3 10l5-5m-5 5l5 5"/></svg>
            กลับมาคิดค่าปรับ
        </button>
    @elseif(! $issue && ! $waive)
        <a href="{{ route('bookings.show', $b->id) }}" class="{{ $btn }} border border-gray-200 bg-white text-gray-600 hover:bg-gray-50">ดูการจอง</a>
    @endif
    @if($withdraw)
        <button type="button" onclick="openLateFeeWithdraw({{ $r['record']->id }})"
                class="{{ $btn }} border border-red-200 bg-white text-red-700 hover:bg-red-50">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            ถอนใบค่าปรับ
        </button>
    @endif
    @if($waive)
        <button type="button" onclick="openLateFeeBulk([{{ $r['record']->id }}])"
                class="{{ $btn }} border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 {{ $block && $count === 3 ? 'col-span-2' : '' }}">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
            ไม่คิดค่าปรับ
        </button>
    @endif
</div>
{{-- ออกใบค่าปรับแล้วแต่ถอนไม่ได้ = บอกเหตุผล (LateFees::rows() withdraw_block = สถานะการชำระของรายการค่าปรับ) --}}
@if($canWaive && $r['state'] === 'charged' && $r['withdraw_block'])
    <p class="text-xs leading-5 text-gray-500 {{ $block ? 'mt-2' : 'mt-1.5 ml-auto w-[13rem] text-right' }}">
        @if($r['withdraw_block'] === 'paid')
            ลูกค้าชำระค่าปรับแล้ว ถอนใบไม่ได้
        @else
            <span class="font-semibold text-gray-700 whitespace-nowrap">ถอนใบเองไม่ได้:</span> ลูกค้าแนบสลิปค่าปรับแล้ว ถ้าต้องการถอนให้แจ้งแอดมิน
        @endif
    </p>
@endif
{{-- รอคิดค่าปรับแต่ไม่มีปุ่มออกใบ = บอกเหตุผล (LateFees::rows() issue_block) ไม่ให้ผู้บริหารงงว่าทำไมบางแถวไม่มีปุ่ม --}}
@if($canIssue && $r['issue_block'])
    @php
        $closed = ['cancelled' => 'การจองนี้ถูกยกเลิกแล้ว', 'completed' => 'สัญญานี้เสร็จสิ้นแล้ว', 'rejected' => 'การจองนี้ถูกปฏิเสธ'];
    @endphp
    <p class="text-xs leading-5 text-gray-500 {{ $block ? 'mt-2' : 'mt-1.5 ml-auto w-[13rem] text-right' }}">
        @if($r['issue_block'] === 'check')
            ตรวจวันที่โอนก่อน แล้วจึงออกใบค่าปรับได้
        @else
            <span class="font-semibold text-gray-700 whitespace-nowrap">ออกใบค่าปรับเองไม่ได้:</span> {{ $closed[$r['issue_block']] ?? 'การจองนี้ปิดแล้ว' }} ถ้าจะเก็บค่าปรับให้แจ้งแอดมิน
        @endif
    </p>
@endif
