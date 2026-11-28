{{-- การ์ดทรัพย์ของหน้ารายการ (index.blade): $c = แถวจาก MeterPortfolioController::index()
     สำเนาของ happyest customer/meters/partials/unit-card.blade.php (ไม่มีป้ายบทบาท เพราะทุกหลังเป็นทรัพย์ในความดูแล)
     ทั้งการ์ดเป็นลิงก์ไปหน้ากราฟและประวัติการจด · data-* ไว้ค้นหา/เรียงในเบราว์เซอร์ (สคริปต์ท้าย index.blade) --}}
@php
    $code = $c['code'];
    // ชื่อประกาศที่ขึ้นต้นด้วยรหัส ตัดรหัสออก (รหัสอยู่บรรทัดบนแล้ว)
    $title = $code !== '' && str_starts_with($c['title'], $code) ? (ltrim(substr($c['title'], strlen($code)), " \t-:·") ?: $c['title']) : $c['title'];
    $months = array_values(array_unique(array_column($c['latest'], 'month')));
    $oneMonth = count($months) === 1 ? $months[0] : null;
    $value = fn (string $key) => collect($c['latest'])->firstWhere('key', $key)['value'] ?? -1;
@endphp
<a href="{{ route('meter-portfolio.show', $c['id']) }}" class="cm-u" data-cm-card data-i="{{ $c['i'] }}"
    data-q="{{ mb_strtolower($code.' '.$c['title']) }}" data-electric="{{ $value('electric') }}" data-water="{{ $value('water') }}">
    <span class="cm-u-hd">
        <span class="cm-u-id">
            <span class="cm-u-code">{{ $code }}</span>
        </span>
        @if($oneMonth)<span class="cm-u-month">{{ $oneMonth }}</span>@endif
        <span class="cm-u-go" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
    </span>
    <span class="cm-u-title" title="{{ $c['title'] }}">{{ $title }}</span>
    @if($c['latest'] === [])
        <span class="cm-u-none"><i class="bi bi-info-circle" aria-hidden="true"></i>ยังไม่มีการจดใน 12 เดือนล่าสุด</span>
    @else
        <span class="cm-u-meters">
            @foreach($c['latest'] as $l)
                <span class="cm-u-m is-{{ $l['key'] }}">
                    <span class="cm-u-txt">
                        <span class="cm-u-lbl"><i class="bi {{ $l['icon'] }}" aria-hidden="true"></i>{{ $l['label'] }}@unless($oneMonth)<small>{{ $l['month'] }}</small>@endunless</span>
                        <span class="cm-u-val">@include('meter-portfolio.partials.odometer', ['value' => $l['value'], 'type' => $l['key'], 'size' => 'sm', 'min' => 4])<span class="cm-u-unit">หน่วย</span><span class="sr-only">{{ $l['units'] }} หน่วย</span></span>
                    </span>
                    @if(count($l['spark']) > 1)
                        <span class="cm-u-spark" aria-hidden="true">
                            @foreach($l['spark'] as $b)
                                <span class="is-{{ $b['state'] }} {{ $b['now'] ? 'is-now' : '' }}" style="height: {{ $b['h'] }}%" title="{{ $b['title'] }}"></span>
                            @endforeach
                        </span>
                    @endif
                </span>
            @endforeach
        </span>
    @endif
</a>
