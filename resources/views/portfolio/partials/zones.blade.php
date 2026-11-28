{{-- แยกตามทำเลและประเภท - กลุ่มจาก PortfolioOverview breakdowns() (ทรัพย์หลัก ชุดเดียวกับ happyest owner-portfolio/partials/zones)
     แถบ 4 ส่วน (barPart): ว่างตอนนี้ · จะว่างใน 90 วัน · ไม่ว่าง/จองนานกว่านั้น · อื่นๆ (โครงการ/รออัปเดตสัญญา) --}}
@php
    $dims = array_filter([
        'district' => 'เขต/อำเภอ',
        'province' => 'จังหวัด',
        'type' => 'ประเภท',
    ], fn ($label, $dim) => ! empty($bd[$dim]['rows']), ARRAY_FILTER_USE_BOTH);
    $first = array_key_first($dims);
    $zlFold = 12; // กลุ่มใหญ่แสดง 12 หลังแรก ที่เหลือกด "แสดงอีก"

    // ทรัพย์ในแต่ละกลุ่ม (ทรัพย์หลักชุดเดียวกับตัวเลขของแถบ) - กลุ่มเดียวกับ breakdowns() ผ่าน groupKey() · ว่างก่อน แล้วเริ่มเช่าได้เร็วสุด
    $rank = fn ($r) => $r['state'] === 'vacant' ? 0 : ($r['available_from'] !== null && $r['state'] !== 'project' ? 1 : ($r['state'] === 'project' ? 2 : 3));
    $groupRows = [];
    foreach (array_keys($dims) as $dim) {
        foreach ($core as $r) {
            $groupRows[$dim][\App\Helpers\PortfolioOverview::groupKey($dim, $r)][] = $r;
        }
        foreach ($groupRows[$dim] ?? [] as $key => $list) {
            usort($list, fn ($a, $b) => [$rank($a), $a['available_from']?->timestamp ?? PHP_INT_MAX, $a['code']] <=> [$rank($b), $b['available_from']?->timestamp ?? PHP_INT_MAX, $b['code']]);
            $groupRows[$dim][$key] = $list;
        }
    }
@endphp
@if($first)
<section class="opf-card" id="opfZones" aria-labelledby="opfZonesTitle" data-opf-reveal>
    <div class="opf-card-hd">
        <h2 class="opf-card-title" id="opfZonesTitle"><span class="opf-ico"><i class="bi bi-geo-alt" aria-hidden="true"></i></span><span>แยกตามทำเลและประเภท</span></h2>
        <p class="opf-card-sub">แต่ละทำเลมีทรัพย์ว่าง จะว่าง และไม่ว่าง/จองกี่หลัง พร้อมอัตราการเช่าของทำเลนั้น · กดจำนวนหลังเพื่อดูว่ามีหลังไหนบ้าง</p>
    </div>
    <div class="opf-tabs" role="tablist">
        @foreach($dims as $dim => $label)
            <button type="button" class="opf-tab" role="tab" data-opf-tab="{{ $dim }}" aria-selected="{{ $dim === $first ? 'true' : 'false' }}"><span>{{ $label }}</span></button>
        @endforeach
    </div>
    <div class="opf-legend">
        <span><i class="opf-key" style="background: {{ $green }}"></i>ว่าง</span>
        <span><i class="opf-key is-soon"></i>จะว่างใน 90 วัน</span>
        <span><i class="opf-key" style="background: {{ $red }}"></i>ไม่ว่าง/จอง</span>
        <span><i class="opf-key is-other"></i>อื่นๆ</span>
    </div>
    @foreach($dims as $dim => $label)
        <ul class="opf-zones" data-opf-tabpane="{{ $dim }}"@if($dim !== $first) hidden @endif>
            @foreach($bd[$dim]['rows'] as $g)
                <li class="opf-zone" style="--i: {{ $loop->index }}">
                    <div class="opf-zone-hd">
                        <span class="opf-zone-name">@if($g['icon'])<i class="bi {{ $g['icon'] }}" aria-hidden="true"></i>@endif<span>{{ $g['label'] }}</span></span>
                        @php $inGroup = $groupRows[$dim][$g['label']] ?? []; $zid = 'opfzl-'.$dim.'-'.$loop->index; @endphp
                        @if($inGroup)
                            <button type="button" class="opf-zone-total opf-zone-tog" data-opf-zone-tog aria-expanded="false" aria-controls="{{ $zid }}" aria-label="ดูว่า {{ $g['label'] }} มีหลังไหนบ้าง"><span class="opf-zt"><b class="opf-num">{{ number_format($g['total']) }}</b> หลัง</span><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                        @else
                            <span class="opf-zone-total"><b class="opf-num">{{ number_format($g['total']) }}</b> หลัง</span>
                        @endif
                        @if($g['occupancy'] !== null)
                            <span class="opf-zone-rate"><span class="opf-zt"><b class="opf-num">{{ $pct($g['occupancy']) }}%</b> เช่าแล้ว</span></span>
                        @else
                            <span class="opf-zone-rate is-apart">คิดแยก</span>
                        @endif
                    </div>
                    <div class="opf-zone-track" style="width: {{ max(8, round($g['total'] / $bd[$dim]['max'] * 100, 2)) }}%">
                        <div class="opf-zone-bar" role="img"
                             aria-label="{{ $g['label'] }}: ว่าง {{ $g['vacant'] }} จะว่าง {{ $g['soon'] }} ไม่ว่าง/จอง {{ $g['later'] }} อื่นๆ {{ $g['other'] }}">
                            @if($g['vacant'])<i style="flex: {{ $g['vacant'] }}; background-color: {{ $green }}"><span>{{ $g['vacant'] }}</span></i>@endif
                            @if($g['soon'])<i class="is-soon" style="flex: {{ $g['soon'] }}"><span>{{ $g['soon'] }}</span></i>@endif
                            @if($g['later'])<i style="flex: {{ $g['later'] }}; background-color: {{ $red }}"><span>{{ $g['later'] }}</span></i>@endif
                            @if($g['other'])<i class="is-other" style="flex: {{ $g['other'] }}"><span>{{ $g['other'] }}</span></i>@endif
                        </div>
                    </div>
                    @if($inGroup)
                        <div class="opf-zone-list" id="{{ $zid }}" hidden>
                            <ul class="opf-zl">
                                @foreach(array_slice($inGroup, 0, $zlFold) as $r)
                                    @include('portfolio.partials.zone-item', ['r' => $r, 'toneOf' => $toneOf, 'today' => $today])
                                @endforeach
                            </ul>
                            @if(count($inGroup) > $zlFold)
                                <details class="opf-zl-rest">
                                    <summary><span>แสดงอีก {{ count($inGroup) - $zlFold }} หลัง</span><i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
                                    <ul class="opf-zl">
                                        @foreach(array_slice($inGroup, $zlFold) as $r)
                                            @include('portfolio.partials.zone-item', ['r' => $r, 'toneOf' => $toneOf, 'today' => $today])
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endforeach
</section>
@endif
