@extends('layouts.app')

@section('title', 'ค่าปรับล่าช้า')
@section('breadcrumb', 'ค่าปรับชำระล่าช้าของทรัพย์ที่คุณดูแล')

@section('content')
{{-- ค่าปรับล่าช้า (LateFeeController::index, LateFees = สำเนากติกา happyest LateFeeService)
     แก้วันที่โอนของสลิปที่ตัวเองแนบ ระหว่างรอทีมงานตรวจ (ค่าปรับนับถึงวันที่นี้) · ออกใบค่าปรับเองได้เหมือนแอดมิน ($canIssue, ใบออกที่ happyest)
     · ไม่คิดค่าปรับทีละบิล บิลที่เลือก หรือทั้งเดือน ($canWaive, partials/waive-modal)
     · ถอนใบค่าปรับที่ออกแล้ว ($withdrawRows, partials/withdraw-modal) + แท็บประวัติการถอนใบ (partials/history, LateFees::history()) --}}
@php
    use App\Helpers\ManagedAssets;
    use App\Helpers\ThaiDate;

    // แท็บประวัติการถอนใบต่อท้าย (ไม่อยู่ใน LateFees::TABS: แถวเป็นใบที่ถอนแล้ว ไม่ใช่บิลรอคิด/คิดแล้ว)
    $tabs = \App\Helpers\LateFees::TABS + ['history' => 'ประวัติการถอนใบ'];
    $isHistory = $tab === 'history';
    $tabNotes = $canIssue ? [
        'verify' => 'แนบสลิปแล้ว รอทีมงานตรวจ · ค่าปรับนับถึงวันที่โอนที่กรอกตอนแนบ แก้วันที่ได้จนกว่าทีมงานจะตรวจ · ตรวจวันที่โอนให้ถูกก่อนออกใบค่าปรับ',
        'unpaid' => 'ยังไม่ได้แนบสลิป · ค่าปรับเพิ่มทุกวัน ถ้าลูกค้าโอนแล้วให้แนบสลิปพร้อมวันที่โอนจริงก่อน แล้วค่อยออกใบค่าปรับ',
        'paid' => 'ทีมงานตรวจสลิปแล้ว ยังไม่ได้ออกใบค่าปรับ · ออกใบค่าปรับได้เลย ถ้าวันที่โอนไม่ถูกต้องให้แจ้งแอดมิน',
        'charged' => 'ออกใบแจ้งหนี้ค่าปรับแล้ว (โดยคุณ ผู้บริหารโครงการ หรือแอดมิน) · ออกผิด กด "ถอนใบค่าปรับ" ได้จนกว่าลูกค้าจะแนบสลิปค่าปรับ บิลกลับไปรอคิดค่าปรับ',
        'waived' => 'ไม่คิดค่าปรับ (โดยคุณ ผู้บริหารโครงการ หรือแอดมิน) · ถ้าจะเก็บค่าปรับ กด "กลับมาคิดค่าปรับ" ทีละบิล ติ๊กเลือกหลายบิล หรือทั้งเดือน',
        'history' => 'ใบแจ้งหนี้ค่าปรับที่ถอนแล้ว (โดยคุณ ผู้บริหารโครงการ หรือแอดมิน) ลูกค้าไม่ต้องจ่ายใบเหล่านี้ · รอบเดือน = เดือนครบกำหนดของบิล',
    ] : [
        'verify' => 'แนบสลิปแล้ว รอทีมงานตรวจ · ค่าปรับนับถึงวันที่โอนที่กรอกตอนแนบ แก้วันที่ได้จนกว่าทีมงานจะตรวจ',
        'unpaid' => 'ยังไม่ได้แนบสลิป · ค่าปรับเพิ่มทุกวัน ถ้าลูกค้าโอนแล้วให้แนบสลิปพร้อมวันที่โอนจริงที่เมนูแนบสลิป',
        'paid' => 'ทีมงานตรวจสลิปแล้ว รอแอดมินคิดค่าปรับ · ถ้าวันที่โอนไม่ถูกต้องให้แจ้งแอดมิน',
        'charged' => $canWaive ? 'ออกใบแจ้งหนี้ค่าปรับแล้ว · ออกผิด กด "ถอนใบค่าปรับ" ได้จนกว่าลูกค้าจะแนบสลิปค่าปรับ บิลกลับไปรอคิดค่าปรับ' : 'ออกใบแจ้งหนี้ค่าปรับแล้ว',
        'waived' => $canWaive ? 'ไม่คิดค่าปรับ (โดยคุณ ผู้บริหารโครงการ หรือแอดมิน) · ถ้าจะเก็บค่าปรับ กด "กลับมาคิดค่าปรับ" ทีละบิล ติ๊กเลือกหลายบิล หรือทั้งเดือน' : 'ไม่คิดค่าปรับ (โดยผู้บริหารโครงการหรือแอดมิน)',
        'history' => 'ใบแจ้งหนี้ค่าปรับที่ถอนแล้ว (โดยผู้บริหารโครงการหรือแอดมิน) ลูกค้าไม่ต้องจ่ายใบเหล่านี้ · รอบเดือน = เดือนครบกำหนดของบิล',
    ];
    // เลือกหลายบิล (partials/waive-modal): แท็บรอคิดค่าปรับ = ไม่คิดค่าปรับ ($waiveRows) · แท็บไม่คิดค่าปรับ = กลับมาคิดค่าปรับ
    // ($restoreRows) ทั้งสองเป็นบิลของแท็บนี้ทุกหน้า แท็บหนึ่งมีได้อย่างเดียว · หัวรอบเดือนมีปุ่มทั้งเดือน ($bulkMonths)
    $bulk = $restoreRows->isNotEmpty() ? 'restore' : ($waiveRows->isNotEmpty() ? 'waive' : null);
    $bulkRows = $bulk === 'restore' ? $restoreRows : $waiveRows;
    $bulkVerb = $bulk === 'restore' ? 'กลับมาคิดค่าปรับ' : 'ไม่คิดค่าปรับ';
    $bulkIcon = $bulk === 'restore'
        ? '<svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a5 5 0 015 5v2M3 10l5-5m-5 5l5 5"/></svg>'
        : '<svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>';
    $pickable = $bulk !== null;
    $bulkMonths = $bulkRows->groupBy('month')->map->count();
    // หัวข้อในหน้าต่างยืนยัน: ช่วง (ทุกเดือน / ทั้งเดือน X) + แท็บหรือ "ต้องตรวจวันที่โอน" + คำค้น = บอกว่าบิลชุดไหน
    $bulkScope = fn (string $range) => implode(' · ', array_filter([
        $range,
        $check ? 'ต้องตรวจวันที่โอน' : 'แท็บ "'.$tabs[$tab].'"',
        $search !== '' ? 'คำค้น "'.$search.'"' : null,
    ]));
    $canPick = fn ($r) => $canWaive && (($r['waivable'] ?? false) || ($r['restorable'] ?? false));
    $pageBulkIds = collect($paginator->items())->filter($canPick)->map(fn ($r) => (string) $r['record']->id)->values();
    $query = fn (array $change = []) => array_filter(array_merge(['search' => $search, 'tab' => $check ? '' : $tab, 'check' => $check ? '1' : '', 'month' => $month], $change), fn ($v) => $v !== '' && $v !== null);
    // รอบเดือน = เดือนครบกำหนดของบิล (LateFeeController::index) · หัวรอบเดือนคั่นรายการเมื่อดูทุกเดือน
    $monthShort = fn (string $ym) => ThaiDate::format($ym.'-01', 'M y');
    $monthFull = fn (string $ym) => ThaiDate::format($ym.'-01', 'F Y');
    $monthOf = fn ($r) => $r['month'] ?? $r['record']->due_date->format('Y-m');
    $monthAmountLabel = match ($tab) { 'waived' => null, 'charged' => 'ค่าปรับในใบ', 'history' => 'ยอดในใบที่ถอน', default => 'ค่าปรับโดยประมาณ' };
    $d = fn ($date) => ThaiDate::format($date, 'j M Y');
    $baht = fn ($n) => '฿'.number_format((float) $n, fmod((float) $n, 1) ? 2 : 0);
    $rateText = fn (array $c) => $baht($c['amount']).($c['mode'] === 'once' ? ' ต่อบิล' : ' ต่อวัน');

    // ข้อมูล popup แก้วันที่โอน (เฉพาะแถวที่แก้ได้ในหน้านี้)
    $editRows = collect($paginator->items())->filter(fn ($r) => $r['editable'] ?? false)->mapWithKeys(function ($r) use ($d) {
        $rec = $r['record'];
        $s = $r['slip'];
        $batch = array_values($rec->payment_slip_batches ?? [])[$s['batch_index']] ?? [];
        $all = array_values($rec->payment_slips ?? []);
        $files = collect($batch['paths'] ?? [])->map(fn ($p) => array_search($p, $all, true))->filter(fn ($i) => $i !== false)->values()
            ->map(fn ($i) => route('billing.slip.view', $rec->id).'?index='.$i)->all();

        return [$rec->id => [
            'label' => $rec->getBillLabel(),
            'property' => $r['booking']->property->property_code.' · '.ManagedAssets::tenantName($r['booking']),
            'typed' => $s['typed'],
            'typed_label' => $d($s['typed']),
            'uploaded_label' => $d($s['uploaded']),
            'by_name' => $s['by_name'],
            'bank' => $s['bank'],
            'bank_label' => $s['bank'] ? $d($s['bank']) : null,
            'free_until' => $r['calc']['grace_end']->toDateString(),
            'free_until_label' => $d($r['calc']['grace_end']),
            'rate' => $r['calc']['rate'],
            'mode' => $r['calc']['mode'],
            'action' => route('late-fees.transfer-date', $rec->id),
            'files' => $files,
        ]];
    });

    // ข้อมูล popup ออกใบค่าปรับ (เฉพาะแถวที่ออกได้ในหน้านี้) - ค่าเริ่มต้น = ที่ระบบคำนวณ (เหมือน popup ของแอดมิน)
    $issueRows = ! $canIssue ? collect() : collect($paginator->items())->filter(fn ($r) => $r['issuable'] ?? false)->mapWithKeys(function ($r) use ($d, $baht) {
        $rec = $r['record'];
        $c = $r['calc'];
        $paid = in_array($rec->payment_status, ['paid', 'pending_verification'], true) && $rec->paid_at;

        return [$rec->id => [
            'label' => $rec->getBillLabel(),
            'type_label' => $rec->payment_type === 'utility' ? 'ค่าปรับค่าน้ำ/ไฟ' : 'ค่าปรับค่าเช่า',
            'property' => $r['booking']->property->property_code.' · '.ManagedAssets::tenantName($r['booking']),
            'due_label' => $d($c['due_date']),
            'issued_label' => $c['counted_from_issue'] ? $d($c['issued_date']) : null,
            'free_until_label' => $d($c['grace_end']),
            'paid_label' => $paid ? $d($rec->paid_at) : null,
            'start' => $c['fee_from']->toDateString(),
            'end' => $c['end_date']->toDateString(),
            'end_source' => $c['end_source'],
            'rate' => $c['rate'],
            'mode' => $c['mode'],
            'rate_label' => $baht($c['rate']).($c['mode'] === 'once' ? ' ครั้งเดียวต่อบิล' : ' ต่อวัน'),
            'action' => route('late-fees.issue', $rec->id),
        ]];
    });
    $issued = session('late_fee_issued');
