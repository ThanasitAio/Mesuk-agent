{{-- วันที่โอนที่กรอก (= วันสุดท้ายที่นับค่าปรับ) + วันที่แนบ + ผลธนาคาร ($r = แถวของ LateFees::rows()) --}}
@php
    $s = $r['slip'];
    $rec = $r['record'];
    $td = fn ($date) => \App\Helpers\ThaiDate::format($date, 'j M Y');
    $chip = 'inline-flex items-center mt-1 rounded-full border px-2 py-0.5 text-[12px] font-semibold leading-5';
@endphp
@if($r['tab'] === 'unpaid')
    <p class="text-sm font-semibold {{ $rec->payment_status === 'failed' ? 'text-red-700' : 'text-gray-800' }}">
        {{ match ($rec->payment_status) { 'failed' => 'สลิปถูกปฏิเสธ', 'partially_paid' => 'ชำระบางส่วน', default => 'ยังไม่แนบสลิป' } }}
    </p>
    <p class="text-xs text-gray-500">ค่าปรับนับถึงวันนี้</p>
@elseif(! $s['typed'])
    <p class="text-sm text-gray-500">-</p>
@else
    <p class="text-sm font-bold text-gray-900">โอน <span class="whitespace-nowrap">{{ $td($s['typed']) }}</span></p>
    @if($s['uploaded'])
        <p class="text-xs text-gray-500">แนบ <span class="whitespace-nowrap">{{ $td($s['uploaded']) }}</span>@if($s['by_name']) · {{ $s['by_name'] }}@endif</p>
    @endif
    @if($s['bank_mismatch'])
        <span class="{{ $chip }} border-red-200 bg-red-50 text-red-800">ธนาคารบอกว่าโอน&nbsp;<span class="whitespace-nowrap">{{ $td($s['bank']) }}</span></span>
    @elseif($s['bank'])
        <span class="{{ $chip }} border-emerald-200 bg-emerald-50 text-emerald-800">ตรงกับธนาคาร</span>
    @elseif($s['same_day'] && ! $s['checked'])
        <span class="{{ $chip }} border-amber-300 bg-amber-50 text-amber-800">ตรงกับวันที่แนบ</span>
    @elseif($s['checked'])
        <span class="{{ $chip }} border-gray-200 bg-gray-50 text-gray-600">ผู้บริหารยืนยันแล้ว</span>
    @endif
    @if(! $r['editable'] && $r['state'] === 'todo' && ($s['bank_mismatch'] || ($s['same_day'] && ! $s['checked'] && ! $s['bank'])))
        <p class="text-xs text-gray-500 mt-1">วันที่ไม่ถูกต้อง = แจ้งแอดมิน</p>
    @endif
@endif
