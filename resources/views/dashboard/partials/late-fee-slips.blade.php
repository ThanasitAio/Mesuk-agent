{{-- ยังไม่แนบสลิปค่าปรับ (ผู้ใช้ 2026-12-18 "ถ้ามีการสร้างใบแจ้งหนี้ค่าปรับ ต้องแสดงจำนวนในไซต์บาร์ด้วย และหน้าแรก")
     = ค่าปรับที่ออกใบแจ้งหนี้แล้วในตัวเลขเมนู "แนบสลิป" (MenuCounts::slip) · แต่ละแถวไปหน้าแนบสลิปของสัญญานั้น --}}
@php
    $lfShow = 5;
    $lfTotal = (float) $lateFeeSlips->sum('amount');
    $lfOverdue = $lateFeeSlips->filter(fn ($r) => $r->due_date && $r->due_date->lt(today()))->isNotEmpty();
@endphp
<section aria-labelledby="latefee-slip-title"
         class="bg-white rounded-2xl shadow-sm border {{ $lfOverdue ? 'border-red-200' : 'border-amber-200' }} overflow-hidden mb-5">
    <div class="flex items-center gap-3 px-4 sm:px-5 py-3.5 bg-gradient-to-br from-amber-50 to-white border-b border-amber-100">
        <div class="w-10 h-10 flex-shrink-0 rounded-xl bg-amber-500 bg-gradient-to-br from-amber-400 to-orange-500 flex items-center justify-center shadow-md shadow-amber-200">
            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
            </svg>
        </div>
        <div class="min-w-0 flex-1">
            <h3 id="latefee-slip-title" class="text-sm sm:text-base font-black text-gray-900 leading-snug">
                ยังไม่แนบสลิปค่าปรับ <span class="{{ $lfOverdue ? 'text-red-600' : 'text-amber-700' }}">{{ $lateFeeSlips->count() }} รายการ</span>
            </h3>
            <p class="text-xs text-gray-500 mt-0.5">ออกใบแจ้งหนี้ค่าปรับแล้ว · ผู้เช่าโอนแล้วแนบสลิปที่หน้าแนบสลิป</p>
        </div>
        <p class="flex-shrink-0 text-sm sm:text-base font-black tabular-nums {{ $lfOverdue ? 'text-red-600' : 'text-gray-900' }}">฿{{ \App\Helpers\PriceTerms::money($lfTotal) }}</p>
    </div>
    <ul class="divide-y divide-gray-100">
        @foreach($lateFeeSlips->take($lfShow) as $r)
            @php
                $b = $r->booking;
                $p = $b->property;
                $late = $r->due_date && $r->due_date->lt(today()) ? (int) $r->due_date->diffInDays(today()) : 0;
                $rejected = $r->payment_status === 'failed';
                // ชื่อทรัพย์บางรายการขึ้นต้นด้วยรหัสอยู่แล้ว ไม่ต้องใส่รหัสซ้ำ
                $name = $p->property_code && ! str_starts_with((string) $p->title, $p->property_code) ? $p->property_code.' · '.$p->title : $p->title;
                $dueText = $rejected ? 'สลิปถูกปฏิเสธ แนบใหม่' : ($late ? 'เลยกำหนด '.$late.' วัน' : 'ครบกำหนด '.\App\Helpers\ThaiDate::format($r->due_date, 'j M Y'));
                $dueClass = $rejected || $late ? 'text-red-600' : 'text-gray-500';
            @endphp
            <li>
                <a href="{{ route('properties.show', $p->id) }}?booking={{ $b->id }}"
                   class="flex items-center gap-3 px-4 sm:px-5 py-3 transition-colors hover:bg-gray-50">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-gray-900 truncate">{{ $name }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $r->getBillLabel() }}@if($b->customer) · {{ $b->customer->full_name }}@endif</p>
                        <p class="sm:hidden text-[12px] font-semibold {{ $dueClass }}">{{ $dueText }}</p>
                    </div>
                    <div class="flex-shrink-0 text-right">
                        <p class="text-sm font-bold text-gray-900 tabular-nums">฿{{ \App\Helpers\PriceTerms::money($r->amount) }}</p>
                        <p class="hidden sm:block text-[12px] font-semibold {{ $dueClass }} whitespace-nowrap">{{ $dueText }}</p>
                    </div>
                    <svg class="w-4 h-4 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>
            </li>
        @endforeach
    </ul>
    @if($lateFeeSlips->count() > $lfShow)
        <a href="{{ route('properties.index', ['filter' => 'slip_late_fee']) }}"
           class="block px-4 sm:px-5 py-2.5 text-center text-xs font-bold text-amber-700 border-t border-gray-100 transition-colors hover:bg-amber-50">
            ดูทั้งหมด {{ $lateFeeSlips->count() }} รายการ
        </a>
    @endif
</section>
