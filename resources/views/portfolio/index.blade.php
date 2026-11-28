@extends('layouts.app')

@section('title', 'วิเคราะห์พอร์ตทรัพย์')
@section('breadcrumb', 'ทรัพย์ว่างและวันเริ่มเช่าได้ ของทรัพย์ในความดูแล')

{{-- วิเคราะห์พอร์ตทรัพย์ของผู้บริหารโครงการ - ข้อมูลและส่วนประกอบแบบเดียวกับ happyest /host/portfolio (owner-portfolio/index.blade.php)
     ตัวเลขทุกจุดจาก App\Helpers\PortfolioOverview (กฎชุดเดียวกับ happyest PropertyOverviewService::build()) · ต่างแค่ชุดทรัพย์และคำที่หมายถึงเจ้าของ
     หน้าตาเป็นของระบบผู้บริหารโครงการ (หัวหน้าการ์ดเขียวเข้ม การ์ดขาว แคปซูลเทา ฟอนต์ของระบบ - user, 2026-11-28)
     สไตล์: resources/css/portfolio.css (ผ่าน app.css) · สคริปต์: partials/script.blade.php --}}
@php
    $po = \App\Helpers\PortfolioOverview::class;
    $k = $data['kpis'];
    $pools = $k['pools'];
    $today = $data['today'];
    $all = $data['all_rows'];
    $core = $data['rows'];
    $fc = $data['forecast'];
    $months = array_values(array_filter($fc['months'], fn ($m) => ! $m['is_past']));
    $trend = $data['trend'];
    $pct = fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format($v, 1), '0'), '.');
    $excluded = ['deposit' => $pools['deposit']['count'], 'project' => $pools['project']['count']];
    $colorOf = fn ($slug, $fallback) => $statusCounts[$slug]['color'] ?? $fallback;
    $green = $colorOf('available', '#28a745');
    $red = $colorOf('unavailable', '#dc3545');
    $upLabel = $po::upcomingLabel($k['upcoming_from'], $k['upcoming_to']);
    // "ธ.ค. 69 - มี.ค. 70" (ช่วงเริ่มต้นเดือน-สิ้นเดือนเสมอ upcomingWindow())
    $monthOf = fn ($d) => \Illuminate\Support\Str::after($po::thaiDateShort($d), ' ');
    $upRange = $monthOf($k['upcoming_from']).' - '.$monthOf($k['upcoming_to']);
    $views = array_sum(array_column($core, 'views'));
    $contacts = array_sum(array_column($core, 'contacts'));
    // การ์ด/ข้อความยอดคนเห็นประกาศ แสดงเมื่อมีตัวเลขพอให้เห็นภาพ (ระบบนับเริ่ม พ.ย. 69 - ตัวเลขหลักหน่วยอ่านแล้วดูเหมือนไม่มีใครสนใจ)
    $showReach = $statsReady && $views >= 50;
    // ป้ายสถานะ "ว่าง" ด้านบนนับทุกหลัง การ์ด "ว่าง เช่าได้วันนี้" นับเฉพาะที่เช่าได้วันนี้ - บอกส่วนต่างที่การ์ด
    $availLater = count(array_filter($all, fn ($r) => ($r['area_status']['slug'] ?? null) === 'available' && $r['state'] !== 'vacant'));
    $availApart = count(array_filter($all, fn ($r) => $r['state'] === 'vacant' && $r['pool'] !== 'core'));

    // ลิงก์หน้าประกาศบนเว็บ (happyest) - หน้าเว็บบน production ไม่มี /public (แบบเดียวกับหน้าโฆษณา) · ไม่แสดงบนเว็บ = ไม่มีลิงก์
    $happyestPublic = rtrim(env('HAPPYEST_APP_URL', 'http://127.0.0.1/happyest/public'), '/');
    $happyestPageBase = app()->environment('production') ? preg_replace('#/public/?$#', '', $happyestPublic) : $happyestPublic;
    $propertyUrl = fn (array $r) => ($r['slug'] && ! in_array('hidden_web', $r['flags'], true))
        ? $happyestPageBase.'/property/'.rawurlencode($r['slug']) : null;

    // แถวของแต่ละเดือน (ทรัพย์หลัก ชุดเดียวกับกราฟ): เดือนนี้ = ว่างยกมา + ว่างเพิ่ม · เดือนต่อไป = ว่างเพิ่ม
    $currentYm = $today->format('Y-m');
    $byMonth = [];
    foreach ($core as $r) {
        if ($r['month'] === 'now') {
            $byMonth[$currentYm]['now'][] = $r;
        } elseif ($r['month'] !== null) {
            $byMonth[$r['month']]['new'][] = $r;
        }
    }
    foreach ($byMonth as &$bm) {
        if (! empty($bm['new'])) {
            usort($bm['new'], fn ($a, $b) => [$a['available_from'], $a['code']] <=> [$b['available_from'], $b['code']]);
        }
        if (! empty($bm['now'])) {
            usort($bm['now'], fn ($a, $b) => [$b['vacant_days'] ?? -1, $a['code']] <=> [$a['vacant_days'] ?? -1, $b['code']]);
        }
    }
    unset($bm);
    $heightOf = fn ($m) => $m['is_current'] ? $m['total'] : $m['new'];
    // ชื่อประกาศที่ขึ้นต้นด้วยรหัส ตัดรหัสออก (รหัสอยู่หน้าชื่อแล้ว)
    $titleOf = fn ($r) => ($r['code'] !== '' && str_starts_with($r['title'], $r['code']))
        ? (ltrim(substr($r['title'], strlen($r['code'])), " \t-:·") ?: $r['title']) : $r['title'];
    $defaultMonth = collect($months)->first(fn ($m) => $heightOf($m) > 0)['ym'] ?? null;
    $noVacancyAhead = $all && ! $defaultMonth;

    // ทรัพย์ที่ไม่นับในตัวเลข/กราฟ (ที่ดิน·ทรัพย์คิดแยก / โครงการในอนาคต) แสดงแยกในส่วน "ทรัพย์อื่นในพอร์ต" ท้ายหน้า
    $others = [
        'deposit' => array_values(array_filter($all, fn ($r) => $r['pool'] === 'deposit')),
        'project' => array_values(array_filter($all, fn ($r) => $r['pool'] === 'project')),
    ];
    foreach ($others as &$grp) {
        usort($grp, fn ($a, $b) => [$a['available_from']?->timestamp ?? PHP_INT_MAX, $a['code']] <=> [$b['available_from']?->timestamp ?? PHP_INT_MAX, $b['code']]);
    }
    unset($grp);

    // รายการทีละหลัง (เฉพาะทรัพย์ให้เช่า ชุดเดียวกับตัวเลข): ว่างก่อน (ว่างนานสุดก่อน) → จะเริ่มเช่าได้เร็วสุด → อื่นๆ
    $list = $core;
    usort($list, function ($a, $b) {
        $rank = fn ($r) => match (true) {
            $r['state'] === 'vacant' => 0,
            $r['available_from'] !== null && $r['state'] !== 'project' => 1,
            $r['state'] === 'project' => 2,
            default => 3,
        };

        return [$rank($a), $a['state'] === 'vacant' ? -($a['vacant_days'] ?? 0) : 0, $a['available_from']?->timestamp ?? PHP_INT_MAX, $a['code']]
            <=> [$rank($b), $b['state'] === 'vacant' ? -($b['vacant_days'] ?? 0) : 0, $b['available_from']?->timestamp ?? PHP_INT_MAX, $b['code']];
    });
    $tagCount = [
        'vacant' => count(array_filter($core, fn ($r) => $r['state'] === 'vacant')),
        'soon' => count(array_filter($core, fn ($r) => $po::isSoon($r, $today))),
        'taken' => count(array_filter($core, fn ($r) => $r['taken'])),
    ];

    // ประโยคสรุปในฮีโร่: หัวเรื่อง = % พื้นที่ที่มีสัญญาเช่ารองรับ (ตัวเลขเดียวกับวงอัตราการเช่า) · บรรทัดรอง = ขนาดพอร์ต
    // ไม่มีทรัพย์ให้เช่า หรือ 0% = หัวเรื่องเดิม "พอร์ตทรัพย์ในความดูแลของ ..."
    $headline = [];
    if ($core && ($k['occupancy'] ?? 0) > 0) {
        $headline[] = 'ทรัพย์ให้เช่า <b class="opf-num">'.number_format(count($core)).'</b> หลัง';
        if ($pools['core']['sqm'] > 0) {
            $headline[] = 'พื้นที่รวม <b class="opf-num">'.number_format(round($pools['core']['sqm'])).'</b> ตร.ม.';
        }
    }

    $ringPct = $k['occupancy'] ?? 0;
    $litTicks = (int) round($ringPct / 100 * 60);

    // โทนของทรัพย์แต่ละหลัง (เส้นขอบฟ้าด้านบนและแถบสรุปท้ายการ์ด): safe ไม่ว่าง/จอง · soon ใกล้ครบ · ready ว่างเช่าได้วันนี้ · project โครงการในอนาคต · none รอข้อมูล
    $toneOf = function (array $r) use ($po, $today): string {
        $soon = $po::isSoon($r, $today);
        $from = $r['available_from'];

        return match (true) {
            $r['state'] === 'vacant' => 'ready',
            $r['taken'] && $r['current_end'] => $soon ? 'soon' : 'safe',
            $r['state'] === 'project' => 'project',
            $from && $from->gt($today) => 'soon',
            default => 'none',
        };
    };
    $toneLabel = ['safe' => 'ไม่ว่าง/จอง', 'soon' => 'สัญญาใกล้ครบ', 'ready' => 'ว่างเช่าได้ตอนนี้', 'project' => 'โครงการในอนาคต', 'none' => 'รอข้อมูลสัญญา'];

    // เส้นขอบฟ้า: 1 หลัง = 1 ตึก · กว้าง/สูงตาม ตร.ม. · เรียงตามโทน (ตึกใหญ่อยู่กลางกลุ่ม)
    $skyGroups = ['safe' => [], 'soon' => [], 'ready' => [], 'project' => [], 'none' => []];
    foreach ($core as $r) {
        $skyGroups[$toneOf($r)][] = $r;
    }
    $toneCount = array_map('count', $skyGroups);
    $maxSqm = max(1, ...array_map(fn ($r) => (float) ($r['sqm'] ?? 0), $core ?: [[]]));
    $skyline = [];
    foreach ($skyGroups as $tone => $rows) {
        usort($rows, fn ($a, $b) => ($b['sqm'] ?? 0) <=> ($a['sqm'] ?? 0));
        $left = [];
        $right = [];
        foreach ($rows as $i => $r) {
            if ($i % 2 === 0) {
                $right[] = $r;
            } else {
                array_unshift($left, $r);
            }
        }
        foreach (array_merge($left, $right) as $r) {
            $rel = ($r['sqm'] ?? 0) > 0 ? sqrt($r['sqm'] / $maxSqm) : .5;
            $skyline[] = ['r' => $r, 'tone' => $tone, 'h' => round(34 + 66 * $rel), 'g' => round(max(.45, $rel) * 10, 1), 'roof' => $r['id'] % 3];
        }
    }