@endphp

<x-ag-hero eyebrow="งานประจำเดือน" title="ค่าปรับชำระล่าช้า" sub="บิลค่าเช่าและค่าน้ำ/ไฟที่มีค่าปรับ ระบบนับค่าปรับถึงวันที่โอนที่กรอกตอนแนบสลิป ตรวจให้ตรงกับสลิปก่อนทีมงานตรวจ">
    <x-slot:stats class="grid-cols-3">
        @foreach([[number_format($totals['check']), 'ต้องตรวจวันที่โอน'], [number_format($totals['todo']), 'บิลรอคิดค่าปรับ'], [$baht($totals['amount']), 'ค่าปรับโดยประมาณ']] as $i => [$value, $label])
            <div class="text-center px-1" @if($i) style="border-left:1px solid var(--ag-hero-line)" @endif>
                <p class="{{ $i === 2 ? 'text-lg' : 'text-xl' }} sm:text-2xl font-black text-brand-950 tabular-nums leading-none">{{ $value }}</p>
                <p class="text-[12px] font-medium mt-1" style="color: var(--ag-hero-muted)">{{ $label }}</p>
            </div>
        @endforeach
    </x-slot:stats>
</x-ag-hero>

{{-- วิธีคิด: ให้ผู้บริหารรู้ว่าวันที่โอนที่กรอกคือวันสุดท้ายที่นับค่าปรับ --}}
<div class="mb-4 flex items-start gap-2.5 rounded-xl border border-gray-200 bg-white px-3.5 py-3 text-xs leading-5 text-gray-600">
    <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-brand-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    <p>
        <span class="font-semibold text-gray-800">ค่าปรับนับจากวันครบกำหนด + ผ่อนผัน {{ $rent['grace_period_days'] }} วัน ถึงวันที่โอนที่กรอกตอนแนบสลิป</span>
        (ยังไม่แนบ = ถึงวันนี้ · ใบแจ้งหนี้ออกหลังวันครบกำหนด = นับจากวันที่ออกใบ)
        · <span class="font-semibold text-gray-800">บิลที่ยังไม่ได้ออกใบแจ้งหนี้ค่าเช่า/ค่าน้ำไฟ = ยังไม่ได้เรียกเก็บ ไม่คิดค่าปรับ</span> จึงไม่อยู่ในรายการ
        · ค่าเช่า {{ $rateText($rent) }} · ค่าน้ำ/ไฟ {{ $rateText($utility) }} (บางโครงการอัตราต่างกัน)
        @if($canIssue)
            · <span class="font-semibold text-gray-800">ออกใบค่าปรับเองได้ที่ปุ่ม "ออกใบค่าปรับ"</span> แก้วันที่และยอดได้ ใบอนุมัติทันทีไม่ต้องรอบัญชี ชื่อผู้จัดทำเป็นชื่อคุณ
            · <span class="font-semibold text-gray-800">ไม่คิดค่าปรับ</span> ได้ทีละบิล ติ๊กเลือกหลายบิล หรือทั้งเดือนที่หัวรอบเดือน (เปลี่ยนใจ = "กลับมาคิดค่าปรับ" ที่แท็บไม่คิดค่าปรับ)
            · <span class="font-semibold text-gray-800">ออกใบผิด กด "ถอนใบค่าปรับ"</span> ที่แท็บออกใบค่าปรับแล้ว (ก่อนลูกค้าแนบสลิปค่าปรับ) ดูย้อนหลังที่แท็บประวัติการถอนใบ
        @else
            · แอดมินเป็นผู้ออกใบค่าปรับ ตัวเลขในหน้านี้เป็นค่าประมาณ
            @if($canWaive) · ไม่คิดค่าปรับได้ทีละบิล ติ๊กเลือกหลายบิล หรือทั้งเดือนที่หัวรอบเดือน (เปลี่ยนใจ = "กลับมาคิดค่าปรับ" ที่แท็บไม่คิดค่าปรับ) · ถอนใบค่าปรับที่ออกผิดได้ที่แท็บออกใบค่าปรับแล้ว @endif
        @endif
    </p>
