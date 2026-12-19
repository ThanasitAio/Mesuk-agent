<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#eef6ea">
    <title>@yield('title', 'หน้าหลัก') - ระบบผู้บริหารโครงการ</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-icon.svg') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    {{-- ฟอนต์ IBM Plex Sans Thai ชุดไทยน้ำหนักปกติ (ตัวอักษรส่วนใหญ่ของทุกหน้า) - URL เดียวกับใน resources/css/font.css --}}
    <link rel="preload" href="{{ asset('css/fonts/ibm-plex-sans-thai/ibm-plex-sans-thai-thai-400-stack40.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        body { -webkit-tap-highlight-color: transparent; }
        .tap-effect:active { opacity: 0.7; transition: opacity 0.1s; }
        @keyframes sheetUp { from { transform: translateY(100%); } to { transform: translateY(0); } }
        .sheet-animate { animation: sheetUp 0.28s cubic-bezier(0.32,0.72,0,1); }
        /* Toast */
        @keyframes toastIn  { from { opacity:0; transform: translateX(110%); } to { opacity:1; transform: translateX(0); } }
        @keyframes toastOut { from { opacity:1; transform: translateX(0); } to { opacity:0; transform: translateX(110%); } }
        .toast-in  { animation: toastIn  0.35s cubic-bezier(0.21,1.02,0.73,1) forwards; }
        .toast-out { animation: toastOut 0.3s ease-in forwards; }
        .toast-progress { transition: width linear; }
        /* Modal */
        .modal-open .modal-panel { transform: translateY(0) !important; opacity: 1 !important; scale: 1 !important; }
        /* Date input overlay: hide native UI, full-area click to open picker */
        input[type="date"] { position: relative; cursor: pointer; }
        input[type="date"]::-webkit-calendar-picker-indicator {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            margin: 0;
            padding: 0;
            opacity: 0;
            cursor: pointer;
        }
        /* When date input is used as a transparent overlay (.date-overlay), hide all native text */
        .date-overlay::-webkit-datetime-edit { opacity: 0; }
        .date-overlay::-webkit-inner-spin-button { display: none; }
        [x-cloak] { display: none !important; }
    </style>
    @stack('styles')
</head>
<body class="bg-gray-50 font-sans antialiased">
{{-- คีย์บอร์ด/โปรแกรมอ่านหน้าจอ: กด Tab ครั้งแรกเจอปุ่มนี้ ข้ามเมนูไปที่เนื้อหาได้ทันที (มองไม่เห็นจนกว่าจะโฟกัส) --}}
<a href="#main-content" class="ag-skip">ข้ามไปยังเนื้อหา</a>
{{-- แถบซ้ายที่ผู้ใช้พับไว้ (จอใหญ่): ใส่คลาสก่อนวาดหน้า ไม่เห็นแถบเปิดแวบแล้วพับ --}}
<script>try { if (window.innerWidth >= 1024 && localStorage.getItem('agSidebarClosed') === '1') document.body.classList.add('ag-sidebar-closed'); } catch (e) {}</script>

@php
    // ─── เมนูทั้งระบบ (กำหนดที่เดียว: แถบซ้าย + แถบล่างมือถือใช้ชุดนี้) ─────────────────
    $isManager = (bool) session('agent_is_manager');
    $rentalRateAllowed = in_array(session('agent_code'), \App\Http\Controllers\RentalRateController::ALLOWED_AGENT_CODES, true);
    $isSysAdmin = session('agent_code') == '9999999';

    $svg = fn (string $paths, string $class = '') => '<svg' . ($class ? ' class="' . $class . '"' : '') . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
    $icons = [
        'home'      => '<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>',
        'analysis'  => '<path d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>',
        'pie'       => '<path d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>',
        'meterchart'=> '<path d="M8 13v-1m4 1v-3m4 3V8M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>',
        'monthly'   => '<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>',
        'building'  => '<path d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>',
        'collection'=> '<path d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>',
        'place'     => '<path d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>',
        'calendar'  => '<path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>',
        'bolt'      => '<path d="M13 10V3L4 14h7v7l9-11h-7z"/>',
        'gauge'     => '<path d="M4 16a8 8 0 1116 0M12 16l3.5-3.5M12 16h.01"/>',
        'doc'       => '<path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>',
        'fine'      => '<path d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>',
        'tag'       => '<path d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>',
        'bars'      => '<path d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>',
        'megaphone' => '<path d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/>',
        'clock'     => '<path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'refresh'   => '<path d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>',
        'user'      => '<path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>',
        'logout'    => '<path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>',
        'menu'      => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'chevron'   => '<path d="M9 5l7 7-7 7"/>',
        'down'      => '<path d="M19 9l-7 7-7-7"/>',
        'close'     => '<path d="M6 18L18 6M6 6l12 12"/>',
    ];
    $link = fn (string $route, string $pattern, string $label, string $icon, array $extra = []) => ['route' => $route, 'pattern' => $pattern, 'label' => $label, 'icon' => $icon] + $extra;

    // ตัวเลขงานค้างหลังเมนู ทรัพย์ / การจอง / แนบสลิป (MenuCounts, cache 5 นาที) = จำนวนเดียวกับปุ่ม/แถบในหน้านั้น
    $menuCounts = $isManager ? \App\Helpers\MenuCounts::forMenu(session('agent_code')) : [];
    $count = fn (string $key) => ['count' => $menuCounts[$key] ?? null];
    $navCount = fn (?array $c, string $class = '') => $c ? '<span class="ag-count num-badge ' . ($c['urgent'] ? 'is-urgent ' : '') . $class . '" title="' . e($c['title']) . '"><span aria-hidden="true">' . number_format($c['n']) . '</span><span class="sr-only">' . e($c['title']) . '</span></span>' : '';

    $navEntries = [
        $link('dashboard', 'dashboard', 'หน้าหลัก', 'home'),
        ['group' => 'analysis', 'label' => 'วิเคราะห์', 'icon' => 'analysis', 'items' => $isManager ? [
            $link('portfolio.index', 'portfolio.*', 'พอร์ตทรัพย์', 'pie'),
            $link('meter-portfolio.index', 'meter-portfolio.*', 'พอร์ตมิเตอร์น้ำ/ไฟ', 'meterchart'),
        ] : []],
        ['group' => 'assets', 'label' => 'ข้อมูลในความดูแล', 'icon' => 'collection', 'items' => $isManager ? [
            $link('property-info.index', 'property-info.*', 'ทรัพย์', 'place', $count('property')),
            $link('bookings.index', 'bookings.*', 'การจอง', 'calendar', $count('booking')),
        ] : []],
        ['group' => 'monthly', 'label' => 'งานประจำเดือน', 'icon' => 'monthly', 'items' => $isManager ? [
            $link('properties.index', 'properties.*', 'แนบสลิป', 'building', $count('slip')),
            $link('late-fees.index', 'late-fees.*', 'ค่าปรับล่าช้า', 'fine', $count('latefee')),
            $link('meters.index', 'meters.*', 'บันทึกมิเตอร์', 'bolt'),
            $link('master-meters.index', 'master-meters.*', 'บันทึกมิเตอร์หลัก', 'gauge'),
            $link('tenant-invoices.index', 'tenant-invoices.*', 'ใบแจ้งหนี้ผู้เช่า', 'doc'),
        ] : []],
        ['group' => 'marketing', 'label' => 'การตลาด', 'icon' => 'tag', 'items' => array_values(array_filter([
            $rentalRateAllowed ? $link('rental-rates.index', 'rental-rates.*', 'อัตราเช่า', 'bars') : null,
            $link('ads.index', 'ads.*', 'โฆษณา', 'megaphone'),
        ]))],
        $link('logs.index', 'logs.*', 'ประวัติการใช้งาน', 'clock'),
    ];
    if ($isSysAdmin) {
        $navEntries[] = $link('deploy.show', 'deploy.*', 'ระบบ - ล้าง Cache', 'refresh', ['admin' => true]);
    }
    // กลุ่มที่ไม่มีเมนู = ไม่แสดง · กลุ่มที่มีเมนูเดียว = แสดงเป็นเมนูเดี่ยว (ไม่ต้องกดกางเพื่อเจอเมนูเดียว)
    $navEntries = collect($navEntries)->flatMap(function ($e) {
        if (! isset($e['group'])) return [$e];
        if (count($e['items']) === 0) return [];
        if (count($e['items']) === 1) return [$e['items'][0]];
        return [$e];
    })->all();

    // แถบล่างมือถือ: งานที่ทำบ่อยที่สุด + ปุ่ม "เมนู" เปิดแถบซ้าย
    $bottomNav = $isManager
        ? [
            $link('dashboard', 'dashboard', 'หน้าหลัก', 'home'),
            $link('properties.index', 'properties.*', 'แนบสลิป', 'building', $count('slip')),
            $link('meters.index', 'meters.*', 'มิเตอร์', 'bolt'),
            $link('tenant-invoices.index', 'tenant-invoices.*', 'ใบแจ้งหนี้', 'doc'),
        ]
        : [
            $link('dashboard', 'dashboard', 'หน้าหลัก', 'home'),
            $link('ads.index', 'ads.*', 'โฆษณา', 'megaphone'),
            $link('logs.index', 'logs.*', 'ประวัติ', 'clock'),
        ];

    // ชิปแจ้งเตือนสัญญาใกล้หมด 3 เดือนบนแถบบน (ทุกหน้า) = สัญญาที่ยังไม่ต่อสัญญา · cache 5 นาที (ExpiringContracts::alertFor())
    $expiringAlert = $isManager ? \App\Helpers\ExpiringContracts::alertFor(session('agent_code')) : null;

    $agentName = session('agent_name', 'ผู้ใช้');
    $agentRole = $isManager ? 'ผู้บริหารโครงการ' : 'ตัวแทน';
    $avatarUrl = session('agent_avatar')
        ? rtrim(env('HAPPYEST_APP_URL', 'http://127.0.0.1/happyest/public'), '/') . '/storage/' . session('agent_avatar')
        : null;
