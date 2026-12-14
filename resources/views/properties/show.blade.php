@extends('layouts.app')

@section('title', $property->title ?? 'รอบบิล')
@section('breadcrumb', 'แนบสลิป / รอบบิลและสลิป')

@section('content')

@php
    $totalPaid    = (float) $allRecords->where('payment_status', 'paid')->sum('amount');
    $totalVerif   = (float) $allRecords->where('payment_status', 'pending_verification')->sum('amount');
    $totalPending = (float) $allRecords->whereIn('payment_status', ['pending', 'failed'])->sum('amount');
    $depositType   = $booking->deposit_type   ?? 'full';
    $renterType    = $booking->renter_type    ?? 'individual';
    $paymentDueDay = $booking->payment_due_day ?? 5;
    $startDate     = $booking->contract_start_date ?? $booking->check_in;

    // ค่าเช่า/เดือนที่แสดง: อ้างอิงจากรายการค่าเช่ารายเดือนจริงของสัญญานี้ (base_rent_amount ที่บันทึกไว้ตอนสร้างรายการ
    // ไม่เปลี่ยนแปลงย้อนหลัง) แทน $booking->monthly_rent ตรง ๆ เพื่อกันกรณีสัญญาเดิม/สัญญาใหม่ที่ซ้อนกันจากการต่อสัญญา
    // แสดงราคาผิดสัญญากัน - เลือกเดือนที่ไม่ใช่เดือนเศษ (prorated) ก่อน เพราะเป็นยอดเต็มเดือนที่แท้จริงของสัญญา
    $monthlyRentRecords = $allRecords->where('payment_type', 'monthly_rent');
    $canonicalRentRecord = $monthlyRentRecords->reject(fn($r) => (bool) $r->is_prorated)->sortBy('month_number')->first()
        ?? $monthlyRentRecords->sortBy('month_number')->first();
    $displayMonthlyRent = $canonicalRentRecord?->base_rent_amount ?? $booking->monthly_rent;

    // ค่าเช่าขึ้น 3% เพราะจองล่วงหน้าช่วง 2 เดือนก่อนสัญญาเดิมหมด (RentIncrease, user 2026-12-14) - สัญญานี้ + สัญญาที่ซ้อนกัน
    $rentUps = \App\Helpers\RentIncrease::forBookings(array_merge([$booking->id], $otherActiveBookings->pluck('id')->all()));
    $rentUp = $rentUps[$booking->id] ?? null;
    $rentUpIcon = '<svg class="w-3 h-3 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8M21 7v6M21 7h-6"/></svg>';

    $depositPhase1Record = $allRecords
        ->where('payment_type', 'deposit')
        ->filter(fn($r) => ! $r->deposit_phase || (int) $r->deposit_phase === 1)
        ->first();

    $cdHasPending  = $isInitialPaymentPhase
        && $depositPhase1Record
        && in_array($depositPhase1Record->payment_status, ['pending', 'failed']);
    $cdDeadline    = $booking->created_at->copy()->addHours(8);
    $cdDeadlineIso = $cdHasPending ? $cdDeadline->toIso8601String() : null;
    $cdDeadlineTh  = \App\Helpers\ThaiDate::format($cdDeadline, 'j M Y H:i น.');

    $hasProcessingFee = $allRecords->where('payment_type', 'processing_fee')->isNotEmpty();
    $cdBannerTitle = $hasProcessingFee
        ? 'เวลาคงเหลือในการชำระเงินมัดจำ + ค่าดำเนินการ'
        : ($depositType === 'half' ? 'เวลาคงเหลือในการชำระเงินมัดจำงวดที่ 1' : 'เวลาคงเหลือในการชำระเงินมัดจำ');

    $hasBothPhase1 = $hasProcessingFee
        && $allRecords
            ->whereIn('payment_type', ['deposit', 'processing_fee'])
            ->whereIn('payment_status', ['pending', 'failed'])
            ->count() >= 2;

    $owner = $property->owner;
    $companyBankName     = $company?->bank_name;
    $companyBankAcct     = $company?->bank_account_number;
    $companyBankAcctName = $company?->bank_account_name;
    $companyBankBranch   = $company?->bank_branch;
    $companyQrPath       = $company?->qr_code_image;
    $companyQrUrl        = $companyQrPath ? $happyestPublic . '/storage/' . $companyQrPath : null;

    $investorBankName     = $owner?->bank_name;
    $investorBankAcct     = $owner?->bank_account_number;
    $investorBankAcctName = $owner?->bank_account_name;
    $investorBankBranch   = $owner?->bank_branch;
    $investorQrPath       = $owner?->bank_qr_code_path;
    $investorQrUrl        = $investorQrPath ? $happyestPublic . '/storage/' . $investorQrPath : null;

    $customerPhoto    = $booking->customer?->photo;
    $customerPhotoUrl = null;
    if ($customerPhoto) {
        $customerPhotoUrl = str_starts_with($customerPhoto, 'http')
            ? $customerPhoto
            : $happyestPublic . '/storage/' . $customerPhoto;
    } elseif ($booking->customer?->avatar && $booking->customer?->provider_id) {
        $av = $booking->customer->avatar;
        $customerPhotoUrl = str_starts_with($av, 'http') ? $av : $happyestPublic . '/storage/' . $av;
    }
    $customerInitials = $booking->customer?->full_name
        ? mb_strtoupper(mb_substr($booking->customer->full_name, 0, 1))
        : '?';

    $depositTypes = ['deposit', 'processing_fee'];
    $rentTypes    = ['monthly_rent', 'late_fee'];
    $utilityTypes = ['utility'];
    $rentalTypeLabels = \App\Models\HrPaymentRecord::rentalTypeLabels();
    $pendingForBank = $actionableRecords->isNotEmpty() ? $actionableRecords : $allRecords->whereIn('payment_status', ['pending', 'failed']);
    // รายการที่ต้องโอนแยก 2 บัญชี (ดู $meta['is_split_payment']) ต้องแสดงบัญชีทั้งบริษัทและนักลงทุนเสมอ
    $splitPendingRecords = $pendingForBank->filter(fn($r) => $recordMeta[$r->id]['is_split_payment'] ?? false);
    $hasPendingCompany  = $splitPendingRecords->isNotEmpty() || $pendingForBank->filter(fn($r) =>
        (in_array($r->payment_type, $depositTypes) && ! $isDepositToInvestor) ||
        (in_array($r->payment_type, $rentTypes) && ! $isRentToInvestor) ||
        (in_array($r->payment_type, $utilityTypes) && ! $isUtilityToInvestor)
    )->isNotEmpty();
    $hasPendingInvestor = $splitPendingRecords->isNotEmpty() || $pendingForBank->filter(fn($r) =>
        (in_array($r->payment_type, $depositTypes) && $isDepositToInvestor) ||
        (in_array($r->payment_type, $rentTypes) && $isRentToInvestor) ||
        (in_array($r->payment_type, $utilityTypes) && $isUtilityToInvestor)
    )->isNotEmpty();

    $phaseCardColor = $isInitialPaymentPhase ? 'border-brand-500' : (($isWaitingContract || $isDepositPendingVerification) ? 'border-amber-400' : 'border-emerald-500');
    $fmtAmt = fn($a) => ((float) $a != floor((float) $a)) ? number_format((float) $a, 2) : number_format((int) $a);
    $invoicePrintFormat = function ($invoice): string {
        $snapshotCondition = $invoice->snapshot_property['payment_condition'] ?? null;
        $snapshotDepositRoute = $invoice->snapshot_property['deposit_payment_route'] ?? null;
        $effectiveRoute = in_array($invoice->invoice_type, ['deposit', 'service_fee'])
            ? ($snapshotDepositRoute ?? $snapshotCondition)
            : $snapshotCondition;

        return $effectiveRoute === 'customer_investor_company'
            ? 'customer-investor-company'
            : 'customer-company-investor';
    };
    $invoicePrintUrl = fn($invoice) => $invoice
        ? $happyestPublic . '/admin/invoices/' . $invoice->id . '/print?' . http_build_query([
            'format' => $invoicePrintFormat($invoice),
            'output' => 'stream',
        ])
        : '#';
    $invoicePrintUrls = fn($recInv) => collect($recInv['invoices'] ?? [])
        ->map(fn($invoice) => $invoicePrintUrl($invoice))
        ->values()
        ->all();
    $invoiceCodesLinkHtml = function ($recInv) use ($invoicePrintUrl): ?string {
        if (! ($recInv['has'] ?? false)) {
            return null;
        }

        $invoices = collect($recInv['invoices'] ?? []);
        if ($invoices->isEmpty()) {
            $invoices = collect([$recInv['primary'] ?? null])->filter();
        }

        return $invoices
            ->map(fn($invoice) => '<a href="' . e($invoicePrintUrl($invoice)) . '" target="_blank" rel="noopener" class="hover:underline">' . e($invoice->invoice_code) . '</a>')
            ->implode(' / ');
    };

    // แต่ละรอบบิลอาจมีใบแจ้งหนี้เปิดพร้อมกัน 2 ใบ (แยกบริษัท/นักลงทุน ตาม billing_route)
    // เมื่อยอดของรอบบิลนั้นถูกแบ่งจ่ายให้ทั้งสองฝ่าย (ดู $meta['is_split_payment'] จากคอนโทรลเลอร์)
    $recordInvoiceMap = [];
    foreach ($displayRecords as $rec) {
        $matchedInvoices = $invoices->filter(function ($inv) use ($rec) {
            if ($rec->payment_type === 'monthly_rent') {
                return $inv->invoice_type === 'monthly_rent'
                    && $rec->due_date
                    && $inv->billing_month === $rec->due_date->format('Y-m');
            }
            if ($rec->payment_type === 'utility') {
                return $inv->invoice_type === 'utility'
                    && $rec->due_date
                    && $inv->billing_month === $rec->due_date->copy()->subMonth()->format('Y-m');
            }
            if ($rec->payment_type === 'deposit') {
                return $inv->invoice_type === 'deposit'
                    && (int) ($inv->deposit_phase ?? 1) === (int) ($rec->deposit_phase ?? 1);
            }
            if ($rec->payment_type === 'processing_fee') {
                return $inv->invoice_type === 'service_fee';
            }
            return false;
        });

        $companyInv  = $matchedInvoices->first(fn ($inv) => $inv->billing_route !== 'investor');
        $investorInv = $matchedInvoices->first(fn ($inv) => $inv->billing_route === 'investor');

        $recordInvoiceMap[$rec->id] = [
            'company'  => $companyInv,
            'investor' => $investorInv,
            'primary'  => $companyInv ?? $investorInv,
            'invoices'  => $matchedInvoices->values(),
            'count'    => $matchedInvoices->count(),
            'has'      => $matchedInvoices->isNotEmpty(),
            'split'    => $companyInv && $investorInv,
        ];
    }

    // ─── สถานะสลิปรายบิล + แท็บที่บิลนั้นอยู่ (ตัวเดียวกับหน้ารายการ /properties ผ่าน slipUiState) ───
    //   action = ต้องแนบสลิป (ถึงกำหนดแล้ว ยังไม่แนบ/ถูกปฏิเสธ) · verify = แนบแล้ว รอทีมงานตรวจ/ชำระบางส่วน
    //   paid = ชำระแล้ว · later = ยังไม่ถึงรอบ หรือผู้บริหารยังแนบไม่ได้ (รอเปิดใบแจ้งหนี้/ใบต้องออกใหม่/รอสัญญา)
    $slipStateMap = [];
    $slipTabMap   = [];
    foreach ($displayRecords as $rec) {
        $st = $rec->slipUiState($booking, $slipEligible, $slipDueUntil);
        if (in_array($st, ['needed', 'rejected'], true) && ! ($recordMeta[$rec->id]['can_upload'] ?? false)) {
            $st = 'blocked'; // ใบแจ้งหนี้ต้องออกใหม่ - แนบไม่ได้จนกว่าทีมงานจะออกใบ
        }
        $slipStateMap[$rec->id] = $st;
        $slipTabMap[$rec->id] = match ($st) {
            'needed', 'rejected' => 'action',
            'verify', 'partial'  => 'verify',
            'paid'               => 'paid',
            default              => 'later',
        };
    }
    $tabCounts = collect($slipTabMap)->countBy()->all();
    $tabCount  = fn ($t) => (int) ($tabCounts[$t] ?? 0);
    $initialTab = $attachedRecordId && isset($slipTabMap[$attachedRecordId])
        ? $slipTabMap[$attachedRecordId]
        : match (true) {
            $tabCount('action') > 0 => 'action',
            $tabCount('verify') > 0 => 'verify',
            $tabCount('later') > 0  => 'later',
            default                 => 'paid',
        };
    // บิลแยกตามชื่อ - ใช้อธิบายในหน้าว่า "ยังค้างอะไร / แนบอะไรไปแล้ว"
    $actionLabels = $displayRecords->filter(fn ($r) => ($slipTabMap[$r->id] ?? null) === 'action')->map(fn ($r) => $r->getBillLabel())->values();
    $verifyLabels = $displayRecords->filter(fn ($r) => ($slipTabMap[$r->id] ?? null) === 'verify')->map(fn ($r) => $r->getBillLabel())->values();
@endphp