</div>

@if($issued)
    {{-- ออกใบค่าปรับสำเร็จ (LateFeeController::issue): เลขใบ + เปิด PDF ตัวจริงจาก happyest --}}
    <div class="mb-4 flex flex-col sm:flex-row sm:items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3" role="status">
        <div class="flex items-start gap-2.5 min-w-0 flex-1">
            <svg class="w-5 h-5 mt-0.5 flex-shrink-0 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <div class="min-w-0 text-sm leading-6 text-emerald-900">
                <p class="font-bold">ออกใบแจ้งหนี้ค่าปรับ {{ $issued['code'] }} {{ $baht($issued['amount']) }} แล้ว</p>
                <p class="text-xs text-emerald-800">{{ $issued['label'] }} · อนุมัติแล้ว ลูกค้าเห็นใบในระบบ ชื่อผู้จัดทำเป็นชื่อคุณ</p>
            </div>
        </div>
        @if($issued['id'])
            <a href="{{ route('tenant-invoices.view', $issued['id']) }}" target="_blank" rel="noopener"
               class="tap-target-y inline-flex items-center justify-center gap-1.5 flex-shrink-0 rounded-xl bg-white border border-emerald-200 px-3.5 py-2 text-xs font-semibold text-emerald-800 hover:bg-gray-50 transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                เปิดใบแจ้งหนี้ (PDF)
            </a>
        @endif
    </div>
