@extends('layouts.app')

@php
    // แท็บค่าน้ำ/ไฟ (?kind=utility) - $month คือ "งวดใช้งาน" (billing_month) ไม่ใช่เดือนที่ออกใบแบบแท็บค่าเช่า
    // แท็บค่าปรับล่าช้า (?kind=late_fee) - $month คือเดือนที่ออกใบ เหมือนแท็บค่าเช่า
    $isUtility = $kind === 'utility';
    $isLateFee = $kind === 'late_fee';
    $kindQuery = $kind === 'rent' ? [] : ['kind' => $kind];
    $kindTitle = $isUtility ? 'ใบแจ้งหนี้น้ำ/ไฟ' : ($isLateFee ? 'ใบแจ้งหนี้ค่าปรับล่าช้า' : 'ใบแจ้งหนี้ผู้เช่า');
@endphp

@section('title', $monthLabel . ' · ' . $kindTitle)
@section('breadcrumb', $kindTitle . ($isLateFee ? ' ที่ออกเดือน ' : ' งวด ') . $monthLabel)

@section('content')

@php
    $dropletIcon = 'M12 3.5c-3.2 4.1-5.5 7.2-5.5 10a5.5 5.5 0 0011 0c0-2.8-2.3-5.9-5.5-10z';
    $boltIcon = 'M13 10V3L4 14h7v7l9-11h-7z';
    $buildingIcon = 'M3 21h18M5 21V7l8-4v18M13 9h6v12M9 9v.01M9 12v.01M9 15v.01M9 18v.01';
    $clockIcon = 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z';

    $typeStyleFor = function ($invoice) use ($dropletIcon, $boltIcon, $buildingIcon, $clockIcon) {
        $key = match (true) {
            ($invoice->invoice_sub_type ?? null) === 'land_tax' => 'land_tax',
            ($invoice->invoice_sub_type ?? null) === 'stamp_duty' => 'stamp_duty',
            ($invoice->invoice_sub_type ?? null) === 'side_area' => 'side_area',
            $invoice->invoice_type === 'utility' && ($invoice->invoice_sub_type ?? null) === 'water' => 'water',
            $invoice->invoice_type === 'utility' && ($invoice->invoice_sub_type ?? null) === 'electric' => 'electric',
            $invoice->invoice_type === 'utility' && ($invoice->invoice_sub_type ?? null) === 'common_fee' => 'common_fee',
            $invoice->invoice_type === 'utility' => 'utility',
            $invoice->invoice_type === 'monthly_rent' => 'rent',
            $invoice->invoice_type === 'deposit' => 'deposit',
            $invoice->invoice_type === 'service_fee' => 'service_fee',
            $invoice->invoice_type === 'late_fee' => 'late_fee',
            default => 'other',
        };

        return match ($key) {
            'rent'         => ['bg-emerald-50 text-emerald-700', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            'land_tax'     => ['bg-amber-50 text-amber-700', 'M3 21h18M5 21V7l8-4v18M13 9h6v12M9 9v.01M9 12v.01M9 15v.01M9 18v.01'],
            'stamp_duty'   => ['bg-violet-50 text-violet-700', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            'side_area'    => ['bg-cyan-50 text-cyan-700', 'M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4'],
            'deposit'      => ['bg-sky-50 text-sky-700', 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z'],
            'service_fee'  => ['bg-amber-50 text-amber-700', 'M9 7h6m0 10v-3m-3 3v-1m-3 1v-2m9-4H5a2 2 0 00-2 2v6a2 2 0 002 2h14a2 2 0 002-2v-6a2 2 0 00-2-2z'],
            'water'        => ['bg-sky-50 text-sky-700', $dropletIcon],
            'electric'     => ['bg-amber-50 text-amber-700', $boltIcon],
            'common_fee'   => ['bg-violet-50 text-violet-700', $buildingIcon],
            'utility'      => ['bg-cyan-50 text-cyan-700', $boltIcon],
            'late_fee'     => ['bg-red-50 text-red-700', $clockIcon],
            default        => ['bg-gray-100 text-gray-600', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
        };
    };

    $payStyleFor = function (?string $status) {
        return match ($status) {
            'paid' => ['bg-emerald-50 text-emerald-700', 'ชำระแล้ว', 'M5 13l4 4L19 7'],
            'pending_verification' => ['bg-blue-50 text-blue-700', 'รอตรวจสอบ', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            default => ['bg-gray-100 text-gray-500', 'ยังไม่แนบสลิป', 'M6 18L18 6M6 6l12 12'],
        };
    };

    // ผู้รับเงินตามใบแจ้งหนี้นี้ (hr_invoices.billing_route) - "company" คือมีสุขรับเงินเอง, "investor"
    // คือโอนตรงเข้าบัญชีเจ้าของทรัพย์ (ดู HrInvoice::getBillingRouteLabelAttribute() สำหรับป้ายทั่วไปที่
    // จุดอื่นในแอปใช้ - ที่นี่ใช้คำที่ผู้บริหารโครงการคุ้นเคยกว่าโดยเฉพาะ)
    $payeeStyleFor = function ($invoice) {
        return $invoice->billing_route === 'investor'
            ? ['bg-purple-50 text-purple-700', 'เจ้าของทรัพย์', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6']
            : ['bg-teal-50 text-teal-700', 'มีสุข', 'M3 21h18M5 21V7l8-4v18M13 9h6v12M9 9v.01M9 12v.01M9 15v.01M9 18v.01'];
    };
@endphp

{{-- ── Header ──────────────────────────────────────────────────────────────── --}}
<div class="flex items-center justify-between gap-3 mb-4">
    <div class="min-w-0">
        <a href="{{ route('tenant-invoices.index', $kindQuery) }}" class="tap-target inline-flex items-center gap-1.5 text-xs font-semibold text-gray-500 hover:text-brand-600 transition-colors mb-1.5">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            {{ $kindTitle }}ทั้งหมด
        </a>
        <h2 class="text-xl font-black text-gray-800 truncate">{{ $monthLabel }}</h2>
        @if($isUtility)
            <p class="text-xs text-gray-500 mt-0.5">ใบแจ้งหนี้ค่าน้ำ/ค่าไฟที่ใช้ในงวดนี้</p>
        @elseif($isLateFee)
            <p class="text-xs text-gray-500 mt-0.5">ใบค่าปรับล่าช้าที่ฝ่ายบัญชีออกในเดือนนี้</p>
        @endif
    </div>
</div>

{{-- ── Search + Filters ────────────────────────────────────────────────────── --}}
<form method="GET" action="{{ route('tenant-invoices.show', $month) }}" id="ti-filter-form" class="mb-4">
    <input type="hidden" name="pay_status" value="{{ $payFilter }}">
    @if($kind !== 'rent')
        {{-- ไม่ใส่ไว้ ค้นหาแล้วจะหลุดกลับไปแท็บค่าเช่า --}}
        <input type="hidden" name="kind" value="{{ $kind }}">
    @endif
    <div class="relative border border-gray-300 rounded-xl bg-white transition-all focus-within:ring-2 focus-within:ring-brand-500/20 focus-within:border-brand-500 mb-2.5">
        <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-500 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
        </svg>
        <input type="text" name="q" id="ti-search-input" value="{{ $search }}" placeholder="ค้นหารหัสทรัพย์ / ผู้เช่า / เลขที่ใบแจ้งหนี้..."
               class="w-full pl-11 pr-9 py-2.5 text-sm bg-transparent focus:outline-none text-gray-800 placeholder-gray-500">
        @if($search !== '')
            <button type="button" onclick="document.getElementById('ti-search-input').value=''; document.getElementById('ti-filter-form').submit();"
                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 hover:text-gray-700 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        @endif
    </div>

    @php
        $filterLink = fn ($status) => route('tenant-invoices.show', array_merge(['month' => $month], request()->except(['pay_status', 'page']), ['pay_status' => $status]));
    @endphp
    {{-- max-w-full: w-fit เฉยๆ กว้างเท่าแท็บทั้งหมด (347px) เกินจอ 320px และ overflow-x-auto ไม่ทำงาน - จำกัดความกว้างแล้วเลื่อนแท็บในกล่องแทน --}}
    <div class="flex gap-1.5 bg-gray-100 rounded-xl p-1.5 overflow-x-auto w-fit max-w-full">
        <a href="{{ $filterLink('all') }}" class="flex-shrink-0 flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-lg transition-all whitespace-nowrap {{ $payFilter === 'all' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
            ทั้งหมด
            <span class="text-[10px] font-bold num-badge bg-gray-500 text-white rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none">{{ $payCounts['all'] }}</span>
        </a>
        <a href="{{ $filterLink('paid') }}" class="flex-shrink-0 flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-lg transition-all whitespace-nowrap {{ $payFilter === 'paid' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
            ชำระแล้ว
            <span class="text-[10px] font-bold num-badge bg-emerald-700 text-white rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none">{{ $payCounts['paid'] }}</span>
        </a>
        <a href="{{ $filterLink('unpaid') }}" class="flex-shrink-0 flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-lg transition-all whitespace-nowrap {{ $payFilter === 'unpaid' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
            ยังไม่แนบสลิป
            <span class="text-[10px] font-bold num-badge bg-gray-500 text-white rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none">{{ $payCounts['unpaid'] }}</span>
        </a>
    </div>
</form>

{{-- ── Toolbar (select-all + bulk download) ───────────────────────────────── --}}
<div id="ti-toolbar" class="flex items-center justify-between gap-2 py-2 px-1 border-b border-gray-100 mb-3">
    <div class="flex items-center gap-2.5">
        {{-- label ครอบ checkbox = พื้นที่แตะ 44px บนจอสัมผัส (tap-target) --}}
        <label class="tap-target inline-flex flex-shrink-0 cursor-pointer"><input type="checkbox" id="ti-select-all" class="w-4 h-4 rounded accent-brand-600 cursor-pointer" aria-label="เลือกทั้งหมด" {{ $invoices->isEmpty() ? 'disabled' : '' }}></label>
        <span id="ti-toolbar-count" class="text-xs font-semibold text-gray-500">{{ $invoices->total() }} รายการ</span>
    </div>
    <div id="ti-toolbar-actions">
        <button type="button" id="ti-download-all-btn" @if($invoices->isEmpty()) disabled @endif
                class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold rounded-full text-white bg-brand-600 hover:bg-brand-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
            ดาวน์โหลดทั้งหมด
        </button>
    </div>
</div>

{{-- ── List ─────────────────────────────────────────────────────────────── --}}
<div id="ti-list" class="flex flex-col gap-2 mb-4">
    @forelse($invoices as $invoice)
        @php
            $propCode = $invoice->snapshot_property['property_code'] ?? $invoice->property?->property_code ?? '-';
            $tenantName = $invoice->snapshot_customer['name'] ?? $invoice->customer?->full_name ?? '-';
            $bookingCode = $invoice->booking?->booking_code ?? '-';
            $downloadUrl = route('tenant-invoices.download', $invoice->id);
            $viewUrl = route('tenant-invoices.view', $invoice->id);
            [$typeClasses, $typeIcon] = $typeStyleFor($invoice);
            [$payClasses, $payLabel, $payIcon] = $payStyleFor($invoice->pay_summary['status'] ?? null);
            [$payeeClasses, $payeeLabel, $payeeIcon] = $payeeStyleFor($invoice);
            $transferDates = $invoice->pay_summary['transfer_dates'] ?? collect();
            $utilityAmounts = $invoice->invoice_type === 'utility' ? $invoice->utilityBreakdown() : null;
            $lateFee = $invoice->invoice_type === 'late_fee' ? $invoice->lateFeeDetail() : null;
            $issuedAt = \App\Helpers\ThaiDate::format($invoice->issued_date ?? $invoice->created_at, 'd/m/Y');
        @endphp
        <div class="ti-row flex flex-col gap-2 bg-white border border-gray-100 rounded-xl px-3.5 py-3 shadow-sm hover:shadow-md transition-shadow"
             data-id="{{ $invoice->id }}" data-invoice-code="{{ $invoice->invoice_code }}" data-download-url="{{ $downloadUrl }}">
            <div class="flex items-center gap-3">
                <label class="tap-target inline-flex flex-shrink-0 cursor-pointer"><input type="checkbox" class="ti-row-check w-4 h-4 rounded accent-brand-600 cursor-pointer flex-shrink-0" aria-label="เลือก {{ $invoice->invoice_code }}"></label>
                <span class="w-9 h-9 rounded-lg bg-red-50 text-red-600 flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </span>
                <div class="flex-1 min-w-0 flex items-center gap-2 flex-wrap">
                    <span class="font-mono text-xs font-bold text-amber-700 bg-amber-50 rounded-full px-2 py-0.5 flex-shrink-0">{{ $propCode }}</span>
                    <span class="text-sm font-semibold text-gray-800 truncate">{{ $tenantName }}</span>
                </div>
                {{-- ดูรายงาน = PDF ตัวจริงเปิดในแท็บใหม่ · มือถืออยู่ท้ายการ์ด (ชื่อผู้เช่าไม่ถูกบีบ) --}}
                <a href="{{ $viewUrl }}" target="_blank" rel="noopener" aria-label="ดูรายงาน {{ $invoice->invoice_code }}"
                   class="ti-row-view hidden sm:inline-flex flex-shrink-0 items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-full text-brand-700 bg-brand-50 hover:bg-brand-100 transition-colors">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    ดูรายงาน
                </a>
                <button type="button" class="ti-row-dl flex-shrink-0 w-8 h-8 flex items-center justify-center rounded-full text-gray-500 hover:bg-brand-50 hover:text-brand-600 transition-colors disabled:opacity-50"
                        data-download-url="{{ $downloadUrl }}" data-invoice-code="{{ $invoice->invoice_code }}" title="ดาวน์โหลด">
                    <svg class="w-4 h-4 ti-dl-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                </button>
            </div>
            <div class="pl-[52px] flex items-center gap-2 flex-wrap">
                <span class="inline-flex items-center gap-1 text-[12px] font-bold px-2 py-0.5 rounded-full {{ $typeClasses }}">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="{{ $typeIcon }}"/></svg>
                    {{ $invoice->detailed_type_label }}
                </span>
                <span class="inline-flex items-center gap-1 text-[12px] font-bold px-2 py-0.5 rounded-full {{ $payClasses }}">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="{{ $payIcon }}"/></svg>
                    {{ $payLabel }}
                </span>
                <span class="inline-flex items-center gap-1 text-[12px] font-bold px-2 py-0.5 rounded-full {{ $payeeClasses }}" title="ผู้รับเงินตามใบแจ้งหนี้นี้">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="{{ $payeeIcon }}"/></svg>
                    ผู้รับเงิน: {{ $payeeLabel }}
                </span>
                @if($invoice->line_sent)
                    {{-- happyest ส่งการ์ดใบนี้ถึงไลน์ของผู้เช่าแล้ว (งาน #53/#90) - ไม่ต้องดาวน์โหลดไปส่งเอง --}}
                    <span class="inline-flex items-center gap-1 text-[12px] font-bold px-2 py-0.5 rounded-full bg-green-50 text-green-700"
                          title="ส่งถึงไลน์ของ {{ implode(', ', $invoice->line_sent['groups']) }} เมื่อ {{ \App\Helpers\ThaiDate::format($invoice->line_sent['sent_at'], 'd/m/Y H:i', '') }} น.{{ $invoice->line_sent['opened'] ? ' · ผู้เช่าเปิดดูแล้ว '.$invoice->line_sent['opened'].' ครั้ง' : '' }}">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                        ส่งเข้าไลน์แล้ว
                    </span>
                @endif
                @if($lateFee)
                    <span class="w-full flex items-center gap-x-3 gap-y-1 flex-wrap text-[12px] tabular-nums text-gray-600">
                        @if($invoice->billing_month)
                            <span class="whitespace-nowrap">ปรับจาก{{ $lateFee['source'] }} งวด {{ \App\Helpers\ThaiDate::format($invoice->billing_month.'-01', 'M Y') }}</span>
                        @endif
                        @if($lateFee['days'])
                            <span class="whitespace-nowrap">ช้า {{ number_format($lateFee['days']) }} วัน @if($lateFee['from'] && $lateFee['to'])({{ \App\Helpers\ThaiDate::format($lateFee['from'], 'j M y') }} - {{ \App\Helpers\ThaiDate::format($lateFee['to'], 'j M y') }})@endif</span>
                        @endif
                        <span class="font-bold text-gray-800 whitespace-nowrap">
                            รวม ฿{{ number_format((float) $invoice->total_amount, 2) }}
                            @if($invoice->include_vat)
                                <span class="font-normal text-gray-500">(รวม VAT 7%)</span>
                            @endif
                        </span>
                        @if($lateFee['pay_by'])
                            @php $lateFeeOverdue = ($invoice->pay_summary['status'] ?? null) === null && $lateFee['pay_by']->lt(today()); @endphp
                            <span class="whitespace-nowrap {{ $lateFeeOverdue ? 'font-bold text-red-700' : '' }}">ชำระภายใน {{ \App\Helpers\ThaiDate::format($lateFee['pay_by'], 'j M Y') }}{{ $lateFeeOverdue ? ' (เลยกำหนด)' : '' }}</span>
                        @endif
                    </span>
                @endif
                @if($utilityAmounts)
                    {{-- ยอดแยกแสดงเฉพาะที่ > 0 เหมือนหน้า happyest admin/utility-invoices, "รวม" = total_amount จริงของใบ --}}
                    <span class="w-full flex items-center gap-x-3 gap-y-1 flex-wrap text-[12px] tabular-nums">
                        @if($utilityAmounts['water'] > 0)
                            <span class="inline-flex items-center gap-1 text-sky-700 whitespace-nowrap">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="{{ $dropletIcon }}"/></svg>
                                น้ำ ฿{{ number_format($utilityAmounts['water'], 2) }}
                            </span>
                        @endif
                        @if($utilityAmounts['electric'] > 0)
                            <span class="inline-flex items-center gap-1 text-amber-700 whitespace-nowrap">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="{{ $boltIcon }}"/></svg>
                                ไฟ ฿{{ number_format($utilityAmounts['electric'], 2) }}
                            </span>
                        @endif
                        @if($utilityAmounts['common_fee'] > 0)
                            <span class="inline-flex items-center gap-1 text-violet-700 whitespace-nowrap">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="{{ $buildingIcon }}"/></svg>
                                ส่วนกลาง ฿{{ number_format($utilityAmounts['common_fee'], 2) }}
                            </span>
                        @endif
                        <span class="font-bold text-gray-800 whitespace-nowrap">
                            รวม ฿{{ number_format((float) $invoice->total_amount, 2) }}
                            @if($invoice->include_vat)
                                <span class="font-normal text-gray-500">(รวม VAT 7%)</span>
                            @endif
                        </span>
                    </span>
                    {{-- โฟลเดอร์เป็นงวดใช้งาน ไม่ใช่วันที่ออกใบ - ระบุ "ออกใบ" ให้ชัด และแยก span ให้ตัดบรรทัดได้บนมือถือ --}}
                    {{-- ตัดบรรทัดได้หลัง "·" เท่านั้น: ป้าย+ค่า 1 คู่ = span nowrap 1 อัน (ภาษาไทยตัดคำ "เลข|ที่" "ออก|ใบ" ได้เอง &nbsp; กันไม่อยู่) --}}
                    <span class="text-[12px] text-gray-500"><span class="whitespace-nowrap">จอง {{ $bookingCode }}</span> · <span class="whitespace-nowrap">เลขที่ {{ $invoice->invoice_code }}</span></span>
                    <span class="text-[12px] text-gray-500 whitespace-nowrap">ออกใบ {{ $issuedAt }}</span>
                @else
                    <span class="text-[12px] text-gray-500"><span class="whitespace-nowrap">จอง {{ $bookingCode }}</span> · <span class="whitespace-nowrap">เลขที่ {{ $invoice->invoice_code }}</span> · <span class="whitespace-nowrap">ออกใบ {{ $issuedAt }}</span></span>
                @endif
                @if($transferDates->isNotEmpty())
                    <span class="text-[12px] text-gray-500 w-full">โอนวันที่ {{ $transferDates->map(fn ($d) => \App\Helpers\ThaiDate::format($d, 'd/m/Y'))->implode(', ') }}</span>
                @endif
                @if($invoice->pay_summary['verified_at'] ?? null)
                    {{-- วันที่/ผู้อนุมัติ "โอนสลิป" (hr_payment_records.verified_at/verified_by) ไม่ใช่วันที่
                         อนุมัติตัวใบแจ้งหนี้ (hr_invoices.approved_at/approved_by) --}}
                    <span class="text-[12px] text-gray-500 w-full">
                        อนุมัติโอนสลิปโดย {{ $invoice->pay_summary['verified_by_name'] ?? 'แอดมิน' }} เมื่อ {{ \App\Helpers\ThaiDate::format($invoice->pay_summary['verified_at'], 'd/m/Y H:i') }} น.
                    </span>
                @endif
                <span class="w-full sm:hidden">
                    <a href="{{ $viewUrl }}" target="_blank" rel="noopener" aria-label="ดูรายงาน {{ $invoice->invoice_code }}"
                       class="ti-row-view tap-target inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-full text-brand-700 bg-brand-50 hover:bg-brand-100 transition-colors">
                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        ดูรายงาน
                    </a>
                </span>
            </div>
        </div>
    @empty
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
            <div class="w-12 h-12 bg-gray-50 rounded-xl flex items-center justify-center mx-auto mb-3">
                <svg class="w-6 h-6 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
            <p class="text-gray-700 font-semibold text-sm">ไม่พบใบแจ้งหนี้ที่ตรงกับคำค้นหา</p>
            <p class="text-gray-500 text-xs mt-1">ลองคำค้นหาหรือตัวกรองอื่น</p>
        </div>
    @endforelse
</div>

<x-pagination :paginator="$invoices->withQueryString()" label="ใบแจ้งหนี้" />

{{-- ── Bulk-download progress overlay ─────────────────────────────────────── --}}
<div id="ti-progress-overlay" class="fixed inset-0 z-[10700] hidden items-center justify-center p-4" style="background:rgba(28,53,20,0.45);">
    <div class="bg-white rounded-2xl p-5 w-full max-w-xs text-center">
        <h5 class="font-bold text-gray-800 text-sm mb-1">กำลังดาวน์โหลด</h5>
        <p id="ti-progress-sub" class="text-xs text-gray-500 mb-3.5">กำลังเตรียมไฟล์...</p>
        <div class="bg-brand-50 rounded-full h-2 overflow-hidden mb-2">
            <div id="ti-progress-bar" class="bg-brand-600 h-full transition-all" style="width:0%"></div>
        </div>
        <div class="flex justify-between text-xs text-gray-500">
            <span>สำเร็จ: <strong id="ti-progress-ok">0</strong></span>
            <span>ทั้งหมด: <strong id="ti-progress-total">0</strong></span>
        </div>
        {{-- แสดงระหว่างดาวน์โหลดเท่านั้น (สลับกับปุ่มปิดด้านล่างตอนจบ) - หยุดหลังไฟล์ที่กำลังโหลดอยู่ทันที --}}
        <x-btn variant="secondary" id="ti-progress-cancel" class="mt-4 w-full disabled:opacity-50 disabled:cursor-not-allowed">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
            ยกเลิกการดาวน์โหลด
        </x-btn>
        <button type="button" id="ti-progress-close" style="display:none;"
                class="mt-4 pt-3.5 border-t border-gray-100 w-full flex items-center justify-center gap-1.5 py-2.5 text-sm font-bold rounded-xl text-white bg-brand-600 hover:bg-brand-700 active:scale-[0.98] transition-all">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
            ปิดหน้าต่างนี้
        </button>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const currentMonth = @js($month);
    const currentKind = @js($kind);
    const currentQuery = @js($search);
    const currentPayStatus = @js($payFilter);
    const totalFilteredCount = {{ (int) $invoices->total() }};
    const bulkListUrl = @js(route('tenant-invoices.bulk-list'));

    // ── Persistent cross-page selection cart (sessionStorage, keyed per month) - pagination
    // is a full page reload, so a selected item must stay selected/counted after visiting
    // page 2 and back, and "select all" must cover every page, not just the one on screen.
    // Keyed per tab too: rent's issued month and utility's usage period can share the same YYYY-MM. ──
    const STORAGE_KEY = 'ti_sel_' + currentKind + '_' + currentMonth;
    function loadSelection() {
        try { return JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]'); } catch (e) { return []; }
    }
    function saveSelection() {
        try { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(selection)); } catch (e) {}
    }
    let selection = loadSelection();
    function isSelected(id) { return selection.some(s => s.id === id); }
    function addSelection(item) { if (!isSelected(item.id)) { selection.push(item); saveSelection(); } }
    function removeSelection(id) { selection = selection.filter(s => s.id !== id); saveSelection(); }
    function emptySelection() { selection = []; saveSelection(); }

    async function fetchAllMatchingItems(signal) {
        const url = bulkListUrl + '?month=' + encodeURIComponent(currentMonth)
            + '&kind=' + encodeURIComponent(currentKind)
            + '&q=' + encodeURIComponent(currentQuery)
            + '&pay_status=' + encodeURIComponent(currentPayStatus);
        const res = await fetch(url, { credentials: 'same-origin', signal: signal });
        const data = await res.json();
        return (data.items || []).map(it => ({ id: it.invoice_id, invoice_code: it.invoice_code, download_url: it.download_url }));
    }

    // ── Row selection ──
    const toolbarCount = document.getElementById('ti-toolbar-count');
    const toolbarActions = document.getElementById('ti-toolbar-actions');
    const selectAllBox = document.getElementById('ti-select-all');
    const rows = Array.from(document.querySelectorAll('.ti-row'));
    const totalCountLabel = totalFilteredCount + ' รายการ';

    rows.forEach(row => {
        const id = parseInt(row.dataset.id, 10);
        if (isSelected(id)) {
            row.querySelector('.ti-row-check').checked = true;
            row.classList.add('ring-2', 'ring-brand-200', 'bg-brand-50/40');
        }
    });

    function renderToolbar() {
        const count = selection.length;
        if (count > 0) {
            toolbarCount.textContent = count + ' รายการที่เลือก';
            toolbarActions.innerHTML = '<div style="display:flex;align-items:center;gap:8px;"></div>';
            const inner = toolbarActions.firstElementChild;

            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'tap-target w-7 h-7 flex items-center justify-center rounded-full text-gray-500 hover:bg-gray-100 hover:text-gray-600 transition-colors';
            clearBtn.setAttribute('aria-label', 'ล้างการเลือก');
            clearBtn.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>';
            clearBtn.addEventListener('click', clearSelection);

            const dlBtn = document.createElement('button');
            dlBtn.type = 'button';
            dlBtn.className = 'inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold rounded-full text-white bg-brand-600 hover:bg-brand-700 transition-colors';
            dlBtn.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>ดาวน์โหลด (' + count + ')';
            dlBtn.addEventListener('click', () => downloadSelected(selection.slice()));

            inner.appendChild(clearBtn);
            inner.appendChild(dlBtn);
            selectAllBox.checked = count >= totalFilteredCount;
            selectAllBox.indeterminate = count > 0 && count < totalFilteredCount;
        } else {
            toolbarCount.textContent = totalCountLabel;
            selectAllBox.checked = false;
            selectAllBox.indeterminate = false;
            toolbarActions.innerHTML = '<button type="button" id="ti-download-all-btn" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold rounded-full text-white bg-brand-600 hover:bg-brand-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"' + (totalFilteredCount === 0 ? ' disabled' : '') + '><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>ดาวน์โหลดทั้งหมด</button>';
            document.getElementById('ti-download-all-btn')?.addEventListener('click', downloadAllForMonth);
        }
    }

    function clearSelection() {
        emptySelection();
        rows.forEach(r => { r.querySelector('.ti-row-check').checked = false; r.classList.remove('ring-2', 'ring-brand-200', 'bg-brand-50/40'); });
        renderToolbar();
    }

    rows.forEach(row => {
        const box = row.querySelector('.ti-row-check');
        const id = parseInt(row.dataset.id, 10);
        box.addEventListener('click', e => e.stopPropagation());
        row.querySelector('.ti-row-dl').addEventListener('click', e => {
            e.stopPropagation();
            downloadSingle(e.currentTarget);
        });
        box.addEventListener('change', () => {
            row.classList.toggle('ring-2', box.checked);
            row.classList.toggle('ring-brand-200', box.checked);
            row.classList.toggle('bg-brand-50/40', box.checked);
            if (box.checked) {
                addSelection({ id: id, invoice_code: row.dataset.invoiceCode, download_url: row.dataset.downloadUrl });
            } else {
                removeSelection(id);
            }
            renderToolbar();
        });
    });

    selectAllBox?.addEventListener('change', async () => {
        if (selectAllBox.checked) {
            selectAllBox.disabled = true;
            try {
                selection = await fetchAllMatchingItems();
                saveSelection();
            } catch (e) {
                selectAllBox.checked = false;
                selectAllBox.disabled = false;
                return;
            }
            selectAllBox.disabled = false;
        } else {
            emptySelection();
        }
        rows.forEach(r => {
            const id = parseInt(r.dataset.id, 10);
            const box = r.querySelector('.ti-row-check');
            box.checked = isSelected(id);
            r.classList.toggle('ring-2', box.checked);
            r.classList.toggle('ring-brand-200', box.checked);
            r.classList.toggle('bg-brand-50/40', box.checked);
        });
        renderToolbar();
    });

    renderToolbar(); // reflect any selection restored from the cart immediately on load

    // ── Real file download (fetch + blob) - single-item download always uses a[download] with
    // the real filename parsed from Content-Disposition (see downloadSingle() below), so it
    // matches multi-item download exactly. Multi-item download additionally offers
    // showDirectoryPicker on desktop Chrome/Edge to save straight into a chosen folder; that API
    // doesn't exist on mobile (or Safari/Firefox), where it falls through to the same
    // a[download] blob branch - matching how happyest's investor.invoices page already
    // behaves on mobile in production. ──
    function parseFilename(headerValue, fallback) {
        if (!headerValue) return fallback;
        const starMatch = headerValue.match(/filename\*=UTF-8''([^;]+)/i);
        if (starMatch) { try { return decodeURIComponent(starMatch[1].trim()); } catch (e) {} }
        const plainMatch = headerValue.match(/filename="([^"]+)"/i);
        return plainMatch ? plainMatch[1] : fallback;
    }

    // สาเหตุที่ TenantInvoiceController::download() ส่งกลับเป็น text/plain ตอนดึง PDF จาก happyest ไม่สำเร็จ
    // (เช่น หมดเวลา, happyest ตอบ HTTP 500) - หน้า error แบบอื่น (HTML) แสดงแค่รหัส HTTP
    async function failureReason(res) {
        const fallback = 'HTTP ' + res.status;
        if (!(res.headers.get('content-type') || '').startsWith('text/plain')) return fallback;
        try { return (await res.text()).trim().slice(0, 300) || fallback; } catch (e) { return fallback; }
    }

    async function pickDirectoryHandle() {
        if (!window.showDirectoryPicker) return { handle: null, cancelled: false };
        try {
            const handle = await window.showDirectoryPicker();
            return { handle, cancelled: false };
        } catch (e) {
            if (e && e.name === 'AbortError') return { handle: null, cancelled: true };
            return { handle: null, cancelled: false };
        }
    }

    // ตั้งใจไม่ใช้ showSaveFilePicker กับดาวน์โหลดทีละรายการ (ต่างจาก downloadItems() ที่ใช้
    // showDirectoryPicker สำหรับดาวน์โหลดหลายไฟล์) เพราะ showSaveFilePicker ต้องกำหนด suggestedName
    // ก่อน fetch เสมอ (อยู่ใน user-gesture เดียวกับคลิก) ตอนนั้นยังไม่มี response header ให้อ่านชื่อไฟล์จริง
    // จึงต้องเดาชื่อ ASCII ล้วน (invoice-{code}.pdf) ต่างจากชื่อไฟล์ภาษาไทยจริงที่ดาวน์โหลดหลายไฟล์ได้ -
    // ให้ทั้งสองทางใช้ a[download] แบบเดียวกัน อ่านชื่อไฟล์จริงจาก Content-Disposition หลัง fetch เสร็จ
    // เสมอ ชื่อไฟล์จะได้ตรงกันไม่ว่าจะดาวน์โหลดทีละใบหรือดาวน์โหลดหลายใบพร้อมกัน
    async function downloadSingle(btn) {
        if (btn.disabled) return;
        const url = btn.dataset.downloadUrl;
        const invoiceCode = btn.dataset.invoiceCode;
        const fallbackName = 'invoice-' + invoiceCode + '.pdf';

        btn.disabled = true;
        btn.querySelector('.ti-dl-icon')?.classList.add('animate-spin');
        try {
            const res = await fetch(url, { credentials: 'same-origin' });
            if (!res.ok) throw new Error(await failureReason(res));
            const blob = await res.blob();
            const filename = parseFilename(res.headers.get('content-disposition'), fallbackName);
            const blobUrl = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = blobUrl;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(blobUrl), 2000);
        } catch (e) {
            alert('สร้าง PDF ไม่สำเร็จ กรุณาลองใหม่' + (e && e.message ? '\n\nสาเหตุ: ' + e.message : ''));
        } finally {
            btn.disabled = false;
            btn.querySelector('.ti-dl-icon')?.classList.remove('animate-spin');
        }
    }

    // ── Bulk download (progress overlay + sequential fetch+blob, one real file per invoice) ──
    const overlay = document.getElementById('ti-progress-overlay');
    const barFill = document.getElementById('ti-progress-bar');
    const sub = document.getElementById('ti-progress-sub');
    const okEl = document.getElementById('ti-progress-ok');
    const totalEl = document.getElementById('ti-progress-total');
    const closeBtn = document.getElementById('ti-progress-close');
    const cancelBtn = document.getElementById('ti-progress-cancel');

    // ยกเลิกกลางคัน: abort request ที่กำลังโหลดอยู่และไม่เริ่มไฟล์ถัดไป - ไฟล์ที่บันทึกเสร็จไปแล้วยังอยู่ครบ
    let cancelRequested = false;
    let activeController = null;

    function startProgress(message, total) {
        cancelRequested = false;
        cancelBtn.disabled = false;
        cancelBtn.style.display = '';
        closeBtn.style.display = 'none';
        overlay.classList.remove('hidden');
        overlay.classList.add('flex');
        sub.textContent = message;
        barFill.style.width = '0%';
        okEl.textContent = '0';
        totalEl.textContent = total;
    }

    function finishProgress(message) {
        activeController = null;
        sub.textContent = message;
        cancelBtn.style.display = 'none';
        closeBtn.style.display = 'inline-flex';
    }

    cancelBtn?.addEventListener('click', () => {
        cancelRequested = true;
        cancelBtn.disabled = true;
        sub.textContent = 'กำลังยกเลิก...';
        activeController?.abort();
    });

    // ใบต่างกันแต่ชื่อไฟล์ชนกันในรอบเดียวกัน (เคสที่ happyest เองก็ตั้งชื่อซ้ำ) ต่อท้าย " (2)", " (3)" แทนการเขียนทับ
    // เงียบๆ ในโหมดเลือกโฟลเดอร์ - เทียบแบบไม่สนตัวพิมพ์เล็ก/ใหญ่ (ระบบไฟล์ Windows/macOS ไม่แยก) และไม่นับข้ามรอบ
    // (ดาวน์โหลดเดือนเดิมซ้ำอีกรอบ = เขียนทับไฟล์เดิมของใบเดียวกันตามปกติ ไม่เกิดไฟล์ " (2)" สะสม)
    function uniqueFilename(name, usedNames) {
        const dot = name.lastIndexOf('.');
        const base = dot > 0 ? name.slice(0, dot) : name;
        const ext = dot > 0 ? name.slice(dot) : '';
        let candidate = name;
        for (let n = 2; usedNames.has(candidate.toLowerCase()); n++) {
            candidate = base + ' (' + n + ')' + ext;
        }
        usedNames.add(candidate.toLowerCase());
        return candidate;
    }

    // dirHandle มาจาก showDirectoryPicker ที่เรียกครั้งเดียวก่อนเริ่ม loop (ไม่ใช่ถามทีละไฟล์) ถ้าเบราว์เซอร์
    // ไม่รองรับ (มือถือทุกตัว/Safari/Firefox) หรือผู้ใช้ไม่ได้เลือกโฟลเดอร์ จะ fallback ไปที่ a.download ทีละไฟล์
    // - ผู้เรียกต้อง startProgress() ก่อนเสมอ (ไม่ reset สถานะยกเลิกที่นี่ กันกดยกเลิกตอนโหลดรายการแล้วถูกล้างทิ้ง)
    async function downloadItems(items, dirHandle) {
        totalEl.textContent = items.length;

        let ok = 0;
        let lastError = '';
        const usedNames = new Set();
        for (let i = 0; i < items.length && !cancelRequested; i++) {
            sub.textContent = 'กำลังเตรียมไฟล์ ' + (i + 1) + '/' + items.length + '...';
            activeController = new AbortController();
            try {
                const res = await fetch(items[i].download_url, { credentials: 'same-origin', signal: activeController.signal });
                if (!res.ok) throw new Error(await failureReason(res));
                const filename = uniqueFilename(parseFilename(res.headers.get('content-disposition'), 'invoice-' + items[i].invoice_code + '.pdf'), usedNames);
                sub.textContent = 'กำลังดาวน์โหลด ' + filename;
                const blob = await res.blob();
                if (dirHandle) {
                    const fileHandle = await dirHandle.getFileHandle(filename, { create: true });
                    const writable = await fileHandle.createWritable();
                    await writable.write(blob);
                    await writable.close();
                } else {
                    const blobUrl = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = blobUrl;
                    a.download = filename;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    setTimeout(() => URL.revokeObjectURL(blobUrl), 2000);
                }
                ok++;
            } catch (e) {
                if (cancelRequested) break; // abort จากปุ่มยกเลิก ไม่นับเป็นไฟล์ที่ล้มเหลว
                lastError = (e && e.message) || '';
                console.error('[ti] download failed:', items[i].invoice_code, e);
            }
            okEl.textContent = ok;
            barFill.style.width = Math.round(((i + 1) / items.length) * 100) + '%';
        }

        if (cancelRequested) {
            finishProgress('ยกเลิกแล้ว - ดาวน์โหลดสำเร็จ ' + ok + ' จาก ' + items.length + ' ไฟล์');
            return;
        }
        finishProgress(ok === items.length
            ? 'ดาวน์โหลดเสร็จสิ้น'
            : 'ดาวน์โหลดเสร็จสิ้น - ไม่สำเร็จ ' + (items.length - ok) + ' ไฟล์' + (lastError ? ' (' + lastError + ')' : ''));
    }

    async function downloadSelected(items) {
        if (items.length === 0) return;
        const { handle, cancelled } = await pickDirectoryHandle();
        if (cancelled) return;
        startProgress('กำลังเตรียมไฟล์...', items.length);
        await downloadItems(items, handle);
    }

    async function downloadAllForMonth() {
        const { handle, cancelled } = await pickDirectoryHandle();
        if (cancelled) return;

        startProgress('กำลังโหลดรายการ...', 0);
        activeController = new AbortController();

        let items = [];
        try {
            items = await fetchAllMatchingItems(activeController.signal);
        } catch (e) {
            finishProgress(cancelRequested ? 'ยกเลิกแล้ว' : 'โหลดรายการไม่สำเร็จ กรุณาลองใหม่');
            return;
        }

        if (items.length === 0) {
            finishProgress('ไม่มีใบแจ้งหนี้ให้ดาวน์โหลดตามตัวกรองนี้');
            return;
        }

        // กดยกเลิกหลังโหลดรายการเสร็จพอดี - downloadItems() เห็น cancelRequested แล้วจบเป็น "ยกเลิกแล้ว" เอง
        await downloadItems(items, handle);
    }

    closeBtn?.addEventListener('click', () => {
        overlay.classList.add('hidden');
        overlay.classList.remove('flex');
    });

    // renderToolbar() (above) always (re)builds #ti-download-all-btn and binds this listener
    // itself, including on the initial call already made above - no separate top-level binding
    // needed (and adding one here would double-fire the picker on click).
})();
</script>
@endpush

@endsection