<style>
/* ─── Countdown Banner ─── */
.cd-banner {
    display: flex; align-items: center; justify-content: space-between;
    gap: 10px; flex-wrap: wrap;
    padding: 12px 16px;
    background: linear-gradient(135deg,#0ea5e9,#0284c7);
    color: #fff;
}
.cd-banner.warn   { background: linear-gradient(135deg,#f59e0b,#d97706); }
.cd-banner.danger { background: linear-gradient(135deg,#ef4444,#dc2626); }
.cd-banner.expired{ background: linear-gradient(135deg,#ef4444,#b91c1c); }
.cd-units { display: flex; gap: 5px; align-items: stretch; }
.cd-unit {
    display: flex; flex-direction: column; align-items: center;
    background: rgba(255,255,255,0.20);
    border-radius: 9px; padding: 5px 9px 4px; min-width: 44px;
    backdrop-filter: blur(4px);
}
.cd-unit-num { font-size: 1.45rem; font-weight: 800; line-height: 1; font-variant-numeric: tabular-nums; letter-spacing: -0.5px; }
.cd-unit-lbl { font-size: 0.58rem; font-weight: 700; opacity: .8; text-transform: uppercase; margin-top: 2px; }
.cd-sep { font-size: 1.3rem; font-weight: 800; align-self: center; opacity: .7; }
.cd-bottom {
    background: rgba(255,255,255,0.10); padding: 8px 16px;
    display: flex; align-items: center; gap: 7px;
    font-size: 0.77rem; color: #fff; font-weight: 600;
    border-top: 1px solid rgba(255,255,255,0.15);
}

/* ─── Shimmer sweep on booking dark header ─── */
@keyframes shimmer-slide {
    0%   { transform: translateX(-100%) skewX(-12deg); }
    100% { transform: translateX(300%)  skewX(-12deg); }
}
.booking-header-shimmer::after {
    content: '';
    position: absolute; inset: 0;
    background: linear-gradient(105deg, transparent 40%, rgba(255,255,255,0.45) 50%, transparent 60%);
    animation: shimmer-slide 5s ease-in-out infinite;
    pointer-events: none;
}

/* ─── Pulse glow for upload CTA (brand green) ───
   เดิมเคลื่อนไหว box-shadow วนตลอด = วาดเงาใหม่ทุกเฟรม (มือถือรุ่นเก่ากินแรง) → เงาเข้มย้ายไปอยู่บน ::after
   แล้วจางเข้า-ออกด้วย opacity อย่างเดียว (กฎ transform/opacity ของโปรเจกต์) หน้าตาเท่าเดิม */
@keyframes upload-pulse {
    0%, 100% { opacity: 0; }
    50%       { opacity: 1; }
}
.btn-upload-pulse {
    position: relative;
    box-shadow: 0 4px 14px -2px rgba(70,132,50,0.45);
}
.btn-upload-pulse::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    box-shadow: 0 4px 22px -2px rgba(70,132,50,0.7), 0 0 0 5px rgba(70,132,50,0.12);
    opacity: 0;
    animation: upload-pulse 2.5s ease-in-out infinite;
    pointer-events: none;
}
</style>

{{-- ===== Page Header ===== --}}
<div class="flex items-center gap-3 mb-5">
    <a href="{{ route('properties.index') }}"
       class="w-10 h-10 flex items-center justify-center rounded-xl bg-white border border-gray-200 text-gray-600 hover:bg-brand-600 hover:text-white hover:border-brand-600 hover:shadow-md transition-all duration-200 flex-shrink-0 active:scale-95">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
        </svg>
    </a>
    <div class="min-w-0 flex-1">
        {{-- Mobile: รหัสอสังหาเด่นอยู่บน ชื่อเล็กไม่เด่นอยู่ล่าง --}}
        <div class="md:hidden">
            <h1 class="text-lg font-bold font-mono text-brand-700 truncate leading-tight">{{ $property->property_code }}</h1>
            <p class="text-xs text-gray-500 truncate pt-[0.4em] mt-[calc(0.125rem_-_0.4em)]">{{ $property->title }}</p>
            @if($property->property_type ?? false)
                <span class="text-[12px] text-gray-500">{{ $property->property_type }}</span>
            @endif
        </div>
        {{-- Desktop: เหมือนเดิม --}}
        <div class="hidden md:block">
            <h1 class="text-base font-bold text-gray-900 truncate">{{ $property->title }}</h1>
            <div class="flex items-center gap-2 mt-0.5">
                <span class="text-[12px] font-bold font-mono text-brand-700 bg-brand-50 border border-brand-100 px-2 py-0.5 rounded-md">{{ $property->property_code }}</span>
                @if($property->property_type ?? false)
                    <span class="text-[12px] text-gray-500">{{ $property->property_type }}</span>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- ===== Overlapping Booking Notice (ต่อสัญญา - สัญญาเดิมยังไม่ปิด + สัญญาใหม่เปิดแล้ว) ===== --}}
@if($otherActiveBookings->isNotEmpty())
<div class="bg-purple-50 border border-purple-200 rounded-2xl px-3.5 py-3 mb-5">
    <div class="flex items-center gap-1.5 mb-2">
        <svg class="w-3.5 h-3.5 text-purple-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4"/>
        </svg>
        <p class="text-xs font-bold text-purple-700">สัญญาซ้อนกันจากการต่อสัญญา - เลือกดูได้ทีละสัญญา</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
        {{-- สัญญาที่กำลังดูอยู่ --}}
        <div class="flex items-center justify-between gap-2 bg-white rounded-lg border border-purple-300 px-2.5 py-2">
            <div class="min-w-0">
                <p class="text-[12px] font-bold text-purple-600">กำลังดู</p>
                <p class="text-xs font-semibold text-gray-800 truncate">
                    {{ $booking->customer?->full_name ?? '(ไม่ระบุ)' }}
                    <span class="text-gray-500 font-normal font-mono">· {{ $booking->booking_code }}</span>
                </p>
            </div>
            @if($booking->monthly_rent)
            <div class="flex-shrink-0 text-right">
                <p class="text-xs font-bold text-gray-900 tabular-nums">{{ $fmtAmt($booking->monthly_rent) }}<span class="text-[12px] text-gray-500 font-normal">฿/ด.</span></p>
                @if($rentUp)<p class="inline-flex items-center gap-0.5 text-[12px] font-bold text-sky-700" title="{{ $rentUp['text'] }}">{!! $rentUpIcon !!}+{{ ltrim($rentUp['pct_text'], '+') }} จองล่วงหน้า</p>@endif
            </div>
            @endif
        </div>

        {{-- สัญญาอื่นที่ซ้อนกันอยู่ --}}
        @foreach($otherActiveBookings as $otherBooking)
        <a href="{{ route('properties.show', $property->id) }}?booking={{ $otherBooking->id }}"
           class="flex items-center justify-between gap-2 bg-white/70 hover:bg-white rounded-lg border border-purple-100 px-2.5 py-2 transition-colors">
            <div class="min-w-0">
                <p class="text-[12px] font-bold text-purple-600">ดูอีกสัญญา</p>
                <p class="text-xs font-semibold text-gray-700 truncate">
                    {{ $otherBooking->customer?->full_name ?? '(ไม่ระบุ)' }}
                    <span class="text-gray-500 font-normal font-mono">· {{ $otherBooking->booking_code }}</span>
                </p>
            </div>
            @if($otherBooking->monthly_rent)
            <div class="flex-shrink-0 text-right">
                <p class="text-xs font-bold text-gray-600 tabular-nums">{{ $fmtAmt($otherBooking->monthly_rent) }}<span class="text-[12px] text-gray-500 font-normal">฿/ด.</span></p>
                @isset($rentUps[$otherBooking->id])<p class="inline-flex items-center gap-0.5 text-[12px] font-bold text-sky-700" title="{{ $rentUps[$otherBooking->id]['text'] }}">{!! $rentUpIcon !!}+{{ ltrim($rentUps[$otherBooking->id]['pct_text'], '+') }} จองล่วงหน้า</p>@endisset
            </div>
            @endif
        </a>
        @endforeach
    </div>
</div>
@endif

{{-- ===== Booking Summary Card ===== --}}
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-5">

    {{-- Gradient Header --}}
    <div class="relative overflow-hidden booking-header-shimmer px-5 pt-4"
         style="padding-bottom:2.5rem; background: linear-gradient(135deg, #f4faee 0%, #e7f4db 55%, #d8edc5 100%)">
        {{-- decorative overlays --}}
        <div class="absolute inset-0 pointer-events-none" style="background: radial-gradient(ellipse at top right, rgba(255,255,255,0.07) 0%, transparent 55%)"></div>
        <div class="absolute inset-0 pointer-events-none" style="background: radial-gradient(ellipse at bottom left, rgba(70,132,50,0.08) 0%, transparent 60%)"></div>

        {{-- Label row --}}
        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-2 mb-3 relative">
            <div class="flex items-center gap-2 whitespace-nowrap">
                <span class="text-[12px] font-bold tracking-widest uppercase" style="color: #468432">ผู้เช่าปัจจุบัน</span>
                <span class="text-[12px] font-mono" style="color:rgba(28,53,20,0.3)">·</span>
                <span class="text-[12px] font-mono font-semibold" style="color:#627557">{{ $booking->booking_code }}</span>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-700 bg-white px-2.5 py-1 rounded-full shadow-sm whitespace-nowrap">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    {{ $booking->getStatusLabel() }}
                </span>
                @if($renterType === 'juristic')
                    <span class="text-[12px] font-semibold px-2 py-1 rounded-full" style="color:#b45309; background:rgba(245,158,11,0.14); border:1px solid rgba(245,158,11,0.35)">นิติบุคคล</span>
                @endif
            </div>
        </div>

        {{-- Main info row --}}
        <div class="flex items-start gap-4 relative">
            {{-- Avatar --}}
            <div class="flex-shrink-0 relative">
                @if($customerPhotoUrl)
                    <img src="{{ $customerPhotoUrl }}"
                         alt="{{ $booking->customer?->full_name }}"
                         class="w-16 h-16 rounded-2xl object-cover shadow-xl"
                         style="border: 2px solid #fff"
                         onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                    <div class="w-16 h-16 rounded-2xl items-center justify-center shadow-xl hidden"
                         style="background:#fff; border:2px solid #d3e6c7">
                        <span class="text-2xl font-bold text-brand-700">{{ $customerInitials }}</span>
                    </div>
                @else
                    <div class="w-16 h-16 rounded-2xl flex items-center justify-center shadow-lg"
                         style="background:#fff; border:2px solid #d3e6c7">
                        <span class="text-2xl font-bold text-brand-700">{{ $customerInitials }}</span>
                    </div>
                @endif
                <div class="absolute -bottom-1 -right-1 w-4 h-4 bg-emerald-400 rounded-full shadow"
                     style="border: 2px solid #fff"></div>
            </div>

            {{-- Name + contact --}}
            <div class="min-w-0 flex-1">
                <p class="text-xl font-bold text-brand-950 leading-tight truncate">
                    {{ $booking->customer?->full_name ?? '-' }}
                </p>
                <div class="mt-2 space-y-1">
                    @if($booking->customer?->mobile)
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color:#52a038">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                            </svg>
                            <span class="text-sm font-semibold text-brand-950">{{ $booking->customer->mobile }}</span>
                        </div>
                    @endif
                    @if($booking->customer?->email)
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color:#52a038">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <span class="text-xs" style="color:#3d4f36">{{ $booking->customer->email }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>

    </div>

    {{-- 4-stat grid --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 divide-x divide-gray-100 border-b border-gray-100">
        <div class="px-4 py-3.5">
            <p class="text-[12px] text-gray-500 mb-1 font-medium">ค่าเช่า/เดือน</p>
            <p class="text-sm font-bold text-gray-900 tabular-nums">{{ $fmtAmt($displayMonthlyRent) }} <span class="text-xs font-normal text-gray-500">฿</span></p>
            @if($rentUp)
                <p class="mt-1 inline-flex items-center gap-1 text-[12px] font-bold text-sky-700 bg-sky-50 border border-sky-200 px-1.5 py-0.5 rounded-md leading-none">{!! $rentUpIcon !!}ขึ้น {{ $rentUp['pct_text'] }}</p>
            @endif
        </div>
        <div class="px-4 py-3.5">
            <p class="text-[12px] text-gray-500 mb-1 font-medium">เงินประกัน</p>
            <div class="flex items-center gap-1.5 flex-wrap">
                <p class="text-sm font-bold text-gray-900 tabular-nums">{{ $fmtAmt($booking->deposit) }} <span class="text-xs font-normal text-gray-500">฿</span></p>
                @if($depositType === 'half')
                    <span class="text-[12px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md leading-none">แบ่ง 2 งวด</span>
                @endif
            </div>
        </div>
        <div class="px-4 py-3.5">
            <p class="text-[12px] text-gray-500 mb-1 font-medium">ระยะสัญญา</p>
            <p class="text-sm font-bold text-gray-900 tabular-nums">{{ $booking->rental_months ?? '-' }} <span class="text-xs font-normal text-gray-500">เดือน</span></p>
        </div>
        <div class="px-4 py-3.5">
            <p class="text-[12px] text-gray-500 mb-1 font-medium">ครบกำหนดชำระ</p>
            <p class="text-sm font-bold text-gray-900">ทุกวันที่ <span class="text-brand-600">{{ $paymentDueDay }}</span></p>
        </div>
    </div>

    @if($rentUp)
        <div class="flex items-start gap-2 border-b border-gray-100 bg-sky-50/70 px-4 py-2.5 text-xs text-sky-900">
            <svg class="w-4 h-4 flex-shrink-0 text-sky-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8M21 7v6M21 7h-6"/></svg>
            <p><b>{{ $rentUp['text'] }}</b>
                <span class="block text-sky-800/80 font-normal mt-0.5">กติกา: ช่วง {{ \App\Helpers\RentIncrease::WINDOW_MONTHS }} เดือนสุดท้ายก่อนสัญญาผู้เช่าหมด ทรัพย์เปิดให้จองรอบถัดไปผ่านหน้าเว็บหรือตัวแทน ราคา = ค่าเช่าเดิม +3% และเงินประกันคิดจากราคาใหม่ · ต่อสัญญาให้ผู้เช่าเดิมในช่วงนี้ก็ +3% (วางเงินประกันเพิ่มเฉพาะส่วนต่าง)</span></p>
        </div>
    @endif

    @php $canTogglePrePay = ! $booking->isContractSent() && $booking->hasInitialPaymentsUploaded(); @endphp

    {{-- Contract details --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 divide-x divide-gray-100 border-t border-gray-100">
        <div class="px-3 py-3.5">
            <div class="flex items-center gap-1.5 mb-1.5">
                <svg class="w-3.5 h-3.5 text-gray-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <p class="text-[12px] text-gray-500 font-medium">เริ่มสัญญา</p>
            </div>
            <p class="text-xs font-bold text-gray-700">
                {{ $startDate ? \App\Helpers\ThaiDate::format($startDate, 'd M Y') : '-' }}
            </p>
        </div>
        <div class="px-3 py-3.5">
            <div class="flex items-center gap-1.5 mb-1.5">
                <svg class="w-3.5 h-3.5 text-gray-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <p class="text-[12px] text-gray-500 font-medium">สถานะสัญญา</p>
            </div>
            @if($booking->contract_status === 'sent')
                <span class="inline-flex items-center gap-1 text-[12px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full">
                    <svg class="w-2.5 h-2.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.415l-7.5 7.5a1 1 0 01-1.415 0l-3.5-3.5a1 1 0 111.415-1.414L8.5 12.086l6.79-6.796a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                    {{ $booking->getContractStatusLabel() }}
                </span>
                @if($booking->contract_sent_at)
                    <p class="text-[12px] text-gray-500 mt-1">ส่งเมื่อ {{ \App\Helpers\ThaiDate::format($booking->contract_sent_at, 'd M Y') }}</p>
                @endif
            @else
                <span class="inline-flex items-center gap-1 text-[12px] font-bold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-full">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                    {{ $booking->getContractStatusLabel() }}
                </span>
            @endif
        </div>
        <div class="px-3 py-3.5">
            <div class="flex items-center gap-1.5 mb-1.5">
                <svg class="w-3.5 h-3.5 text-gray-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                </svg>
                <p class="text-[12px] text-gray-500 font-medium">รูปแบบมัดจำ</p>
            </div>
            <p class="text-xs font-bold text-gray-700">
                {{ $depositType === 'half' ? 'แบ่งครึ่ง 2 งวด' : 'ชำระครั้งเดียว' }}
            </p>
        </div>
        <div class="px-3 py-3.5">
            <div class="flex items-center gap-1.5 mb-1.5">
                <svg class="w-3.5 h-3.5 text-gray-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V6m0 10v2m9-8a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="text-[12px] text-gray-500 font-medium">ชำระค่าเช่าก่อนสัญญา</p>
            </div>
            <div class="flex items-center gap-1.5 flex-wrap">
                @if($allowPay)
                    <span class="inline-flex items-center gap-1 text-[12px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        เปิดใช้งาน
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 text-[12px] font-bold text-gray-500 bg-gray-50 border border-gray-200 px-2 py-0.5 rounded-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-gray-300"></span>
                        ปิดใช้งาน
                    </span>
                @endif
                @if($canTogglePrePay)
                <form action="{{ route('properties.togglePrePay', $property->id) }}" method="POST" class="inline-block m-0 p-0">
                    @csrf
                    <button type="submit" class="text-[12px] font-bold bg-white hover:bg-gray-50 text-gray-500 hover:text-gray-700 px-2 py-0.5 rounded-full border border-gray-200 shadow-sm transition-colors">
                        สลับสถานะ
                    </button>
                </form>
                @endif
            </div>
            @if($isWaitingContract && !$allowPay)
                <p class="text-[12px] text-amber-700 mt-1.5">ต้องเปิดหากต้องการให้โอนก่อนสัญญา</p>
            @elseif($isInitialPaymentPhase && !$allowPay)
                <p class="text-[12px] text-gray-500 mt-1.5">เปิดได้เมื่อลูกค้าอัปโหลดสลิปมัดจำแล้ว</p>
            @endif
        </div>
    </div>
</div>

{{-- ===== Deposit Deadline Countdown ===== --}}
@if($cdDeadlineIso)
<div class="rounded-2xl overflow-hidden mb-5 shadow-md shadow-blue-500/20" id="cd-wrapper">
    <div class="cd-banner" id="cd-banner">
        <div class="flex items-center gap-3 flex-1 min-w-0">
            <div class="w-9 h-9 bg-white/20 backdrop-blur-sm rounded-xl flex items-center justify-center flex-shrink-0">
                <span class="text-lg leading-none">⏰</span>
            </div>
            <div class="min-w-0">
                <p class="text-xs font-bold text-white leading-tight">{{ $cdBannerTitle }}</p>
                <p class="text-[12px] mt-0.5" style="color:rgba(255,255,255,0.7)" id="cd-status-text">กำลังนับถอยหลัง...</p>
            </div>
        </div>
        <div class="cd-units flex-shrink-0">
            <div class="cd-unit">
                <span class="cd-unit-num" id="cd-h">--</span>
                <span class="cd-unit-lbl">ชม.</span>
            </div>
            <span class="cd-sep">:</span>
            <div class="cd-unit">
                <span class="cd-unit-num" id="cd-m">--</span>
                <span class="cd-unit-lbl">นาที</span>
            </div>
            <span class="cd-sep">:</span>
            <div class="cd-unit">
                <span class="cd-unit-num" id="cd-s">--</span>
                <span class="cd-unit-lbl">วิ.</span>
            </div>
        </div>
    </div>
    <div class="cd-bottom">
        <svg class="w-3.5 h-3.5 flex-shrink-0" style="opacity:.7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
        </svg>
        ครบกำหนด {{ $cdDeadlineTh }}
    </div>
</div>
@endif

{{-- ===== Payment Account Info ===== --}}
@if(($hasPendingCompany && $company) || ($hasPendingInvestor && $owner))
<div x-data="{ showAccount: false }" class="mb-5">

    {{-- Toggle button --}}
    <button @click="showAccount = !showAccount" type="button"
            class="w-full flex items-center justify-between bg-white rounded-2xl border border-gray-200 shadow-sm px-4 py-3.5 transition-all duration-200 active:scale-[0.99]"
            :class="showAccount ? 'rounded-b-none border-b-0 shadow-none' : ''">
        <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-xl flex items-center justify-center flex-shrink-0" style="background:#f0f9eb">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color:#468432">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                </svg>
            </div>
            <div class="text-left">
                <p class="text-sm font-bold text-gray-800">บัญชีรับชำระเงิน</p>
                <p class="text-[12px] text-gray-500 mt-0.5">
                    @if($hasPendingCompany && $hasPendingInvestor)
                        {{ $companyName }} · {{ $investorName }}
                    @elseif($hasPendingCompany)
                        {{ $companyName }}
                    @else
                        {{ $investorName }}
                    @endif
                </p>
            </div>
        </div>
        <div class="w-7 h-7 rounded-lg flex items-center justify-center transition-all"
             :class="showAccount ? 'bg-gray-100' : 'bg-gray-50'">
            <svg class="w-4 h-4 text-gray-500 transition-transform duration-200" :class="{'rotate-180': showAccount}"
                 fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
        </div>
    </button>

    {{-- Expanded panel --}}
    <div x-show="showAccount" x-collapse>
        <div class="bg-white rounded-b-2xl border border-t-0 border-gray-200 overflow-hidden">

            {{-- Company account --}}
            @if($hasPendingCompany && $company)
            @php
                $companyLabels = collect();
                if($pendingForBank->filter(fn($r) => in_array($r->payment_type, $depositTypes) && (!$isDepositToInvestor || ($recordMeta[$r->id]['is_split_payment'] ?? false)))->isNotEmpty())
                    $companyLabels->push('มัดจำ' . ($hasProcessingFee ? '/ค่าดำเนินการ' : ''));
                if($pendingForBank->filter(fn($r) => in_array($r->payment_type, $rentTypes) && (!$isRentToInvestor || ($recordMeta[$r->id]['is_split_payment'] ?? false)))->isNotEmpty())
                    $companyLabels->push('ค่าเช่า');
                if($pendingForBank->filter(fn($r) => in_array($r->payment_type, $utilityTypes) && ! $isUtilityToInvestor)->isNotEmpty())
                    $companyLabels->push('ค่าน้ำ/ไฟ');
            @endphp
            <div class="flex items-stretch gap-0 {{ ($hasPendingInvestor && $owner) ? 'border-b border-gray-100' : '' }}">
                {{-- Green left accent --}}
                <div class="w-1 flex-shrink-0" style="background: linear-gradient(180deg, #52a038, #38692a)"></div>
                <div class="flex-1 px-4 py-4">
                    {{-- Header --}}
                    <div class="flex items-center gap-2 mb-3">
                        <span class="text-[12px] font-bold uppercase tracking-wide" style="color:#468432">🏢 {{ $companyName }}</span>
                        @if($companyLabels->isNotEmpty())
                            <span class="text-[12px] text-gray-500">· {{ $companyLabels->join(' / ') }}</span>
                        @endif
                    </div>
                    {{-- Info + QR --}}
                    <div class="flex items-start gap-4">
                        <div class="flex-1 min-w-0 space-y-1.5">
                            @if($companyBankName)
                            <p class="text-[12px] text-gray-500">{{ $companyBankName }}@if($companyBankBranch) · <span class="text-gray-500">สาขา{{ $companyBankBranch }}</span>@endif</p>
                            @endif
                            @if($companyBankAcct)
                            <p class="text-base font-bold text-gray-900 font-mono tracking-widest">{{ $companyBankAcct }}</p>
                            @endif
                            @if($companyBankAcctName)
                            <p class="text-xs font-semibold text-gray-600">{{ $companyBankAcctName }}</p>
                            @endif
                            @if(!$companyBankName && !$companyBankAcct)
                                <p class="text-xs text-gray-500 italic">ยังไม่ได้ตั้งค่าบัญชีธนาคาร</p>
                            @endif
                        </div>
                        @if($companyQrUrl)
                        <div class="flex-shrink-0">
                            <img src="{{ $companyQrUrl }}" alt="QR {{ $companyName }}"
                                 class="w-20 h-20 object-contain rounded-xl border border-gray-200 shadow-sm cursor-zoom-in"
                                 onclick="this.requestFullscreen?.()" loading="lazy">
                            <p class="text-[12px] text-gray-500 text-center mt-1">QR Code</p>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
            @endif

            {{-- Investor account --}}
            @if($hasPendingInvestor && $owner)
            @php
                $investorLabels = collect();
                if($pendingForBank->filter(fn($r) => in_array($r->payment_type, $depositTypes) && ($isDepositToInvestor || ($recordMeta[$r->id]['is_split_payment'] ?? false)))->isNotEmpty())
                    $investorLabels->push('มัดจำ' . ($hasProcessingFee ? '/ค่าดำเนินการ' : ''));
                if($pendingForBank->filter(fn($r) => in_array($r->payment_type, $rentTypes) && ($isRentToInvestor || ($recordMeta[$r->id]['is_split_payment'] ?? false)))->isNotEmpty())
                    $investorLabels->push('ค่าเช่า');
                if($pendingForBank->filter(fn($r) => in_array($r->payment_type, $utilityTypes) && $isUtilityToInvestor)->isNotEmpty())
                    $investorLabels->push('ค่าน้ำ/ไฟ');
            @endphp
            <div class="flex items-stretch gap-0">
                {{-- Blue left accent --}}
                <div class="w-1 flex-shrink-0" style="background: linear-gradient(180deg, #60a5fa, #2563eb)"></div>
                <div class="flex-1 px-4 py-4">
                    {{-- Header --}}
                    <div class="flex items-center gap-2 mb-3">
                        <span class="text-[12px] font-bold uppercase tracking-wide text-blue-600">👤 {{ $investorName }}</span>
                        @if($investorLabels->isNotEmpty())
                            <span class="text-[12px] text-gray-500">· {{ $investorLabels->join(' / ') }}</span>
                        @endif
                    </div>
                    {{-- Info + QR --}}
                    <div class="flex items-start gap-4">
                        <div class="flex-1 min-w-0 space-y-1.5">
                            @if($investorBankName)
                            <p class="text-[12px] text-gray-500">{{ $investorBankName }}@if($investorBankBranch) · <span class="text-gray-500">สาขา{{ $investorBankBranch }}</span>@endif</p>
                            @endif
                            @if($investorBankAcct)
                            <p class="text-base font-bold text-gray-900 font-mono tracking-widest">{{ $investorBankAcct }}</p>
                            @endif
                            @if($investorBankAcctName)
                            <p class="text-xs font-semibold text-gray-600">{{ $investorBankAcctName }}</p>
                            @endif
                            @if(!$investorBankName && !$investorBankAcct)
                                <p class="text-xs text-gray-500 italic">นักลงทุนยังไม่ได้ตั้งค่าบัญชีธนาคาร</p>
                            @endif
                        </div>
                        @if($investorQrUrl)
                        <div class="flex-shrink-0">
                            <img src="{{ $investorQrUrl }}" alt="QR {{ $investorName }}"
                                 class="w-20 h-20 object-contain rounded-xl border border-gray-200 shadow-sm cursor-zoom-in"
                                 onclick="this.requestFullscreen?.()" loading="lazy">
                            <p class="text-[12px] text-gray-500 text-center mt-1">QR Code</p>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
            @endif

        </div>
    </div>
</div>
@endif

{{-- ===== Billing Records ===== (#billing-records = ลิงก์ "ค้างชำระ · แนบสลิป" จากการ์ดสัญญาใกล้หมดบนหน้าหลัก) --}}
<div id="billing-records" class="scroll-mt-20 bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">

    {{-- Section Header --}}
    <div class="flex items-center justify-between gap-2 flex-wrap px-4 sm:px-5 py-3.5 sm:py-4 border-b border-gray-100">
        <div class="flex items-center gap-2.5">
            <div class="w-8 h-8 bg-brand-100 rounded-xl flex items-center justify-center flex-shrink-0">
                <svg class="w-4 h-4 text-brand-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
            </div>
            <h2 class="text-sm font-bold text-gray-800">รอบบิลทั้งหมด</h2>
        </div>
        <span class="text-xs font-semibold text-white bg-brand-600 px-2.5 py-1 rounded-full tabular-nums">
            {{ $displayRecords->count() }} รายการ
            @if($lockedRecords->count() > 0)
                · {{ $lockedRecords->count() }} ล็อก
            @endif
        </span>
    </div>

    {{-- งาน #81: ใบแจ้งหนี้ที่ข้อมูลเปลี่ยน ระบบหลักอัปเดตให้ก่อนแสดงยอด (PropertyBillingController::show() → HappyestInvoiceBridge) --}}
    @if(! empty($invoiceCheck['refreshed']))
        <div class="px-4 sm:px-5 pt-3"><div class="flex items-start gap-2 px-3.5 py-2.5 rounded-xl text-xs leading-relaxed" role="status" style="color:#1e40af; background:#eff6ff; border:1px solid #bfdbfe">
            <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            <span>ระบบอัปเดตใบแจ้งหนี้ตามข้อมูลล่าสุดแล้ว: {{ \App\Helpers\HappyestInvoiceBridge::refreshedText($invoiceCheck['refreshed']) }} · ยอดและใบด้านล่างเป็นฉบับล่าสุด @if(collect($invoiceCheck['refreshed'])->contains(fn ($r) => $r['resend'] ?? false)) ถ้าลูกค้าได้ใบเดิมไปแล้ว ส่งใบล่าสุดให้อีกครั้ง@endif</span>
        </div></div>
    @elseif(! ($invoiceCheck['ok'] ?? true))
        <div class="px-4 sm:px-5 pt-3"><div class="flex items-start gap-2 px-3.5 py-2.5 rounded-xl text-xs leading-relaxed" role="status" style="color:#92400e; background:#fffbeb; border:1px solid #fde68a">
            <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <span>ตรวจใบแจ้งหนี้กับระบบหลักไม่สำเร็จ ยอดด้านล่างอาจยังไม่ใช่ใบล่าสุด ระบบจะตรวจอีกครั้งตอนแนบสลิป</span>
        </div></div>
    @endif

    @if($isWaitingContract && $displayRecords->isEmpty())
        <div class="py-16 text-center px-6">
            <div class="w-14 h-14 bg-amber-100 rounded-2xl flex items-center justify-center mx-auto mb-3">
                <svg class="w-7 h-7 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <p class="text-gray-700 font-semibold">รอแอดมินดำเนินการจัดทำสัญญา</p>
            <p class="text-xs text-gray-500 mt-1 max-w-sm mx-auto">เงินมัดจำได้รับการยืนยันแล้ว รายการค่าเช่าจะแสดงเมื่อสัญญาพร้อม หรือเมื่อตัวแทนเปิดชำระก่อนสัญญา</p>
        </div>
    @elseif($displayRecords->isEmpty())
        <div class="py-16 text-center">
            <div class="w-14 h-14 bg-gray-100 rounded-2xl flex items-center justify-center mx-auto mb-3">
                <svg class="w-7 h-7 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                          d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
            </div>
            <p class="text-gray-600 font-semibold">ยังไม่มีรอบบิล</p>
            <p class="text-xs text-gray-500 mt-1">รอบบิลจะปรากฏที่นี่เมื่อระบบสร้างขึ้น</p>
        </div>
    @else

    {{-- ─── สรุปสถานะสลิป (ใช้เป็นตัวกรองด้วย) - ตัวเลขนับจากบิลจริง ตรงกับหน้ารายการ ─── --}}
    @php
        $tiles = [
            'action' => ['label' => 'ต้องแนบสลิป',   'hint' => 'ถึงกำหนดแล้ว ยังไม่แนบ',  'num' => 'text-amber-700',   'dot' => 'bg-amber-500'],
            'verify' => ['label' => 'แนบแล้ว',        'hint' => 'รอทีมงานตรวจสอบ',         'num' => 'text-blue-600',    'dot' => 'bg-blue-500'],
            'paid'   => ['label' => 'ชำระแล้ว',       'hint' => 'ตรวจสอบเสร็จแล้ว',         'num' => 'text-emerald-700', 'dot' => 'bg-emerald-500'],
            'later'  => ['label' => 'ยังไม่ถึงรอบ',   'hint' => 'หรือยังแนบไม่ได้',        'num' => 'text-gray-500',    'dot' => 'bg-gray-300'],
        ];
    @endphp
    <div class="px-4 sm:px-5 pt-3.5 pb-3 border-b border-gray-100 bg-gray-50/40">
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            @foreach($tiles as $tileKey => $tile)
            <button type="button" onclick="switchBillingTab('{{ $tileKey }}')" id="tab-btn-{{ $tileKey }}"
                    class="billing-tab-btn text-left rounded-xl border border-gray-200 bg-white px-3 py-2.5 transition-all active:scale-[0.98]">
                <span class="flex items-center gap-1.5 text-xs font-semibold text-gray-600">
                    <span class="w-1.5 h-1.5 rounded-full flex-shrink-0 {{ $tile['dot'] }}"></span>{{ $tile['label'] }}
                </span>
                <span class="flex items-baseline gap-1 mt-1">
                    <span class="text-xl font-bold tabular-nums leading-none {{ $tabCount($tileKey) > 0 ? $tile['num'] : 'text-gray-500' }}">{{ $tabCount($tileKey) }}</span>
                    <span class="text-[12px] text-gray-500">รายการ</span>
                </span>
                <span class="block text-[12px] text-gray-500 mt-1 leading-tight">{{ $tile['hint'] }}</span>
            </button>
            @endforeach
        </div>
        <div class="flex items-center justify-between gap-2 mt-2.5">
            <p class="text-[12px] text-gray-500 leading-snug">ค่าเช่าและค่าน้ำ/ไฟเป็นคนละบิล ต้องแนบสลิปแยกกันทีละบิล</p>
            <button type="button" onclick="switchBillingTab('all')" id="tab-btn-all"
                    class="billing-tab-btn tap-target flex-shrink-0 text-[12px] font-semibold text-gray-500 hover:text-gray-800 underline underline-offset-2 decoration-gray-300">
                ดูทั้งหมด {{ $displayRecords->count() }} รายการ
            </button>
        </div>
    </div>

    {{-- คำอธิบายเฉพาะแท็บ: บอกให้ชัดว่าบิลที่หายจากแท็บนี้ไปอยู่ที่ไหน ไม่ได้ถูกลบ --}}
    <div id="billing-tab-note-action" style="display:none;" class="px-4 sm:px-5 pt-3">
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs leading-relaxed text-amber-800">
            @if($actionLabels->isNotEmpty())
                บิลที่ยังต้องแนบสลิป: <span class="font-semibold">{{ $actionLabels->implode(', ') }}</span>
            @else
                ไม่มีบิลที่ค้างแนบสลิป
            @endif
            @if($verifyLabels->isNotEmpty())
                <span class="block mt-1 text-amber-700">บิลที่แนบแล้วอยู่ในแท็บ "แนบแล้ว" ({{ $verifyLabels->implode(', ') }}) -
                    <button type="button" onclick="switchBillingTab('verify')" class="font-semibold underline underline-offset-2">ดูบิลที่แนบแล้ว</button></span>
            @endif
        </div>
    </div>
    <div id="billing-tab-note-verify" style="display:none;" class="px-4 sm:px-5 pt-3">
        <div class="rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-2.5 text-xs leading-relaxed text-blue-800">
            สลิปที่แนบแล้วรอทีมงานตรวจสอบ (ปกติ 1-3 ชั่วโมง) เมื่อตรวจผ่านบิลจะย้ายไปแท็บ "ชำระแล้ว" · ถ้าแนบผิดกด "ยกเลิก" ที่บิลนั้นแล้วแนบใหม่ได้
            @if($actionLabels->isNotEmpty())
                <span class="block mt-1 text-amber-700 font-semibold">ยังมีบิลที่ต้องแนบอีก: {{ $actionLabels->implode(', ') }} -
                    <button type="button" onclick="switchBillingTab('action')" class="underline underline-offset-2">ไปแนบสลิป</button></span>
            @endif
        </div>
    </div>

    {{-- ─── Desktop Table ─── --}}
    <div id="billing-desktop-table" class="hidden md:block overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr style="background:#f8fafc; border-bottom:2px solid #f1f5f9">
                    <th class="p-0 w-1"></th>
                    <th class="text-left px-4 py-3 text-[12px] font-semibold text-gray-500 uppercase tracking-wider">รายการ</th>
                    <th class="text-right px-4 py-3 text-[12px] font-semibold text-gray-500 uppercase tracking-wider">ยอดชำระ</th>
                    <th class="text-left px-4 py-3 text-[12px] font-semibold text-gray-500 uppercase tracking-wider">ครบกำหนด</th>
                    <th class="text-left px-4 py-3 text-[12px] font-semibold text-gray-500 uppercase tracking-wider">สถานะ</th>
                    <th class="px-4 py-3 text-center text-[12px] font-semibold text-gray-500 uppercase tracking-wider">ดำเนินการ</th>
                </tr>
            </thead>
            <tbody>
                @foreach($displayRecords as $record)
                    @php
                        $meta = $recordMeta[$record->id] ?? [];
                        $colorMap = [
                            'yellow' => ['badge' => 'text-yellow-700 bg-yellow-50 border-yellow-200', 'bar' => '#f59e0b', 'rowBg' => ''],
                            'blue'   => ['badge' => 'text-blue-700 bg-blue-50 border-blue-200',       'bar' => '#60a5fa', 'rowBg' => 'background:rgba(219,234,254,0.25)'],
                            'orange' => ['badge' => 'text-orange-700 bg-orange-50 border-orange-200', 'bar' => '#fb923c', 'rowBg' => 'background:rgba(255,237,213,0.35)'],
                            'green'  => ['badge' => 'text-emerald-700 bg-emerald-50 border-emerald-200', 'bar' => '#4ade80', 'rowBg' => ''],
                            'red'    => ['badge' => 'text-red-700 bg-red-50 border-red-200',           'bar' => '#f87171', 'rowBg' => 'background:rgba(254,226,226,0.35)'],
                            'gray'   => ['badge' => 'text-gray-600 bg-gray-50 border-gray-200',        'bar' => '#cbd5e1', 'rowBg' => ''],
                        ];
                        $colorKey   = $record->getStatusColor();
                        $badgeClass = $colorMap[$colorKey]['badge'] ?? $colorMap['gray']['badge'];
                        $barColor   = $colorMap[$colorKey]['bar']   ?? $colorMap['gray']['bar'];
                        $rowBg      = $colorMap[$colorKey]['rowBg'] ?? '';
                        $recInv         = $recordInvoiceMap[$record->id] ?? ['company' => null, 'investor' => null, 'primary' => null, 'invoices' => collect(), 'count' => 0, 'has' => false, 'split' => false];
                        $recordInvoice  = $recInv['primary'];
                        $hasInvoice     = $recInv['has'];
                        $isSplitInvoice = $recInv['split'];
                        $invoiceCount   = $recInv['count'] ?? 0;
                        $invoiceCodesHtml = $invoiceCodesLinkHtml($recInv);
                        if ($hasInvoice) { $rowBg = 'background:rgba(242,251,234,0.55)'; $barColor = '#86efac'; }
                        $invoiceRequired = in_array($record->payment_type, ['monthly_rent', 'utility'], true);
                        $amountHidden = $invoiceRequired
                            && ! $hasInvoice
                            && in_array($record->payment_status, ['pending', 'failed'], true);
                        $isOverdue  = $record->due_date && $record->due_date->toDateString() < now()->toDateString()
                                      && ! in_array($record->payment_status, ['paid', 'pending_verification', 'refunded']);
                        $breakdownSource = $record;
                        $landTax    = (float) ($breakdownSource->land_tax_amount   ?? 0);
                        $stampDuty  = (float) ($breakdownSource->stamp_duty_amount ?? 0);
                        $whtAmount  = (float) ($breakdownSource->withholding_tax_amount ?? 0);
                        $baseRent   = (float) ($breakdownSource->base_rent_amount  ?? 0);
                        $hasBreakdown = ($breakdownSource->payment_type === 'monthly_rent')
                                        && ($landTax > 0 || $stampDuty > 0 || $whtAmount > 0);
                        $isProrated  = (bool) ($record->is_prorated ?? false);
                        $recSlips    = $record->payment_slips ?? [];
                        if (empty($recSlips) && $record->payment_slip_path) $recSlips = [$record->payment_slip_path];
                        $slipCount   = count($recSlips);

                        $displayLabel  = $meta['display_label'] ?? $record->getTypeLabel();
                        $isUtilityCombo = $meta['is_utility_combo'] ?? false;
                        $displayAmount = $isUtilityCombo
                            ? ($meta['combo_amount'] ?? $record->amount)
                            : ($meta['own_amount'] ?? $record->amount);
                        $utilityComboAmount = $isUtilityCombo
                            ? ($recordMeta[$meta['utility_record_id']]['own_amount'] ?? 0)
                            : 0;
                        $canUpload     = $meta['can_upload'] ?? false;
                        $invoiceNotOpen = $invoiceRequired
                            && ! $canUpload
                            && $record->canUploadSlip($booking, ignoreInvoiceCheck: true);
                        $recToInvestor = $meta['to_investor'] ?? false;
                        $recRecipient  = $meta['recipient_name'] ?? $companyName;
                        $recRecipientBadge = $recToInvestor
                            ? 'text-blue-600 bg-blue-50 border-blue-200'
                            : 'text-emerald-700 bg-emerald-50 border-emerald-200';
                        $rentPeriod = ($record->payment_type === 'monthly_rent' && $record->due_date)
                            ? \App\Helpers\ThaiDate::format($record->due_date, 'M Y')
                            : null;
                        $recordDetail = match ($record->payment_type) {
                            'deposit'        => $record->deposit_phase == 2 ? 'เงินมัดจำงวดที่ 2 (ชำระหลังสัญญาพร้อม)' : 'เงินมัดจำงวดแรก',
                            'processing_fee' => 'ค่าดำเนินการจัดหาที่พักอาศัย',
                            'late_fee'       => 'ค่าปรับล่าช้า' . ($record->month_number ? " (ค่าเช่าเดือนที่ {$record->month_number})" : ''),
                            default          => null,
                        };
                    @endphp
                    <tr class="transition-colors hover:brightness-95"
                        style="{{ $rowBg }}; border-bottom:1px solid rgba(241,245,249,0.8)"
                        data-billing-status="{{ $record->payment_status }}"
                        data-slip-tab="{{ $slipTabMap[$record->id] ?? 'later' }}"
                        data-record-id="{{ $record->id }}"
                        @if($meta['is_combo_utility'] ?? false) data-combo-utility-row="1" x-data x-init="$el.style.display='none'" @endif
                    >
                        {{-- Color indicator strip --}}
                        <td class="p-0" style="width:3px; min-width:3px; background:{{ $barColor }}"></td>

                        {{-- Type --}}
                        <td class="px-4 py-3.5">
                            <div class="flex items-center gap-1.5 flex-wrap mb-0.5">
                                <p class="font-semibold text-gray-800 text-sm">{{ $displayLabel }}</p>
                                @if($meta['is_split_payment'] ?? false)
                                    <span class="text-[12px] font-semibold text-orange-700 bg-orange-50 border border-orange-200 px-1.5 py-0.5 rounded-md leading-none whitespace-nowrap">โอนแยก 2 บัญชี</span>
                                @endif
                                @if($isProrated && $record->prorated_days)
                                    <span class="text-[12px] font-semibold text-violet-700 bg-violet-50 border border-violet-200 px-1.5 py-0.5 rounded-md leading-none whitespace-nowrap">{{ $record->prorated_days }}/{{ $record->prorated_total_days_in_month ?? '?' }} วัน</span>
                                @endif
                            </div>
                            <span class="inline-flex items-center text-[12px] font-semibold border px-1.5 py-0.5 rounded-md leading-snug {{ $recRecipientBadge }}">
                                {{ $recToInvestor ? '👤' : '🏢' }} {{ $recRecipient }}
                            </span>
                            @if($rentPeriod)
                                <p class="text-[12px] text-gray-500 mt-1">ช่วงเวลา: <span class="font-semibold text-gray-600">{{ $rentPeriod }}</span>@if($hasInvoice) <span class="font-bold font-mono" style="color:#468432">· {!! $invoiceCodesHtml !!}</span>@endif</p>
                            @elseif($recordDetail)
                                <p class="text-[12px] text-gray-500 mt-1">{{ $recordDetail }}@if($hasInvoice) <span class="font-bold font-mono" style="color:#468432">· {!! $invoiceCodesHtml !!}</span>@endif</p>
                            @elseif($hasInvoice)
                                <p class="text-[12px] font-mono font-bold mt-1" style="color:#468432">{!! $invoiceCodesHtml !!}</p>
                            @endif
                            @if($record->payment_code)
                                <p class="text-[12px] text-gray-500 font-mono mt-0.5">{{ $record->payment_code }}</p>
                            @endif
                            @if($record->payment_status === 'pending_verification' && $record->paid_at)
                                <div class="flex items-center gap-1 mt-1">
                                    <svg class="w-3 h-3 text-blue-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>
                                    </svg>
                                    <p class="text-[12px] text-blue-600">{{ $slipCount > 1 ? "{$slipCount} ไฟล์" : '1 ไฟล์' }} · {{ $record->paid_at->locale('th')->diffForHumans() }}</p>
                                </div>
                            @endif
                            @if($record->payment_status === 'failed' && $record->rejection_reason)
                                <p class="text-[12px] text-red-600 mt-1 leading-snug">ทีมงานปฏิเสธสลิป: {{ Str::limit($record->rejection_reason, 60) }} · กรุณาแนบสลิปใหม่</p>
                            @endif
                            @if($record->payment_status === 'partially_paid')
                                <p class="text-[12px] text-orange-700 mt-1 leading-snug">ทีมงานยืนยันยอดแล้ว {{ $fmtAmt($record->amount_paid) }} บาท · ยังชำระไม่ครบ</p>
                            @endif
                        </td>

                        {{-- Amount --}}
                        <td class="px-4 py-3.5 text-right">
                            @if($amountHidden)
                                <p class="text-xs font-semibold whitespace-nowrap" style="color:#b45309;">ยังไม่เปิดใบแจ้งหนี้</p>
                            @else
                                @if($isUtilityCombo)
                                    <p class="font-bold text-gray-900 text-lg tabular-nums leading-none">{{ $fmtAmt($displayAmount) }}</p>
                                    <p class="text-[12px] text-sky-700 mt-0.5">รวมค่าเช่า + ค่าน้ำ/ไฟ</p>
                                @else
                                    <p class="font-bold text-gray-900 text-lg tabular-nums leading-none">{{ $fmtAmt($displayAmount) }}</p>
                                @endif
                                <p class="text-[12px] text-gray-500 mt-0.5">บาท</p>
                                @if($hasBreakdown)
                                    <div class="mt-1.5 space-y-0.5 text-right">
                                        @if($baseRent > 0)<p class="text-[12px] text-gray-500 tabular-nums">ค่าเช่า {{ $fmtAmt($baseRent) }}</p>@endif
                                        @if($landTax > 0)<p class="text-[12px] text-gray-500 tabular-nums">+ ภาษีที่ดิน {{ $fmtAmt($landTax) }}</p>@endif
                                        @if($stampDuty > 0)<p class="text-[12px] text-amber-700 tabular-nums">+ อากร {{ $fmtAmt($stampDuty) }}</p>@endif
                                        @if($whtAmount > 0)<p class="text-[12px] text-red-600 tabular-nums">- หัก ณ ที่จ่าย {{ $fmtAmt($whtAmount) }}</p>@endif
                                    </div>
                                @endif
                                @if($utilityComboAmount > 0)
                                    <p class="text-[12px] text-sky-700 tabular-nums mt-1.5">+ ค่าน้ำ/ไฟ {{ $fmtAmt($utilityComboAmount) }}</p>
                                @endif
                            @endif
                        </td>

                        {{-- Due date --}}
                        <td class="px-4 py-3.5">
                            @if($record->due_date)
                                <p class="text-sm font-semibold {{ $isOverdue ? 'text-red-600' : 'text-gray-700' }}">
                                    {{ \App\Helpers\ThaiDate::format($record->due_date, 'd M Y') }}
                                </p>
                                @if($isOverdue)
                                    <div class="flex items-center gap-1 mt-1">
                                        <svg class="w-3 h-3 text-red-600 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                                        </svg>
                                        <p class="text-[12px] text-red-600 font-semibold">เกิน {{ (int) $record->due_date->diffInDays(now()) }} วัน</p>
                                    </div>
                                @endif
                            @else
                                <span class="text-gray-500">-</span>
                            @endif
                        </td>

                        {{-- Status --}}
                        <td class="px-4 py-3.5">
                            <div class="space-y-1.5">
                                <span class="inline-flex items-center text-xs font-semibold border px-2.5 py-1 rounded-full {{ $badgeClass }}">
                                    {{ $record->getStatusLabel() }}
                                </span>
                                @if($hasInvoice)
                                <button type="button"
                                        onclick='openInvoiceTabs(@json($invoicePrintUrls($recInv)))'
                                        class="inline-flex items-center gap-1 text-[12px] font-semibold px-2 py-1 rounded-full hover:brightness-95"
                                        style="color:#38692a; background:#f0f9eb; border:1px solid #c3ea8e">
                                    <svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    มีใบแจ้งหนี้{{ $invoiceCount > 1 ? " ({$invoiceCount} ใบ)" : '' }}
                                </button>
                                @endif
                            </div>
                        </td>

                        {{-- Action --}}
                        <td class="px-4 py-3.5 text-center">
                            <div class="inline-flex flex-col items-center gap-2">
                                @if($canUpload)
                                    <button type="button"
                                            onclick="openSlipModalAuto({{ $record->id }})"
                                            class="btn-upload-pulse inline-flex items-center gap-1.5 text-xs font-bold text-white active:scale-95 px-3.5 py-2 rounded-xl transition-all"
                                            style="background:#468432">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                        </svg>
                                        {{ $record->payment_status === 'pending_verification' ? 'แนบสลิปเพิ่ม' : 'แนบสลิป' }}
                                    </button>
                                @elseif(! empty($meta['invoice_block']))
                                    <span class="inline-flex items-center gap-1 text-[12px] font-semibold px-2.5 py-1.5 rounded-xl whitespace-nowrap" style="color:#b91c1c; background:#fef2f2; border:1px solid #fecaca">
                                        ใบต้องออกใหม่
                                    </span>
                                    <p class="text-[12px] text-gray-500 leading-snug" style="max-width:10rem" title="{{ $meta['invoice_block']['reason'] }}">แจ้งทีมงานออกใบ {{ $meta['invoice_block']['code'] }} ใหม่ก่อนแนบสลิป</p>
                                @elseif($invoiceNotOpen)
                                    <span class="inline-flex items-center gap-1 text-[12px] font-semibold px-2.5 py-1.5 rounded-xl whitespace-nowrap" style="color:#b45309; background:#fffbeb; border:1px solid #fde68a">
                                        ยังไม่เปิดใบแจ้งหนี้
                                    </span>
                                @endif
                                @if($record->payment_status === 'pending_verification')
                                    <div class="inline-flex flex-col items-center gap-1.5">
                                        <div class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-600 bg-blue-50 border border-blue-200 px-3 py-1.5 rounded-xl">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                            รอตรวจสอบ
                                        </div>
                                        @php $recBatches = $record->payment_slip_batches ?? []; @endphp
                                        @if(count($recBatches) > 1)
                                            @foreach($recBatches as $bi => $rb)
                                                @php
                                                    $rbLabel = collect($rb['rental_type_tags'] ?? [])
                                                        ->map(fn ($k) => $rentalTypeLabels[$k] ?? $k)
                                                        ->implode('/');
                                                @endphp
                                                <div class="flex items-center gap-1 text-[12px] font-medium text-gray-500">
                                                    <span>โอน{{ $rbLabel }} {{ \App\Helpers\ThaiDate::format($rb['transfer_date'], 'd/m/Y') }}</span>
                                                    <button type="button"
                                                            onclick="openCancelSlipBatchConfirm('{{ route('billing.slip.cancel-batch', [$record->id, $bi]) }}')"
                                                            title="ยกเลิกรายการนี้"
                                                            class="text-red-600 hover:text-red-700 transition-colors">
                                                        <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                                                        </svg>
                                                    </button>
                                                </div>
                                            @endforeach
                                        @endif
                                        @foreach($recSlips as $si => $_)
                                        <div class="flex items-center gap-1">
                                            <a href="{{ route('billing.slip.view', $record->id) }}?index={{ $si }}" target="_blank"
                                               class="inline-flex items-center gap-1 text-[12px] font-semibold text-gray-500 hover:text-gray-700 transition-colors">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                </svg>
                                                ดูสลิป{{ $slipCount > 1 ? ' #'.($si+1) : '' }}
                                            </a>
                                            @if($slipCount > 1)
                                            <button type="button"
                                                    onclick="openCancelSlipSingleConfirm('{{ route('billing.slip.delete', [$record->id, $si]) }}')"
                                                    title="ลบไฟล์นี้"
                                                    class="text-red-600 hover:text-red-700 transition-colors">
                                                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                            </button>
                                            @endif
                                        </div>
                                        @endforeach
                                        <button type="button"
                                                onclick="openCancelSlipConfirm('{{ route('billing.slip.cancel', $record->id) }}')"
                                                class="inline-flex items-center gap-1 text-[12px] font-semibold text-red-600 hover:text-red-700 transition-colors">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                            ยกเลิกทั้งหมด
                                        </button>
                                    </div>
                                @elseif($record->payment_status === 'paid')
                                    <div class="inline-flex flex-col items-center gap-1.5">
                                        <div class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-3 py-1.5 rounded-xl">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                            ชำระแล้ว
                                        </div>
                                        @if($slipCount > 0)
                                        <a href="{{ route('billing.slip.view', $record->id) }}" target="_blank"
                                           class="inline-flex items-center gap-1 text-[12px] font-semibold text-gray-500 hover:text-gray-700 transition-colors">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                            ดูสลิป{{ $slipCount > 1 ? " ({$slipCount})" : '' }}
                                        </a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- ─── Mobile Cards ─── --}}
    <div id="billing-mobile-cards" class="md:hidden p-3 space-y-2.5 bg-gray-50/40">
        @foreach($displayRecords as $record)
            @php
                $meta = $recordMeta[$record->id] ?? [];
                $colorMap = [
                    'yellow' => ['badge' => 'text-yellow-700 bg-yellow-50 border-yellow-200', 'bar' => 'bg-yellow-400'],
                    'blue'   => ['badge' => 'text-blue-700 bg-blue-50 border-blue-200',       'bar' => 'bg-blue-400'],
                    'orange' => ['badge' => 'text-orange-700 bg-orange-50 border-orange-200', 'bar' => 'bg-orange-400'],
                    'green'  => ['badge' => 'text-emerald-700 bg-emerald-50 border-emerald-200', 'bar' => 'bg-emerald-500'],
                    'red'    => ['badge' => 'text-red-700 bg-red-50 border-red-200',           'bar' => 'bg-red-500'],
                    'gray'   => ['badge' => 'text-gray-600 bg-gray-50 border-gray-200',        'bar' => 'bg-gray-300'],
                ];
                $colorKey   = $record->getStatusColor();
                $badgeClass = $colorMap[$colorKey]['badge'] ?? $colorMap['gray']['badge'];
                $barClass   = $colorMap[$colorKey]['bar']   ?? $colorMap['gray']['bar'];
                $recInv         = $recordInvoiceMap[$record->id] ?? ['company' => null, 'investor' => null, 'primary' => null, 'invoices' => collect(), 'count' => 0, 'has' => false, 'split' => false];
                $recordInvoice  = $recInv['primary'];
                $hasInvoice     = $recInv['has'];
                $isSplitInvoice = $recInv['split'];
                $invoiceCount   = $recInv['count'] ?? 0;
                $invoiceCodesHtml = $invoiceCodesLinkHtml($recInv);
                if ($hasInvoice) { $barClass = 'bg-brand-400'; }
                $barWidth = $hasInvoice ? 'w-1.5' : 'w-1';
                $invoiceRequired = in_array($record->payment_type, ['monthly_rent', 'utility'], true);
                $amountHidden = $invoiceRequired
                    && ! $hasInvoice
                    && in_array($record->payment_status, ['pending', 'failed'], true);
                $isOverdue  = $record->due_date && $record->due_date->toDateString() < now()->toDateString()
                              && ! in_array($record->payment_status, ['paid', 'pending_verification', 'refunded']);
                $breakdownSource = $record;
                $landTax    = (float) ($breakdownSource->land_tax_amount   ?? 0);
                $stampDuty  = (float) ($breakdownSource->stamp_duty_amount ?? 0);
                $whtAmount  = (float) ($breakdownSource->withholding_tax_amount ?? 0);
                $hasBreakdown = ($breakdownSource->payment_type === 'monthly_rent')
                                && ($landTax > 0 || $stampDuty > 0 || $whtAmount > 0);
                $isProrated  = (bool) ($record->is_prorated ?? false);
                $recSlips    = $record->payment_slips ?? [];
                if (empty($recSlips) && $record->payment_slip_path) $recSlips = [$record->payment_slip_path];
                $slipCount   = count($recSlips);

                $displayLabel  = $meta['display_label'] ?? $record->getTypeLabel();
                $isUtilityCombo = $meta['is_utility_combo'] ?? false;
                $displayAmount = $isUtilityCombo
                    ? ($meta['combo_amount'] ?? $record->amount)
                    : ($meta['own_amount'] ?? $record->amount);
                $utilityComboAmount = $isUtilityCombo
                    ? ($recordMeta[$meta['utility_record_id']]['own_amount'] ?? 0)
                    : 0;
                $canUpload     = $meta['can_upload'] ?? false;
                $invoiceNotOpen = $invoiceRequired
                    && ! $canUpload
                    && $record->canUploadSlip($booking, ignoreInvoiceCheck: true);
                $recToInvestor = $meta['to_investor'] ?? false;
                $recRecipient  = $meta['recipient_name'] ?? $companyName;
                $recRecipientBadge = $recToInvestor
                    ? 'text-blue-600 bg-blue-50 border-blue-200'
                    : 'text-emerald-700 bg-emerald-50 border-emerald-200';
                $rentPeriod = ($record->payment_type === 'monthly_rent' && $record->due_date)
                    ? \App\Helpers\ThaiDate::format($record->due_date, 'M Y')
                    : null;
                $recordDetail = match ($record->payment_type) {
                    'deposit'        => $record->deposit_phase == 2 ? 'เงินมัดจำงวดที่ 2 (ชำระหลังสัญญาพร้อม)' : 'เงินมัดจำงวดแรก',
                    'processing_fee' => 'ค่าดำเนินการจัดหาที่พักอาศัย',
                    'late_fee'       => 'ค่าปรับล่าช้า' . ($record->month_number ? " (ค่าเช่าเดือนที่ {$record->month_number})" : ''),
                    default          => null,
                };
            @endphp
            <div class="relative rounded-2xl border shadow-sm py-4 pl-5 pr-4 transition-shadow hover:shadow-md {{ $hasInvoice ? 'border-brand-100 bg-brand-50/30' : ($isOverdue ? 'border-red-100 bg-red-50/40' : 'border-gray-100 bg-white') }}"
                 data-billing-status="{{ $record->payment_status }}"
                 data-slip-tab="{{ $slipTabMap[$record->id] ?? 'later' }}"
                 data-record-id="{{ $record->id }}"
                 @if($meta['is_combo_utility'] ?? false) data-combo-utility-row="1" style="display:none;" @endif
            >
                {{-- Left accent bar --}}
                <span class="absolute left-1.5 top-3 bottom-3 {{ $barWidth }} rounded-full {{ $barClass }}"></span>

                {{-- Top row: type + status badge --}}
                <div class="flex items-start justify-between gap-3 mb-2 pl-1">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <p class="font-bold text-gray-900 text-sm">{{ $displayLabel }}</p>
                            @if($meta['is_split_payment'] ?? false)
                                <span class="text-[12px] font-semibold text-orange-700 bg-orange-50 border border-orange-200 px-1.5 py-0.5 rounded-md leading-none">โอนแยก 2 บัญชี</span>
                            @endif
                            @if($isProrated && $record->prorated_days)
                                <span class="text-[12px] font-semibold text-violet-700 bg-violet-50 border border-violet-200 px-1.5 py-0.5 rounded-md leading-none">
                                    {{ $record->prorated_days }}/{{ $record->prorated_total_days_in_month ?? '?' }} วัน
                                </span>
                            @endif
                        </div>
                        {{-- Recipient badge --}}
                        <span class="inline-flex items-center text-[12px] font-semibold border px-1.5 py-0.5 rounded-md leading-snug mt-0.5 {{ $recRecipientBadge }}">
                            {{ $recToInvestor ? '👤' : '🏢' }} {{ $recRecipient }}
                        </span>
                        {{-- Record detail --}}
                        @if($rentPeriod)
                            <p class="text-[12px] text-gray-500 mt-1">ช่วงเวลา: <span class="font-semibold text-gray-600">{{ $rentPeriod }}</span>@if($hasInvoice) <span class="font-bold text-brand-600 font-mono">· {!! $invoiceCodesHtml !!}</span>@endif</p>
                        @elseif($recordDetail)
                            <p class="text-[12px] text-gray-500 mt-1">{{ $recordDetail }}@if($hasInvoice) <span class="font-bold text-brand-600 font-mono">· {!! $invoiceCodesHtml !!}</span>@endif</p>
                        @elseif($hasInvoice)
                            <p class="text-[12px] text-brand-600 font-mono font-bold mt-1">{!! $invoiceCodesHtml !!}</p>
                        @endif
                        @if($record->payment_code)
                            <p class="text-xs text-gray-500 font-mono mt-0.5">{{ $record->payment_code }}</p>
                        @endif
                    </div>
                    <span class="flex-shrink-0 inline-flex items-center text-xs font-semibold border px-2 py-1 rounded-full {{ $badgeClass }}">
                        {{ $record->getStatusLabel() }}
                    </span>
                </div>

                {{-- Bottom row: amount + action --}}
                <div class="flex flex-wrap items-end justify-between gap-x-3 gap-y-3 pl-1">
                    <div>
                        @if($amountHidden)
                            <p class="text-sm font-semibold" style="color:#b45309;">ยังไม่เปิดใบแจ้งหนี้</p>
                        @else
                            <p class="text-2xl font-bold text-gray-900 leading-none tabular-nums">
                                {{ $fmtAmt($displayAmount) }}<span class="text-sm font-normal text-gray-500 ml-0.5">฿</span>
                            </p>
                            @if($isUtilityCombo)
                                <p class="text-[12px] text-sky-700 mt-0.5">รวมค่าเช่า + ค่าน้ำ/ไฟ</p>
                            @endif
                            @if($hasBreakdown)
                                <div class="mt-1.5 space-y-0.5">
                                    @if($landTax > 0)
                                        <p class="text-[12px] text-gray-500 tabular-nums">+ ภาษีที่ดิน {{ $fmtAmt($landTax) }}</p>
                                    @endif
                                    @if($stampDuty > 0)
                                        <p class="text-[12px] text-amber-700 tabular-nums">+ อากร {{ $fmtAmt($stampDuty) }}</p>
                                    @endif
                                    @if($whtAmount > 0)
                                        <p class="text-[12px] text-red-600 tabular-nums">- หัก ณ ที่จ่าย {{ $fmtAmt($whtAmount) }}</p>
                                    @endif
                                </div>
                            @endif
                            @if($utilityComboAmount > 0)
                                <p class="text-[12px] text-sky-700 tabular-nums mt-1.5">+ ค่าน้ำ/ไฟ {{ $fmtAmt($utilityComboAmount) }}</p>
                            @endif
                        @endif
                        @if($record->due_date)
                            <p class="text-xs mt-1.5 {{ $isOverdue ? 'text-red-600 font-bold' : 'text-gray-500' }}">
                                ครบ {{ \App\Helpers\ThaiDate::format($record->due_date, 'd M Y') }}
                                @if($isOverdue)
                                    · <span class="tabular-nums">เกิน {{ (int) $record->due_date->diffInDays(now()) }} วัน</span>
                                @endif
                            </p>
                        @endif
                        @if($record->payment_status === 'failed' && $record->rejection_reason)
                            <p class="text-xs text-red-600 mt-1 leading-snug">ทีมงานปฏิเสธสลิป: {{ Str::limit($record->rejection_reason, 80) }} · กรุณาแนบสลิปใหม่</p>
                        @endif
                        @if($record->payment_status === 'partially_paid')
                            <p class="text-xs text-orange-700 mt-1 leading-snug">ทีมงานยืนยันยอดแล้ว {{ $fmtAmt($record->amount_paid) }} บาท · ยังชำระไม่ครบ</p>
                        @endif
                    </div>

                    {{-- Action button --}}
                    @if($canUpload)
                        <div class="flex flex-col items-end gap-2 flex-shrink-0">
                            <button type="button"
                                    onclick="openSlipModalAuto({{ $record->id }})"
                                    class="btn-upload-pulse flex items-center gap-1.5 text-xs font-bold text-white btn-upload-pulse bg-brand-600 hover:bg-brand-700 active:scale-95 px-4 py-2.5 rounded-xl transition-all">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                </svg>
                                {{ $record->payment_status === 'pending_verification' ? 'แนบสลิปเพิ่ม' : 'แนบสลิป' }}
                            </button>
                        </div>
                    @elseif(! empty($meta['invoice_block']))
                        <div class="flex flex-col items-end gap-1 flex-shrink-0 text-right" style="max-width:11rem">
                            <span class="inline-flex items-center gap-1 text-[12px] font-semibold px-3 py-2 rounded-xl whitespace-nowrap" style="color:#b91c1c; background:#fef2f2; border:1px solid #fecaca">
                                ใบต้องออกใหม่
                            </span>
                            <p class="text-[12px] text-gray-500 leading-snug" title="{{ $meta['invoice_block']['reason'] }}">แจ้งทีมงานออกใบ {{ $meta['invoice_block']['code'] }} ใหม่ก่อนแนบสลิป</p>
                        </div>
                    @elseif($invoiceNotOpen)
                        <div class="flex flex-col items-end gap-2 flex-shrink-0">
                            <span class="inline-flex items-center gap-1 text-[12px] font-semibold px-3 py-2 rounded-xl whitespace-nowrap" style="color:#b45309; background:#fffbeb; border:1px solid #fde68a">
                                ยังไม่เปิดใบแจ้งหนี้
                            </span>
                        </div>
                    @endif
                    @if($record->payment_status === 'pending_verification')
                        <div class="basis-full w-full flex flex-wrap items-center gap-x-3 gap-y-2 pt-3 border-t border-blue-100">
                            <div class="flex items-center gap-1.5 text-xs font-semibold text-blue-600 bg-blue-50 border border-blue-200 px-3 py-2 rounded-xl">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                รอตรวจสอบ
                            </div>
                            @php $recBatchesM = $record->payment_slip_batches ?? []; @endphp
                            @if(count($recBatchesM) > 1)
                                @foreach($recBatchesM as $biM => $rbM)
                                    @php
                                        $rbLabelM = collect($rbM['rental_type_tags'] ?? [])
                                            ->map(fn ($k) => $rentalTypeLabels[$k] ?? $k)
                                            ->implode('/');
                                    @endphp
                                    <div class="flex items-center gap-1">
                                        <p class="text-[12px] font-medium text-gray-500">โอน{{ $rbLabelM }} {{ \App\Helpers\ThaiDate::format($rbM['transfer_date'], 'd/m/Y') }}</p>
                                        <button type="button"
                                                onclick="openCancelSlipBatchConfirm('{{ route('billing.slip.cancel-batch', [$record->id, $biM]) }}')"
                                                title="ยกเลิกรายการนี้"
                                                class="text-red-600 hover:text-red-700 transition-colors">
                                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                        </button>
                                    </div>
                                @endforeach
                            @endif
                            @foreach($recSlips as $si => $_)
                            <div class="flex items-center gap-1">
                                <a href="{{ route('billing.slip.view', $record->id) }}?index={{ $si }}" target="_blank"
                                   class="inline-flex items-center gap-1 text-[12px] font-semibold text-gray-500 hover:text-brand-600">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                    ดูสลิป{{ $slipCount > 1 ? ' #'.($si+1) : '' }}
                                </a>
                                @if($slipCount > 1)
                                <button type="button"
                                        onclick="openCancelSlipSingleConfirm('{{ route('billing.slip.delete', [$record->id, $si]) }}')"
                                        title="ลบไฟล์นี้"
                                        class="text-red-600 hover:text-red-700 transition-colors">
                                    <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                                    </svg>
                                </button>
                                @endif
                            </div>
                            @endforeach
                            <button type="button"
                                    onclick="openCancelSlipConfirm('{{ route('billing.slip.cancel', $record->id) }}')"
                                    class="inline-flex items-center gap-1 text-[12px] font-semibold text-red-600 hover:text-red-700 transition-colors">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                                ยกเลิกทั้งหมด
                            </button>
                        </div>
                    @elseif($record->payment_status === 'paid')
                        <div class="flex flex-col items-end gap-1.5 flex-shrink-0">
                            <div class="flex items-center gap-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-3 py-2 rounded-xl">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                ชำระแล้ว
                            </div>
                            @if($slipCount > 0)
                            <a href="{{ route('billing.slip.view', $record->id) }}" target="_blank"
                               class="inline-flex items-center gap-1 text-[12px] font-semibold text-gray-500 hover:text-brand-600">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                ดูสลิป{{ $slipCount > 1 ? " ({$slipCount})" : '' }}
                            </a>
                            @endif
                        </div>
                    @endif
                </div>

                {{-- Slip attachment note (pending_verification) --}}
                @if($record->payment_status === 'pending_verification' && $record->paid_at)
                    <div class="flex items-center gap-1.5 mt-3 pl-1">
                        <svg class="w-3.5 h-3.5 text-blue-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>
                        </svg>
                        <p class="text-xs text-blue-600">แนบสลิปแล้ว · {{ $record->paid_at->locale('th')->diffForHumans() }}</p>
                    </div>
                @endif

                {{-- Invoice footer bar (hasInvoice) - รองรับกรณีมีใบแจ้งหนี้เปิดพร้อมกัน 2 ใบ (บริษัท + นักลงทุน) --}}
                @if($hasInvoice)
                    <div class="mt-3 pt-3 border-t border-gray-100 space-y-2">
                        @if($invoiceCount > 1)
                            <div class="flex items-center gap-2">
                                <button type="button"
                                        onclick='openInvoiceTabs(@json($invoicePrintUrls($recInv)))'
                                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-700 bg-brand-50 border border-brand-200 px-2.5 py-1.5 rounded-full flex-shrink-0 hover:brightness-95">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    เปิดใบแจ้งหนี้ทั้งหมด ({{ $invoiceCount }} ใบ)
                                </button>
                            </div>
                        @elseif($isSplitInvoice)
                            <div class="flex items-center gap-2">
                                <a href="{{ $invoicePrintUrl($recInv['company']) }}" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-700 bg-brand-50 border border-brand-200 px-2.5 py-1.5 rounded-full flex-shrink-0 hover:brightness-95">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    ใบแจ้งหนี้ บริษัท
                                </a>
                            </div>
                            <div class="flex items-center gap-2">
                                <a href="{{ $invoicePrintUrl($recInv['investor']) }}" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-700 bg-blue-50 border border-blue-200 px-2.5 py-1.5 rounded-full flex-shrink-0 hover:brightness-95">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    ใบแจ้งหนี้ นักลงทุน
                                </a>
                            </div>
                        @else
                            <div class="flex items-center gap-2">
                                <a href="{{ $invoicePrintUrl($recordInvoice) }}" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-700 bg-brand-50 border border-brand-200 px-2.5 py-1.5 rounded-full flex-shrink-0 hover:brightness-95">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    เปิดใบแจ้งหนี้แล้ว
                                </a>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- Show more / collapse bar --}}
    <div id="billing-show-more-bar" style="display:none;" class="border-t border-gray-100 px-4 sm:px-5 py-3 flex items-center justify-center bg-gradient-to-r from-transparent via-gray-50/80 to-transparent">
        <button type="button" onclick="toggleBillingExpand()"
                class="tap-target inline-flex items-center gap-2 text-xs font-bold text-brand-600 hover:text-brand-800 transition-colors">
            <svg id="billing-show-more-icon" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
            <span id="billing-show-more-text"></span>
        </button>
    </div>

    {{-- Tab empty state --}}
    <div id="billing-tab-empty" style="display:none;" class="py-12 text-center px-6 border-t border-gray-50">
        <p class="text-sm font-semibold text-gray-500">ไม่มีรายการในหมวดนี้</p>
    </div>

    @if($lockedRecords->count() > 0)
    <div id="locked-records-section" class="border-t border-gray-100 bg-gradient-to-br from-gray-50 to-slate-50/50 px-4 sm:px-5 py-4">
        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3 flex items-center gap-2">
            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>
            รอบถัดไป (ล็อก - ชำระตามลำดับเดือน)
        </p>
        <div class="space-y-2">
            @foreach($lockedRecords as $locked)
            @php $lmeta = $recordMeta[$locked->id] ?? []; @endphp
            <div class="flex items-center justify-between bg-white border border-gray-200 rounded-xl px-4 py-3 opacity-70">
                <div>
                    <p class="text-sm font-semibold text-gray-600">{{ $lmeta['display_label'] ?? $locked->getTypeLabel() }}</p>
                    @if($locked->due_date)
                        <p class="text-xs text-gray-500">ครบ {{ \App\Helpers\ThaiDate::format($locked->due_date, 'd M Y') }}</p>
                    @endif
                </div>
                <p class="text-sm font-bold text-gray-500 tabular-nums">{{ $fmtAmt($locked->amount) }} ฿</p>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    @endif
</div>

{{-- ===== Slip Upload Modal ===== --}}
<div id="slip-modal_backdrop"
     class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-end sm:items-center justify-center p-0 sm:p-4"
     onclick="closeSlipModal()">

    <div id="slip-modal_panel"
         style="opacity:0; translate: 0 40px; scale: 0.98; transition: all 0.25s cubic-bezier(0.34,1.56,0.64,1);"
         class="bg-white rounded-t-3xl sm:rounded-2xl shadow-2xl ring-1 ring-black/5 w-full sm:max-w-lg max-h-[92vh] flex flex-col overflow-hidden"
         onclick="event.stopPropagation()"
         x-data="slipUploader()"
         x-init="init()">

        <div class="sm:hidden flex justify-center pt-2 pb-0.5 flex-shrink-0">
            <div class="w-10 h-1 bg-gray-200 rounded-full"></div>
        </div>

        {{-- Header (fixed, not part of the scroll area) --}}
        <div class="flex items-center justify-between gap-3 px-4 sm:px-5 py-2.5 border-b border-gray-100 flex-shrink-0">
            <div class="min-w-0 flex-1 flex items-center gap-2">
                <div class="w-7 h-7 bg-brand-600 rounded-lg flex items-center justify-center flex-shrink-0">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-800 leading-tight">แนบสลิปแทนลูกค้า</p>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span id="slip-record-label" class="text-xs text-gray-500 truncate"></span>
                        <span id="slip-record-amount-badge"
                              class="hidden text-xs font-bold text-brand-700 bg-brand-50 border border-brand-200 px-1.5 rounded leading-tight">
                            <span id="slip-record-amount"></span> ฿
                        </span>
                    </div>
                </div>
            </div>
            <button type="button"
                    onclick="closeSlipModal()"
                    class="w-7 h-7 flex items-center justify-center rounded-full text-gray-500 hover:text-gray-600 hover:bg-gray-100 transition-colors flex-shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Scrollable body - only this area scrolls, header/footer stay put --}}
        <form id="slip-form" method="POST" enctype="multipart/form-data" class="flex-1 overflow-y-auto px-4 sm:px-5 py-3 space-y-3">
            @csrf

            <div class="space-y-1">
                <x-form.date name="transfer_date" label="วันที่โอน" :value="now()->format('Y-m-d')" :max="now()->format('Y-m-d')" required />

                <div x-show="visibleRentalTypeOptions.length > 0">
                    <p class="text-xs font-semibold text-gray-500 mb-1.5">ประเภทค่าเช่า</p>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="opt in visibleRentalTypeOptions" :key="opt.key">
                            <button type="button"
                                    @click="toggleRentalType(opt.key)"
                                    :class="rentalTypes.includes(opt.key) ? 'border-brand-500 bg-brand-50 text-brand-700' : 'border-gray-200 bg-white text-gray-500'"
                                    class="text-xs font-semibold px-3 py-1.5 rounded-full border-2 transition-all active:scale-95">
                                <span x-text="opt.label"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <div
                class="relative border-2 border-dashed rounded-xl px-4 py-3 text-center transition-all duration-200 cursor-pointer"
                :class="isDragging ? 'border-brand-500 bg-brand-50 scale-[1.01]' : 'border-gray-200 bg-gray-50/50 hover:border-brand-300 hover:bg-brand-50/30'"
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="handleDrop($event)"
                @click="$refs.fileInput.click()">

                <input type="file"
                       x-ref="fileInput"
                       multiple
                       accept="image/jpeg,image/png,application/pdf"
                       class="hidden"
                       @change="handleFileInput($event)">

                <div x-show="files.length === 0" class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-brand-600 rounded-xl flex items-center justify-center flex-shrink-0 shadow-md shadow-brand-700/25">
                        <svg style="width:18px;height:18px" class="text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                        </svg>
                    </div>
                    <div class="min-w-0 text-left">
                        <p class="text-sm font-bold text-gray-700 leading-tight">แตะหรือวางไฟล์ที่นี่</p>
                        <p class="text-[12px] text-gray-500 leading-tight mt-0.5">JPG · PNG · PDF · ไม่เกิน 5MB/ไฟล์</p>
                    </div>
                </div>

                <div x-show="files.length > 0" class="space-y-1.5" @click.stop>
                    <template x-for="(file, index) in files" :key="index">
                        <div class="flex items-center gap-2.5 bg-white rounded-lg px-2.5 py-2 text-left shadow-sm border border-gray-100 hover:border-gray-200 transition-colors">
                            {{-- กดรูปย่อ/ชื่อไฟล์/ปุ่มดู เพื่อเปิดไฟล์ที่เลือกในแท็บใหม่ (blob URL ในเครื่อง ยังไม่อัพโหลด) ตรวจสอบก่อนกดยืนยันส่งสลิป --}}
                            <a :href="file._previewUrl" target="_blank" rel="noopener"
                               class="w-10 h-10 flex-shrink-0 rounded-lg overflow-hidden flex items-center justify-center ring-1 ring-gray-100"
                               :class="file.type === 'application/pdf' ? 'bg-red-100' : 'bg-sky-100'"
                               title="เปิดดูไฟล์ในแท็บใหม่">
                                <template x-if="file.type !== 'application/pdf'">
                                    <img :src="file._previewUrl" :alt="file.name" class="w-full h-full object-cover">
                                </template>
                                <template x-if="file.type === 'application/pdf'">
                                    <svg style="width:16px;height:16px" class="text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                    </svg>
                                </template>
                            </a>
                            <div class="flex-1 min-w-0 text-left">
                                <a :href="file._previewUrl" target="_blank" rel="noopener"
                                   class="block text-xs font-semibold text-gray-800 hover:text-brand-700 hover:underline truncate"
                                   x-text="file.name"></a>
                                <p class="text-[12px] text-gray-500" x-text="formatSize(file.size)"></p>
                            </div>
                            <a :href="file._previewUrl" target="_blank" rel="noopener"
                               class="flex items-center gap-1 text-[12px] font-semibold text-brand-600 hover:text-brand-700 hover:bg-brand-50 border border-brand-200 rounded-full px-2 py-1 transition-colors flex-shrink-0">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                                </svg>
                                ดูไฟล์
                            </a>
                            <button type="button"
                                    @click.stop="removeFile(index)"
                                    class="w-6 h-6 flex items-center justify-center rounded-full text-gray-500 hover:text-red-600 hover:bg-red-50 transition-colors flex-shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </template>

                    <button type="button"
                            x-show="files.length < 5"
                            @click.stop="$refs.fileInput.click()"
                            class="w-full flex items-center justify-center gap-1.5 border-2 border-dashed border-brand-200 text-brand-600 hover:border-brand-400 hover:bg-brand-50 rounded-lg py-1.5 text-[12px] font-semibold transition-colors">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        เพิ่มไฟล์ (<span x-text="5 - files.length"></span> ไฟล์ที่เหลือ)
                    </button>
                </div>
            </div>

            <div x-show="errorMsg" x-cloak class="flex items-start gap-2 text-xs text-red-700 bg-red-50 border border-red-200 rounded-lg px-2.5 py-2">
                <svg class="w-4 h-4 text-red-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span x-text="errorMsg"></span>
            </div>

            <p class="text-[12px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5 leading-snug">
                สลิปที่แนบจะถูกส่งไปรอการตรวจสอบจากทีมงาน และบันทึกในชื่อผู้เช่ารายนั้น
            </p>
        </form>

        {{-- Footer action - always visible, no scrolling needed to reach it. Cancel button removed: the header
             already has an X close button, and a lone full-width button can never get clipped on narrow screens. --}}
        <div class="px-4 sm:px-5 pt-3 border-t border-gray-100 bg-white flex-shrink-0"
             style="padding-bottom: max(env(safe-area-inset-bottom, 0px), 0.75rem)">
            <button type="button"
                    @click="submit()"
                    :disabled="files.length === 0 || submitting"
                    class="w-full py-3 text-sm font-bold text-white bg-brand-600 hover:bg-brand-700 disabled:opacity-40 disabled:cursor-not-allowed active:scale-95 rounded-xl transition-all flex items-center justify-center gap-2 shadow-md shadow-brand-700/25">
                <svg x-show="submitting" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                <svg x-show="!submitting" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span x-text="submitting ? 'กำลังอัพโหลด...' : 'ยืนยันส่งสลิป'"></span>
            </button>
        </div>
    </div>
</div>

{{-- ── Cancel Slip Confirm Modal ── --}}
<x-confirm-modal
    id="cancel-slip-confirm"
    title="ยืนยันยกเลิกสลิป"
    action=""
    method="DELETE"
    icon-variant="danger"
    confirm-label="ยืนยันยกเลิก"
    cancel-label="ไม่ยกเลิก">
    <div class="flex flex-col gap-3">
        <p class="text-sm text-gray-700 leading-relaxed">
            คุณต้องการ<span class="font-semibold text-red-600">ยกเลิกสลิปที่แนบไว้</span>ใช่หรือไม่?
        </p>
        <div class="flex items-start gap-2.5 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-3">
            <svg class="w-4 h-4 text-amber-700 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.07 16.5c-.77.833.192 2.5 1.732 2.5z"/>
            </svg>
            <p class="text-xs text-amber-700 leading-relaxed">
                สถานะจะกลับเป็น <span class="font-semibold">รอชำระ</span> และสามารถแนบสลิปใหม่ได้อีกครั้ง
            </p>
        </div>
    </div>
</x-confirm-modal>

{{-- ── Cancel Single Slip Batch Confirm Modal ── --}}
<x-confirm-modal
    id="cancel-slip-batch-confirm"
    title="ยืนยันยกเลิกสลิปรายการนี้"
    action=""
    method="DELETE"
    icon-variant="danger"
    confirm-label="ยืนยันยกเลิก"
    cancel-label="ไม่ยกเลิก">
    <div class="flex flex-col gap-3">
        <p class="text-sm text-gray-700 leading-relaxed">
            คุณต้องการ<span class="font-semibold text-red-600">ยกเลิกสลิปเฉพาะรอบโอนนี้</span>ใช่หรือไม่?
        </p>
        <div class="flex items-start gap-2.5 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-3">
            <svg class="w-4 h-4 text-amber-700 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.07 16.5c-.77.833.192 2.5 1.732 2.5z"/>
            </svg>
            <p class="text-xs text-amber-700 leading-relaxed">
                รอบโอนอื่นที่แนบไว้จะไม่ถูกยกเลิก - หากยังมีรอบอื่นเหลืออยู่ สถานะจะยังเป็น <span class="font-semibold">รอตรวจสอบ</span> ต่อไป
            </p>
        </div>
    </div>
</x-confirm-modal>

{{-- ── Delete Single Slip File Confirm Modal ── --}}
<x-confirm-modal
    id="cancel-slip-single-confirm"
    title="ยืนยันลบไฟล์สลิป"
    action=""
    method="DELETE"
    icon-variant="danger"
    confirm-label="ยืนยันลบ"
    cancel-label="ไม่ลบ">
    <div class="flex flex-col gap-3">
        <p class="text-sm text-gray-700 leading-relaxed">
            คุณต้องการ<span class="font-semibold text-red-600">ลบไฟล์สลิปนี้</span>ใช่หรือไม่?
        </p>
        <div class="flex items-start gap-2.5 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-3">
            <svg class="w-4 h-4 text-amber-700 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.07 16.5c-.77.833.192 2.5 1.732 2.5z"/>
            </svg>
            <p class="text-xs text-amber-700 leading-relaxed">
                ไฟล์อื่นที่แนบไว้จะไม่ถูกลบ - สถานะจะยังเป็น <span class="font-semibold">รอตรวจสอบ</span> ต่อไป
            </p>
        </div>
    </div>
</x-confirm-modal>

@endsection

@push('scripts')
<script>
function openCancelSlipConfirm(url) {
    document.getElementById('cancel-slip-confirm_form').action = url;
    openModal('cancel-slip-confirm');
}

function openCancelSlipBatchConfirm(url) {
    document.getElementById('cancel-slip-batch-confirm_form').action = url;
    openModal('cancel-slip-batch-confirm');
}

function openCancelSlipSingleConfirm(url) {
    document.getElementById('cancel-slip-single-confirm_form').action = url;
    openModal('cancel-slip-single-confirm');
}

window.billingRecordMeta = @json($recordMeta);
let currentBillingTab = @json($initialTab);
let billingExpanded = false;
const BILLING_VISIBLE_LIMIT = 5;

function openInvoiceTabs(urls) {
    (urls || []).filter(Boolean).forEach(url => {
        window.open(url, '_blank', 'noopener');
    });
}

function switchBillingTab(tab) {
    currentBillingTab = tab;
    billingExpanded = false;
    const activeClasses = ['ring-2', 'ring-brand-500', 'border-brand-500', 'shadow-sm'];
    document.querySelectorAll('.billing-tab-btn').forEach(btn => {
        btn.classList.remove(...activeClasses, 'text-gray-900');
        btn.setAttribute('aria-pressed', 'false');
    });
    const activeBtn = document.getElementById('tab-btn-' + tab);
    if (activeBtn) {
        activeBtn.classList.add(...(tab === 'all' ? ['text-gray-900'] : activeClasses));
        activeBtn.setAttribute('aria-pressed', 'true');
    }
    ['action', 'verify'].forEach(key => {
        const note = document.getElementById('billing-tab-note-' + key);
        if (note) note.style.display = key === tab ? '' : 'none';
    });
    applyBillingTabFilter();
}

function toggleBillingExpand() {
    billingExpanded = !billingExpanded;
    applyBillingTabFilter();
}

function filterBillingGroup(containerSelector) {
    const matchedRows = [];

    document.querySelectorAll(containerSelector + ' [data-slip-tab]').forEach(row => {
        const tabVisible = currentBillingTab === 'all' || row.dataset.slipTab === currentBillingTab;

        if (tabVisible) matchedRows.push(row);
        else row.style.display = 'none';
    });

    return matchedRows;
}

function applyBillingTabFilter() {
    // ทั้ง desktop table และ mobile cards render รอบบิลเดียวกันคนละ markup -
    // ต้องนับ/ตัด 5 รายการแรกแยกกันต่อกลุ่ม ไม่งั้นรวมกันเป็น 2 เท่าแล้วตัดผิดกลุ่ม
    const desktopRows  = filterBillingGroup('#billing-desktop-table');
    const mobileCards  = filterBillingGroup('#billing-mobile-cards');

    const totalVisible = mobileCards.length;
    const needsTruncate = totalVisible > BILLING_VISIBLE_LIMIT;

    [desktopRows, mobileCards].forEach(group => {
        group.forEach((row, idx) => {
            if (!billingExpanded && needsTruncate && idx >= BILLING_VISIBLE_LIMIT) {
                row.style.display = 'none';
            } else {
                row.style.display = '';
            }
        });
    });

    const showMoreBar = document.getElementById('billing-show-more-bar');
    const showMoreText = document.getElementById('billing-show-more-text');
    const showMoreIcon = document.getElementById('billing-show-more-icon');
    if (showMoreBar) {
        if (needsTruncate) {
            showMoreBar.style.display = '';
            const hidden = totalVisible - BILLING_VISIBLE_LIMIT;
            showMoreText.textContent = billingExpanded
                ? 'ซ่อนรายการ'
                : `ดูทั้งหมด ${totalVisible} รายการ (ซ่อนอยู่ ${hidden} รายการ)`;
            showMoreIcon.style.transform = billingExpanded ? 'rotate(180deg)' : '';
        } else {
            showMoreBar.style.display = 'none';
        }
    }

    const lockedSection = document.getElementById('locked-records-section');
    if (lockedSection) {
        lockedSection.style.display = currentBillingTab === 'paid' ? 'none' : '';
    }

    const emptyState = document.getElementById('billing-tab-empty');
    if (emptyState) {
        emptyState.style.display = totalVisible === 0 ? '' : 'none';
    }
}
</script>
<script>
// ─── Countdown Timer ───
(function() {
    const deadlineIso = @json($cdDeadlineIso ?? null);
    if (!deadlineIso) return;

    const deadline = new Date(deadlineIso).getTime();
    const banner   = document.getElementById('cd-banner');
    const hEl      = document.getElementById('cd-h');
    const mEl      = document.getElementById('cd-m');
    const sEl      = document.getElementById('cd-s');
    const statusEl = document.getElementById('cd-status-text');
    if (!banner || !hEl) return;

    function pad(n) { return String(n).padStart(2, '0'); }

    function tick() {
        const diff = deadline - Date.now();
        if (diff <= 0) {
            hEl.textContent = '00'; mEl.textContent = '00'; sEl.textContent = '00';
            banner.classList.remove('warn', 'danger');
            banner.classList.add('expired');
            if (statusEl) statusEl.textContent = 'หมดเวลาชำระแล้ว';
            return;
        }
        const totalSecs = Math.floor(diff / 1000);
        const h = Math.floor(totalSecs / 3600);
        const m = Math.floor((totalSecs % 3600) / 60);
        const s = totalSecs % 60;
        hEl.textContent = pad(h);
        mEl.textContent = pad(m);
        sEl.textContent = pad(s);

        banner.classList.remove('warn', 'danger', 'expired');
        if      (diff < 30 * 60 * 1000)     { banner.classList.add('danger'); if (statusEl) statusEl.textContent = 'เหลือเวลาน้อยมาก!'; }
        else if (diff < 2 * 60 * 60 * 1000) { banner.classList.add('warn');   if (statusEl) statusEl.textContent = 'ใกล้ครบกำหนดแล้ว'; }
        else                                 {                                  if (statusEl) statusEl.textContent = 'กำลังนับถอยหลัง...'; }

        setTimeout(tick, 1000);
    }
    tick();
})();

    let currentRecordId = null;
    const billingUploadBase = '{{ url("billing") }}';

    function openSlipModalAuto(recordId) {
        const meta = window.billingRecordMeta[recordId] || {};
        const isUtilityCombo = !!meta.is_utility_combo;
        const label  = meta.display_label || '';
        const amount = isUtilityCombo
            ? (meta.combo_amount || meta.own_amount || 0)
            : (meta.own_amount || 0);
        openSlipModal(recordId, label, amount.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 }));
    }

    function openSlipModal(recordId, label, amount) {
        currentRecordId = recordId;

        document.getElementById('slip-record-label').textContent = label;

        const amountBadge = document.getElementById('slip-record-amount-badge');
        const amountEl    = document.getElementById('slip-record-amount');
        if (amount) {
            amountEl.textContent = amount;
            amountBadge.classList.remove('hidden');
        } else {
            amountBadge.classList.add('hidden');
        }

        const panel = document.getElementById('slip-modal_panel');
        if (panel._x_dataStack) {
            const alpineData = Alpine.$data(panel);
            alpineData.clearFiles();
            alpineData.errorMsg          = '';
            alpineData.submitting        = false;
            alpineData.applicableTags    = (window.billingRecordMeta[recordId] || {}).applicable_tags || [];
            alpineData.rentalTypes       = defaultRentalTypesFor(recordId);
        }

        openModal('slip-modal');
    }

    // ค่าเริ่มต้น = ติ๊กทุกประเภทที่มีอยู่จริงในบิลนี้ (applicable_tags) เหมือน popup อนุมัติสลิปฝั่งแอดมิน
    function defaultRentalTypesFor(recordId) {
        const meta = window.billingRecordMeta[recordId] || {};
        if ((meta.applicable_tags || []).length > 0) {
            return [...meta.applicable_tags];
        }
        switch (meta.payment_type) {
            case 'deposit':
                return ['deposit'];
            case 'processing_fee':
                return ['processing_fee'];
            default:
                return [];
        }
    }

    function closeSlipModal() {
        closeModal('slip-modal');
        currentRecordId = null;
    }

    function slipUploader() {
        return {
            files: [],
            isDragging: false,
            submitting: false,
            errorMsg: '',
            rentalTypes: [],
            applicableTags: [],
            rentalTypeOptions: Object.entries(@json(\App\Models\HrPaymentRecord::rentalTypeLabels()))
                .map(([key, label]) => ({ key, label })),

            // แสดงเฉพาะปุ่มประเภทที่มีรายการจริงในบิลนี้ (applicable_tags จาก HrPaymentRecord::applicableRentalTypeTags())
            get visibleRentalTypeOptions() {
                return this.rentalTypeOptions.filter(o => this.applicableTags.includes(o.key));
            },

            toggleRentalType(key) {
                const idx = this.rentalTypes.indexOf(key);
                if (idx === -1) this.rentalTypes.push(key);
                else this.rentalTypes.splice(idx, 1);
            },

            init() {},

            handleDrop(e) {
                this.isDragging = false;
                this.addFiles(e.dataTransfer.files);
            },

            handleFileInput(e) {
                this.addFiles(e.target.files);
                e.target.value = '';
            },

            addFiles(fileList) {
                const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
                const maxSize = 5 * 1024 * 1024;

                for (const file of Array.from(fileList)) {
                    if (this.files.length >= 5) {
                        this.errorMsg = 'อัพโหลดได้สูงสุด 5 ไฟล์';
                        break;
                    }
                    if (!allowed.includes(file.type)) {
                        this.errorMsg = `ไฟล์ "${file.name}" ไม่รองรับ - กรุณาใช้ JPG, PNG หรือ PDF`;
                        continue;
                    }
                    if (file.size > maxSize) {
                        this.errorMsg = `ไฟล์ "${file.name}" ขนาดเกิน 5MB`;
                        continue;
                    }
                    this.errorMsg = '';
                    file._previewUrl = URL.createObjectURL(file);
                    this.files.push(file);
                }
            },

            removeFile(index) {
                const [removed] = this.files.splice(index, 1);
                if (removed && removed._previewUrl) URL.revokeObjectURL(removed._previewUrl);
                if (this.files.length < 5) this.errorMsg = '';
            },

            clearFiles() {
                this.files.forEach(f => f._previewUrl && URL.revokeObjectURL(f._previewUrl));
                this.files = [];
            },

            formatSize(bytes) {
                if (bytes < 1024)        return bytes + ' B';
                if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
                return (bytes / 1024 / 1024).toFixed(1) + ' MB';
            },

            submit() {
                if (this.files.length === 0 || !currentRecordId) return;
                this.submitting = true;
                this.errorMsg   = '';

                const formData = new FormData();
                formData.append('_token', document.querySelector('meta[name="csrf-token"]').content);
                const transferDateInput = document.querySelector('#slip-form [name="transfer_date"]');
                formData.append('transfer_date', transferDateInput ? transferDateInput.value : '');
                this.rentalTypes.forEach(t => formData.append('rental_types[]', t));
                this.files.forEach(f => formData.append('payment_slips[]', f));

                // redirect: 'manual' = ไม่ให้ fetch ตาม redirect ไปเปิดหน้าเอง (คำขอนั้นอ่านข้อความผลลัพธ์ flash ทิ้ง แล้วการโหลดหน้าซ้ำ
                // ไม่เหลือข้อความ: ข้อความสำเร็จ/เหตุผลที่แนบไม่ได้ เช่น ใบแจ้งหนี้ต้องออกใหม่ งาน #81 หายทุกครั้ง) - ปลายทางคือหน้านี้เสมอ
                // (สำเร็จ = หน้ารอบบิลของทรัพย์นี้, ไม่ผ่าน = back()) จึงโหลดหน้านี้ใหม่ (คง ?booking= ของสัญญาที่ดูอยู่)
                fetch(`${billingUploadBase}/${currentRecordId}/slip`, {
                    method: 'POST',
                    body: formData,
                    redirect: 'manual',
                })
                .then(res => {
                    if (res.type === 'opaqueredirect') {
                        window.location.reload();
                        return;
                    }
                    return res.text().then(html => {
                        document.open();
                        document.write(html);
                        document.close();
                    });
                })
                .catch(() => {
                    this.submitting = false;
                    this.errorMsg = 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง';
                });
            }
        };
    }

    // เริ่มต้น tab เมื่อโหลดหน้าเว็บ
    document.addEventListener('DOMContentLoaded', function() {
        switchBillingTab(currentBillingTab);

        // บิลที่เพิ่งแนบสลิป: เลื่อนมาที่บิลนั้นและไฮไลต์ชั่วคราว ให้เห็นชัดว่าข้อมูลถูกบันทึกแล้วอยู่ตรงไหน
        const attachedId = @json($attachedRecordId);
        if (attachedId) {
            const visible = [...document.querySelectorAll('[data-record-id="' + attachedId + '"]')]
                .find(el => el.offsetParent !== null);
            if (visible) {
                visible.scrollIntoView({ block: 'center', behavior: 'smooth' });
                visible.classList.add('ring-2', 'ring-blue-400');
                setTimeout(() => visible.classList.remove('ring-2', 'ring-blue-400'), 4000);
            }
        }
    });
</script>
@endpush
