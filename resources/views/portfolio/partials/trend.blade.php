{{-- % พื้นที่ที่มีสัญญาเช่ารองรับ ณ สิ้นแต่ละเดือน (PortfolioOverview occupancyTrend - เส้นเดียวกับ happyest owner-portfolio/partials/trend)
     ย้อนหลัง = เกิดขึ้นจริง (เส้นทึบ) · ล่วงหน้า = สัญญาที่มีอยู่ตอนนี้ ยังไม่รวมการต่อสัญญา/ผู้เช่าใหม่ (เส้นประ)
     กราฟสไตล์โปรแกรมกราฟ: เส้นโค้งเรียบ (monotone cubic - ไม่พุ่งเกินค่าจริง) · แกนตั้งปรับช่วงตามข้อมูล (บนสุด 100% เสมอ) · แสงใต้เส้น ·
     ชี้เมาส์/แตะ/ลากนิ้ว/ลูกศรบนคีย์บอร์ด = เส้นนำสายตา + กล่องข้อมูลของเดือนนั้น (partials/script.blade.php, trend)
     SVG ยืดเต็มกรอบ (non-scaling-stroke) จุดและป้ายเป็น HTML วางตาม % จึงไม่บิดตามความกว้าง --}}
@php
    $pts = $trend['points'];
    $n = count($pts);
    $W = 1000;
    $H = 240;
    $vals = array_map(fn ($p) => (float) ($p['pct'] ?? 0), $pts);
    // แกนตั้ง: ตัดช่วงว่างด้านล่างทิ้งให้เส้นขยับให้เห็นชัด (ต่ำสุดของข้อมูล - 8 ปัดลงเป็นสิบ) · บนสุด = 100% เสมอ
    $yMin = max(0, min(80, (int) (floor((min($vals ?: [0]) - 8) / 10) * 10)));
    $ySpan = 100 - $yMin;
    $xOf = fn ($i) => $n > 1 ? round($i / ($n - 1) * $W, 2) : $W / 2;
    $yOf = fn ($p) => round($H - ((($p ?? 0) - $yMin) / $ySpan) * $H, 2);
    $botOf = fn ($p) => round(((($p ?? 0) - $yMin) / $ySpan) * 100, 2);
    $nowIndex = 0;
    foreach ($pts as $i => $p) {
        if ($p['is_now']) {
            $nowIndex = $i;
        }
    }
    $nowPct = (float) ($pts[$nowIndex]['pct'] ?? 0);

    // เส้นโค้งเรียบผ่านทุกจุด (Fritsch-Carlson monotone cubic): ไม่โค้งเกินค่าสูง/ต่ำสุดของจุดข้างเคียง จึงไม่มีเส้นพุ่งเกิน 100%
    $smooth = function (array $idx) use ($pts, $xOf, $yOf): string {
        $x = [];
        $y = [];
        foreach ($idx as $i) {
            $x[] = $xOf($i);
            $y[] = $yOf($pts[$i]['pct'] ?? 0);
        }
        $m = count($x);
        if ($m < 2) {
            return '';
        }
        $d = [];
        for ($k = 0; $k < $m - 1; $k++) {
            $d[$k] = ($y[$k + 1] - $y[$k]) / ($x[$k + 1] - $x[$k]);
        }
        $t = [$d[0]];
        for ($k = 1; $k < $m - 1; $k++) {
            $t[$k] = ($d[$k - 1] * $d[$k] <= 0) ? 0 : ($d[$k - 1] + $d[$k]) / 2;
        }
        $t[$m - 1] = $d[$m - 2];
        for ($k = 0; $k < $m - 1; $k++) {
            if ($d[$k] == 0) {
                $t[$k] = 0;
                $t[$k + 1] = 0;

                continue;
            }
            $a = $t[$k] / $d[$k];
            $b = $t[$k + 1] / $d[$k];
            $s = $a * $a + $b * $b;
            if ($s > 9) {
                $tau = 3 / sqrt($s);
                $t[$k] = $tau * $a * $d[$k];
                $t[$k + 1] = $tau * $b * $d[$k];
            }
        }
        $path = 'M'.round($x[0], 2).' '.round($y[0], 2);
        for ($k = 0; $k < $m - 1; $k++) {
            $dx = ($x[$k + 1] - $x[$k]) / 3;
            $path .= ' C'.round($x[$k] + $dx, 2).' '.round($y[$k] + $t[$k] * $dx, 2)
                .' '.round($x[$k + 1] - $dx, 2).' '.round($y[$k + 1] - $t[$k + 1] * $dx, 2)
                .' '.round($x[$k + 1], 2).' '.round($y[$k + 1], 2);
        }

        return $path;
    };
    $area = fn (array $idx) => $smooth($idx).' L'.$xOf(end($idx)).' '.$H.' L'.$xOf($idx[0]).' '.$H.' Z';
    $pastIdx = range(0, $nowIndex);
    $futureIdx = range($nowIndex, $n - 1);
    $fmt = fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format($v, 1), '0'), '.');
    // ป้ายตัวเลขที่โชว์เสมอ: จุดแรก · วันนี้ · +6 เดือน · ท้ายสุด
    $marked = array_values(array_unique([0, $nowIndex, min($n - 1, $nowIndex + 6), $n - 1]));
    // ป้ายตัวเลขอยู่เหนือจุด · ถ้าเส้นใน 2 เดือนข้างเคียงสูงกว่าจุดนั้น (จุดแรกที่กำลังขึ้น จุดท้ายที่ไหลลง หรือท้องของกราฟ) เส้นจะพาดผ่านป้าย จึงวางป้ายใต้จุดแทน
    $labelBelow = function (int $i) use ($pts): bool {
        $v = $pts[$i]['pct'] ?? 0;
        foreach ([-2, -1, 1, 2] as $d) {
            if (isset($pts[$i + $d]) && ($pts[$i + $d]['pct'] ?? 0) > $v + 1) {
                return true;
            }
        }

        return false;
    };
    // แกนตั้ง 3 ขีด: บนสุด 100% · กลาง · ล่างสุด (ช่วงที่ปรับตามข้อมูล)
    $ticks = [100, $yMin + $ySpan / 2, $yMin];
    // ข้อความในกล่องข้อมูลตอนชี้ (เทียบกับ "วันนี้")
    $deltaOf = function (int $i) use ($pts, $nowIndex, $nowPct, $fmt): array {
        if ($i === $nowIndex) {
            return ['flat', 'ตัวเลขของวันนี้'];
        }
        $d = round((float) ($pts[$i]['pct'] ?? 0) - $nowPct, 1);
        if (abs($d) < 0.05) {
            return ['flat', 'เท่ากับวันนี้'];
        }

        return [$d > 0 ? 'up' : 'down', ($d > 0 ? 'สูงกว่า' : 'ต่ำกว่า').'วันนี้ '.$fmt(abs($d)).'%'];
    };
