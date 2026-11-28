{{-- หนึ่งหลังในส่วน "ทรัพย์อื่นในพอร์ต" - $o จาก partials/others.blade.php (happyest owner-portfolio/partials/other-row) · โครงเดียวกันทุกแถว (ไทล์ · รหัส+ชื่อ · ขนาด+ป้ายสถานะ) --}}
@php $tag = $o['link'] ? 'a' : 'div'; @endphp
<li>
    <{{ $tag }} class="opf-ol-item"@if($o['link']) href="{{ $o['link'] }}" target="_blank" rel="noopener"@endif>
        <span class="opf-ol-tile" aria-hidden="true"><i class="bi {{ $o['type_icon'] }}"></i></span>
        <span class="opf-ol-main">
            <b class="opf-num">{{ $o['code'] }}</b>
            <span class="opf-ol-title">{{ $o['title'] }}</span>
        </span>
        <span class="opf-ol-side">
            @if($o['sqm'])<span class="opf-ol-sqm"><span class="opf-num">{{ number_format($o['sqm']) }}</span> ตร.ม.</span>@endif
            <span class="opf-ol-chip" style="background-color: {{ $o['chip']['color'] }}"><i class="bi {{ $o['chip']['icon'] }}" aria-hidden="true"></i><span>{{ $o['chip']['text'] }}</span></span>
        </span>
    </{{ $tag }}>
</li>