@endphp

{{-- รูปโปรไฟล์: ไอคอนคนอยู่ข้างใต้ รูปโหลดไม่ได้ = เอารูปออก เห็นไอคอนแทน --}}
@php
    $avatar = fn () => $svg($icons['user'], 'w-1/2 h-1/2')
        . ($avatarUrl ? '<img src="' . e($avatarUrl) . '" alt="" onerror="this.remove()">' : '');
@endphp

{{-- ความสูงขั้นต่ำเท่าจอมาจาก .ag-column (layout.css: 100vh แล้ว 100dvh) - ไม่ใส่ min-h-screen (100vh) ที่นี่
     เพราะบนมือถือ 100vh = จอตอนแถบเบราว์เซอร์ซ่อน หน้าที่เนื้อหาสั้นจึงเลื่อนได้เกินจอเปล่าๆ --}}
<div class="flex">

    {{-- ===== แถบเมนูซ้าย (จอใหญ่ = อยู่ตลอด พับได้ · มือถือ = เลื่อนเข้าเมื่อกด ☰ / เมนู) ===== --}}
    <aside class="ag-sidebar" id="agSidebar" data-layout="sidebar" aria-label="เมนูหลัก">
        <div class="flex items-center">
            <a class="ag-brand flex-1 min-w-0" href="{{ route('dashboard') }}">
                <span class="ag-brand-icon"><img src="{{ asset('images/logo-icon.svg') }}" alt=""></span>
                <span class="min-w-0">
                    <span class="ag-brand-name">Mesuk</span>
                    <span class="ag-brand-tagline">ระบบผู้บริหารโครงการ</span>
                </span>
            </a>
            <button type="button" class="ag-frame-btn ag-sidebar-close mr-3" onclick="agSidebarClose()" aria-label="ปิดเมนู">
                {!! $svg($icons['close']) !!}
            </button>
        </div>

        <nav class="ag-nav" id="agNav">
            @foreach($navEntries as $entry)
                @if(isset($entry['group']))
                    @php
                        $groupActive = collect($entry['items'])->contains(fn ($i) => request()->routeIs($i['pattern']));
                        $groupId = 'ag-group-' . $entry['group'];
                        // กลุ่มที่พับอยู่: รวมตัวเลขของเมนูข้างในไว้ที่หัวกลุ่ม (กางแล้วซ่อน เห็นที่เมนูแทน)
                        $inside = collect($entry['items'])->pluck('count')->filter();
                        $groupCount = $inside->isEmpty() ? null : ['n' => $inside->sum('n'), 'urgent' => $inside->contains('urgent', true), 'title' => $inside->pluck('title')->implode(' · ')];
                    @endphp
                    <div class="ag-group" data-group="{{ $entry['group'] }}">
                        <button type="button" class="ag-group-btn {{ $groupActive ? 'has-active' : '' }}"
                                aria-expanded="true" aria-controls="{{ $groupId }}">
                            <span class="ag-ico">{!! $svg($icons[$entry['icon']]) !!}</span>
                            <span class="ag-group-label">{{ $entry['label'] }}</span>
                            {!! $navCount($groupCount, 'ag-group-count') !!}
                            {!! $svg($icons['chevron'], 'ag-group-arrow') !!}
                        </button>
                        <div class="ag-group-body" id="{{ $groupId }}">
                            @foreach($entry['items'] as $item)
                                @php $active = request()->routeIs($item['pattern']); @endphp
                                <a href="{{ route($item['route']) }}" class="ag-link {{ $active ? 'is-active' : '' }}" @if($active) aria-current="page" @endif>
                                    <span class="ag-tick" aria-hidden="true"></span>
                                    <span class="ag-ico">{!! $svg($icons[$item['icon']]) !!}</span>
                                    <span class="ag-link-label">{{ $item['label'] }}</span>
                                    {!! $navCount($item['count'] ?? null) !!}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @else
                    @php $active = request()->routeIs($entry['pattern']); @endphp
                    <a href="{{ route($entry['route']) }}"
                       class="ag-link {{ $active ? 'is-active' : '' }} {{ ! empty($entry['admin']) ? 'is-admin' : '' }}"
                       @if($active) aria-current="page" @endif>
                        <span class="ag-ico">{!! $svg($icons[$entry['icon']]) !!}</span>
                        <span class="ag-link-label">{{ $entry['label'] }}</span>
                        {!! $navCount($entry['count'] ?? null) !!}
                    </a>
                @endif
            @endforeach
        </nav>
        {{-- ก่อนวาดหน้า: กลุ่มที่ผู้ใช้พับไว้ยังพับอยู่ (ยกเว้นกลุ่มของหน้าที่เปิด) · แถบเมนูเลื่อนอยู่ตำแหน่งเดิม · เมนูที่เปิดอยู่มองเห็นเสมอ --}}
        <script>
            (function () {
                var nav = document.getElementById('agNav');
                if (! nav) return;
                var folded = [];
                try { folded = JSON.parse(localStorage.getItem('agNavFold') || '[]') || []; } catch (e) {}
                nav.querySelectorAll('.ag-group').forEach(function (g) {
                    var btn = g.querySelector('.ag-group-btn');
                    var body = g.querySelector('.ag-group-body');
                    if (folded.indexOf(g.dataset.group) !== -1 && ! btn.classList.contains('has-active')) {
                        btn.setAttribute('aria-expanded', 'false');
                        body.hidden = true;
                    }
                    var anim = null;
                    btn.addEventListener('click', function () {
                        var open = btn.getAttribute('aria-expanded') === 'true';
                        btn.setAttribute('aria-expanded', open ? 'false' : 'true');
                        if (anim) { anim.cancel(); anim = null; }
                        var still = ! body.animate || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);
                        if (still) {
                            body.hidden = open;
                        } else {
                            // พับ/กางแบบค่อยๆ ยุบ-ขยายความสูง (เมนูด้านล่างเลื่อนตาม ไม่กระโดด)
                            body.hidden = false;
                            var cs = getComputedStyle(body);
                            var full = { height: body.offsetHeight + 'px', marginBottom: cs.marginBottom, paddingTop: cs.paddingTop, paddingBottom: cs.paddingBottom, opacity: 1 };
                            var none = { height: '0px', marginBottom: '0px', paddingTop: '0px', paddingBottom: '0px', opacity: 0 };
                            body.style.overflow = 'hidden';
                            anim = body.animate(open ? [full, none] : [none, full], { duration: 240, easing: 'cubic-bezier(0.4, 0, 0.2, 1)' });
                            var a = anim;
                            var done = function () {
                                if (anim !== a) return;
                                anim = null;
                                body.style.overflow = '';
                                if (open) body.hidden = true;
                            };
                            a.onfinish = done;
                            a.oncancel = function () { if (anim === a) { anim = null; body.style.overflow = ''; } };
                        }
                        var keys = [];
                        nav.querySelectorAll('.ag-group').forEach(function (x) {
                            if (x.querySelector('.ag-group-btn').getAttribute('aria-expanded') === 'false') keys.push(x.dataset.group);
                        });
                        try { localStorage.setItem('agNavFold', JSON.stringify(keys)); } catch (e) {}
                    });
                });
                try {
                    var saved = sessionStorage.getItem('agNavScroll');
                    if (saved !== null) nav.scrollTop = parseInt(saved, 10) || 0;
                } catch (e) {}
                var active = nav.querySelector('.ag-link.is-active');
                if (active) {
                    var a = active.getBoundingClientRect(), n = nav.getBoundingClientRect();
                    if (a.top < n.top || a.bottom > n.bottom) nav.scrollTop += (a.top - n.top) - (n.height - a.height) / 2;
                }
                window.addEventListener('pagehide', function () {
                    try { sessionStorage.setItem('agNavScroll', String(nav.scrollTop)); } catch (e) {}
                });
            })();
        </script>

        {{-- ผู้ใช้ที่เข้าระบบอยู่: กด = โปรไฟล์ · ปุ่มขวา = ออกจากระบบ --}}
        <div class="ag-sidebar-foot">
            <div class="ag-user-card">
                <a href="{{ route('profile') }}" class="ag-user-link" title="โปรไฟล์ของฉัน">
                    <span class="ag-avatar">{!! $avatar() !!}</span>
                    <span class="min-w-0">
                        <span class="ag-user-name">{{ $agentName }}</span>
                        <span class="ag-user-role">{{ session('agent_code', '') }} · {{ $agentRole }}</span>
                    </span>
                </a>
                <button type="button" class="ag-logout-btn" title="ออกจากระบบ" aria-label="ออกจากระบบ"
                        onclick="agSidebarClose(); openModal('logout-confirm')">
                    {!! $svg($icons['logout']) !!}
                </button>
            </div>
        </div>
    </aside>

    {{-- ฉากมืดหลังแถบซ้าย (มือถือ) - แตะ = ปิดเมนู --}}
    <div class="ag-overlay" id="agOverlay" onclick="agSidebarClose()"></div>

    {{-- ===== MAIN CONTENT AREA ===== --}}
    <div class="ag-column" data-layout="column">

        {{-- แถบบน (ผืนเดียวกับแถบซ้าย) --}}
        <header class="ag-topbar {{ ($expiringAlert['needs_talk'] ?? 0) > 0 ? 'ag-topbar--busy' : '' }}" data-layout="topbar">
            <button type="button" class="ag-frame-btn" id="agMenuBtn" onclick="agToggleSidebar()"
                    aria-controls="agSidebar" aria-expanded="false" aria-label="เปิดหรือปิดเมนู" title="เปิด/ปิดเมนู">
                {!! $svg($icons['menu']) !!}
            </button>

            <div class="ag-title">
                {{-- มือถือ: แถบซ้ายซ่อนอยู่ - บอกชื่อระบบเหนือชื่อหน้าแทน --}}
                <span class="ag-title-eyebrow block lg:hidden">ระบบผู้บริหารโครงการ</span>
                <h1>@yield('title', 'หน้าหลัก')</h1>
                @hasSection('breadcrumb')
                    <span class="ag-title-crumb hidden sm:block">@yield('breadcrumb')</span>
                @endif
            </div>

            {{-- วันที่/เวลาไทยแบบสด (จอใหญ่) · ลำดับ: ชื่อหน้า → นาฬิกา → ชิปสัญญาใกล้หมด → ผู้ใช้ (ผู้ใช้สั่ง 2026-12-17 "สลับการแสดง": ชิปอยู่ติดปุ่มผู้ใช้ นาฬิกาอยู่ก่อนหน้า) --}}
            <div class="ag-clock hidden lg:block" id="agClock" role="timer" aria-live="off">
                <span class="ag-clock-date"></span>
                <span class="ag-clock-time"></span>
            </div>

            {{-- สัญญาใกล้หมด (ผู้บริหารโครงการ): กด = การ์ดสัญญาใกล้หมดบนหน้าหลัก · มีสัญญาเหลือไม่เกิน 30 วัน = สีแดง
                 มือถือเหลือไอคอน + ตัวเลข (ชื่อหน้ายังพอที่ 375px) --}}
            @if($expiringAlert && $expiringAlert['needs_talk'] > 0)
                @php $expUrgent = $expiringAlert['urgent'] > 0; @endphp
                <a href="{{ route('dashboard') }}#expiring-contracts"
                   class="tap-target inline-flex flex-shrink-0 items-center gap-1.5 h-10 pl-2.5 pr-2 rounded-full border text-xs font-bold shadow-sm transition-colors
                          {{ $expUrgent ? 'border-red-200 bg-red-50 text-red-700 hover:bg-red-100' : 'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100' }}"
                   title="สัญญาที่จะหมดใน {{ \App\Helpers\ExpiringContracts::WITHIN_MONTHS }} เดือน ยังไม่ต่อสัญญา {{ $expiringAlert['needs_talk'] }} สัญญา{{ $expUrgent ? ' (ไม่เกิน 30 วัน ' . $expiringAlert['urgent'] . ' สัญญา)' : '' }}"
                   aria-label="สัญญาใกล้หมด ยังไม่ต่อสัญญา {{ $expiringAlert['needs_talk'] }} สัญญา">
                    <svg class="w-4 h-4 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/><path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/></svg>
                    {{-- ชื่อชิป: ซ่อนช่วง 1024-1279px (มีแถบซ้าย + ชื่อผู้ใช้ แถบบนแคบ) เหลือไอคอน + ตัวเลข --}}
                    <span class="hidden sm:inline lg:hidden xl:inline whitespace-nowrap">สัญญาใกล้หมด</span>
                    <span class="num-badge leading-none inline-flex items-center justify-center min-w-[1.5rem] h-6 px-1.5 rounded-full text-white text-xs font-black tabular-nums {{ $expUrgent ? 'bg-red-500' : 'bg-orange-500' }}">{{ $expiringAlert['needs_talk'] }}</span>
                </a>
            @endif

            {{-- ประวัติการแจ้งเตือนสลิป (ผู้บริหารโครงการ, ผู้ใช้ 2026-12-19): กระดิ่ง = หน้า slip-alerts.history ดูย้อนหลังแม้รับทราบป๊อปอัปไปแล้ว
                 ชื่อปุ่มแสดงเฉพาะจอ 1280px ขึ้นไป (แคบกว่านั้นเหลือกระดิ่ง + title/aria-label) --}}
            @if($isManager)
                @php $slipHistoryOn = request()->routeIs('slip-alerts.history'); @endphp
                <a href="{{ route('slip-alerts.history') }}" class="ag-frame-btn ag-bell-btn {{ $slipHistoryOn ? 'is-active' : '' }}"
                   title="ประวัติการแจ้งเตือนสลิปทั้งหมด" aria-label="ประวัติการแจ้งเตือนสลิป" @if($slipHistoryOn) aria-current="page" @endif>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    <span class="hidden xl:inline whitespace-nowrap">ประวัติแจ้งเตือน</span>
                </a>
            @endif

            {{-- ผู้ใช้: โปรไฟล์ / ออกจากระบบ --}}
            <div class="relative" id="user-dropdown-container">
                <button type="button" id="user-menu-btn" onclick="toggleUserMenu()" class="ag-user-btn" aria-haspopup="true" aria-expanded="false" aria-controls="user-menu" aria-label="เมนูผู้ใช้">
                    <span class="ag-avatar">{!! $avatar() !!}</span>
                    <span class="ag-user-btn-name hidden lg:inline">{{ $agentName }}</span>
                    {!! $svg($icons['down'], 'hidden lg:block') !!}
                </button>

                <div id="user-menu"
                     class="hidden absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-lg border border-gray-100 py-1 z-50 text-gray-700">
                    <div class="px-4 py-3 border-b border-gray-100">
                        <p class="text-sm font-semibold text-gray-800 truncate">{{ $agentName }}</p>
                        <p class="text-xs text-gray-500 truncate"><span class="font-mono">{{ session('agent_code') }}</span> · {{ $agentRole }}</p>
                    </div>
                    <a href="{{ route('profile') }}"
                       class="flex items-center gap-2 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                        {!! $svg($icons['user'], 'w-4 h-4 text-gray-500') !!}
                        โปรไฟล์ของฉัน
                    </a>
                    <div class="border-t border-gray-100 my-1"></div>
                    <button type="button"
                            onclick="openModal('logout-confirm')"
                            class="w-full text-left flex items-center gap-2 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 transition-colors">
                        {!! $svg($icons['logout'], 'w-4 h-4') !!}
                        ออกจากระบบ
                    </button>
                </div>
            </div>
        </header>

        {{-- Flash Messages: สำเร็จ = หายเองใน 5 วิ (data-autodismiss) · ผิดพลาด/กรอกไม่ครบ = อยู่จนกดปิด (อ่านไม่ทันแล้วหายไม่ได้)
             role status/alert = โปรแกรมอ่านหน้าจออ่านให้ฟังทันที --}}
        <div id="flash-container" class="px-4 pt-3 space-y-2 flex-shrink-0">
            @if(session('success'))
                <div role="status" data-autodismiss class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-xl flex items-start justify-between gap-3 text-sm">
                    <div class="flex items-start gap-2">
                        <svg class="w-5 h-5 text-green-700 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>{{ session('success') }}</span>
                    </div>
                    <button type="button" onclick="this.parentElement.remove()" aria-label="ปิด" class="p-1.5 -m-1.5 text-green-400 hover:text-green-700 text-xl leading-none flex-shrink-0">&times;</button>
                </div>
            @endif

            @if(session('error'))
                <div role="alert" class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl flex items-start justify-between gap-3 text-sm">
                    <div class="flex items-start gap-2">
                        <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>{{ session('error') }}</span>
                    </div>
                    <button type="button" onclick="this.parentElement.remove()" aria-label="ปิด" class="p-1.5 -m-1.5 text-red-600 hover:text-red-700 text-xl leading-none flex-shrink-0">&times;</button>
                </div>
            @endif

            {{-- หน้าที่ตั้ง @section('errors_in_popup') (บันทึกมิเตอร์) แสดง $errors เป็น popup กลางจอเอง - ไม่ต้องมีกล่องซ้ำ --}}
            @if($errors->any() && ! View::hasSection('errors_in_popup'))
                <div role="alert" class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm">
                    <div class="flex items-start gap-2 mb-1.5">
                        <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <strong>กรุณาแก้ไขข้อมูลต่อไปนี้:</strong>
                    </div>
                    <ul class="list-disc list-inside space-y-0.5 ml-7">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        {{-- Page Content --}}
        <main id="main-content" tabindex="-1" class="ag-main flex-1 p-4 lg:p-6 pb-24 lg:pb-8 focus:outline-none">
            @yield('content')
        </main>

        {{-- Footer (desktop only) --}}
        <footer class="hidden lg:block flex-shrink-0 border-t border-gray-100" data-layout="footer"
                style="background: linear-gradient(135deg, #f8faf7 0%, #f0f9eb 100%);">
            <div class="px-6 py-3 flex items-center justify-between gap-6">

                {{-- Branding --}}
                <div class="flex items-center gap-2.5 flex-shrink-0">
                    <div class="leading-none">
                        <p class="text-xs font-bold text-gray-600">Mesuk Agent System</p>
                        <p class="text-[12px] text-gray-500 mt-0.5">&copy; {{ date('Y') }} Happy Realestate. All rights reserved.</p>
                    </div>
                </div>

                {{-- Quick Nav --}}
                <nav class="flex items-center gap-5">
                    <a href="{{ route('dashboard') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('dashboard') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        ภาพรวม
                    </a>
                    @if(session('agent_is_manager'))
                    <a href="{{ route('properties.index') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('properties.*') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        แนบสลิป
                    </a>
                    @endif
                    @if(session('agent_is_manager'))
                    <a href="{{ route('meters.index') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('meters.*') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        บันทึกมิเตอร์
                    </a>
                    @endif
                    @if(session('agent_is_manager'))
                    <a href="{{ route('master-meters.index') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('master-meters.*') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        บันทึกมิเตอร์หลัก
                    </a>
                    @endif
                    @if(session('agent_is_manager'))
                    <a href="{{ route('tenant-invoices.index') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('tenant-invoices.*') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        ใบแจ้งหนี้ผู้เช่า
                    </a>
                    @endif
                    @if($rentalRateAllowed)
                    <a href="{{ route('rental-rates.index') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('rental-rates.*') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        อัตราเช่า
                    </a>
                    @endif
                    <a href="{{ route('ads.index') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('ads.*') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        โฆษณา
                    </a>
                    <a href="{{ route('logs.index') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('logs.*') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        ประวัติ
                    </a>
                    <a href="{{ route('profile') }}"
                       class="text-xs font-medium transition-colors
                              {{ request()->routeIs('profile*') ? 'text-brand-600 font-semibold' : 'text-gray-500 hover:text-brand-700' }}">
                        โปรไฟล์
                    </a>
                </nav>

                {{-- Agent Badge --}}
                <div class="hidden xl:flex items-center gap-2 bg-white/80 border border-brand-100 rounded-xl px-3 py-1.5 flex-shrink-0 shadow-sm">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse flex-shrink-0"></span>
                    <span class="font-mono text-xs font-bold text-brand-700">{{ session('agent_code', '') }}</span>
                    <span class="text-gray-200 text-sm leading-none select-none">|</span>
                    <span class="text-xs text-gray-500 truncate max-w-[140px]">{{ session('agent_name', 'ผู้ใช้') }}</span>
                </div>

            </div>
        </footer>
    </div>