@endphp
<section class="opf-card" id="opfTrend" aria-labelledby="opfTrendTitle" data-opf-reveal>
    <div class="opf-card-hd">
        <h2 class="opf-card-title" id="opfTrendTitle"><span class="opf-ico"><i class="bi bi-shield-check" aria-hidden="true"></i></span><span>พื้นที่ที่มีสัญญาเช่ารองรับ</span></h2>
        <p class="opf-card-sub">กี่ % ของพื้นที่ {{ number_format(round($trend['denominator_sqm'])) }} ตร.ม. ไม่ว่างหรือจอง ณ สิ้นแต่ละเดือน · ชี้หรือลากนิ้วบนกราฟเพื่อดูทีละเดือน</p>
    </div>
    <div class="opf-legend">
        <span><i class="opf-key is-line"></i>เกิดขึ้นจริง</span>
        <span><i class="opf-key is-dash"></i>ตามสัญญาที่มีอยู่ตอนนี้ (ยังไม่รวมการต่อสัญญาและผู้เช่าใหม่)</span>
    </div>
    <div class="opf-trend" data-opf-trend>
        <div class="opf-trend-plot" data-opf-trend-plot tabindex="0" role="group" aria-label="กราฟพื้นที่ที่มีสัญญาเช่ารองรับรายเดือน ใช้ลูกศรซ้ายขวาเพื่อดูทีละเดือน">
            <div class="opf-chart-grid" aria-hidden="true">
                @foreach($ticks as $t)
                    <span class="{{ $t == $yMin ? 'is-zero' : '' }}" style="bottom: {{ $botOf($t) }}%"><em>{{ $fmt($t) }}%</em></span>
                @endforeach
            </div>
            <span class="opf-tr-future" style="left: {{ $xOf($nowIndex) / 10 }}%" aria-hidden="true"></span>
            <svg class="opf-trend-svg" viewBox="0 0 {{ $W }} {{ $H }}" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                <defs>
                    <linearGradient id="opfTrendFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#52a038" stop-opacity=".34"/>
                        <stop offset="1" stop-color="#52a038" stop-opacity="0"/>
                    </linearGradient>
                    <linearGradient id="opfTrendFillF" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#52a038" stop-opacity=".13"/>
                        <stop offset="1" stop-color="#52a038" stop-opacity="0"/>
                    </linearGradient>
                </defs>
                @if(count($futureIdx) > 1)
                    <path d="{{ $area($futureIdx) }}" fill="url(#opfTrendFillF)"/>
                @endif
                @if(count($pastIdx) > 1)
                    <path d="{{ $area($pastIdx) }}" fill="url(#opfTrendFill)"/>
                @endif
                @if(count($futureIdx) > 1)
                    <path class="opf-trend-line is-future" d="{{ $smooth($futureIdx) }}" vector-effect="non-scaling-stroke"/>
                @endif
                @if(count($pastIdx) > 1)
                    <path class="opf-trend-line" d="{{ $smooth($pastIdx) }}" vector-effect="non-scaling-stroke"/>
                @endif
            </svg>
            <span class="opf-trend-now" style="left: {{ $xOf($nowIndex) / 10 }}%" aria-hidden="true"></span>
            <span class="opf-tr-guide" aria-hidden="true"></span>
            <ol class="opf-tps">
                @foreach($pts as $i => $p)
                    @php [$dKind, $dText] = $deltaOf($i); @endphp
                    <li class="opf-tp{{ $p['future'] ? ' is-future' : '' }}{{ $p['is_now'] ? ' is-now' : '' }}{{ in_array($i, $marked, true) ? ' is-marked' : '' }}{{ $i === 0 ? ' is-first' : '' }}{{ $i === $n - 1 ? ' is-last' : '' }}{{ in_array($i, $marked, true) && $labelBelow($i) ? ' is-below' : '' }}"
                        style="left: {{ $xOf($i) / 10 }}%; bottom: {{ $botOf($p['pct']) }}%"
                        data-when="{{ $p['is_now'] ? 'วันนี้ · ' : '' }}{{ $p['label'] }} {{ $p['year'] }}"
                        data-kind="{{ $p['is_now'] ? 'ตัวเลขของวันนี้' : ($p['future'] ? 'ตามสัญญาที่มีอยู่' : 'เกิดขึ้นจริง') }}"
                        data-val="{{ $fmt($p['pct']) }}%"
                        data-sqm="{{ isset($p['occupied_sqm']) ? number_format(round($p['occupied_sqm'])) : '' }}"
                        data-delta-kind="{{ $dKind }}"
                        data-delta="{{ $dText }}"
                        data-future="{{ $p['future'] ? '1' : '0' }}">
                        <i aria-hidden="true"></i>
                        <span class="opf-tp-val opf-num" aria-hidden="true">{{ $fmt($p['pct']) }}%</span>
                        <span class="sr-only">{{ $p['label'] }} {{ $p['year'] }} {{ $fmt($p['pct']) }}%</span>
                    </li>
                @endforeach
            </ol>
            <div class="opf-tr-tip" data-opf-tip hidden aria-live="polite">
                <span class="opf-tr-tip-k"><i aria-hidden="true"></i><span data-k="when"></span></span>
                <span class="opf-tr-tip-row"><b class="opf-num" data-k="val"></b><em data-k="delta"></em></span>
                <span class="opf-tr-tip-s" data-k="sqm"></span>
            </div>
        </div>
        <ol class="opf-trend-axis" aria-hidden="true">
            @foreach($pts as $i => $p)
                <li class="{{ ($i - $nowIndex) % 2 !== 0 ? 'is-odd' : '' }}{{ $i === $nowIndex ? ' is-now' : '' }}" style="left: {{ $xOf($i) / 10 }}%">{{ $i === $nowIndex ? 'วันนี้' : $p['label'] }}@if($i === 0 || $p['label'] === 'ม.ค.')<small>{{ $p['year'] }}</small>@endif</li>
            @endforeach
        </ol>
    </div>
</section>