@endif

<form method="GET" action="{{ route('late-fees.index') }}" class="flex items-center gap-1.5 mb-3 lg:max-w-xl">
    @unless($check)<input type="hidden" name="tab" value="{{ $tab }}">@endunless
    @if($check)<input type="hidden" name="check" value="1">@endif
    @if($month !== '')<input type="hidden" name="month" value="{{ $month }}">@endif
    <div class="flex-1 min-w-0">
        <x-form.input name="search" :value="$search" placeholder="ค้นหารหัสทรัพย์ ชื่อทรัพย์ ผู้เช่า หรือเลขการจอง..." aria-label="ค้นหาบิล" clearable />
    </div>
    <x-btn type="submit" variant="outline" class="h-[42px] !px-4 flex-shrink-0">ค้นหา</x-btn>
</form>

<div class="flex items-center gap-2 flex-wrap mb-2">
    <x-scroll-tabs aria-label="สถานะค่าปรับ">
        @foreach($tabs as $key => $label)
            @php $on = $tab === $key && ! $check; @endphp
            <a href="{{ route('late-fees.index', $query(['tab' => $key, 'check' => ''])) }}" @if($on) aria-current="true" @endif
               class="flex-shrink-0 flex items-center gap-1.5 px-3 sm:px-3.5 py-2 sm:py-2.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap {{ $on ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
                {{ $label }}
                <span class="text-[10px] font-bold num-badge rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none flex-shrink-0 text-white {{ $on ? 'bg-brand-600' : 'bg-gray-500' }}">{{ number_format($counts[$key]) }}</span>
            </a>
        @endforeach
    </x-scroll-tabs>
    {{-- ต้องตรวจวันที่โอน = ตัวเลขหลังเมนู (MenuCounts latefee) กด = เหลือเฉพาะบิลพวกนั้น กดอีกครั้ง = เอาออก · แดง = มีวันที่ไม่ตรงกับธนาคาร --}}
    @if($checkCount > 0)
        <a href="{{ route('late-fees.index', $query(['check' => $check ? '' : '1', 'tab' => $check ? 'verify' : '', 'month' => ''])) }}" @if($check) aria-current="true" @endif
           class="tap-target-y inline-flex items-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-semibold transition-colors {{ $checkUrgent
                ? ($check ? 'border-red-400 bg-red-100 text-red-900' : 'border-red-200 bg-red-50 text-red-800 hover:bg-red-100')
                : ($check ? 'border-amber-400 bg-amber-100 text-amber-900' : 'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100') }}">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            ต้องตรวจวันที่โอน
            <span class="num-badge leading-none inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full text-white text-[10px] font-bold tabular-nums {{ $checkUrgent ? 'bg-red-600' : 'bg-amber-500' }}">{{ number_format($checkCount) }}</span>
        </a>
    @else
        <span class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs font-semibold text-emerald-800"><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>ไม่มีวันที่โอนที่ต้องตรวจ</span>
    @endif
    @if($search !== '' || $check || $month !== '')
        <a href="{{ route('late-fees.index') }}" class="tap-target inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs text-red-600 hover:bg-red-50 font-semibold transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            ล้างตัวกรอง
        </a>
    @endif
