@extends('layouts.app')

@section('title', 'ต่อสัญญา')
@section('breadcrumb', 'ต่อสัญญาให้ผู้เช่าเดิม ทำเองได้ 3 ขั้น')

@section('content')
{{-- ต่อสัญญาให้ผู้เช่าเอง (ผู้ใช้ 2026-12-14, RenewalController + RenewalSteps): หน้านี้บอกว่าแต่ละขั้นถึงไหน
     ปุ่มพาไปหน้าตัวแทนของ happyest (แท็บใหม่ เข้าสู่ระบบให้เอง) ที่ใบเสนอราคา/การจอง/สัญญาเช่าถูกสร้างจริง
     ยอดเงินทุกตัวมาจาก happyest (ManagerRenewalService + QuotationMath) หน้านี้ไม่คิดเงินเอง --}}
@php
    $b = $r['booking'];
    $step = $r['step'];
    $links = $r['links'];
    $quote = $r['quote'];
    $qs = $r['quoteState'];
    $nb = $r['renewalBooking'];
    $contract = $r['contract'];
    $canGo = ! $viaAdmin;
    $go = fn (string $target) => route('renewals.go', ['booking' => $b->id, 'target' => $target]);
    $daysText = $r['days'] > 0 ? 'เหลือ '.$r['days'].' วัน' : ($r['days'] === 0 ? 'หมดสัญญาวันนี้' : 'หมดสัญญาแล้ว');
    $months = (int) round(abs(\Carbon\Carbon::parse($b->check_in)->startOfDay()->diffInMonths($r['end']->copy()->addDay())));
    $btnPrimary = 'tap-target inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-brand-700 transition-colors';
    $btnSecondary = 'tap-target inline-flex items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-bold text-gray-700 hover:border-brand-400 hover:text-brand-700 transition-colors';
    $extIcon = '<svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5h5v5M19 5l-8 8M10 7H6a1 1 0 00-1 1v10a1 1 0 001 1h10a1 1 0 001-1v-4"/></svg>';
    $stepState = fn (int $n) => $n < $step ? 'done' : ($n === $step ? 'current' : 'todo');
    // ค่าเช่าสัญญาใหม่ถ้าออกใบวันนี้: เหลือไม่ถึง 2 เดือน = ค่าเช่าเดิม +3% (RentIncrease::renewalPrice = กติกา happyest ManagerRenewalService)
    $price = $r['price'];
    $quoteRenewal = $quote ? (json_decode((string) $quote->pricing, true)['renewal'] ?? null) : null;
    $quoteUp = ! empty($quoteRenewal['markup_rate']);
    $priceOpen = ! $nb && ! $r['nextTenant'] && $price && ! in_array($qs, ['active', 'converted'], true);
    // ค่าเช่าขึ้น 3% เพราะจองล่วงหน้า (RentIncrease) - กล่องเดียวกันทุกจุดในหน้านี้
    $rentUpNote = fn (array $up) => '<p class="mt-2 flex items-start gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1.5 text-[12px] font-semibold text-sky-800">'
        .'<svg class="w-3.5 h-3.5 flex-shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8M21 7v6M21 7h-6"/></svg>'
        .'<span>'.e($up['text']).'</span></p>';
@endphp

{{-- มาจากปุ่มต่อสัญญาในหน้าการจอง (?from=booking) = กลับไปหน้าการจองนั้น · อื่นๆ = การ์ดสัญญาใกล้หมดบนหน้าหลัก --}}
@php $fromBooking = request()->query('from') === 'booking'; @endphp
<a href="{{ $fromBooking ? route('bookings.show', $b->id) : route('dashboard').'#expiring-contracts' }}" class="tap-target-y inline-flex items-center gap-1.5 text-sm font-semibold text-gray-600 hover:text-brand-700 mb-3">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    {{ $fromBooking ? 'กลับไปข้อมูลการจอง' : 'กลับไปสัญญาใกล้หมด' }}
</a>

