@extends('layouts.app')

{{-- มิเตอร์น้ำ/ไฟของทรัพย์หนึ่งในความดูแล (MeterPortfolioController::show(), MeterPortfolio::page()) - ข้อมูลแบบเดียวกับ happyest /meters/{id}
     (customer/meters/show.blade.php มุมเจ้าของทรัพย์): การ์ดเดือนที่ดู → กราฟ 12 เดือน → ประวัติการจด · หน่วยเท่านั้น (ยอดเงินอยู่ที่ใบแจ้งหนี้)
     หน้าตาเป็นของระบบผู้บริหารโครงการ (ลิงก์กลับ + หัวหน้าการ์ดเขียวเข้ม + แถวเลือกเดือนแบบหน้าบันทึกมิเตอร์ - user, 2026-11-28)
     กราฟวาดด้วย HTML/CSS ใน partials/chart.blade.php (ใช้ร่วมกับกราฟรายโครงการบนหน้ารายการ) · รูปเลขมิเตอร์ผ่าน route meters.image --}}
@section('title', 'มิเตอร์น้ำ/ไฟ '.$unit['code'])
@section('breadcrumb', 'วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
@endpush

@php
    $svc = \App\Helpers\MeterPortfolio::class;
    $pageUrl = fn (array $changes) => route('meter-portfolio.show', array_filter(array_merge(
        ['property' => $unit['id'], 'year' => $ym ? (int) substr($ym, 0, 4) : null, 'month' => $ym ? (int) substr($ym, 5, 2) : null, 'type' => $type],
        $changes,
    ), fn ($v) => $v !== null && $v !== ''));
    $keys = array_keys($options);
    $at = $ym !== null ? array_search($ym, $keys, true) : false;
    $older = $at !== false ? ($keys[$at + 1] ?? null) : null;
    $newer = $at !== false && $at > 0 ? $keys[$at - 1] : null;
    $monthUrl = fn (string $m) => $pageUrl(['year' => (int) substr($m, 0, 4), 'month' => (int) substr($m, 5, 2)]);
@endphp

@section('content')
<div class="cm-page cm-detail">
<div class="cm-cq">
    @if($hasMany)
        {{-- ลิงก์กลับรายการ แบบหน้าบันทึกมิเตอร์ของทรัพย์ --}}
        <a href="{{ route('meter-portfolio.index') }}"
           class="tap-target inline-flex items-center gap-1 -ml-1 mb-2 px-1.5 py-1 rounded-lg text-xs font-semibold text-gray-500 hover:text-brand-600 hover:bg-gray-100 transition-colors">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ
        </a>
    @endif

    {{-- ── Hero (แบบเดียวกับหน้าหลัก/บันทึกมิเตอร์) ── --}}
    <div class="ag-hero relative overflow-hidden rounded-2xl mb-4 p-4 sm:p-5 lg:p-6">
        <div class="hero-shimmer-bar"></div>
        <div class="hero-glow" style="width:220px;height:220px;top:-60px;right:-60px;background:rgba(154,216,114,0.12);"></div>
        <div class="hero-blob-1 pointer-events-none absolute -top-10 -right-10 w-44 h-44 rounded-full bg-brand-700 opacity-30"></div>
        <div class="hero-blob-2 pointer-events-none absolute top-2 right-14 w-24 h-24 rounded-full bg-brand-600 opacity-20"></div>
        <div class="hero-blob-3 pointer-events-none absolute -bottom-8 right-4 w-32 h-32 rounded-full bg-brand-800 opacity-40"></div>

        <div class="relative flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 sm:gap-4" style="z-index:2;">
            <div class="hero-text-row min-w-0">
                <p class="text-xs font-medium mb-1" style="color: var(--ag-hero-muted)">มิเตอร์น้ำ/ไฟของทรัพย์ในความดูแล</p>
                <h2 class="text-xl lg:text-2xl font-black text-brand-950 leading-tight">มิเตอร์น้ำ/ไฟ {{ $unit['code'] }}</h2>
                <p class="text-sm pt-[0.4em] mt-[calc(0.375rem_-_0.4em)] line-clamp-2" style="color: var(--ag-hero-text)" title="{{ $unit['title'] }}">{{ $unit['title'] }}</p>
            </div>
            <div class="hero-badge-row flex-shrink-0">
                <span class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold text-brand-950"
                      style="background:var(--ag-hero-glass); border-color:var(--ag-hero-glass-border); backdrop-filter:blur(8px);">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    ผู้บริหารโครงการ
                </span>
            </div>
        </div>
    </div>

    @if($ym === null)
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
            <div class="w-12 h-12 bg-gray-50 rounded-xl flex items-center justify-center mx-auto mb-3">
                <i class="bi bi-hourglass-split text-2xl leading-none text-gray-300" aria-hidden="true"></i>
            </div>
            <p class="text-gray-700 font-semibold text-sm">ยังไม่มีข้อมูลมิเตอร์ของทรัพย์นี้</p>
            <p class="text-gray-500 text-xs mt-1">เมื่อจดและยืนยันเลขมิเตอร์ของเดือนแรกแล้ว จะแสดงที่หน้านี้</p>
        </div>
    @else
        {{-- แถวเลือกเดือน + ประเภท (แบบแถวเลือกงวดของหน้าบันทึกมิเตอร์) --}}
        <div class="cm-controls">
            <div class="cm-period">
                <label class="sr-only" for="cmMonthSelect">เดือนที่ต้องการดู</label>
                <div class="cm-month">
                    @if($older)
                        <a href="{{ $monthUrl($older) }}" class="cm-month-arrow" aria-label="เดือนก่อนหน้า" title="{{ $options[$older]['label'] }}"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
                    @else
                        <span class="cm-month-arrow is-disabled" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
                    @endif
                    <form method="get" action="{{ route('meter-portfolio.show', $unit['id']) }}" data-cm-month>
                        @if($type)<input type="hidden" name="type" value="{{ $type }}">@endif
                        <select id="cmMonthSelect" name="ym" class="form-select" data-cm-month-select>
                            @foreach($options as $key => $o)
                                <option value="{{ $key }}" @selected($key === $ym)>{{ $o['label'] }}{{ $o['has'] ? '' : ' (ยังไม่มีข้อมูล)' }}</option>
                            @endforeach
                        </select>
                        <noscript><button type="submit" class="cm-noscript-btn">ดูเดือนนี้</button></noscript>
                    </form>
                    @if($newer)
                        <a href="{{ $monthUrl($newer) }}" class="cm-month-arrow" aria-label="เดือนถัดไป" title="{{ $options[$newer]['label'] }}"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                    @else
                        <span class="cm-month-arrow is-disabled" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            </div>
            @if(count($page['types']) > 1)
                <nav class="cm-seg" aria-label="ประเภทมิเตอร์">
                    <a href="{{ $pageUrl(['type' => null]) }}" @if($type === null) aria-current="page" @endif><i class="bi bi-grid-fill" aria-hidden="true"></i>ทั้งหมด</a>
                    @foreach($page['types'] as $t)
                        <a href="{{ $pageUrl(['type' => $t]) }}" @if($type === $t) aria-current="page" @endif>
                            <i class="bi {{ $svc::TYPE_META[$t]['icon'] }} cm-type-{{ $t }}" aria-hidden="true"></i>{{ $svc::TYPE_META[$t]['label'] }}
                        </a>
                    @endforeach
                </nav>
            @endif
        </div>

        @if($page['empty'] || $page['cards'] === [])
            <div class="cm-card cm-empty">
                <span class="cm-empty-ico"><i class="bi bi-speedometer" aria-hidden="true"></i></span>
                @if($page['empty'])
                    <p>ยูนิตนี้ยังไม่มีมิเตอร์น้ำ/ไฟให้ดู</p>
                    <span>ยังไม่มีมิเตอร์ย่อยและยังไม่มีการจดในช่วง {{ $page['range'] }}</span>
                @else
                    <p>ไม่มีข้อมูลมิเตอร์ประเภทนี้ในช่วง {{ $page['range'] }}</p>
                    <a class="cm-month-link" href="{{ $pageUrl(['type' => null]) }}">ดูมิเตอร์ทั้งหมด</a>
                @endif
            </div>
        @else
            {{-- 1) เดือนที่ดู: การ์ดต่อประเภท --}}
            <div class="cm-types {{ count($page['cards']) > 1 ? 'is-two' : '' }}">
                @foreach($page['cards'] as $c)
                    <div class="cm-card" role="group" aria-label="{{ $c['label'] }} {{ $page['month_label'] }}">
                        <div class="cm-type-hd">
                            <h2 class="cm-type-name">
                                <span class="cm-ico is-{{ $c['key'] }}"><i class="bi {{ $c['icon'] }}" aria-hidden="true"></i></span>
                                {{ $c['label'] }}
                            </h2>
                            @if($c['units'] !== null)
                                <span class="cm-flag is-{{ $c['state'] }}"><i class="bi {{ $c['status']['icon'] }}" aria-hidden="true"></i>{{ $c['status']['text'] }}</span>
                            @endif
                        </div>
                        <div class="cm-usage is-{{ $c['state'] }}">
                            <div class="cm-big">
                                @if($c['units'] !== null)
                                    <b class="{{ $c['state'] === 'high' ? 'is-high' : '' }}">{{ $c['units'] }}</b><span>หน่วย</span>
                                @else
                                    <b class="is-empty"><i class="bi {{ $c['status']['icon'] }}" aria-hidden="true"></i>{{ $c['empty'] }}</b>
                                @endif
                            </div>
                            @if($c['step'])
                                <div class="cm-step is-{{ $c['step']['dir'] }}">{{ $c['step']['text'] }}</div>
                            @endif
                        </div>
                        @if($c['baseline'] !== null || $c['per_day'] !== null)
                            <div class="cm-kpis">
                                @if($c['baseline'] !== null)
                                    <div class="cm-kpi" title="ค่าเฉลี่ยของเดือนก่อนหน้าที่มีการจด สูงสุด 3 เดือน">
                                        <small>เฉลี่ย {{ $c['baseline_n'] }} เดือนก่อน</small>
                                        <b>{{ $c['baseline'] }} หน่วย</b>
                                        @if($c['change'])<span class="cm-chg {{ $c['change']['high'] ? 'is-high' : '' }}">{{ $c['change']['text'] }}</span>@endif
                                    </div>
                                @endif
                                @if($c['per_day'] !== null)
                                    <div class="cm-kpi" title="หน่วยเดือนนี้ ÷ จำนวนวันตั้งแต่วันที่จดเดือนก่อน">
                                        <small>เฉลี่ยต่อวัน</small>
                                        <b>{{ $c['per_day'] }} หน่วย</b>
                                    </div>
                                @endif
                            </div>
                        @endif
                        @if($c['date'])
                            <div class="cm-type-ft"><i class="bi bi-calendar-check" aria-hidden="true"></i>{{ $c['date'] }}</div>
                        @endif
                        @if($c['note'])
                            <div class="cm-note"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><span>{{ $c['note'] }}</span></div>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- 2) กราฟหน่วยรายเดือน · แตะแท่ง = ดูเดือนนั้น --}}
            <div class="cm-charts {{ count($page['charts']) > 1 ? 'is-two' : '' }}">
                @foreach($page['charts'] as $ch)
                    <div class="cm-card cm-chart is-{{ $ch['key'] }}">
                        <h2 class="cm-card-title">
                            <span class="cm-card-heading"><span class="cm-ico is-{{ $ch['key'] }}"><i class="bi {{ $ch['icon'] }}" aria-hidden="true"></i></span>การใช้{{ $ch['label'] }}รายเดือน</span>
                            <small>{{ $page['range'] }}</small>
                        </h2>
                        @include('meter-portfolio.partials.chart', ['ch' => $ch, 'range' => $page['range'], 'colUrl' => fn (array $col) => $pageUrl(['year' => $col['year_num'], 'month' => $col['month_num']])])
                    </div>
                @endforeach
            </div>

            {{-- 3) ประวัติการจด ใหม่ → เก่า · มือถือ: เดือน (+ เลขมิเตอร์) / หน่วย / รูป --}}
            <div class="cm-card" id="cm-log">
                <h2 class="cm-card-title"><span class="cm-card-heading"><span class="cm-ico"><i class="bi bi-journal-text" aria-hidden="true"></i></span>ประวัติการจด</span> <small>{{ $page['range'] }}</small></h2>
                @foreach($page['logs'] as $log)
                    <div class="cm-log">
                        <h3 class="cm-log-title"><i class="bi {{ $log['icon'] }} cm-type-{{ $log['key'] }}" aria-hidden="true"></i>{{ $log['label'] }}</h3>
                        @if($log['rows'])
                            <div class="table-responsive">
                                <table class="cm-table">
                                    <thead>
                                        <tr>
                                            <th>เดือน</th>
                                            <th class="d-none d-md-table-cell" title="เลขครั้งก่อน → เลขครั้งนี้">เลขมิเตอร์</th>
                                            <th class="cm-num">หน่วย</th>
                                            <th class="cm-num d-none d-md-table-cell" title="หน่วย ÷ จำนวนวันตั้งแต่วันที่จดเดือนก่อน">ต่อวัน</th>
                                            <th class="cm-num d-none d-lg-table-cell" title="เทียบค่าเฉลี่ยของเดือนก่อนหน้าที่มีการจด สูงสุด 3 เดือน">เทียบเฉลี่ย</th>
                                            <th class="cm-num"><span class="sr-only">รูปมิเตอร์</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($log['rows'] as $row)
                                            <tr class="{{ $row['now'] ? 'is-now' : '' }}">
                                                <td>
                                                    @if($row['now'])
                                                        <span class="cm-strong">{{ $row['month'] }}</span>
                                                    @else
                                                        <a href="{{ $pageUrl(['year' => $row['year_num'], 'month' => $row['month_num']]) }}" class="cm-month-link">{{ $row['month'] }}</a>
                                                    @endif
                                                    @if($row['date'])
                                                        <span class="cm-sub">จด {{ $row['date'] }}{{ $row['days'] !== null ? ' · '.$row['days'].' วัน' : '' }}</span>
                                                    @endif
                                                    {{-- มือถือ: เลขมิเตอร์อยู่ใต้เดือน --}}
                                                    @foreach($row['readings'] as $r)
                                                        <span class="cm-sub d-md-none">{{ $r['meter'] ? $r['meter'].': ' : '' }}{{ $r['prev'] }} → {{ $r['cur'] }}</span>
                                                    @endforeach
                                                </td>
                                                <td class="d-none d-md-table-cell">
                                                    @forelse($row['readings'] as $r)
                                                        <span class="cm-reading">
                                                            @if($r['meter'])<small>{{ $r['meter'] }}:</small>@endif
                                                            {{ $r['prev'] }} → <b>{{ $r['cur'] }}</b>
                                                            @if($r['changed'])<span class="cm-badge" title="เปลี่ยนมิเตอร์หรือมิเตอร์เริ่มนับใหม่">เริ่มนับใหม่</span>@endif
                                                        </span>
                                                    @empty
                                                        <span class="cm-muted">-</span>
                                                    @endforelse
                                                </td>
                                                <td class="cm-num">
                                                    @if($row['units'] !== null)
                                                        <span class="cm-strong {{ $row['high'] ? 'cm-chg is-high' : '' }}">{{ $row['units'] }}</span>
                                                    @else
                                                        <span class="cm-muted">{{ $row['empty'] }}</span>
                                                    @endif
                                                </td>
                                                <td class="cm-num d-none d-md-table-cell">{!! $row['per_day'] !== null ? e($row['per_day']) : '<span class="cm-muted">-</span>' !!}</td>
                                                <td class="cm-num d-none d-lg-table-cell">
                                                    @if($row['change'] !== null)
                                                        <span class="cm-chg {{ $row['high'] ? 'is-high' : '' }}">{{ $row['change'] }}</span>
                                                    @else
                                                        <span class="cm-muted">-</span>
                                                    @endif
                                                </td>
                                                <td class="cm-num">
                                                    <span class="cm-photos">
                                                        @foreach($row['readings'] as $r)
                                                            @if($r['image_id'])
                                                                <a href="{{ route('meters.image', $r['image_id']) }}" target="_blank" rel="noopener" class="cm-photo"
                                                                   data-cm-photo data-cm-photo-label="รูปมิเตอร์{{ $r['meter'] ? ' '.$r['meter'] : '' }} · {{ $row['month'] }}"
                                                                   title="รูปมิเตอร์{{ $r['meter'] ? ' '.$r['meter'] : '' }} {{ $row['month'] }}" aria-label="ดูรูปมิเตอร์{{ $r['meter'] ? ' '.$r['meter'] : '' }} {{ $row['month'] }}"><i class="bi bi-image"></i></a>
                                                            @endif
                                                        @endforeach
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <p class="cm-muted mb-0"><i class="bi bi-info-circle" aria-hidden="true"></i> ยังไม่มีการจดในช่วงนี้</p>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="cm-foot">
                <span>ดูยอดค่าน้ำ/ไฟได้ที่ใบแจ้งหนี้</span>
                <a href="{{ route('tenant-invoices.index') }}">
                    <i class="bi bi-receipt" aria-hidden="true"></i>ใบแจ้งหนี้ผู้เช่า<i class="bi bi-chevron-right" aria-hidden="true"></i>
                </a>
            </div>
        @endif
    @endif