@endphp

@section('content')
{{-- ก่อนวาดกราฟ: มี JS = เริ่มจากศูนย์แล้วค่อยเล่นเมื่อเลื่อนมาเห็น · ไม่มี JS / ไฟล์สคริปต์โหลดไม่ขึ้น = เห็นตัวเลขเต็ม (ไม่ค้างหน้าว่าง) --}}
<script>
    document.documentElement.classList.add('opf-js');
    window.addEventListener('load', function () {
        if (!window.opfBooted) {
            document.documentElement.classList.remove('opf-js');
        }
    });
</script>
@php
    $statusTotal = array_sum(array_column($statusCounts, 'count'));
    $areaTotal = $pools['core']['sqm'];
@endphp
<div class="opf-page">
<div class="opf-cq">
    {{-- ══════════ HERO (การ์ดเขียวเข้มแบบหน้าหลัก/บันทึกมิเตอร์ของระบบ · หน้าปัด + เส้นขอบฟ้าอยู่ในการ์ดแทนแถบสถิติ) ══════════ --}}
    <header class="opf-hero ag-hero relative overflow-hidden rounded-2xl mb-6 p-4 sm:p-5 lg:p-6">
        <div class="hero-shimmer-bar"></div>
        <div class="hero-glow" style="width:220px;height:220px;top:-60px;right:-60px;background:rgba(154,216,114,0.12);"></div>
        <div class="hero-glow" style="width:140px;height:140px;bottom:-40px;left:30%;background:rgba(70,132,50,0.10);animation-delay:2s;"></div>
        <div class="hero-blob-1 pointer-events-none absolute -top-10 -right-10 w-44 h-44 rounded-full bg-brand-700 opacity-30"></div>
        <div class="hero-blob-2 pointer-events-none absolute top-2 right-14 w-24 h-24 rounded-full bg-brand-600 opacity-20"></div>
        <div class="hero-blob-3 pointer-events-none absolute -bottom-8 right-4 w-32 h-32 rounded-full bg-brand-800 opacity-40"></div>

        <div class="relative flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 sm:gap-4" style="z-index:2;">
            <div class="hero-text-row min-w-0">
                <p class="text-xs font-medium mb-1" style="color: var(--ag-hero-muted)">พอร์ตทรัพย์ในความดูแลของ {{ $managerName }}</p>
                @if($headline)
                    {{-- ประโยคสรุป (ข้อสรุปก่อนรายละเอียด) --}}
                    <h2 class="text-xl lg:text-2xl font-black text-brand-950 leading-tight">พื้นที่ <span class="opf-hl"><span class="opf-num" data-opf-count>{{ $pct($k['occupancy']) }}</span>%</span> <span class="opf-keep">มีสัญญาเช่ารองรับ</span></h2>
                    <p class="text-sm mt-1.5" style="color: var(--ag-hero-text)">{!! implode(' · ', array_map(fn ($part) => '<span class="opf-nw">'.$part.'</span>', $headline)) !!}</p>
                @else
                    <h2 class="text-xl lg:text-2xl font-black text-brand-950 leading-tight">วิเคราะห์พอร์ตทรัพย์</h2>
                @endif
                @if($all)
                    <p class="opf-sub"><span class="opf-live" aria-hidden="true"></span>ข้อมูล ณ {{ $po::thaiDateShort($data['generated_at']) }} {{ $data['generated_at']->format('H:i') }} น. · คิดจากสัญญาเช่าจริงในระบบ ชุดเดียวกับที่ทีมมีสุขใช้วางแผนหาผู้เช่า</p>
                @endif
            </div>
            <div class="hero-badge-row flex-shrink-0 opf-hero-actions">
                @if($core)
                    <button type="button" class="opf-hero-link" data-opf-present aria-pressed="false">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 13v-1m4 1v-3m4 3V8M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/></svg>
                        <span>นำเสนอเต็มจอ</span>
                    </button>
                @endif
                <a href="{{ route('properties.index') }}" class="opf-hero-link is-primary">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span>ทรัพย์ในความดูแล</span>
                </a>
            </div>
        </div>
            @if($all)
                <div class="opf-hero-panel hero-stats-row">
                    {{-- หน้าปัดอัตราการเช่า: 60 ขีด ไฟติดไล่ตามเข็มนาฬิกาถึงเปอร์เซ็นต์จริง --}}
                    <div class="opf-ring" data-opf-ring>
                        <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
                            @for($t = 0; $t < 60; $t++)
                                <line class="opf-tick{{ $t % 5 === 0 ? ' is-major' : '' }}{{ $t < $litTicks ? ' is-on' : '' }}{{ $litTicks > 0 && $t === $litTicks - 1 ? ' is-end' : '' }}" x1="60" y1="{{ $t % 5 === 0 ? 4 : 8 }}" x2="60" y2="17" transform="rotate({{ $t * 6 }} 60 60)" style="--k: {{ $t }}"/>
                            @endfor
                        </svg>
                        <div class="opf-ring-text">
                            <b class="opf-num" data-opf-count>{{ $pct($k['occupancy']) }}@if($k['occupancy'] !== null)<small>%</small>@endif</b>
                            <span>อัตราการเช่า</span>
                        </div>
                    </div>
                    <div class="opf-hero-main">
                        @if($k['occupancy'] !== null)
                            <p class="opf-hero-cap">พื้นที่ที่ไม่ว่างหรือจองแล้ว</p>
                            <p class="opf-hero-big"><b class="opf-num" data-opf-count>{{ number_format(round($k['taken_sqm'])) }}</b><span>จาก <span class="opf-num">{{ number_format(round($k['rentable_sqm'])) }}</span> ตร.ม.</span></p>
                        @else
                            <p class="opf-hero-cap">ยังไม่มีทรัพย์ที่คิดอัตราการเช่าได้</p>
                            <p class="opf-hero-note">ที่ดินและโครงการในอนาคตคิดแยก</p>
                        @endif
                        @if(! $headline)
                            <p class="opf-hero-total"><i class="bi bi-buildings" aria-hidden="true"></i><span>ทรัพย์ให้เช่า <b class="opf-num">{{ number_format(count($core)) }}</b> หลัง@if($areaTotal > 0) · พื้นที่รวม <b class="opf-num">{{ number_format(round($areaTotal)) }}</b> ตร.ม.@endif</span></p>
                        @endif
                    </div>
                    {{-- สถานะ: จุดสีระบบ + ชื่อ + จำนวน บนแคปซูลกระจก --}}
                    <ul class="opf-status-list" aria-label="สถานะพื้นที่ตอนนี้">
                        @foreach($statusCounts as $s)
                            @if($s['count'] > 0)
                                <li><i class="opf-sdot" style="background-color: {{ $s['color'] }}" aria-hidden="true"></i><span>{{ $s['name'] }}</span><b class="opf-num">{{ number_format($s['count']) }}</b></li>
                            @endif
                        @endforeach
                    </ul>
                    {{-- เส้นขอบฟ้าของพอร์ต: ตึกหนึ่งหลัง = ทรัพย์หนึ่งหลัง (กดเพื่อไปที่การ์ดของหลังนั้น) --}}
                    @if($core)
                    <div class="opf-sky-wrap">
                        {{-- อยู่ก่อนกราฟในลำดับคีย์บอร์ด แต่ CSS วางไว้ใต้กราฟ: พอร์ตใหญ่ไม่ต้อง Tab ผ่านตึกนับร้อยหลังก่อนถึงปุ่มเลื่อน --}}
                        <div class="opf-sky-controls" data-opf-sky-controls aria-label="เลื่อนดูทรัพย์ในกราฟ" hidden>
                            <button type="button" class="opf-sky-step" data-opf-sky-prev aria-controls="opf-portfolio-sky" aria-label="ดูทรัพย์ช่วงก่อนหน้า">
                                <i class="bi bi-chevron-left" aria-hidden="true"></i><span>ก่อนหน้า</span>
                            </button>
                            <div class="opf-sky-state">
                                <strong><span class="opf-sky-range-prefix">กำลังดู </span><span class="opf-num" data-opf-sky-range>1 จาก {{ number_format(count($skyline)) }} หลัง</span></strong>
                                <span class="sr-only" data-opf-sky-announcement aria-live="polite" aria-atomic="true"></span>
                                <span class="opf-sky-progress" data-opf-sky-progress aria-hidden="true"><i></i></span>
                                <small id="opf-sky-help"><i class="bi bi-hand-index-thumb" aria-hidden="true"></i><span>กดลูกศร หรือปัดกราฟ</span></small>
                            </div>
                            <button type="button" class="opf-sky-step" data-opf-sky-next aria-controls="opf-portfolio-sky" aria-label="ดูทรัพย์ช่วงถัดไป">
                                <span>ถัดไป</span><i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="opf-sky" id="opf-portfolio-sky" data-opf-sky role="group" aria-label="ทรัพย์ในความดูแลแต่ละหลัง แตะเพื่อดูรายละเอียด" aria-describedby="opf-sky-help">
                            @foreach($skyline as $b)
                                @php $br = $b['r']; $bCode = $br['code'] !== '' ? $br['code'] : '#'.$br['id']; @endphp
                                <button type="button" class="opf-bldg is-{{ $b['tone'] }} is-roof{{ $b['roof'] }}" data-opf-go="{{ $br['id'] }}" tabindex="{{ $loop->first ? 0 : -1 }}" style="--h: {{ $b['h'] }}%; --g: {{ $b['g'] }}; --i: {{ min($loop->index, 28) }}" aria-label="{{ $bCode }} {{ $toneLabel[$b['tone']] }}@if($br['sqm']) {{ number_format($br['sqm']) }} ตร.ม.@endif">
                                    <i class="opf-bldg-b" aria-hidden="true"></i>
                                    {{-- รหัสทรัพย์บนยอดตึก: แนวนอนทุกหลัง · JS สลับระดับป้ายที่ชนกันและวาดเส้นชี้กลับมายังตึก --}}
                                    <span class="opf-bcode" aria-hidden="true">{{ $bCode }}</span>
                                    <span class="opf-tip" aria-hidden="true"><b>{{ $bCode }}</b> {{ $toneLabel[$b['tone']] }}@if($br['sqm']) · {{ number_format($br['sqm']) }} ตร.ม.@endif</span>
                                </button>
                            @endforeach
                        </div>
                        <ul class="opf-sky-legend" aria-label="ความหมายของตึก">
                            @foreach($toneLabel as $tone => $label)
                                @if($toneCount[$tone] > 0)
                                    <li class="is-{{ $tone }}"><i aria-hidden="true"></i><span>{{ $label }} <b class="opf-num">{{ number_format($toneCount[$tone]) }}</b></span></li>
                                @endif
                            @endforeach
                            <li class="opf-sky-how"><span><span class="opf-nw">1 ตึก = ทรัพย์ 1 หลัง</span> · <span class="opf-nw">ยิ่งสูงพื้นที่ยิ่งใหญ่</span> · <span class="opf-nw">กดตึกเพื่อดูรายละเอียด</span></span></li>
                        </ul>
                    </div>
                    @endif
                </div>
            @endif
    </header>

    <main class="opf-main">
        @if(! $all)
            {{-- ══════════ ยังไม่มีทรัพย์ที่ประกาศอยู่ ══════════ --}}
            <section class="opf-card opf-empty" data-opf-reveal>
                <span class="opf-ico opf-ico--lg"><i class="bi bi-buildings" aria-hidden="true"></i></span>
                @if($unpublished > 0)
                    <h2>ทรัพย์ในความดูแลยังไม่ได้ประกาศ</h2>
                    <p>มี {{ number_format($unpublished) }} รายการที่รออนุมัติหรือปิดประกาศอยู่ หน้านี้จะแสดงการวิเคราะห์เมื่อทรัพย์ประกาศบนเว็บแล้ว</p>
                    <a href="{{ route('properties.index') }}" class="opf-btn is-primary"><i class="bi bi-house-gear" aria-hidden="true"></i><span>ดูทรัพย์ในความดูแล</span></a>
                @else
                    <h2>ยังไม่มีทรัพย์ในความดูแล</h2>
                    <p>เมื่อคุณเป็นผู้บริหารโครงการของทรัพย์ที่ประกาศอยู่ ดูได้ที่นี่ว่าเดือนไหนว่าง ทำเลไหนเช่าดี และสัญญาเช่ารองรับไปถึงเมื่อไร</p>
                    <a href="{{ route('dashboard') }}" class="opf-btn is-primary"><i class="bi bi-house" aria-hidden="true"></i><span>กลับหน้าหลัก</span></a>
                @endif
            </section>
        @else
            @if(! $core)
                <section class="opf-card opf-empty" data-opf-reveal>
                    <span class="opf-ico opf-ico--lg"><i class="bi bi-buildings" aria-hidden="true"></i></span>
                    <h2>ยังไม่มีทรัพย์ให้เช่าที่คิดอัตราการเช่า</h2>
                    <p>ทรัพย์ในความดูแลตอนนี้เป็นที่ดิน/ทรัพย์คิดแยก หรือโครงการในอนาคต ดูรายการได้ด้านล่าง</p>
                </section>
            @else
            {{-- ══════════ ตัวเลขหลัก ══════════ --}}
            <section class="opf-kpis" aria-label="ตัวเลขสำคัญ">
                <a href="#opfList" class="opf-kpi is-ready" data-opf-filter-link="vacant" data-opf-reveal style="--d: 0ms">
                    <span class="opf-kpi-head"><span class="opf-ico"><i class="bi bi-door-open" aria-hidden="true"></i></span><span class="opf-kpi-label">ว่าง เช่าได้วันนี้</span></span>
                    <span class="opf-kpi-val"><b class="opf-num" data-opf-count>{{ number_format($k['vacant']) }}</b><span>หลัง</span></span>
                    <span class="opf-kpi-sub">
                        @if($availLater)
                            สถานะว่างอีก {{ $availLater }} หลัง <span class="opf-nw">เริ่มเช่าได้วันหลัง</span>
                        @elseif($availApart)
                            ไม่รวมที่ดิน/ทรัพย์คิดแยก {{ $availApart }} หลัง
                        @else
                            {{ $k['vacant'] ? 'ผู้เช่าเข้าอยู่ได้ทันที' : 'ไม่มีทรัพย์ว่างตอนนี้' }}
                        @endif
                    </span>
                </a>
                <a href="#opfMonths" class="opf-kpi is-soon" data-opf-reveal style="--d: 70ms">
                    {{-- ช่วงเดือนอยู่บรรทัดล่าง (เดิม "จะว่าง 1/12/69-31/3/70" หักกลางวันที่บนมือถือ) --}}
                    <span class="opf-kpi-head"><span class="opf-ico"><i class="bi bi-calendar-week" aria-hidden="true"></i></span><span class="opf-kpi-label">จะว่างใน {{ $po::UPCOMING_MONTHS }} เดือน</span></span>
                    <span class="opf-kpi-val"><b class="opf-num" data-opf-count>{{ number_format($k['upcoming']) }}</b><span>หลัง</span></span>
                    <span class="opf-kpi-sub" title="{{ $upLabel }}"><span class="opf-nw">{{ $upRange }}</span> <span class="opf-nw">{{ $k['upcoming'] ? 'หาผู้เช่าล่วงหน้าได้' : 'ไม่มีสัญญาครบ' }}</span></span>
                </a>
                <a href="#opfList" class="opf-kpi is-safe" data-opf-filter-link="taken" data-opf-reveal style="--d: 140ms">
                    <span class="opf-kpi-head"><span class="opf-ico"><i class="bi bi-shield-check" aria-hidden="true"></i></span><span class="opf-kpi-label">สัญญาเช่าเหลือเฉลี่ย</span></span>
                    @if($runway['months'] !== null)
                        <span class="opf-kpi-val"><b class="opf-num" data-opf-count>{{ $runway['months'] >= 10 ? number_format($runway['months']) : rtrim(rtrim(number_format($runway['months'], 1), '0'), '.') }}</b><span>เดือน</span></span>
                        <span class="opf-kpi-sub">จาก {{ number_format($runway['count']) }} หลังที่<span class="opf-nw">ไม่ว่าง/จอง</span>@if($runway['renewed']) · <span class="opf-nw">ต่อสัญญาแล้ว {{ number_format($runway['renewed']) }}</span>@endif</span>
                    @else
                        <span class="opf-kpi-val"><b class="opf-num">-</b></span>
                        <span class="opf-kpi-sub">ยังไม่มีสัญญาเช่าที่มีผล</span>
                    @endif
                </a>
                @if($showReach)
                    <a href="#opfList" class="opf-kpi is-reach" data-opf-reveal style="--d: 210ms">
                        <span class="opf-kpi-head"><span class="opf-ico"><i class="bi bi-eye" aria-hidden="true"></i></span><span class="opf-kpi-label">คนเห็นประกาศ 30 วัน</span></span>
                        <span class="opf-kpi-val"><b class="opf-num" data-opf-count>{{ number_format($views) }}</b><span>ครั้ง</span></span>
                        <span class="opf-kpi-sub">ติดต่อสอบถาม {{ number_format($contacts) }} ครั้ง</span>
                    </a>
                @else
                    <a href="#opfZones" class="opf-kpi is-reach" data-opf-reveal style="--d: 210ms">
                        <span class="opf-kpi-head"><span class="opf-ico"><i class="bi bi-geo-alt" aria-hidden="true"></i></span><span class="opf-kpi-label">ทำเล</span></span>
                        <span class="opf-kpi-val"><b class="opf-num" data-opf-count>{{ number_format(count($data['breakdowns']['district']['rows'])) }}</b><span>แห่ง</span></span>
                        <span class="opf-kpi-sub">{{ number_format(count($data['breakdowns']['province']['rows'])) }} จังหวัด</span>
                    </a>
                @endif
            </section>
            @if($excluded['deposit'] + $excluded['project'] > 0)
                <a href="#opfOthers" class="opf-note" data-opf-reveal>
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <span>ตัวเลขและกราฟด้านล่างนับทรัพย์ให้เช่า {{ number_format($pools['core']['count']) }} หลัง
                        @if($excluded['deposit'] || $excluded['project'])
                            ส่วน@if($excluded['deposit'])ที่ดิน/ทรัพย์คิดแยก {{ number_format($excluded['deposit']) }} หลัง@endif{{ '' }}@if($excluded['deposit'] && $excluded['project']) และ @endif{{ '' }}@if($excluded['project'])โครงการในอนาคต {{ number_format($excluded['project']) }} หลัง@endif แยกไว้ให้ดูท้ายหน้า <b>ดูเลย</b>
                        @endif
                    </span>
                </a>
            @endif

            {{-- ══════════ ทรัพย์ว่างรายเดือน ══════════ --}}
            <section class="opf-card" id="opfMonths" aria-labelledby="opfMonthsTitle" data-opf-reveal>
                <div class="opf-card-hd">
                    <h2 class="opf-card-title" id="opfMonthsTitle"><span class="opf-ico"><i class="bi bi-calendar3" aria-hidden="true"></i></span><span>เดือนไหนทรัพย์จะว่าง</span></h2>
                    <p class="opf-card-sub">นับตามวันเริ่มเช่าได้ (สัญญาจบ 30 พ.ย. = ว่างเดือน ธ.ค.) 12 เดือนข้างหน้า กดเดือนเพื่อดูว่าหลังไหน แล้วกดที่หลังนั้นเพื่อไปที่การ์ด</p>
                </div>
                @if($noVacancyAhead)
                    <div class="opf-win">
                        <span class="opf-ico opf-ico--win"><i class="bi bi-patch-check-fill" aria-hidden="true"></i></span>
                        <div><b>ทุกหลังมีสัญญาเช่ารองรับตลอด 12 เดือนข้างหน้า</b><span>ไม่มีทรัพย์ว่างและไม่มีสัญญาครบกำหนดถึง{{ $po::thaiMonthYear(end($months)['ym']) }}</span></div>
                    </div>
                @endif
                <div class="opf-legend">
                    <span><i class="opf-key" style="background: {{ $green }}"></i>ว่างยกมา (ว่างอยู่แล้ว)</span>
                    <span><i class="opf-key is-r0"></i>ต้นเดือน 1-10</span>
                    <span><i class="opf-key is-r1"></i>กลางเดือน 11-20</span>
                    <span><i class="opf-key is-r2"></i>ปลายเดือน 21-สิ้นเดือน</span>
                </div>
                <div class="opf-chart">
                    <div class="opf-chart-grid" aria-hidden="true">
                        <span style="bottom: 100%"><em>{{ $fc['scale'] }}</em></span>
                        <span style="bottom: 50%"><em>{{ $fc['scale'] / 2 == (int) ($fc['scale'] / 2) ? $fc['scale'] / 2 : '' }}</em></span>
                        <span class="is-zero" style="bottom: 0"><em>0</em></span>
                    </div>
                    <div class="opf-bars" data-opf-bars role="group" aria-label="จำนวนทรัพย์ที่ว่างแต่ละเดือน">
                        @foreach($months as $m)
                            @php
                                $h = $heightOf($m);
                                $carried = $m['is_current'] ? $m['carried'] : 0;
                                $yearMark = $loop->first || str_ends_with($m['ym'], '-01');
                            @endphp
                            <button type="button" class="opf-bar{{ $m['is_current'] ? ' is-current' : '' }}{{ $h ? '' : ' is-zero' }}" style="--i: {{ $loop->index }}"
                                    data-opf-month="{{ $m['ym'] }}" aria-pressed="{{ $m['ym'] === $defaultMonth ? 'true' : 'false' }}"
                                    aria-label="{{ $m['label'] }}: {{ $m['is_current'] ? 'ว่างยกมา '.$carried.' หลัง ว่างเพิ่ม '.$m['new'].' หลัง' : 'ว่างเพิ่ม '.$m['new'].' หลัง' }}">
                                <span class="opf-bar-plot">
                                    @php
                                        $bmRows = $byMonth[$m['ym']] ?? [];
                                        $newRows = $bmRows['new'] ?? [];
                                        usort($newRows, fn ($a, $b) => $a['range'] <=> $b['range']);
                                        $brickList = array_merge(array_fill(0, count($bmRows['now'] ?? []), 'n'), array_map(fn ($r) => 'r'.$r['range'], $newRows));
                                    @endphp
                                    <span class="opf-bar-stack" style="height: {{ round($h / $fc['scale'] * 100, 2) }}%">
                                        @if(count($brickList) === $h)
                                            {{-- อิฐหนึ่งก้อน = ทรัพย์หนึ่งหลัง (ตกลงมาวางทีละก้อน) --}}
                                            @foreach($brickList as $bi => $bc)
                                                <i class="{{ $bc === 'n' ? '' : 'is-'.$bc }}" style="--k: {{ $bi }}@if($bc === 'n'); background-color: {{ $green }}@endif"></i>
                                            @endforeach
                                        @else
                                            @if($carried)<i style="flex: {{ $carried }}; background-color: {{ $green }}"></i>@endif
                                            @foreach($m['ranges'] as $ri => $rc)
                                                @if($rc)<i class="is-r{{ $ri }}" style="flex: {{ $rc }}"></i>@endif
                                            @endforeach
                                        @endif
                                    </span>
                                @if($h)<span class="opf-bar-val opf-num" style="bottom: {{ round($h / $fc['scale'] * 100, 2) }}%">{{ $h }}</span>@endif
                                </span>
                                <span class="opf-bar-label">{{ $m['short'] }}@if($yearMark)<small>{{ ((int) substr($m['ym'], 0, 4) + 543) % 100 }}</small>@endif</span>
                            </button>
                        @endforeach
                    </div>
                </div>
                <div class="opf-month-panes">
                    @foreach($months as $m)
                        @php
                            $bm = $byMonth[$m['ym']] ?? [];
                            $paneTotal = count($bm['now'] ?? []) + count($bm['new'] ?? []);
                        @endphp
                        <div class="opf-pane" data-opf-pane="{{ $m['ym'] }}"@if($m['ym'] !== $defaultMonth) hidden @endif>
                            <div class="opf-pane-hd">
                                <h3 class="opf-pane-title">{{ $m['long'] }}</h3>
                                @if($paneTotal)<span class="opf-count">{{ number_format($paneTotal) }} หลัง</span>@endif
                            </div>
                            @if(! empty($bm['now']))
                                <p class="opf-pane-sub">ว่างอยู่แล้ว {{ count($bm['now']) }} หลัง</p>
                                <ul class="opf-mini">
                                    @foreach($bm['now'] as $r)
                                        <li><button type="button" class="opf-mini-item" data-opf-go="{{ $r['id'] }}" aria-label="{{ $r['code'] !== '' ? $r['code'] : '#'.$r['id'] }} กดเพื่อดูการ์ดของทรัพย์"><span class="opf-dot" style="background: {{ $green }}"></span><b>{{ $r['code'] !== '' ? $r['code'] : '#'.$r['id'] }}</b><span class="opf-mini-title">{{ \Illuminate\Support\Str::limit($titleOf($r), 40) }}</span><em class="is-ready">{{ $r['vacant_days'] !== null ? 'ว่างมา '.number_format($r['vacant_days']).' วัน' : 'พร้อมให้เช่า' }}</em></button></li>
                                    @endforeach
                                </ul>
                            @endif
                            @if(! empty($bm['new']))
                                <p class="opf-pane-sub">จะเริ่มเช่าได้ในเดือนนี้ {{ count($bm['new']) }} หลัง</p>
                                <ul class="opf-mini">
                                    @foreach($bm['new'] as $r)
                                        <li><button type="button" class="opf-mini-item" data-opf-go="{{ $r['id'] }}" aria-label="{{ $r['code'] !== '' ? $r['code'] : '#'.$r['id'] }} กดเพื่อดูการ์ดของทรัพย์"><span class="opf-dot is-r{{ $r['range'] }}"></span><b>{{ $r['code'] !== '' ? $r['code'] : '#'.$r['id'] }}</b><span class="opf-mini-title">{{ \Illuminate\Support\Str::limit($titleOf($r), 40) }}</span><em>เริ่มเช่าได้ {{ $po::thaiDateShort($r['available_from']) }}</em></button></li>
                                    @endforeach
                                </ul>
                            @endif
                            @if(empty($bm['now']) && empty($bm['new']))
                                <p class="opf-pane-empty"><i class="bi bi-shield-check" aria-hidden="true"></i><span>ไม่มีทรัพย์ว่างในเดือนนี้</span></p>
                            @endif
                        </div>
                    @endforeach
                </div>
                @if($fc['after'] > 0 && $fc['after_from'])
                    <p class="opf-foot">หลังจากนั้นอีก {{ number_format($fc['after']) }} หลัง เริ่มเช่าได้ตั้งแต่ {{ $po::thaiDateShort($fc['after_from']) }}</p>
                @endif
            </section>

            {{-- ══════════ พื้นที่ที่มีสัญญาเช่ารองรับ (อัตราการเช่าย้อนหลัง + ล่วงหน้าตามสัญญาที่มี) ══════════ --}}
            @if($trend['denominator'] > 0 && count($trend['points']) > 1)
                @include('portfolio.partials.trend', ['trend' => $trend])
            @endif

            {{-- ══════════ แยกตามทำเลและประเภท ══════════ --}}
            @include('portfolio.partials.zones', ['bd' => $data['breakdowns'], 'green' => $green, 'red' => $red, 'pct' => $pct, 'core' => $core, 'toneOf' => $toneOf, 'today' => $today])

            {{-- ══════════ ทรัพย์ทีละหลัง ══════════ --}}
            <section class="opf-card" id="opfList" aria-labelledby="opfListTitle" data-opf-reveal>
                <div class="opf-card-hd">
                    <h2 class="opf-card-title" id="opfListTitle"><span class="opf-ico"><i class="bi bi-list-ul" aria-hidden="true"></i></span><span>ทรัพย์ในความดูแลทีละหลัง</span></h2>
                    <p class="opf-card-sub">เรียงหลังที่ว่างก่อน แล้วหลังที่จะเริ่มเช่าได้เร็วที่สุด กดเพื่อเปิดหน้าประกาศ</p>
                </div>
                <div class="opf-filters" role="group" aria-label="กรองรายการ">
                    <button type="button" class="opf-chip" data-opf-filter="" aria-pressed="true"><span>ทั้งหมด</span><b class="opf-num">{{ count($list) }}</b></button>
                    @foreach(['vacant' => 'ว่าง', 'soon' => 'จะว่างใน 90 วัน', 'taken' => 'ไม่ว่าง/จอง'] as $tag => $label)
                        @if($tagCount[$tag] > 0)
                            <button type="button" class="opf-chip" data-opf-filter="{{ $tag }}" aria-pressed="false"><span>{{ $label }}</span><b class="opf-num">{{ $tagCount[$tag] }}</b></button>
                        @endif
                    @endforeach
                </div>
                {{-- 6 ใบแรก = แถวเต็มทั้ง 1, 2 และ 3 คอลัมน์ --}}
                @php $fold = 6; @endphp
                <ul class="opf-props{{ count($list) > $fold ? ' is-folded' : '' }}" data-opf-props>
                    @foreach($list as $r)
                        @include('portfolio.partials.row', ['r' => $r, 'today' => $today, 'showReach' => $showReach, 'more' => $loop->index >= $fold, 'idx' => $loop->index, 'toneOf' => $toneOf, 'link' => $propertyUrl($r)])
                    @endforeach
                </ul>
                @if(count($list) > $fold)
                    <button type="button" class="opf-more" data-opf-more aria-expanded="false">
                        <span>ดูทั้งหมดอีก {{ count($list) - $fold }} หลัง</span><i class="bi bi-chevron-down" aria-hidden="true"></i>
                    </button>
                @endif
            </section>
            @endif

            {{-- ══════════ ทรัพย์อื่นในพอร์ต (ไม่นับในตัวเลข/กราฟด้านบน) ══════════ --}}
            @include('portfolio.partials.others', ['others' => $others, 'toneOf' => $toneOf, 'today' => $today, 'propertyUrl' => $propertyUrl])

            <details class="opf-card opf-how" data-opf-reveal>
                <summary><span class="opf-ico opf-ico--sm"><i class="bi bi-question-circle" aria-hidden="true"></i></span><span class="opf-how-t">ตัวเลขในหน้านี้คิดยังไง</span><i class="bi bi-chevron-down opf-how-caret" aria-hidden="true"></i></summary>
                <ul>
                    <li><b>อัตราการเช่า</b> = พื้นที่ (ตร.ม.) ที่ไม่ว่างหรือจองแล้ว ÷ พื้นที่ที่ให้เช่าได้ทั้งหมด ไม่นับที่ดิน ทรัพย์ที่ไม่อยู่ในโครงการ และโครงการในอนาคต</li>
                    <li><b>เดือนที่ว่าง</b> = เดือนของวันเริ่มเช่าได้ คือวันถัดจากวันสิ้นสุดสัญญา ถ้าต่อสัญญาหรือมีผู้จองรอบถัดไปแล้วจะนับต่อจากรอบนั้น</li>
                    <li><b>ว่างยกมา</b> = ทรัพย์ที่ว่างอยู่แล้ววันนี้ · <b>ต้น/กลาง/ปลายเดือน</b> = วันที่ 1-10 / 11-20 / 21-สิ้นเดือน</li>
                    <li><b>สัญญาเช่าเหลือเฉลี่ย</b> = เวลาที่เหลือจนถึงวันเริ่มเช่าได้ของทุกหลังที่ไม่ว่าง/จอง เฉลี่ยตามขนาดพื้นที่</li>
                    <li><b>ทรัพย์ในพอร์ตนี้</b> = ทรัพย์ที่ประกาศอยู่บนเว็บและคุณเป็นผู้บริหารโครงการของทรัพย์นั้น</li>
                    <li><b>สถานะ</b> = สถานะพื้นที่ในระบบ เหมือนที่ลูกค้าเห็นบนเว็บ ตัวเลขอัปเดตทันทีเมื่อมีการจอง ต่อสัญญา หรือย้ายออก</li>
                </ul>
            </details>
        @endif
    </main>