</div>

{{-- ===== แถบล่างมือถือ: งานที่ทำบ่อย + "เมนู" (เปิดแถบซ้ายที่มีทุกเมนู โปรไฟล์ และออกจากระบบ) ===== --}}
<nav class="lg:hidden fixed bottom-0 inset-x-0 bg-white border-t border-gray-200 z-40" data-layout="bottom-nav"
     style="padding: 0 env(safe-area-inset-right, 0px) env(safe-area-inset-bottom, 0px) env(safe-area-inset-left, 0px)" aria-label="เมนูลัด">
    <div class="flex items-stretch" style="height:64px">
        @foreach($bottomNav as $item)
            @php $active = request()->routeIs($item['pattern']); @endphp
            {{-- gap-2.5: วรรณยุกต์ของป้าย (ใบแจ้งหนี้) อยู่สูงกว่าบรรทัด ~4.7px - gap เดิม 4px ชนจุดบอกหน้าที่เปิดอยู่ใต้ไอคอน --}}
            <a href="{{ route($item['route']) }}" @if($active) aria-current="page" @endif
               class="flex-1 min-w-0 flex flex-col items-center justify-center gap-2.5 tap-effect transition-colors
                      {{ $active ? 'text-brand-600' : 'text-gray-500' }}">
                <div class="relative">
                    {!! str_replace('stroke-width="2"', 'stroke-width="1.75"', $svg($icons[$item['icon']], 'w-6 h-6')) !!}
                    {!! $navCount($item['count'] ?? null, 'ag-count--float') !!}
                    @if($active)
                        <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1 h-1 bg-brand-600 rounded-full"></span>
                    @endif
                </div>
                <span class="text-[12px] leading-none truncate max-w-full px-1 {{ $active ? 'font-semibold' : '' }}">{{ $item['label'] }}</span>
            </a>
        @endforeach

        <button type="button" id="more-tab-btn" onclick="agSidebarOpen()" aria-controls="agSidebar"
                class="flex-1 min-w-0 flex flex-col items-center justify-center gap-2.5 text-gray-500 tap-effect transition-colors">
            {{-- จุด = มีตัวเลขค้างที่เมนูทรัพย์/การจอง/ค่าปรับล่าช้า ซึ่งอยู่ในแถบซ้าย (แนบสลิปมีตัวเลขบนแถบนี้แล้ว) --}}
            @php $hiddenCounts = collect([$menuCounts['property'] ?? null, $menuCounts['booking'] ?? null, $menuCounts['latefee'] ?? null])->filter(); @endphp
            <div class="relative">
                {!! str_replace('stroke-width="2"', 'stroke-width="1.75"', $svg('<path d="M4 6h16M4 12h16M4 18h7"/>', 'w-6 h-6')) !!}
                @if($hiddenCounts->isNotEmpty())
                    <span class="ag-count-dot {{ $hiddenCounts->contains('urgent', true) ? 'is-urgent' : '' }}"><span class="sr-only">{{ $hiddenCounts->pluck('title')->implode(' · ') }}</span></span>
                @endif
            </div>
            <span class="text-[12px] leading-none">เมนู</span>
        </button>
    </div>