</div>
{{-- lightbox อยู่นอก .cm-cq: กล่องที่ใช้ container query ห้ามครอบสิ่งที่ลอยเต็มจอ --}}
<dialog class="cm-lightbox" data-cm-lightbox aria-labelledby="cmLightboxTitle">
    <div class="cm-lightbox-panel">
        <button type="button" class="cm-lightbox-close" data-cm-lightbox-close aria-label="ปิดรูปมิเตอร์">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
        <div class="cm-lightbox-stage">
            <span class="cm-lightbox-loader" aria-hidden="true"></span>
            <img data-cm-lightbox-image alt="">
            <p class="cm-lightbox-error" role="status">เปิดรูปในหน้านี้ไม่สำเร็จ กรุณาเปิดรูปในแท็บใหม่</p>
        </div>
        <div class="cm-lightbox-footer">
            <strong id="cmLightboxTitle" data-cm-lightbox-title>รูปมิเตอร์</strong>
            <a href="#" target="_blank" rel="noopener" data-cm-lightbox-open><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>เปิดในแท็บใหม่</a>
        </div>
    </div>
</dialog>
</div>
@endsection

@push('scripts')
@include('meter-portfolio.partials.icon-align')
<script>
// เลือกเดือนแล้วไปหน้านั้นทันที (ไม่มี JS = ปุ่มใน noscript) + ดูรูปใน lightbox โดยคง target=_blank เป็น fallback
// (สคริปต์เดียวกับ happyest customer/meters/show.blade.php)
(function () {
    var select = document.querySelector('[data-cm-month-select]');
    if (select) {
        window.addEventListener('pageshow', function () {
            select.form.classList.remove('is-loading');
            select.form.removeAttribute('aria-busy');
        });
        select.addEventListener('change', function () {
            select.form.classList.add('is-loading');
            select.form.setAttribute('aria-busy', 'true');
            select.form.submit();
        });
    }

    var dialog = document.querySelector('[data-cm-lightbox]');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    var image = dialog.querySelector('[data-cm-lightbox-image]');
    var title = dialog.querySelector('[data-cm-lightbox-title]');
    var openLink = dialog.querySelector('[data-cm-lightbox-open]');

    document.addEventListener('click', function (event) {
        var trigger = event.target instanceof Element ? event.target.closest('[data-cm-photo]') : null;
        if (!trigger) return;

        event.preventDefault();
        var label = trigger.getAttribute('data-cm-photo-label') || trigger.getAttribute('aria-label') || 'รูปมิเตอร์';
        dialog.classList.remove('has-error');
        dialog.classList.add('is-loading');
        title.textContent = label;
        image.alt = label;
        openLink.href = trigger.href;
        image.src = trigger.href;
        dialog.showModal();
    });

    image.addEventListener('load', function () {
        dialog.classList.remove('is-loading', 'has-error');
    });
    image.addEventListener('error', function () {
        dialog.classList.remove('is-loading');
        dialog.classList.add('has-error');
    });
    dialog.querySelector('[data-cm-lightbox-close]').addEventListener('click', function () {
        dialog.close();
    });
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', function () {
        image.removeAttribute('src');
        dialog.classList.remove('is-loading', 'has-error');
    });
})();
</script>
@endpush