</div>
@if($months->isNotEmpty())
    <div class="flex items-center gap-2 mb-2 min-w-0">
        <span class="text-xs font-semibold text-gray-500 flex-shrink-0">รอบเดือน</span>
        <x-scroll-tabs aria-label="รอบเดือน" class="min-w-0">
            @foreach(['' => 'ทุกเดือน'] + $months->keys()->mapWithKeys(fn ($ym) => [$ym => $monthShort($ym)])->all() as $ym => $label)
                @php $on = $month === (string) $ym; $n = $ym === '' ? $months->sum('n') : $months[$ym]['n']; @endphp
                <a href="{{ route('late-fees.index', $query(['month' => (string) $ym])) }}" @if($on) aria-current="true" @endif
                   class="flex-shrink-0 flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-lg transition-all whitespace-nowrap {{ $on ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
                    {{ $label }}
                    <span class="text-[10px] font-bold num-badge rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none flex-shrink-0 text-white {{ $on ? 'bg-brand-600' : 'bg-gray-500' }}">{{ number_format($n) }}</span>
                </a>
            @endforeach
        </x-scroll-tabs>
    </div>
@endif
<div class="mb-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
    <p class="min-w-0 flex-1 basis-64 text-xs leading-5 text-gray-600">
        @if($check)
            สลิปที่คุณแนบ วันที่โอนไม่ตรงกับที่ธนาคารยืนยัน หรือตรงกับวันที่แนบพอดี (อาจเป็นวันที่แนบ ไม่ใช่วันที่โอน) · เปิดสลิปแล้วแก้ หรือยืนยันว่าถูกต้อง
        @else
            {{ $tabNotes[$tab] }}
        @endif
    </p>
    {{-- ดูทุกเดือน = ไม่คิด / กลับมาคิดค่าปรับทั้งหมดได้ (ผู้ใช้ 2026-12-18: "ถ้าทุกเดือน ก็ต้องไม่คิดทั้งหมดได้") = ทุกบิลในแท็บนี้ทุกเดือนทุกหน้า ($bulkRows) --}}
    @if($pickable && $month === '')
        <button type="button" onclick="openLateFeeBulkAll(@js($bulkScope('ทุกเดือน')))"
                class="tap-target-y inline-flex items-center gap-1.5 flex-shrink-0 rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors whitespace-nowrap">
            {!! $bulkIcon !!}
            {{ $bulkVerb }}ทั้งหมด ({{ number_format($bulkRows->count()) }})
        </button>
    @endif