{{-- ── หัวหน้า: ผู้เช่า + ทรัพย์ + วันหมดสัญญา ── --}}
<div class="ag-hero relative overflow-hidden rounded-2xl mb-5 p-4 sm:p-5 lg:p-6">
    <div class="hero-shimmer-bar"></div>
    <div class="hero-glow" style="width:220px;height:220px;top:-60px;right:-60px;background:rgba(154,216,114,0.12);"></div>
    <div class="hero-blob-1 pointer-events-none absolute -top-10 -right-10 w-44 h-44 rounded-full bg-brand-700 opacity-30"></div>
    <div class="hero-blob-3 pointer-events-none absolute -bottom-8 right-4 w-32 h-32 rounded-full bg-brand-800 opacity-40"></div>

    <div class="relative flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3" style="z-index:2;">
        <div class="min-w-0">
            <p class="text-xs font-medium mb-1" style="color: var(--ag-hero-muted)">ต่อสัญญา · <span class="font-mono">{{ $b->booking_code }}</span></p>
            <h2 class="text-xl lg:text-2xl font-black text-brand-950 leading-tight">{{ $r['tenant'] }}</h2>
            @if($r['company'] !== '' && $r['company'] !== $r['tenant'])
                <p class="text-sm font-semibold text-brand-900 mt-0.5">{{ $r['company'] }}</p>
            @endif
            <p class="text-sm mt-1.5" style="color: var(--ag-hero-text)">{{ $r['property'] }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
            <span class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold {{ $r['days'] <= 30 ? 'text-red-700' : 'text-brand-950' }}"
                  style="background:var(--ag-hero-glass); border-color:var(--ag-hero-glass-border); backdrop-filter:blur(8px);">
                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                หมด {{ \App\Helpers\ThaiDate::format($r['end'], 'j M Y') }} · {{ $daysText }}
            </span>
            @if($r['tel'] !== '')
                <a href="tel:{{ $r['tel'] }}" class="{{ $btnPrimary }}" aria-label="โทรหา {{ $r['tenant'] }} {{ $r['mobile'] }}">
                    <svg class="w-4 h-4 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                    โทร {{ $r['mobile'] }}
                </a>
            @endif
        </div>
    </div>

    <div class="relative mt-4 pt-4 grid grid-cols-3 gap-2 sm:gap-3" style="border-top:1px solid var(--ag-hero-line); z-index:2;">
        <div class="text-center min-w-0">
            <p class="text-lg sm:text-2xl font-black text-brand-950 tabular-nums leading-none">{{ number_format($r['rent']) }}</p>
            <p class="text-[12px] font-medium mt-1" style="color: var(--ag-hero-muted)">ค่าเช่าเดิม ฿/เดือน</p>
        </div>
        <div class="text-center min-w-0" style="border-left:1px solid var(--ag-hero-line)">
            <p class="text-lg sm:text-2xl font-black text-brand-950 tabular-nums leading-none">{{ $months }}</p>
            <p class="text-[12px] font-medium mt-1" style="color: var(--ag-hero-muted)">เดือน (สัญญาเดิม)</p>
        </div>
        <div class="text-center min-w-0" style="border-left:1px solid var(--ag-hero-line)">
            <p class="text-base sm:text-xl font-black text-brand-950 leading-none whitespace-nowrap">{{ \App\Helpers\ThaiDate::format($r['start'], 'j M y') }}</p>
            <p class="text-[12px] font-medium mt-1" style="color: var(--ag-hero-muted)">เริ่มสัญญาใหม่</p>
        </div>
    </div>
</div>

@if($priceOpen)
    {{-- ค่าเช่าต่อสัญญา: บอกตรง ๆ ว่าวันนี้ได้ราคาไหน และทำไม (user 2026-12-14: "ราคาเพิ่มขึ้นทำไมไม่แสดง ... งงสิ") --}}
    @if($price['up'])
        <div class="mb-4 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3.5">
            <span class="flex-shrink-0 w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8M21 7v6M21 7h-6"/></svg>
            </span>
            <div class="min-w-0 text-sm text-amber-900">
                <p class="font-bold">ต่อสัญญาตอนนี้ ค่าเช่า ฿{{ number_format($price['new']) }}/เดือน <span class="text-amber-700">(ค่าเช่าเดิม ฿{{ number_format($price['old']) }} +{{ $price['pct_text'] }})</span></p>
                <p class="mt-0.5">เพราะสัญญาเดิมเหลือไม่ถึง {{ \App\Helpers\RentIncrease::WINDOW_MONTHS }} เดือน (ตั้งแต่ {{ \App\Helpers\ThaiDate::format($price['opens_at'], 'j M Y') }}) ต่อสัญญาในช่วงนี้คิดเหมือนจองล่วงหน้า · เงินประกันวางเพิ่มเฉพาะส่วนต่าง ฿{{ number_format(($price['new'] - $price['old']) * 2) }} (ส่วนต่างค่าเช่า x 2) · ไม่มีค่าดำเนินการ</p>
            </div>
        </div>
    @else
        <div class="mb-4 flex items-start gap-3 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-3.5">
            <span class="flex-shrink-0 w-9 h-9 rounded-xl bg-white text-brand-700 flex items-center justify-center border border-brand-200">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
            </span>
            <div class="min-w-0 text-sm text-brand-900">
                <p class="font-bold">ต่อสัญญาตอนนี้ใช้ค่าเช่าเดิม ฿{{ number_format($price['old']) }}/เดือน ไม่ต้องวางเงินประกันเพิ่ม</p>
                <p class="mt-0.5">ออกใบก่อน {{ \App\Helpers\ThaiDate::format($price['opens_at'], 'j M Y') }} · ตั้งแต่วันนั้น (สัญญาเดิมเหลือไม่ถึง {{ \App\Helpers\RentIncrease::WINDOW_MONTHS }} เดือน) ค่าเช่าต่อสัญญาจะเป็น ฿{{ number_format($price['new']) }} (+{{ $price['pct_text'] }})</p>
            </div>
        </div>
    @endif
@endif

@if($viaAdmin)
    <div class="mb-4 flex items-start gap-2.5 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">
        <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <p>คุณเข้ามาจากหลังบ้านแอดมิน ปุ่มในหน้านี้ใช้ได้เฉพาะผู้บริหารโครงการ แอดมินทำเอกสารต่อสัญญาที่
            <a href="{{ $adminBookingUrl }}" target="_blank" rel="noopener" class="font-bold underline">หน้าการจอง {{ $b->booking_code }} ในหลังบ้าน</a></p>
    </div>
@endif

@if($r['blocked'])
    <div class="mb-4 flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
        <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
        <div>
            <p>{{ $r['blocked'] }}</p>
            @if($r['nextTenant'] && $r['nextRentUp'])
                {!! $rentUpNote($r['nextRentUp']) !!}
            @endif
        </div>
    </div>
@endif

<div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_320px] items-start">
    {{-- ── 3 ขั้น ── --}}
    <section class="bg-white rounded-2xl border border-gray-100 shadow-sm" aria-labelledby="renew-steps-title">
        <div class="px-4 sm:px-5 pt-4 pb-3 border-b border-gray-100">
            <h3 id="renew-steps-title" class="text-base font-black text-gray-900">ต่อสัญญาให้ผู้เช่า 3 ขั้น</h3>
            <p class="text-xs text-gray-500 mt-0.5">คุยกับผู้เช่าก่อน แล้วทำตามขั้นด้านล่าง ปุ่มเปิดหน้าเว็บในแท็บใหม่และเข้าสู่ระบบให้เอง</p>
        </div>

        <ol class="px-4 sm:px-5 py-2">
            {{-- ขั้น 1: ใบเสนอราคาต่อสัญญา --}}
            @php $s = $stepState(1); @endphp
            <li class="relative flex gap-3 sm:gap-4 py-4">
                @include('renewals.partials.step-dot', ['n' => 1, 'state' => $s, 'last' => false])
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h4 class="text-sm sm:text-base font-bold {{ $s === 'todo' ? 'text-gray-500' : 'text-gray-900' }}">ออกใบเสนอราคาต่อสัญญา</h4>
                        @if($qs === 'active')<span class="text-[12px] font-bold text-sky-700 bg-sky-50 border border-sky-200 px-2 py-0.5 rounded-md">ยืนราคาถึง {{ \App\Helpers\ThaiDate::format($quote->valid_until, 'j M Y') }}</span>@endif
                        @if($qs === 'expired')<span class="text-[12px] font-bold text-amber-800 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md">ใบหมดอายุแล้ว</span>@endif
                        @if($qs === 'converted')<span class="text-[12px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md">จองตามใบแล้ว</span>@endif
                    </div>
                    @if(! $quote)
                        <p class="text-sm text-gray-600 mt-1">ระบบเติมผู้เช่าเดิม วันเริ่ม {{ \App\Helpers\ThaiDate::format($r['start'], 'j M Y') }}
                            @if($price && $price['up'])และค่าเช่า ฿{{ number_format($price['new']) }} (ค่าเช่าเดิม +{{ $price['pct_text'] }})@else และค่าเช่าเดิม@endif
                            ให้แล้ว เลือกระยะเวลาที่ผู้เช่าต้องการ แล้วกดออกใบ</p>
                    @else
                        <dl class="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-x-4 gap-y-2 text-sm">
                            <div><dt class="text-[12px] text-gray-500">เลขที่ใบ</dt><dd class="font-mono font-semibold text-gray-900">{{ $quote->quotation_no }}</dd></div>
                            <div><dt class="text-[12px] text-gray-500">ระยะเวลา</dt><dd class="font-semibold text-gray-900">{{ $quote->rental_months }} เดือน</dd></div>
                            <div><dt class="text-[12px] text-gray-500">ค่าเช่า/เดือน</dt><dd class="font-semibold text-gray-900 tabular-nums">฿{{ number_format((float) $quote->listed_monthly_rent) }}
                                @if($quoteUp)<span class="ml-1 text-[12px] font-bold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md whitespace-nowrap">+{{ rtrim(rtrim(number_format($quoteRenewal['markup_rate'] * 100, 1), '0'), '.') }}%</span>@endif</dd></div>
                            <div><dt class="text-[12px] text-gray-500">เงินประกันส่วนเพิ่ม</dt><dd class="font-semibold text-gray-900 tabular-nums">฿{{ number_format((float) $quote->deposit) }}</dd></div>
                        </dl>
                    @endif
                    @if($canGo)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if(! $quote && isset($links['quote-new']))
                                <a href="{{ $go('quote-new') }}" target="_blank" rel="noopener" class="{{ $btnPrimary }}">ออกใบเสนอราคาต่อสัญญา {!! $extIcon !!}</a>
                            @elseif($qs === 'active')
                                @isset($links['quote'])<a href="{{ $go('quote') }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">เปิดใบ {{ $quote->quotation_no }} {!! $extIcon !!}</a>@endisset
                                <button type="button" class="{{ $btnSecondary }}" onclick="agCopyText(@js($r['quoteUrl']), 'คัดลอกลิงก์ใบเสนอราคาแล้ว ส่งให้ผู้เช่าในแชทได้เลย')">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                    คัดลอกลิงก์ให้ผู้เช่า
                                </button>
                            @elseif($qs === 'expired' && isset($links['quote-new']))
                                <a href="{{ $go('quote-new') }}" target="_blank" rel="noopener" class="{{ $btnPrimary }}">ออกใบใหม่ {!! $extIcon !!}</a>
                            @elseif($qs === 'converted' && isset($links['quote']))
                                <a href="{{ $go('quote') }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">ดูใบ {{ $quote->quotation_no }} {!! $extIcon !!}</a>
                            @endif
                        </div>
                    @endif
                </div>
            </li>

            {{-- ขั้น 2: จองต่อสัญญา --}}
            @php $s = $stepState(2); @endphp
            <li class="relative flex gap-3 sm:gap-4 py-4 border-t border-gray-100">
                @include('renewals.partials.step-dot', ['n' => 2, 'state' => $s, 'last' => false])
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h4 class="text-sm sm:text-base font-bold {{ $s === 'todo' ? 'text-gray-500' : 'text-gray-900' }}">จองต่อสัญญา</h4>
                        @if($nb)<span class="text-[12px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md"><span class="font-mono">{{ $nb->booking_code }}</span> · {{ $r['bookingLabel'] }}</span>@endif
                    </div>
                    @if($nb)
                        <p class="text-sm text-gray-600 mt-1">
                            สัญญาใหม่ {{ \App\Helpers\ThaiDate::format($nb->check_in, 'j M Y') }} – {{ \App\Helpers\ThaiDate::format($nb->check_out, 'j M Y') }}
                            · ค่าเช่า ฿{{ number_format((float) $nb->monthly_rent) }}/เดือน
                        </p>
                        @if($r['nextRentUp'])
                            {!! $rentUpNote($r['nextRentUp']) !!}
                        @endif
                        @if($nb->status === 'pending' && (float) $nb->deposit > 0)
                            <p class="text-sm text-amber-800 mt-1">ส่งลิงก์ชำระเงินให้ผู้เช่า หรือแนบสลิปแทนผู้เช่าได้ที่หน้าการจองของคุณ</p>
                        @endif
                    @elseif($qs === 'active')
                        <p class="text-sm text-gray-600 mt-1">ผู้เช่าตกลงแล้ว เปิดใบแล้วกด <b>"จองต่อสัญญาตามใบนี้"</b> ระบบสร้างการต่อสัญญาให้ทันที ไม่ต้องกรอกซ้ำ</p>
                    @else
                        <p class="text-sm text-gray-500 mt-1">ทำได้หลังออกใบเสนอราคาและผู้เช่าตกลง</p>
                    @endif
                    @if($canGo)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if(! $nb && $qs === 'active' && isset($links['quote']))
                                <a href="{{ $go('quote') }}" target="_blank" rel="noopener" class="{{ $btnPrimary }}">จองต่อสัญญาตามใบ {{ $quote->quotation_no }} {!! $extIcon !!}</a>
                            @elseif($nb && isset($links['booking']))
                                <a href="{{ $go('booking') }}" target="_blank" rel="noopener" class="{{ $nb->status === 'pending' && (float) $nb->deposit > 0 ? $btnPrimary : $btnSecondary }}">
                                    {{ $nb->status === 'pending' && (float) $nb->deposit > 0 ? 'ส่งลิงก์ชำระเงิน / แนบสลิป' : 'ดูการจอง' }} {!! $extIcon !!}
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            </li>

            {{-- ขั้น 3: สัญญาเช่า --}}
            @php $s = $stepState(3); @endphp
            <li class="relative flex gap-3 sm:gap-4 py-4 border-t border-gray-100">
                @include('renewals.partials.step-dot', ['n' => 3, 'state' => $s, 'last' => true])
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h4 class="text-sm sm:text-base font-bold {{ $s === 'todo' ? 'text-gray-500' : 'text-gray-900' }}">ทำสัญญาเช่า</h4>
                        @if($contract)<span class="text-[12px] font-bold {{ $contract->status === 'completed' ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : 'text-sky-700 bg-sky-50 border-sky-200' }} border px-2 py-0.5 rounded-md"><span class="font-mono">{{ $contract->contract_no }}</span> · {{ $r['contractLabel'] }}</span>@endif
                    </div>
                    @if($contract && $contract->status === 'completed')
                        <p class="text-sm text-gray-600 mt-1">ทีมงานทำต้นฉบับ/คู่ฉบับเสร็จแล้ว การต่อสัญญาครบทุกขั้น</p>
                    @elseif($contract && $contract->status === 'awaiting_company')
                        <p class="text-sm text-gray-600 mt-1">บริษัทได้รับตัวจริงแล้ว รอทีมงานทำต้นฉบับ/คู่ฉบับ ไม่ต้องทำอะไรเพิ่ม</p>
                    @elseif($contract && $contract->status === 'awaiting_tenant')
                        <p class="text-sm text-gray-600 mt-1">พิมพ์สัญญา 2 ชุด ให้ผู้เช่า ผู้ให้เช่า และพยานเซ็นสด แล้วส่งตัวจริงทั้ง 2 ชุดกลับบริษัท</p>
                    @elseif($contract)
                        <p class="text-sm text-gray-600 mt-1">กรอกข้อมูลผู้เช่าที่ยังขาด (ช่องสีเหลือง) แล้วกด "ยืนยันข้อมูล พร้อมพิมพ์"</p>
                    @elseif($nb)
                        <p class="text-sm text-gray-600 mt-1">ระบบดึงผู้เช่า วันที่ และค่าเช่าจากการจองให้ กรอกข้อมูลที่ขาด ยืนยัน แล้วพิมพ์ 2 ชุดให้ทุกฝ่ายเซ็นสด</p>
                        @unless(isset($links['contract-new']))
                            <p class="text-sm text-amber-800 mt-1">การต่อสัญญานี้ทีมงานเป็นผู้จอง ติดต่อทีมงานเรื่องสัญญาเช่า</p>
                        @endunless
                    @else
                        <p class="text-sm text-gray-500 mt-1">ทำได้หลังจองต่อสัญญา</p>
                    @endif
                    @if($canGo)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if($contract && isset($links['contract']))
                                <a href="{{ $go('contract') }}" target="_blank" rel="noopener" class="{{ $contract->status === 'draft' ? $btnPrimary : $btnSecondary }}">เปิดสัญญา {{ $contract->contract_no }} {!! $extIcon !!}</a>
                            @elseif(! $contract && isset($links['contract-new']))
                                <a href="{{ $go('contract-new') }}" target="_blank" rel="noopener" class="{{ $btnPrimary }}">ทำสัญญาเช่า {!! $extIcon !!}</a>
                            @endif
                        </div>
                    @endif
                </div>
            </li>
        </ol>

        <div class="px-4 sm:px-5 py-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 bg-gray-50/60 rounded-b-2xl">
            <p class="text-xs text-gray-500">ทำเสร็จในแท็บใหม่แล้ว กลับมากดอัปเดต หน้านี้จะบอกขั้นถัดไป</p>
            <button type="button" onclick="window.location.reload()" class="tap-target-y inline-flex items-center gap-1.5 text-sm font-bold text-brand-700 hover:text-brand-800">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                อัปเดตความคืบหน้า
            </button>
        </div>
    </section>

    {{-- ── ข้อมูลที่ควรรู้ ไม่ต้องถามทีมงาน ── --}}
    <aside class="space-y-4">
        <section class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5" aria-labelledby="renew-rules-title">
            <h3 id="renew-rules-title" class="text-sm font-black text-gray-900 mb-3">กติกาต่อสัญญา</h3>
            <ul class="space-y-2.5 text-sm text-gray-700">
                <li class="flex gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-brand-500 flex-shrink-0"></span><span><b>ค่าเช่า</b> ออกใบก่อนสัญญาเดิมเหลือ {{ \App\Helpers\RentIncrease::WINDOW_MONTHS }} เดือน@if($price) (ก่อน {{ \App\Helpers\ThaiDate::format($price['opens_at'], 'j M Y') }})@endif ใช้ค่าเช่าเดิม@if($price) ฿{{ number_format($price['old']) }}@endif · เหลือไม่ถึง {{ \App\Helpers\RentIncrease::WINDOW_MONTHS }} เดือน = ค่าเช่าเดิม +3%@if($price) (฿{{ number_format($price['new']) }})@endif · ต้องการปรับค่าเช่าแบบอื่นติดต่อทีมงาน</span></li>
                <li class="flex gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-amber-500 flex-shrink-0"></span><span><b>ถ้ายังไม่ต่อ</b> ช่วง {{ \App\Helpers\RentIncrease::WINDOW_MONTHS }} เดือนสุดท้าย ทรัพย์เปิดให้ผู้เช่าใหม่ (หรือผู้เช่าเดิม) จองรอบถัดไปผ่านหน้าเว็บหรือตัวแทนได้ ราคาจองล่วงหน้า = ค่าเช่าเดิม +3% เงินประกันเต็มจำนวนของราคาใหม่</span></li>
                <li class="flex gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-brand-500 flex-shrink-0"></span><span><b>เงินประกัน</b> ใช้เงินประกันเดิมต่อ ไม่ต้องวางเพิ่ม (วางเพิ่มเฉพาะส่วนต่างเมื่อค่าเช่าขึ้น)</span></li>
                <li class="flex gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-brand-500 flex-shrink-0"></span><span><b>ค่าดำเนินการ</b> ไม่มี แม้สัญญาสั้นกว่า 1 ปี</span></li>
                <li class="flex gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-brand-500 flex-shrink-0"></span><span><b>อากรแสตมป์</b> คิดตามสัญญาใหม่ รวมอยู่ในค่าเช่างวดแรก</span></li>
                <li class="flex gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-brand-500 flex-shrink-0"></span><span><b>ตัวแทนที่ได้เครดิต</b> {{ $r['credit'] }} (ตัวแทนของสัญญาเดิม ระบบล็อกให้)</span></li>
                <li class="flex gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-brand-500 flex-shrink-0"></span><span><b>สัญญาเกิน 3 ปี</b> ต้องจดทะเบียนที่สำนักงานที่ดิน</span></li>
                <li class="flex gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-brand-500 flex-shrink-0"></span><span><b>สัญญาเช่า</b> เซ็นสดบนกระดาษ 2 ชุด ส่งตัวจริงกลับบริษัท ทีมงานทำต้นฉบับ/คู่ฉบับให้</span></li>
            </ul>
        </section>

        <section class="rounded-2xl border border-brand-100 bg-brand-50/60 p-4 sm:p-5">
            <p class="text-sm font-bold text-brand-900">ทำไมควรต่อสัญญาให้เร็ว</p>
            <p class="text-sm text-brand-900/80 mt-1">ผู้เช่าต่อสัญญา = ทรัพย์มีรายได้ต่อเนื่อง ไม่ต้องหาผู้เช่าใหม่ และค่าบริหารของคุณคิดต่อทุกเดือนตามสัญญาใหม่ ถ้ายังไม่ต่อภายในเดือนแรก แอดมินจะเริ่มทำการตลาดหาผู้เช่าใหม่</p>
        </section>

        <section class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5">
            <h3 class="text-sm font-black text-gray-900 mb-2">สัญญาเดิม</h3>
            <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                <div><dt class="text-[12px] text-gray-500">เริ่ม</dt><dd class="font-semibold text-gray-900">{{ \App\Helpers\ThaiDate::format($b->check_in, 'j M Y') }}</dd></div>
                <div><dt class="text-[12px] text-gray-500">สิ้นสุด</dt><dd class="font-semibold text-gray-900">{{ \App\Helpers\ThaiDate::format($r['end'], 'j M Y') }}</dd></div>
                <div><dt class="text-[12px] text-gray-500">ผู้เช่า</dt><dd class="font-semibold text-gray-900">{{ $b->renter_type === 'juristic' ? 'นิติบุคคล' : 'บุคคลธรรมดา' }}</dd></div>
                <div><dt class="text-[12px] text-gray-500">สถานะ</dt><dd class="font-semibold text-gray-900">{{ \App\Models\HrBooking::statusLabels()[$b->status] ?? $b->status }}</dd></div>
            </dl>
            @if($r['rentUp'])
                {!! $rentUpNote($r['rentUp']) !!}
            @endif
            <a href="{{ route('properties.show', ['property' => $b->property_id, 'booking' => $b->id]) }}" class="tap-target-y mt-3 inline-flex items-center gap-1 text-sm font-bold text-brand-700 hover:text-brand-800">
                ดูบิลและการชำระของสัญญานี้
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </a>
        </section>
    </aside>
</div>

<script>
    function agCopyText(text, message) {
        var done = function () { Toast.success(message); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
            return;
        }
        var el = document.createElement('textarea');
        el.value = text; el.style.cssText = 'position:fixed;opacity:0';
        document.body.appendChild(el); el.focus(); el.select();
        document.execCommand('copy'); document.body.removeChild(el);
        done();
    }
</script>
@endsection