</nav>

{{-- Logout Confirm Modal --}}
<x-confirm-modal
    id="logout-confirm"
    title="ออกจากระบบ"
    action="{{ route('logout') }}"
    confirm-label="ออกจากระบบ"
    icon-variant="warning"
>
    ต้องการออกจากระบบหรือไม่?
</x-confirm-modal>

{{-- ===== TOAST CONTAINER ===== (aria-live = โปรแกรมอ่านหน้าจออ่านข้อความแจ้งเตือนให้ฟัง · toast ผิดพลาดเป็น role="alert") --}}
<div id="toast-container" aria-live="polite" aria-atomic="false"
     class="fixed top-4 right-4 z-[9999] flex flex-col gap-2 pointer-events-none"
     style="max-width: min(calc(100vw - 2rem), 380px); right: max(1rem, env(safe-area-inset-right, 0px))">
</div>

{{-- ป๊อปอัป "แนบสลิปเข้ามาใหม่" (ผู้เช่า/แอดมินแนบ เรียลไทม์ ปิดด้วยปุ่มรับทราบเท่านั้น รับทราบแยกตามเบราว์เซอร์) - ผู้บริหารโครงการ --}}
@if($isManager)
    @include('layouts.partials.slip-alerts')
@endif

<script>
    // ─── Toast Notification System ────────────────────────────────────────────
    const Toast = (() => {
        const cfg = {
            success: { icon: '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>', bg: 'bg-white', bar: 'bg-green-500', iconClass: 'text-green-700', border: 'border-green-200', label: 'สำเร็จ', labelClass: 'text-green-700' },
            error:   { icon: '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/>', bg: 'bg-white', bar: 'bg-red-500', iconClass: 'text-red-600', border: 'border-red-200', label: 'ผิดพลาด', labelClass: 'text-red-700' },
            warning: { icon: '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.07 16.5c-.77.833.192 2.5 1.732 2.5z"/>', bg: 'bg-white', bar: 'bg-amber-500', iconClass: 'text-amber-700', border: 'border-amber-200', label: 'คำเตือน', labelClass: 'text-amber-700' },
            info:    { icon: '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>', bg: 'bg-white', bar: 'bg-blue-500', iconClass: 'text-blue-600', border: 'border-blue-200', label: 'แจ้งเตือน', labelClass: 'text-blue-700' },
        };
        let _id = 0;
        function show({ type = 'info', message = '', duration = null, title = null }) {
            const c = cfg[type] || cfg.info;
            // ข้อความผิดพลาด/คำเตือนอยู่นานกว่า (8 วิ) ให้อ่านทัน - ส่ง duration มาเองได้เหมือนเดิม
            if (duration === null) duration = (type === 'error' || type === 'warning') ? 8000 : 4000;
            const id = 'toast_' + (++_id);
            const el = document.createElement('div');
            el.id = id;
            if (type === 'error') el.setAttribute('role', 'alert');
            el.className = `pointer-events-auto w-full ${c.bg} border ${c.border} rounded-2xl shadow-lg overflow-hidden toast-in`;
            el.innerHTML = `
                <div class="flex items-start gap-3 px-4 pt-4 pb-3">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5 ${c.iconClass}" fill="none" stroke="currentColor" viewBox="0 0 24 24">${c.icon}</svg>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold ${c.labelClass} mb-0.5">${title || c.label}</p>
                        <p class="text-sm text-gray-700 leading-snug">${message}</p>
                    </div>
                    <button onclick="Toast.dismiss('${id}')" class="flex-shrink-0 text-gray-500 hover:text-gray-700 transition-colors -mt-0.5 focus:outline-none" aria-label="ปิด">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="h-1 w-full ${c.bar} rounded-b-2xl toast-progress" id="${id}_bar" style="width:100%"></div>`;

            const container = document.getElementById('toast-container');
            container.appendChild(el);

            // Progress bar
            const bar = document.getElementById(id + '_bar');
            bar.style.transitionDuration = duration + 'ms';
            requestAnimationFrame(() => { bar.style.width = '0%'; });

            const timer = setTimeout(() => Toast.dismiss(id), duration);
            el._timer = timer;
        }
        function dismiss(id) {
            const el = document.getElementById(id);
            if (!el) return;
            clearTimeout(el._timer);
            el.classList.remove('toast-in');
            el.classList.add('toast-out');
            el.addEventListener('animationend', () => el.remove(), { once: true });
        }
        return {
            show,
            dismiss,
            success: (msg, opts = {}) => show({ type: 'success', message: msg, ...opts }),
            error:   (msg, opts = {}) => show({ type: 'error',   message: msg, ...opts }),
            warning: (msg, opts = {}) => show({ type: 'warning', message: msg, ...opts }),
            info:    (msg, opts = {}) => show({ type: 'info',    message: msg, ...opts }),
        };
    })();

    // ─── คัดลอกลิงก์แอด (ผูก ref=agent_code) ──────────────────────────────────
    function copyAdLink(url) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url).then(() => Toast.success('คัดลอกลิงก์แอดแล้ว'));
        } else {
            const el = document.createElement('textarea');
            el.value = url; el.style.cssText = 'position:fixed;opacity:0';
            document.body.appendChild(el); el.focus(); el.select();
            document.execCommand('copy'); document.body.removeChild(el);
            Toast.success('คัดลอกลิงก์แอดแล้ว');
        }
    }

    // ─── Modal helpers ─────────────────────────────────────────────────────────
    // โฟกัส (คีย์บอร์ด/โปรแกรมอ่านหน้าจอ): เปิด = ย้ายโฟกัสเข้า popup (ตัวแผ่น ไม่ใช่ปุ่มแรก: Enter จะไม่ไปกดยืนยันลบ
    // และมือถือไม่เด้งคีย์บอร์ดขึ้นเอง) · Tab วนอยู่ใน popup · ปิด = โฟกัสกลับไปที่ปุ่มที่เปิด
    const _modalReturnFocus = {};
    function _modalFocusables(panel) {
        return Array.from(panel.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
            .filter(el => el.offsetParent !== null);
    }
    function openModal(id) {
        const backdrop = document.getElementById(id + '_backdrop');
        const panel    = document.getElementById(id + '_panel');
        if (!backdrop || !panel) return;
        _modalReturnFocus[id] = document.activeElement;
        backdrop.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        requestAnimationFrame(() => {
            // Tailwind v4 compiles translate-y-full / scale-95 to the native
            // `translate` / `scale` CSS properties, not `transform` - must
            // clear those inline, not `transform`, or the panel stays off-screen.
            panel.style.translate = '0 0';
            panel.style.opacity   = '1';
            panel.style.scale     = '1';
            if (!panel.hasAttribute('tabindex')) panel.setAttribute('tabindex', '-1');
            panel.style.outline = 'none';
            panel.focus({ preventScroll: true });
        });
    }
    function closeModal(id) {
        const backdrop = document.getElementById(id + '_backdrop');
        const panel    = document.getElementById(id + '_panel');
        if (!backdrop || !panel) return;
        panel.style.translate = '';
        panel.style.opacity   = '';
        panel.style.scale     = '';
        setTimeout(() => {
            backdrop.classList.add('hidden');
            document.body.style.overflow = '';
        }, 300);
        const back = _modalReturnFocus[id];
        delete _modalReturnFocus[id];
        if (back && back !== document.body && document.contains(back) && typeof back.focus === 'function') back.focus({ preventScroll: true });
    }
    document.addEventListener('keydown', e => {
        if (e.key !== 'Tab') return;
        const open = Array.from(document.querySelectorAll('[id$="_backdrop"]:not(.hidden)')).pop();
        if (!open) return;
        const panel = document.getElementById(open.id.replace(/_backdrop$/, '_panel'));
        if (!panel) return;
        const f = _modalFocusables(panel);
        if (!f.length) { e.preventDefault(); return; }
        const first = f[0], last = f[f.length - 1];
        if (!panel.contains(document.activeElement) || document.activeElement === panel) {
            e.preventDefault();
            (e.shiftKey ? last : first).focus();
        } else if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    });
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        document.querySelectorAll('[id$="_backdrop"]:not(.hidden)').forEach(bd => {
            const id = bd.id.replace('_backdrop', '');
            closeModal(id);
        });
    });

    // ─── Input helpers ─────────────────────────────────────────────────────────
    function togglePassword(id) {
        const input  = document.getElementById(id);
        const eyeOff = document.getElementById(id + '_eye_off');
        const eyeOn  = document.getElementById(id + '_eye_on');
        if (!input) return;
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        eyeOff.classList.toggle('hidden', isHidden);
        eyeOn.classList.toggle('hidden', !isHidden);
    }
    function clearInput(id) {
        const input = document.getElementById(id);
        if (input) { input.value = ''; input.focus(); }
    }

    // Desktop user dropdown (aria-expanded บอกโปรแกรมอ่านหน้าจอว่าเมนูเปิดอยู่หรือไม่)
    function toggleUserMenu() {
        const m = document.getElementById('user-menu');
        m.classList.toggle('hidden');
        const b = document.getElementById('user-menu-btn');
        if (b) b.setAttribute('aria-expanded', m.classList.contains('hidden') ? 'false' : 'true');
    }
    document.addEventListener('click', function(e) {
        const c = document.getElementById('user-dropdown-container');
        if (c && !c.contains(e.target)) {
            const m = document.getElementById('user-menu');
            if (m) m.classList.add('hidden');
            const b = document.getElementById('user-menu-btn');
            if (b) b.setAttribute('aria-expanded', 'false');
        }
    });

    // ─── แถบเมนูซ้าย ─────────────────────────────────────────────────────────
    // มือถือ/แท็บเล็ต (< 1024px): เลื่อนเข้า/ออกพร้อมฉากมืด · จอใหญ่: พับ/กาง จำไว้ใน localStorage agSidebarClosed
    function agIsDesktop() { return window.innerWidth >= 1024; }
    // ปุ่ม ☰ / "เมนู" บอกสถานะแถบซ้ายผ่าน aria-expanded (จอใหญ่ = กางอยู่ · มือถือ = เลื่อนเข้ามาแล้ว)
    function agSyncMenuBtn() {
        const sb = document.getElementById('agSidebar');
        const open = agIsDesktop() ? !document.body.classList.contains('ag-sidebar-closed') : !!(sb && sb.classList.contains('is-open'));
        document.querySelectorAll('[aria-controls="agSidebar"]').forEach(b => b.setAttribute('aria-expanded', open ? 'true' : 'false'));
    }
    function agSidebarOpen() {
        if (agIsDesktop()) return;
        document.getElementById('agSidebar').classList.add('is-open');
        document.getElementById('agOverlay').classList.add('is-open');
        document.body.style.overflow = 'hidden';
        const btn = document.getElementById('more-tab-btn');
        if (btn) { btn.classList.add('text-brand-600'); btn.classList.remove('text-gray-500'); }
        agSyncMenuBtn();
    }
    function agSidebarClose() {
        const sb = document.getElementById('agSidebar');
        if (!sb || !sb.classList.contains('is-open')) return;
        sb.classList.remove('is-open');
        document.getElementById('agOverlay').classList.remove('is-open');
        document.body.style.overflow = '';
        const btn = document.getElementById('more-tab-btn');
        if (btn) { btn.classList.remove('text-brand-600'); btn.classList.add('text-gray-500'); }
        agSyncMenuBtn();
    }
    // จอใหญ่เลื่อนแบบ FLIP (แบบหลังบ้าน happyest): เปลี่ยนความกว้างเนื้อหาเป็นค่าสุดท้ายทีเดียว
    // แล้วเลื่อนเนื้อหาด้วย transform จังหวะเดียวกับแถบซ้าย → ไม่จัดหน้าใหม่ทุกเฟรม
    let agSidebarTimer = null;
    function agToggleSidebar() {
        if (!agIsDesktop()) {
            document.getElementById('agSidebar').classList.contains('is-open') ? agSidebarClose() : agSidebarOpen();
            return;
        }
        const body = document.body;
        const root = document.documentElement;
        const content = document.querySelector('.ag-column');
        const remember = () => {
            try { localStorage.setItem('agSidebarClosed', body.classList.contains('ag-sidebar-closed') ? '1' : '0'); } catch (e) {}
        };
        const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!content || reduceMotion) {
            body.classList.toggle('ag-sidebar-closed');
            remember();
            agSyncMenuBtn();
            return;
        }
        // --ag-dur ถูกย่อตอน build เป็น ".28s" → ต้องดูหน่วยเอง (parseFloat เฉยๆ ได้ 0.28 = เนื้อหากระโดด ไม่เลื่อน)
        const durRaw = getComputedStyle(root).getPropertyValue('--ag-dur').trim();
        const dur = (parseFloat(durRaw) * (/ms$/.test(durRaw) ? 1 : 1000)) || 280;
        const ease = getComputedStyle(root).getPropertyValue('--ag-ease').trim() || 'cubic-bezier(0.4, 0, 0.2, 1)';
        const before = content.getBoundingClientRect().left;
        if (agSidebarTimer) { clearTimeout(agSidebarTimer); agSidebarTimer = null; }
        root.classList.add('ag-anim');
        content.style.transition = 'none';
        content.style.transform = '';
        body.classList.toggle('ag-sidebar-closed');
        const after = content.getBoundingClientRect().left;
        content.style.transform = 'translateX(' + (before - after) + 'px)';
        void content.offsetWidth;
        content.style.transition = 'transform ' + dur + 'ms ' + ease;
        content.style.transform = '';
        remember();
        agSyncMenuBtn();
        agSidebarTimer = setTimeout(() => {
            content.style.transition = '';
            root.classList.remove('ag-anim');
            agSidebarTimer = null;
        }, dur + 40);
    }
    document.addEventListener('keydown', e => { if (e.key === 'Escape') agSidebarClose(); });
    window.addEventListener('resize', () => { if (agIsDesktop()) agSidebarClose(); agSyncMenuBtn(); });
    agSyncMenuBtn();

    // ─── วันที่/เวลาไทยบนแถบบน ────────────────────────────────────────────────
    (function () {
        const el = document.getElementById('agClock');
        if (!el) return;
        const DAYS = ['อาทิตย์','จันทร์','อังคาร','พุธ','พฤหัสบดี','ศุกร์','เสาร์'];
        const MONTHS = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
        const pad = n => String(n).padStart(2, '0');
        function tick() {
            const d = new Date();
            const date = DAYS[d.getDay()] + ' ' + d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + (d.getFullYear() + 543);
            const time = pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds()) + ' น.';
            el.querySelector('.ag-clock-date').textContent = date;
            el.querySelector('.ag-clock-time').textContent = time;
        }
        tick();
        setInterval(tick, 1000);
    })();

    // ─── Thai Date Formatter (YYYY-MM-DD → "19 มิ.ย. 2569") ──────────────────
    function formatThaiDate(str) {
        if (!str) return '';
        const p = str.split('-');
        if (p.length !== 3) return str;
        const y = parseInt(p[0], 10), m = parseInt(p[1], 10), d = parseInt(p[2], 10);
        const months = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
        return d + ' ' + months[m - 1] + ' ' + (y + 543);
    }

    // ─── ปฏิทิน flatpickr: ปีบนหัวปฏิทินเป็น พ.ศ. ───────────────────────────────
    // ช่องปีของ flatpickr เป็นตัวเลข ค.ศ. ที่พิมพ์ได้ (ทั้งระบบแสดง พ.ศ.) - ซ่อนช่องนั้น แล้วใส่เมนูเลือกปี
    // ที่ป้ายเป็น พ.ศ. แต่ค่าเป็น ค.ศ. เปลี่ยนปีผ่าน changeYear() ของ flatpickr เอง ค่าวันที่ที่ส่งยังเป็น Y-m-d (ค.ศ.) เหมือนเดิม
    // มือถือ flatpickr ใช้ปฏิทินของเครื่อง (disableMobile: false) จึงไม่มีหัวนี้
    function fpThaiYear(inst) {
        const input = inst.currentYearElement;
        const wrap = input && input.parentNode;
        if (!wrap || !wrap.parentNode) return;
        let sel = wrap.parentNode.querySelector('select.fp-be-year');
        if (!sel) {
            sel = document.createElement('select');
            sel.className = 'flatpickr-monthDropdown-months fp-be-year';
            sel.setAttribute('aria-label', 'ปี พ.ศ.');
            const now = new Date().getFullYear();
            for (let y = now + 5; y >= now - 100; y--) {
                const o = document.createElement('option');
                o.value = String(y);
                o.textContent = String(y + 543);
                sel.appendChild(o);
            }
            sel.addEventListener('change', () => inst.changeYear(parseInt(sel.value, 10)));
            wrap.parentNode.insertBefore(sel, wrap);
            wrap.style.display = 'none';
        }
        if (!sel.querySelector('option[value="' + inst.currentYear + '"]')) {
            const o = document.createElement('option');
            o.value = String(inst.currentYear);
            o.textContent = String(inst.currentYear + 543);
            sel.appendChild(o);
        }
        sel.value = String(inst.currentYear);
    }

    // ─── Alpine: Flatpickr Date Picker ────────────────────────────────────────
    function alpineDatePicker(initVal) {
        return {
            v: initVal || '',
            fp: null,
            init() {
                if (typeof flatpickr === 'undefined') return;
                const wrapper = this.$refs.fpWrapper;
                if (!wrapper) return;
                this.fp = flatpickr(wrapper, {
                    wrap: true,
                    locale: typeof flatpickr.l10ns !== 'undefined' && flatpickr.l10ns.th ? 'th' : 'default',
                    dateFormat: 'Y-m-d',
                    defaultDate: this.v || null,
                    disableMobile: false,
                    onReady: (d, s, inst) => fpThaiYear(inst),
                    onOpen: (d, s, inst) => fpThaiYear(inst),
                    onMonthChange: (d, s, inst) => fpThaiYear(inst),
                    onYearChange: (d, s, inst) => fpThaiYear(inst),
                    onChange: (selectedDates, dateStr) => {
                        this.v = dateStr;
                        wrapper.querySelector('[data-input]')?.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
            }
        };
    }

    // ─── Alpine: Typeable Searchable Select (combobox) ──────────────────────────
    function selectSearch(uid) {
        return {
            open: false, search: '', selected: '', selectedLabel: '',
            placeholder: '- เลือก -',
            options: [],
            highlighted: -1,
            get filteredOptions() {
                if (!this.search) return this.options;
                const q = this.search.toLowerCase();
                return this.options.filter(o => o.label.toLowerCase().includes(q));
            },
            init() {
                const native = document.getElementById(uid + '_native');
                if (!native) return;
                const emptyOpt = native.querySelector('option[value=""]');
                if (emptyOpt && emptyOpt.text.trim()) this.placeholder = emptyOpt.text.trim();
                this.options = Array.from(native.options)
                    .filter(o => o.value !== '')
                    .map(o => ({ value: o.value, label: o.text }));
                const preselected = native.querySelector('option[selected]');
                if (preselected) {
                    this.selected = preselected.value;
                    this.selectedLabel = preselected.text;
                    this.search = preselected.text;
                }
            },
            notifyChange() {
                this.$nextTick(() => document.getElementById(uid)?.dispatchEvent(new Event('change', { bubbles: true })));
            },
            openList() { if (!this.open) { this.open = true; this.highlighted = -1; } },
            closeList() {
                this.open = false;
                this.highlighted = -1;
                this.search = this.selectedLabel; // discard unmatched typing, snap back to the current selection
            },
            pick(opt) {
                this.selected = opt.value;
                this.selectedLabel = opt.label;
                this.search = opt.label;
                this.open = false;
                this.highlighted = -1;
                this.notifyChange();
            },
            clear() {
                this.selected = '';
                this.selectedLabel = '';
                this.search = '';
                this.open = true;
                this.highlighted = -1;
                this.$nextTick(() => this.$refs.searchInput && this.$refs.searchInput.focus());
                this.notifyChange();
            },
            onEnter() {
                if (!this.open) { this.openList(); return; }
                const opt = this.filteredOptions[this.highlighted >= 0 ? this.highlighted : 0];
                if (opt) this.pick(opt);
            },
            moveHighlight(delta) {
                if (!this.open) { this.openList(); return; }
                const len = this.filteredOptions.length;
                if (!len) return;
                this.highlighted = (this.highlighted + delta + len) % len;
            },
        };
    }

    // ข้อความสำเร็จหายเองหลัง 5 วิ - ข้อความผิดพลาด/กรอกไม่ครบอยู่จนผู้ใช้กดปิด
    setTimeout(function() {
        const fc = document.getElementById('flash-container');
        if (!fc) return;
        Array.from(fc.querySelectorAll('[data-autodismiss]')).forEach(function(el) {
            el.style.transition = 'opacity 0.5s, transform 0.4s';
            el.style.opacity = '0';
            el.style.transform = 'translateY(-6px)';
            setTimeout(function() { el.remove(); }, 500);
        });
    }, 5000);
</script>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/th.js"></script>
@stack('scripts')
</body>
</html>