</div>
    @if($core)
        {{-- แถบควบคุมโหมดนำเสนอ (ซ่อนจนกด "นำเสนอเต็มจอ" หรือเปิดด้วย ?present=1) · อยู่นอก .opf-cq: กล่องที่ใช้ container query ห้ามครอบ position: fixed --}}
        <div class="opf-deck" data-opf-deck role="toolbar" aria-label="ควบคุมการนำเสนอ" hidden>
            <button type="button" class="opf-deck-btn" data-opf-deck-prev aria-label="หัวข้อก่อนหน้า"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
            <div class="opf-deck-state" aria-live="polite"><b data-opf-deck-title>ภาพรวมพอร์ต</b><small class="opf-num" data-opf-deck-pos></small></div>
            <button type="button" class="opf-deck-btn" data-opf-deck-next aria-label="หัวข้อถัดไป"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
            <button type="button" class="opf-deck-btn is-exit" data-opf-deck-exit aria-label="ออกจากโหมดนำเสนอ"><i class="bi bi-x-lg" aria-hidden="true"></i><span>ออก</span></button>
        </div>
    @endif
</div>
@endsection

@push('styles')
{{-- ไอคอน Bootstrap Icons รุ่นเดียวกับ happyest (1.13.1) - ไอคอนประเภท/สถานะในฐานข้อมูลเป็นชื่อคลาส bi-* · ตัวหนังสือใช้ฟอนต์ของระบบ --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
@endpush

@push('scripts')
@include('portfolio.partials.script')
@endpush
