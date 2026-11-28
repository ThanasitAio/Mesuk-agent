{{-- กราฟแท่งหน่วยรายเดือน (HTML/CSS) ใช้ร่วมหน้าทรัพย์ (MeterPortfolio::chart()) กับกราฟรายโครงการบนหน้ารายการ (project())
     สำเนาของ happyest customer/meters/partials/chart.blade.php ทั้งไฟล์
     $ch = ข้อมูลกราฟ · $range = ช่วงเดือน (aria-label) · $colUrl = fn(array $col) ลิงก์ของแท่ง หรือ null (แท่งไม่ใช่ลิงก์)
     ความสูงแท่ง px เทียบ $plotPx (= --cm-plot ใน resources/css/meter-portfolio.css) --}}
@php
    $plotPx = 150;
    $px = fn (float $pct) => round($pct / 100 * $plotPx, 1);
    $colUrl = $colUrl ?? null;
    $states = array_column($ch['columns'], 'state');
@endphp
<div class="cm-uc {{ count($ch['columns']) <= 6 ? 'is-few' : '' }}" role="group" aria-label="กราฟ{{ $ch['label'] }} {{ $range }}">
    <div class="cm-uc-grid" aria-hidden="true">
        @foreach($ch['ticks'] as $tick)
            <span class="cm-tick" style="bottom: {{ $tick['at'] }}%;"><em>{{ $tick['text'] }}</em></span>
        @endforeach
    </div>
    @if($ch['avg_at'] !== null)
        <div class="cm-uc-over" aria-hidden="true"><span class="cm-uc-avg" style="bottom: {{ $ch['avg_at'] }}%;"></span></div>
    @endif
    @foreach($ch['columns'] as $col)
        @php $tag = $col['link'] && $colUrl ? 'a' : 'div'; @endphp
        <{{ $tag }} @if($tag === 'a') href="{{ $colUrl($col) }}" aria-label="{{ $col['title'] }}" @endif class="cm-uc-col is-{{ $col['state'] }}{{ $col['now'] ? ' is-now' : '' }}" title="{{ $col['title'] }}" @if($tag === 'div') role="img" aria-label="{{ $col['title'] }}" @endif>
            <span class="cm-uc-stack">
                @if($col['value'] !== null)
                    <span class="cm-uc-val">{{ $col['value'] }}</span>
                    <span class="cm-uc-bar" style="height: {{ max($px($col['h']), 2) }}px;"></span>
                @else
                    <span class="cm-uc-val">{{ $col['state'] === 'pending' ? 'รอ' : '' }}</span>
                    <span class="cm-uc-stub"></span>
                @endif
            </span>
            <span class="cm-uc-label">{{ $col['label'] }}@if($col['year'])<small>{{ $col['year'] }}</small>@endif</span>
            @if($col['occupied'] !== null)
                <span class="cm-uc-occ {{ $col['occupied'] ? 'is-on' : '' }}"></span>
            @endif
        </{{ $tag }}>
    @endforeach
</div>
<div class="cm-chart-note cm-keys">
    <span><i class="cm-key"></i>{{ $ch['bar_label'] ?? 'หน่วยที่ใช้' }}</span>
    @if(in_array('partial', $states, true))<span><i class="cm-key is-partial"></i>จดยังไม่ครบทุกหลัง</span>@endif
    @if($ch['has_high'])<span><i class="cm-key is-high"></i>สูงกว่าปกติ</span>@endif
    @if($ch['avg_text'])<span><i class="cm-key is-avg"></i>{{ $ch['avg_text'] }}</span>@endif
    @if(in_array('pending', $states, true))<span><i class="cm-key is-pending"></i>รอยืนยันเลข</span>@endif
    @if($ch['occupancy'])
        <span><i class="cm-key is-occ"></i>มีผู้เช่า</span>
        <span><i class="cm-key is-vacant"></i>ว่าง</span>
    @endif
</div>
