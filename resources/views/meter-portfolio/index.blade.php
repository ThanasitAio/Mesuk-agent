@extends('layouts.app')

{{-- วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟของผู้บริหารโครงการ (MeterPortfolioController::index()) - ข้อมูลและส่วนประกอบแบบเดียวกับ happyest /meters
     (customer/meters/index.blade.php มุมเจ้าของทรัพย์) ต่างแค่ชุดทรัพย์ (ทรัพย์ในความดูแล) · หน้าตาเป็นของระบบผู้บริหารโครงการ
     (หัวหน้าการ์ดเขียวเข้ม + แคปซูลเทา + การ์ดขาวแบบหน้าบันทึกมิเตอร์/หน้าหลัก - user, 2026-11-28)
     มีทรัพย์หลังเดียวจะไม่มาหน้านี้ (ไปหน้าทรัพย์เลย)
     หัวหน้า = ยอดรวมทุกหลังในความดูแล แสดงเป็นหน้าปัดตัวเลขแบบมิเตอร์จริง + กราฟ 12 เดือนจิ๋ว
     มีโครงการ: แท็บ รายโครงการ | รายหลัง (ทีละแบบ) · รายหลัง = ค้นหา + เรียง + ชิปโครงการ ทำงานในเบราว์เซอร์ ไม่โหลดหน้าใหม่
     ไม่มีสคริปต์ = แท็บและชิปเป็นลิงก์ธรรมดา (เซิร์ฟเวอร์เลือกแท็บ/โครงการให้) · สไตล์: resources/css/meter-portfolio.css (ผ่าน app.css) --}}
@section('title', 'วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ')
@section('breadcrumb', 'หน่วยน้ำ/ไฟรายโครงการและรายหลัง ของทรัพย์ในความดูแล')