</div>

@if($paginator->total() === 0)
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <p class="text-gray-700 font-semibold text-sm">{{ $search !== '' ? ($isHistory ? 'ไม่พบใบที่ถอนตามคำค้นนี้' : 'ไม่พบบิลตามคำค้นนี้') : ($check ? 'ไม่มีวันที่โอนที่ต้องตรวจแล้ว' : ($isHistory ? 'ยังไม่มีใบค่าปรับที่ถอน' : 'ไม่มีบิลในสถานะนี้')) }}{{ $month !== '' ? ' ในรอบ '.$monthFull($month) : '' }}</p>
        @if($month !== '')
            <a href="{{ route('late-fees.index', $query(['month' => ''])) }}" class="tap-target inline-block mt-2 text-xs font-semibold text-brand-700 hover:text-brand-800">ดูทุกเดือน</a>
        @elseif($search !== '')<p class="text-gray-500 text-xs mt-1">ลองเปลี่ยนคำค้น หรือกดล้างตัวกรอง</p>@endif
    </div>
@elseif($isHistory)
    @include('late-fees.partials.history')
@else
    {{-- ช่องเลือก (lateFeePick ใน partials/waive-modal) ใช้ร่วมกันทั้งการ์ดมือถือและตาราง --}}
    <div @if($pickable) x-data="lateFeePick(@js($pageBulkIds))" @endif>
    @if($pickable && $pageBulkIds->isNotEmpty())
        <label class="lg:hidden tap-target-y mb-2 inline-flex items-center gap-2 px-1 text-xs font-semibold text-gray-600 cursor-pointer">
            <input type="checkbox" class="w-4 h-4 rounded accent-brand-600 cursor-pointer" :checked="allPage" x-on:change="togglePage($event.target.checked)">
            <span>เลือกทั้งหน้านี้ ({{ $pageBulkIds->count() }} บิล)</span>
        </label>
    @endif
    {{-- มือถือ: การ์ด --}}
    <div class="lg:hidden space-y-3">
        @foreach($paginator->items() as $r)
            @if($loop->first || $monthOf($paginator->items()[$loop->index - 1]) !== $monthOf($r))
                @include('late-fees.partials.month-head', ['ym' => $monthOf($r), 'table' => false])
            @endif
            @php $pick = $canPick($r); @endphp
            <div class="meter-card-in bg-white rounded-2xl shadow-sm border p-3.5 {{ $r['needs_check'] ? 'border-amber-300' : 'border-gray-100' }}" style="animation-delay: {{ min($loop->index, 11) * 40 }}ms"
                 @if($pick) :class="picked.includes('{{ $r['record']->id }}') && '!border-brand-400 ring-1 ring-brand-400'" @endif>
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0 flex items-start gap-2.5">
                        @if($pick)
                            <label class="tap-target flex h-5 items-center flex-shrink-0 translate-y-px cursor-pointer"><input type="checkbox" value="{{ $r['record']->id }}" x-model="picked" class="w-4 h-4 rounded accent-brand-600 cursor-pointer" aria-label="เลือก {{ $r['record']->getBillLabel() }} {{ $r['booking']->property->property_code }}"></label>
                        @endif
                        <div class="min-w-0">@include('late-fees.partials.who', ['r' => $r])</div>
                    </div>
                    <div class="text-right flex-shrink-0">@include('late-fees.partials.fee', ['r' => $r])</div>
                </div>
                <div class="mt-3 pt-3 border-t border-gray-100 grid grid-cols-2 gap-x-3 gap-y-2">
                    <div class="min-w-0">@include('late-fees.partials.bill', ['r' => $r])</div>
                    <div class="min-w-0">@include('late-fees.partials.slip', ['r' => $r])</div>
                </div>
                <div class="mt-3">@include('late-fees.partials.action', ['r' => $r, 'block' => true])</div>
            </div>
        @endforeach
    </div>

    {{-- จอใหญ่: ตาราง --}}
    <div class="relative hidden lg:block bg-white rounded-2xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full">
            <thead>
                <tr class="bg-gray-50/60">
                    @if($pickable)
                        <th scope="col" class="pl-4 pr-1 py-3 w-px align-middle">
                            @if($pageBulkIds->isNotEmpty())
                                <label class="tap-target flex items-center cursor-pointer"><input type="checkbox" class="w-4 h-4 rounded accent-brand-600 cursor-pointer" :checked="allPage" x-on:change="togglePage($event.target.checked)" aria-label="เลือกทุกบิลในหน้านี้"></label>
                            @endif
                        </th>
                    @endif
                    @foreach(['ทรัพย์ / ผู้เช่า', 'บิล', 'วันที่โอน', 'ค่าปรับ'] as $th)
                        <th scope="col" class="px-3 first:pl-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap {{ $th === 'ค่าปรับ' ? 'text-right' : 'text-left' }}">{{ $th }}</th>
                    @endforeach
                    <th scope="col" class="px-3 pr-4 py-3 w-px"><span class="sr-only">จัดการ</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($paginator->items() as $r)
                    @if($loop->first || $monthOf($paginator->items()[$loop->index - 1]) !== $monthOf($r))
                        @include('late-fees.partials.month-head', ['ym' => $monthOf($r), 'table' => true])
                    @endif
                    @php $pick = $canPick($r); @endphp
                    <tr class="meter-row-in border-t border-gray-100 align-top transition-colors {{ $r['needs_check'] ? 'bg-amber-50' : 'hover:bg-brand-50/30' }}" style="animation-delay: {{ min($loop->index, 11) * 40 }}ms"
                        @if($pick) :class="picked.includes('{{ $r['record']->id }}') && '!bg-brand-50'" @endif>
                        @if($pickable)
                            <td class="pl-4 pr-1 py-3 w-px">
                                @if($pick)
                                    <label class="tap-target flex h-5 items-center translate-y-px cursor-pointer"><input type="checkbox" value="{{ $r['record']->id }}" x-model="picked" class="w-4 h-4 rounded accent-brand-600 cursor-pointer" aria-label="เลือก {{ $r['record']->getBillLabel() }} {{ $r['booking']->property->property_code }}"></label>
                                @endif
                            </td>
                        @endif
                        <td class="{{ $pickable ? 'px-3' : 'pr-3 pl-4' }} py-3 max-w-xs">@include('late-fees.partials.who', ['r' => $r])</td>
                        <td class="px-3 py-3">@include('late-fees.partials.bill', ['r' => $r])</td>
                        <td class="px-3 py-3">@include('late-fees.partials.slip', ['r' => $r])</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap">@include('late-fees.partials.fee', ['r' => $r])</td>
                        <td class="px-3 pr-4 py-3 text-right">@include('late-fees.partials.action', ['r' => $r, 'block' => false])</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <x-pagination :paginator="$paginator" label="บิล" />

    @if($pickable)
        {{-- แถบบิลที่เลือก: ลอยเหนือแถบล่างมือถือ / มุมขวาล่างบนจอใหญ่ · ที่ว่างท้ายหน้าไม่ให้บังแถวสุดท้าย --}}
        <div x-show="picked.length" x-cloak class="h-20"></div>
        <div x-show="picked.length" x-cloak x-transition.opacity role="region" aria-label="บิลที่เลือก"
             class="fixed z-30 inset-x-3 bottom-[calc(76px+env(safe-area-inset-bottom,0px))] lg:inset-x-auto lg:right-6 lg:bottom-6 lg:w-[30rem] flex items-center gap-2 rounded-2xl border border-gray-200 bg-white px-3.5 py-2.5 shadow-xl">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold text-gray-900">เลือก <span x-text="picked.length"></span> บิล</p>
                <p class="text-xs text-gray-500 truncate">ค่าปรับโดยประมาณ <span x-text="money(total)"></span></p>
            </div>
            <button type="button" x-on:click="picked = []" class="tap-target flex-shrink-0 px-2.5 py-2 rounded-xl text-xs font-semibold text-gray-600 hover:bg-gray-100 transition-colors">ล้าง</button>
            <button type="button" x-on:click="openPicked()"
                    class="tap-target-y flex-shrink-0 inline-flex items-center gap-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition-colors">
                {!! $bulkIcon !!}
                {{ $bulkVerb }}
            </button>
        </div>
    @endif
    </div>
@endif

@if($editRows->isNotEmpty())
    @include('late-fees.partials.edit-modal', ['editRows' => $editRows])
@endif
@if($issueRows->isNotEmpty())
    @include('late-fees.partials.issue-modal', ['issueRows' => $issueRows])
@endif
@if($pickable)
    @include('late-fees.partials.waive-modal')
@endif
@if($withdrawRows->isNotEmpty())
    @include('late-fees.partials.withdraw-modal')
@endif
@endsection