@push('styles')
{{-- ไอคอน Bootstrap Icons (ไอคอนประเภทมิเตอร์/สถานะในการ์ด) รุ่นเดียวกับหน้าวิเคราะห์พอร์ตทรัพย์ --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
@endpush

@php
    $svc = \App\Helpers\MeterPortfolio::class;
    $tabs = $projects !== null;
    $cards = array_map(fn ($c, $i) => $c + ['i' => $i], $cards, array_keys($cards));
    $unitTotal = count($cards);
    $projectCount = $tabs ? collect($projects['items'])->where('id', '>', 0)->count() : 0;
    $invoiceUrl = route('tenant-invoices.index');
    // ประเภทที่มีในรายการ (ตัวเลือกเรียง "ใช้ไฟ/น้ำมากสุด")
    $cardTypes = collect($cards)->flatMap(fn ($c) => array_column($c['latest'], 'key'))->unique()->all();
    $sortTypes = array_values(array_filter(array_keys($svc::TYPE_META), fn ($t) => in_array($t, $cardTypes, true)));
    $showTools = $tabs || $unitTotal > 6;
    $yearOf = fn (array $col) => substr((string) ($col['year_num'] + 543), -2);
@endphp

@section('content')
{{-- ตั้งก่อนหน้าปัดถูกวาด: มีสคริปต์ = หน้าปัดเริ่มที่ 0 แล้วหมุนเมื่อเลื่อนมาเห็น (ไม่มีสคริปต์ = หมุนตอนโหลดเลย) --}}
<script>document.documentElement.classList.add('cm-js');</script>
<div class="cm-page cm-index">
<div class="cm-cq">

    {{-- ── Hero (แบบเดียวกับหน้าหลัก/บันทึกมิเตอร์) ── --}}
    <div class="ag-hero relative overflow-hidden rounded-2xl mb-6 p-4 sm:p-5 lg:p-6">
        <div class="hero-shimmer-bar"></div>
        <div class="hero-glow" style="width:220px;height:220px;top:-60px;right:-60px;background:rgba(154,216,114,0.12);"></div>
        <div class="hero-glow" style="width:140px;height:140px;bottom:-40px;left:30%;background:rgba(70,132,50,0.10);animation-delay:2s;"></div>
        <div class="hero-blob-1 pointer-events-none absolute -top-10 -right-10 w-44 h-44 rounded-full bg-brand-700 opacity-30"></div>
        <div class="hero-blob-2 pointer-events-none absolute top-2 right-14 w-24 h-24 rounded-full bg-brand-600 opacity-20"></div>
        <div class="hero-blob-3 pointer-events-none absolute -bottom-8 right-4 w-32 h-32 rounded-full bg-brand-800 opacity-40"></div>

        <div class="relative flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 sm:gap-4" style="z-index:2;">
            <div class="hero-text-row min-w-0">
                @if($cards !== [])
                    <p class="text-xs font-medium mb-1" style="color: var(--ag-hero-muted)">
                        ทรัพย์ในความดูแล {{ number_format($unitTotal) }} หลัง@if($projectCount > 0) · {{ number_format($projectCount) }} โครงการ@endif
                    </p>
                @endif
                <h2 class="text-xl lg:text-2xl font-black text-brand-950 leading-tight">วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ</h2>
                <p class="text-sm mt-1.5" style="color: var(--ag-hero-text)">
                    หน่วยจากเลขมิเตอร์ที่ทีมงาน<span class="cm-nw">ยืนยันแล้ว</span> <span class="cm-nw">ยอดเงินดูที่ใบแจ้งหนี้</span>
                </p>
            </div>
            @if($cards !== [])
                <div class="hero-badge-row flex-shrink-0">
                    <a href="{{ $invoiceUrl }}"
                       class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-brand-700 transition-colors">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        ใบแจ้งหนี้ผู้เช่า
                    </a>
                </div>
            @endif
        </div>

        @if($summary)
            {{-- ยอดรวมทุกหลังในความดูแล ต่อประเภท (MeterPortfolio::projects()['summary']) ไฟกับน้ำไม่รวมกัน (หน่วยต่างกัน) --}}
            <div class="cm-hero-panel hero-stats-row {{ count($summary['types']) === 1 ? 'is-one' : '' }}">
                @foreach($summary['types'] as $s)
                    @php $l = $s['latest']; @endphp
                    <div class="cm-meter is-{{ $s['key'] }}" role="group" aria-label="{{ $s['label'] }}รวมทุกหลัง">
                        <div class="cm-meter-hd">
                            <span class="cm-meter-ico"><i class="bi {{ $s['icon'] }}" aria-hidden="true"></i></span>
                            <span class="cm-meter-name">{{ $s['label'] }}</span>
                            @if($l)<span class="cm-meter-month">{{ $l['month'] }}</span>@endif
                        </div>
                        @if($l)
                            <div class="cm-odo-row">
                                @include('meter-portfolio.partials.odometer', ['value' => $l['total'], 'type' => $s['key'], 'size' => 'lg', 'min' => 5, 'tag' => true])
                                <span class="cm-odo-unit">หน่วย <span class="cm-nw">รวมทุกหลัง</span></span>
                                <span class="sr-only">{{ $l['units'] }} หน่วย</span>
                            </div>
                            <p class="cm-meter-meta">
                                @if($l['step'])<span class="cm-meter-step is-{{ $l['step']['dir'] }}" title="{{ $l['step']['text'] }}">{{ $l['step']['short'] }}</span>@endif
                                <span class="cm-nw">เฉลี่ย <b>{{ $l['per_unit'] }}</b> หน่วย/หลัง</span>
                            </p>
                            @if(! $l['complete'] || $l['recording'])
                                <div class="cm-meter-notes">
                                    @unless($l['complete'])
                                        <p class="cm-meter-note"><i class="bi bi-hourglass-split" aria-hidden="true"></i><span>{{ $l['coverage'] }}</span></p>
                                    @endunless
                                    @if($l['recording'])
                                        <p class="cm-meter-note"><i class="bi bi-hourglass-split" aria-hidden="true"></i><span>{{ $l['recording']['month'] }} กำลังจด <span class="cm-nw">({{ $l['recording']['coverage'] }})</span></span></p>
                                    @endif
                                </div>
                            @endif
                            @php $cols = $s['chart']['columns']; @endphp
                            @if(count($cols) > 1)
                                <div class="cm-mini" aria-hidden="true">
                                    <span class="cm-mini-bars {{ count($cols) > 6 ? 'is-many' : '' }}">
                                        @foreach($cols as $col)
                                            <span class="cm-mini-col {{ $col['now'] ? 'is-now' : '' }}" title="{{ $col['title'] }}">
                                                <span class="cm-mini-val {{ $col['value'] === null ? 'is-empty' : '' }}">{{ $col['value'] ?? '-' }}</span>
                                                <span class="cm-mini-bar is-{{ $col['state'] }}" style="--h: {{ $col['h'] }}; --k: {{ $loop->index }}"></span>
                                            </span>
                                        @endforeach
                                    </span>
                                    <span class="cm-mini-axis"><span>{{ $cols[0]['label'] }} {{ $yearOf($cols[0]) }}</span><span>{{ end($cols)['label'] }} {{ $yearOf(end($cols)) }}</span></span>
                                </div>
                            @endif
                        @else
                            <p class="cm-meter-empty">{{ $s['empty'] }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    @if($cards === [])
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
            <div class="w-12 h-12 bg-gray-50 rounded-xl flex items-center justify-center mx-auto mb-3">
                <i class="bi bi-speedometer text-2xl leading-none text-gray-300" aria-hidden="true"></i>
            </div>
            <p class="text-gray-700 font-semibold text-sm">ยังไม่มีมิเตอร์ที่ดูได้</p>
            <p class="text-gray-500 text-xs mt-1">มิเตอร์จะแสดงเมื่อทรัพย์ที่คุณดูแลเปิดระบบจดมิเตอร์</p>
        </div>
    @else
        @if($tabs || $showTools)
            @php
                $tabUrls = [
                    'projects' => request()->fullUrlWithQuery(['view' => null, 'page' => null, 'project' => null]),
                    'units' => request()->fullUrlWithQuery(['view' => 'units', 'project' => null]),
                ];
            @endphp
            {{-- แท็บ + เครื่องมือของแท็บที่เปิด (แคปซูลเทาแบบแท็บสถานะของหน้าบันทึกมิเตอร์) --}}
            <div class="cm-viewbar" data-cm-views>
                @if($tabs)
                    @php
                        $all = $projects['type'] === null;
                        $typeWord = $all ? 'น้ำ/ไฟ' : $svc::TYPE_META[$projects['type']]['label'];
                        $tabMeta = [
                            'projects' => ['id' => 'cmTabProjects', 'panel' => 'cmPanelProjects', 'icon' => 'bi-buildings', 'label' => 'รายโครงการ', 'n' => $projectCount],
                            'units' => ['id' => 'cmTabUnits', 'panel' => 'cmPanelUnits', 'icon' => 'bi-house-door', 'label' => 'รายหลัง', 'n' => $unitTotal],
                        ];
                    @endphp
                    <div class="cm-viewbar-top">
                        <div class="cm-tabs" role="tablist" aria-label="รูปแบบการดู">
                            @foreach($tabMeta as $key => $m)
                                <a href="{{ $tabUrls[$key] }}" class="cm-tab" role="tab" id="{{ $m['id'] }}" aria-controls="{{ $m['panel'] }}"
                                    aria-selected="{{ $view === $key ? 'true' : 'false' }}" data-cm-tab="{{ $key }}" @if($view !== $key) tabindex="-1" @endif>
                                    <i class="bi {{ $m['icon'] }}" aria-hidden="true"></i><span>{{ $m['label'] }}</span><span class="cm-tab-n">{{ number_format($m['n']) }}</span>
                                </a>
                            @endforeach
                        </div>
                        @if(count($projects['types']) > 1)
                            <nav class="cm-seg" aria-label="ประเภทมิเตอร์" data-cm-view="projects" @if($view !== 'projects') hidden @endif>
                                <a href="{{ request()->fullUrlWithQuery(['type' => null, 'view' => null, 'page' => null, 'project' => null]) }}" @if($all) aria-current="page" @endif><i class="bi bi-grid-fill" aria-hidden="true"></i>ทั้งหมด</a>
                                @foreach($projects['types'] as $t)
                                    <a href="{{ request()->fullUrlWithQuery(['type' => $t, 'view' => null, 'page' => null, 'project' => null]) }}" @if($projects['type'] === $t) aria-current="page" @endif>
                                        <i class="bi {{ $svc::TYPE_META[$t]['icon'] }} cm-type-{{ $t }}" aria-hidden="true"></i>{{ $svc::TYPE_META[$t]['label'] }}
                                    </a>
                                @endforeach
                            </nav>
                        @endif
                    </div>
                    <p class="cm-section-sub" data-cm-view="projects" @if($view !== 'projects') hidden @endif>รวมหน่วย{{ $typeWord }}ของทุกหลังที่คุณดูแล แยกตามโครงการ · {{ $projects['range'] }}</p>
                @endif
                {{-- รายหลัง: ค้นหา + เรียง + ชิปโครงการ (สคริปต์ท้ายไฟล์) · ไม่มีสคริปต์ ชิปเป็นลิงก์ ?project= --}}
                <div class="cm-tools" data-cm-view="units" data-cm-tools data-cm-project="{{ $project ?? '' }}" @if($tabs && $view !== 'units') hidden @endif>
                    <div class="cm-tools-row">
                        <div class="cm-search">
                            <label class="sr-only" for="cmSearch">ค้นหาทรัพย์</label>
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input type="search" id="cmSearch" class="cm-search-input" placeholder="ค้นหารหัสทรัพย์ หรือชื่อทรัพย์..." autocomplete="off" enterkeyhint="search" data-cm-search>
                            <button type="button" class="cm-search-x" data-cm-search-clear hidden aria-label="ล้างคำค้นหา"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                        </div>
                        @if($sortTypes !== [])
                            <div class="cm-sort">
                                <label class="sr-only" for="cmSort">เรียงลำดับ</label>
                                <i class="bi bi-sort-down" aria-hidden="true"></i>
                                <select id="cmSort" class="cm-sort-select" data-cm-sort>
                                    <option value="code">รหัส A-Z</option>
                                    @foreach($sortTypes as $t)
                                        <option value="{{ $t }}">{{ $t === 'electric' ? 'ไฟ' : 'น้ำ' }}มากสุด</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>
                    @if($tabs && count($groups) > 1)
                        <nav class="cm-chips" aria-label="เลือกโครงการ">
                            <a href="{{ route('meter-portfolio.index', ['view' => 'units']) }}" class="cm-chip" data-cm-chip="" @if($project === null) aria-current="true" @endif>ทุกโครงการ<span class="cm-chip-n">{{ number_format($unitTotal) }}</span></a>
                            @foreach($groups as $g)
                                <a href="{{ route('meter-portfolio.index', ['view' => 'units', 'project' => $g['id']]) }}" class="cm-chip" data-cm-chip="{{ $g['id'] }}" @if($project === $g['id']) aria-current="true" @endif>{{ $g['name'] }}<span class="cm-chip-n">{{ number_format($g['n']) }}</span></a>
                            @endforeach
                        </nav>
                    @endif
                </div>
            </div>
        @endif

        @if($tabs)
            {{-- รายโครงการ: 1 โครงการ = 1 การ์ด · ทั้งหมด = ไฟฟ้า + น้ำ คนละกราฟในการ์ดเดียว (MeterPortfolio::projects()) --}}
            <div class="cm-projects {{ $all && count($projects['shown']) > 1 ? 'is-all' : '' }}" id="cmPanelProjects" role="tabpanel" aria-labelledby="cmTabProjects"
                data-cm-view="projects" @if($view !== 'projects') hidden @endif>
                @if($projects['empty'])
                    <div class="cm-card cm-empty">
                        <span class="cm-empty-ico"><i class="bi bi-bar-chart-line" aria-hidden="true"></i></span>
                        <p>ยังไม่มีการจด{{ $typeWord }}ใน 12 เดือนล่าสุด</p>
                    </div>
                @else
                    {{-- ประเภทเดียว: การ์ดโครงการเรียง 2 คอลัมน์ · ทั้งหมด: การ์ดละแถว ไฟฟ้าซ้าย น้ำขวา (มือถือเรียงลง) --}}
                    <div class="cm-charts {{ ! $all && count($projects['items']) > 1 ? 'is-two' : '' }}">
                        @foreach($projects['items'] as $p)
                            <div class="cm-card cm-project" role="group" aria-label="โครงการ {{ $p['name'] }}">
                                <h3 class="cm-card-title">
                                    <span class="cm-card-heading">
                                        @if($all)
                                            <span class="cm-ico"><i class="bi bi-buildings" aria-hidden="true"></i></span>
                                        @else
                                            <span class="cm-ico is-{{ $projects['type'] }}"><i class="bi {{ $svc::TYPE_META[$projects['type']]['icon'] }}" aria-hidden="true"></i></span>
                                        @endif
                                        <span class="cm-project-name">{{ $p['name'] }}</span>
                                    </span>
                                    @if(isset($groups[$p['id']]))
                                        <a class="cm-pj-link tap-target-y" href="{{ route('meter-portfolio.index', ['view' => 'units', 'project' => $p['id']]) }}" data-cm-go-project="{{ $p['id'] }}"
                                            aria-label="ดูทีละหลังของ {{ $p['name'] }} ({{ $p['units'] }} หลัง)">{{ $p['units'] }} หลัง<i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                                    @else
                                        <small>{{ $p['units'] }} หลัง</small>
                                    @endif
                                </h3>
                                <div class="cm-pj-types">
                                    @foreach($p['types'] as $b)
                                        <div class="cm-pj-type cm-chart is-{{ $b['key'] }}">
                                            @if($all)
                                                <h4 class="cm-pj-type-title"><i class="bi {{ $b['icon'] }} cm-type-{{ $b['key'] }}" aria-hidden="true"></i>{{ $b['label'] }}</h4>
                                            @endif
                                            @if($b['chart'] === null)
                                                <p class="cm-project-empty"><i class="bi bi-info-circle" aria-hidden="true"></i>{{ $b['empty'] }}</p>
                                            @else
                                                @if($b['latest'])
                                                    @php $l = $b['latest']; @endphp
                                                    <div class="cm-kpis cm-project-kpis">
                                                        <div class="cm-kpi">
                                                            <small>รวม {{ $l['month'] }}</small>
                                                            <span class="cm-kpi-odo">
                                                                @include('meter-portfolio.partials.odometer', ['value' => $l['total'], 'type' => $b['key'], 'size' => 'md', 'min' => 5])
                                                                <span class="cm-kpi-unit">หน่วย</span>
                                                                <span class="sr-only">{{ $l['units'] }} หน่วย</span>
                                                            </span>
                                                            @if($l['step'])<span class="cm-step is-{{ $l['step']['dir'] }}">{{ $l['step']['text'] }}</span>@endif
                                                            @unless($l['complete'])<span class="cm-cover">{{ $l['coverage'] }}</span>@endunless
                                                        </div>
                                                        <div class="cm-kpi" title="หน่วยรวมของเดือนนั้น ÷ จำนวนหลังที่จดแล้ว">
                                                            <small>เฉลี่ยต่อหลัง</small>
                                                            <span class="cm-kpi-odo">
                                                                @include('meter-portfolio.partials.odometer', ['value' => $l['per_unit_value'], 'type' => $b['key'], 'size' => 'md', 'min' => 4])
                                                                <span class="cm-kpi-unit">หน่วย</span>
                                                                <span class="sr-only">{{ number_format(round($l['per_unit_value'])) }} หน่วย</span>
                                                            </span>
                                                        </div>
                                                    </div>
                                                    @if($l['recording'])
                                                        <p class="cm-project-note"><i class="bi bi-hourglass-split" aria-hidden="true"></i>{{ $l['recording']['month'] }} ยังจดไม่ครบ ({{ $l['recording']['coverage'] }})</p>
                                                    @endif
                                                @endif
                                                @include('meter-portfolio.partials.chart', ['ch' => $b['chart'], 'range' => $projects['range'], 'colUrl' => null])
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        {{-- รายหลัง: มีโครงการ = หัวข้อต่อโครงการ (listQuery() เรียงตามโครงการแล้ว) โครงการที่ไม่ได้เลือกซ่อนไว้ · ไม่มีโครงการ = รายการเดียว --}}
        <div class="cm-units" @if($tabs) id="cmPanelUnits" role="tabpanel" aria-labelledby="cmTabUnits" data-cm-view="units" @if($view !== 'units') hidden @endif @endif>
            @if($tabs)
                @foreach(collect($cards)->groupBy('group_id') as $gid => $list)
                    @php $g = $groups[$gid] ?? ['name' => $svc::projectName((int) $gid, ''), 'n' => count($list)]; @endphp
                    <div class="cm-unit-group" role="group" aria-labelledby="cmUnitGroup{{ $gid }}" data-cm-group="{{ $gid }}"
                        @if($project !== null && $project !== (int) $gid) hidden @endif>
                        <h2 class="cm-group-title" id="cmUnitGroup{{ $gid }}">
                            <span class="cm-card-heading">
                                <span class="cm-ico is-sm"><i class="bi {{ $gid > 0 ? 'bi-buildings' : 'bi-house-door' }}" aria-hidden="true"></i></span>
                                <span class="cm-project-name">{{ $g['name'] }}</span>
                            </span>
                            <small data-cm-group-n data-n="{{ count($list) }}">{{ number_format(count($list)) }} หลัง</small>
                        </h2>
                        <div class="cm-list">
                            @foreach($list as $c)
                                @include('meter-portfolio.partials.unit-card', ['c' => $c])
                            @endforeach
                        </div>
                    </div>
                @endforeach
            @else
                <div class="cm-unit-group" data-cm-group="">
                    <div class="cm-list">
                        @foreach($cards as $c)
                            @include('meter-portfolio.partials.unit-card', ['c' => $c])
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="cm-card cm-empty cm-noresult" data-cm-empty hidden>
                <span class="cm-empty-ico"><i class="bi bi-search" aria-hidden="true"></i></span>
                <p>ไม่พบทรัพย์ที่ตรงกับ "<span data-cm-empty-q></span>"</p>
                <span>ลองพิมพ์รหัสทรัพย์ เช่น {{ $cards[0]['code'] }}</span>
                <button type="button" class="cm-noresult-btn" data-cm-search-clear>ล้างคำค้นหา</button>
            </div>
        </div>
    @endif
</div>
</div>
@endsection

@push('scripts')
@include('meter-portfolio.partials.icon-align')
@endpush

@if($cards !== [])
@push('scripts')
<script>
/* วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ (สคริปต์เดียวกับ happyest customer/meters/index.blade.php)
   แท็บ รายโครงการ | รายหลัง: สลับทันทีไม่โหลดหน้าใหม่ + เขียน URL ไว้ (รีเฟรช/ย้อนกลับแล้วยังอยู่แท็บเดิม) · ←/→ เลื่อนแท็บ
   รายหลัง: ค้นหารหัส/ชื่อ (ทันทีที่พิมพ์) · เรียงตามรหัส/ใช้มากสุด (ภายในโครงการ) · ชิปโครงการ ซ่อนโครงการอื่น - ทุกหลังอยู่ในหน้าแล้ว */
(function () {
    // หน้าปัดตัวเลข: หมุนครั้งเดียวเมื่อเลื่อนมาเห็น (แท็บที่ซ่อนอยู่หมุนตอนเปิดแท็บ) · ไม่มี IntersectionObserver = หมุนทันที
    var odos = [].slice.call(document.querySelectorAll('[data-cm-odo]'));
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (!en.isIntersecting) return;
                en.target.classList.add('is-in');
                io.unobserve(en.target);
            });
        }, { threshold: 0, rootMargin: '0px 0px -6% 0px' });
        odos.forEach(function (o) { io.observe(o); });
    } else {
        odos.forEach(function (o) { o.classList.add('is-in'); });
    }

    var bar = document.querySelector('[data-cm-views]');
    var tabs = bar ? [].slice.call(bar.querySelectorAll('[data-cm-tab]')) : [];
    function show(tab) {
        var view = tab.getAttribute('data-cm-tab');
        tabs.forEach(function (t) {
            var on = t === tab;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            if (on) { t.removeAttribute('tabindex'); } else { t.setAttribute('tabindex', '-1'); }
        });
        [].forEach.call(document.querySelectorAll('[data-cm-view]'), function (el) {
            el.hidden = el.getAttribute('data-cm-view') !== view;
        });
        setUrl(tab.href);
    }
    function setUrl(href) {
        try { history.replaceState(history.state, '', href); } catch (e) { /* WebView ที่ห้ามแก้ URL: หน้ายังทำงานได้ */ }
    }
    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button) return;
            e.preventDefault();
            show(tab);
        });
        tab.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            e.preventDefault();
            var next = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
            next.focus();
            show(next);
        });
    });

    var tools = document.querySelector('[data-cm-tools]');
    if (!tools) return;
    var input = tools.querySelector('[data-cm-search]');
    var sort = tools.querySelector('[data-cm-sort]');
    var chips = [].slice.call(tools.querySelectorAll('[data-cm-chip]'));
    var groups = [].slice.call(document.querySelectorAll('[data-cm-group]'));
    var clears = [].slice.call(document.querySelectorAll('[data-cm-search-clear]'));
    var empty = document.querySelector('[data-cm-empty]');
    var emptyQ = document.querySelector('[data-cm-empty-q]');
    var project = tools.getAttribute('data-cm-project') || '';

    function apply() {
        var q = input.value.replace(/\s+/g, ' ').trim().toLowerCase();
        var shown = 0;
        groups.forEach(function (g) {
            var inProject = project === '' || g.getAttribute('data-cm-group') === project;
            var cards = [].slice.call(g.querySelectorAll('[data-cm-card]'));
            var n = 0;
            cards.forEach(function (c) {
                var ok = inProject && (q === '' || c.getAttribute('data-q').indexOf(q) !== -1);
                c.hidden = !ok;
                if (ok) n++;
            });
            g.hidden = n === 0;
            var count = g.querySelector('[data-cm-group-n]');
            if (count) {
                var total = cards.length;
                count.textContent = n < total ? 'พบ ' + n + ' จาก ' + total + ' หลัง' : total.toLocaleString('en-US') + ' หลัง';
            }
            shown += n;
        });
        clears[0].hidden = q === '';
        empty.hidden = shown > 0;
        emptyQ.textContent = input.value.trim();
    }

    var timer = null;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(apply, 80);
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && input.value !== '') { e.preventDefault(); input.value = ''; apply(); }
        if (e.key === 'Enter') { e.preventDefault(); input.blur(); }
    });
    clears.forEach(function (b) {
        b.addEventListener('click', function () { input.value = ''; apply(); input.focus(); });
    });

    if (sort) {
        sort.addEventListener('change', function () {
            var key = sort.value;
            groups.forEach(function (g) {
                var list = g.querySelector('.cm-list');
                var items = [].slice.call(list.querySelectorAll('[data-cm-card]'));
                items.sort(function (a, b) {
                    if (key !== 'code') {
                        var d = parseFloat(b.getAttribute('data-' + key)) - parseFloat(a.getAttribute('data-' + key));
                        if (d !== 0) return d;
                    }
                    return a.getAttribute('data-i') - b.getAttribute('data-i');
                });
                items.forEach(function (c) { list.appendChild(c); });
            });
        });
    }

    function pick(id, href) {
        project = id;
        chips.forEach(function (c) {
            if (c.getAttribute('data-cm-chip') === id) { c.setAttribute('aria-current', 'true'); } else { c.removeAttribute('aria-current'); }
        });
        tools.setAttribute('data-cm-project', id);
        apply();
        if (href) setUrl(href);
    }
    chips.forEach(function (chip) {
        chip.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button) return;
            e.preventDefault();
            pick(chip.getAttribute('data-cm-chip'), chip.href);
            chip.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        });
    });
    // การ์ดโครงการ "N หลัง ›" = ไปแท็บรายหลังของโครงการนั้นทันที (ไม่โหลดหน้าใหม่)
    [].forEach.call(document.querySelectorAll('[data-cm-go-project]'), function (a) {
        a.addEventListener('click', function (e) {
            var unitsTab = tabs.filter(function (t) { return t.getAttribute('data-cm-tab') === 'units'; })[0];
            if (!unitsTab || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button) return;
            e.preventDefault();
            show(unitsTab);
            pick(a.getAttribute('data-cm-go-project'), a.href);
            var top = bar.getBoundingClientRect().top + window.pageYOffset - 76;
            window.scrollTo(0, Math.max(0, top));
        });
    });
})();
</script>
@endpush
@endif
