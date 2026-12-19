@extends('layouts.app')

@section('title', 'ประวัติแจ้งเตือนสลิป')
@section('breadcrumb', 'การแนบสลิปและการอนุมัติในบิลของทรัพย์ที่คุณดูแล')

@section('content')
{{-- ประวัติการแจ้งเตือนสลิป (SlipAlertController::history, ผู้ใช้ 2026-12-19) - เหตุการณ์ชุดเดียวกับป๊อปอัป (App\Helpers\SlipAlerts)
     ย้อนหลังตามช่วงที่เลือก แบ่งตามวัน ใหม่สุดก่อน · ทุกแถวบอกสถานะล่าสุดของบิล + ต้องทำอะไรต่อ + ลิงก์ไปบิลในหน้าการจอง
     อ่านอย่างเดียว --}}
@php
    use App\Helpers\SlipAlerts;
    use App\Helpers\ThaiDate;
    use App\Http\Controllers\SlipAlertController;
    use Carbon\Carbon;

    $defaultRange = SlipAlerts::HISTORY_DEFAULT;
    $query = fn (array $over = []) => array_filter(array_merge([
        'search' => $search,
        'tab' => $tab === 'all' ? '' : $tab,
        'range' => $range === $defaultRange ? '' : (string) $range,
    ], $over), fn ($v) => $v !== null && $v !== '');
    $rangeText = $range === 0 ? 'ทั้งหมดตั้งแต่เริ่มใช้ระบบ' : $range . ' วันล่าสุด';

    $tabNotes = [
        'all' => 'ทุกครั้งที่มีคนแนบสลิปและทุกครั้งที่บิลได้รับการอนุมัติ ใหม่สุดอยู่บน · สถานะในแต่ละแถวเป็นสถานะล่าสุดของบิล ณ ตอนนี้',
        'upload' => 'สลิปที่ผู้เช่า แอดมิน ตัวแทน หรือระบบจับคู่สลิปแนบในบิลของคุณ · สลิปที่คุณแนบเองไม่อยู่ในแท็บนี้ (แจ้งเมื่ออนุมัติแล้ว)',
        'approved' => 'บิลที่ทีมงานตรวจและอนุมัติแล้ว รวมบิลที่คุณแนบสลิปเอง · ไม่ต้องทำอะไรต่อ ยกเว้นบิลที่ยังชำระไม่ครบ',
        'pending' => 'สลิปที่แนบเข้ามาแล้ว ทีมงานยังไม่ได้ตรวจ · ไม่ต้องแนบซ้ำ รอทีมงานตรวจ',
        'rejected' => 'สลิปที่ไม่ผ่านการตรวจ · อ่านเหตุผลในแถว แล้วแจ้งผู้เช่าให้โอนหรือแนบสลิปใหม่ หรือกด "ดูบิล" เพื่อแนบใหม่เอง',
    ];

    // สถานะ → สีป้าย (เหมือนป๊อปอัป) + ความหมาย/ต้องทำอะไร (กล่องอธิบาย)
    $tone = [
        'approved' => 'bg-brand-50 text-brand-700 border-brand-200',
        'partial' => 'bg-orange-50 text-orange-700 border-orange-200',
        'pending' => 'bg-blue-50 text-blue-700 border-blue-200',
        'rejected' => 'bg-red-50 text-red-700 border-red-200',
    ];
    $legend = [
        ['approved', 'อนุมัติแล้ว', 'ทีมงานตรวจแล้ว ยอดเข้าระบบเรียบร้อย ไม่ต้องทำอะไร'],
        ['pending', 'ยังไม่อนุมัติ · รอทีมงานตรวจ', 'มีสลิปในบิลแล้ว ไม่ต้องแนบซ้ำ รอทีมงานตรวจ'],
        ['partial', 'อนุมัติแล้ว · ยังชำระไม่ครบ', 'ยอดที่โอนมาเข้าแล้ว แต่ยังไม่ครบบิล ติดตามผู้เช่าให้โอนส่วนที่เหลือ'],
        ['rejected', 'ไม่ผ่านการตรวจ', 'อ่านเหตุผลในแถว แจ้งผู้เช่าให้โอนหรือแนบใหม่ หรือแนบใหม่เองที่หน้าบิล'],
    ];

    $headline = function (array $a): string {
        if ($a['kind'] === 'approved') {
            return $a['state'] === 'partial' ? 'ยืนยันยอดที่โอนแล้ว (ยังชำระไม่ครบ)' : 'อนุมัติบิลแล้ว';
        }
        return match ($a['type'] ?? null) {
            'customer' => ! empty($a['line']) ? 'ผู้เช่าแนบสลิปทางไลน์' : 'ผู้เช่าแนบสลิป',
            'admin' => 'แอดมินแนบสลิปให้',
            'agent' => 'ตัวแทนแนบสลิปให้',
            'system' => 'ระบบจับคู่สลิปให้อัตโนมัติ',
            default => 'มีการแนบสลิป',
        };
    };
    $hint = function (array $a): array {
        if ($a['kind'] === 'approved') {
            return $a['state'] === 'partial'
                ? ['ยังมียอดค้าง ติดตามผู้เช่าให้โอนส่วนที่เหลือ', 'text-orange-700 font-semibold']
                : ['เรียบร้อย ไม่ต้องทำอะไร', 'text-gray-500'];
        }
        return match ($a['state']) {
            'approved' => ['ทีมงานอนุมัติแล้ว ไม่ต้องทำอะไร', 'text-gray-500'],
            'partial' => ['ยอดนี้เข้าแล้ว ยังชำระไม่ครบ ติดตามผู้เช่าให้โอนส่วนที่เหลือ', 'text-orange-700 font-semibold'],
            'rejected' => ['แจ้งผู้เช่าให้โอนหรือแนบสลิปใหม่ หรือแนบใหม่เองที่หน้าบิล', 'text-red-700 font-semibold'],
            default => ['มีสลิปแล้ว ไม่ต้องแนบซ้ำ รอทีมงานตรวจ', 'text-gray-500'],
        };
    };
    $details = function (array $a): array {
        if ($a['kind'] === 'approved') {
            return [
                'โดย' . $a['by'],
                ! empty($a['slip_by']) ? 'สลิปแนบโดย' . $a['slip_by'] . (! empty($a['slip_at']) ? ' ' . $a['slip_at'] : '') : null,
            ];
        }
        return [
            in_array($a['type'] ?? null, ['admin', 'agent'], true) ? 'โดย ' . $a['by'] : null,
            ($a['type'] ?? null) === 'system' ? 'จากสลิปที่ผู้เช่าแนบ' : null,
            ! empty($a['transfer']) ? 'วันที่โอน ' . $a['transfer'] : null,
            ! empty($a['declared']) ? 'ผู้เช่าแจ้งยอด ฿' . $a['declared'] : null,
            ! empty($a['files']) ? $a['files'] . ' ไฟล์' : null,
        ];
    };
    // ท่อนสั้นไม่ตัดกลางคำ ("วันที่ / โอน") · ท่อนยาว (ชื่อแอดมิน + เวลา) ตัดบรรทัดได้ ไม่ดันหน้ากว้างเกินจอมือถือ
    $parts = fn (array $list) => collect($list)->filter()
        ->map(fn ($t) => mb_strlen($t) <= 24 ? '<span class="whitespace-nowrap">' . e($t) . '</span>' : '<span class="break-words">' . e($t) . '</span>')
        ->implode(' · ');

    $today = now($tz)->toDateString();
    $yesterday = now($tz)->subDay()->toDateString();
    $filtered = $search !== '' || $tab !== 'all' || $range !== $defaultRange;

    $icons = [
        'upload' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>',
        'approved' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>',
    ];
@endphp

<x-ag-hero eyebrow="แจ้งเตือนสลิป" title="ประวัติการแจ้งเตือนสลิป"
           sub="ทุกครั้งที่มีคนแนบสลิปในบิลของทรัพย์ที่คุณดูแล และทุกครั้งที่ทีมงานอนุมัติ ดูย้อนหลังได้ทุกเมื่อ แม้กดรับทราบในป๊อปอัปไปแล้ว">
    <div class="mt-3 flex flex-wrap items-center gap-2">
        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold text-brand-900"
              style="background: var(--ag-hero-glass); border: 1px solid var(--ag-hero-glass-border)">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            ช่วงที่ดู: {{ $rangeText }}
        </span>
        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold text-brand-900"
              style="background: var(--ag-hero-glass); border: 1px solid var(--ag-hero-glass-border)">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            ข้อมูล ณ {{ ThaiDate::format(now($tz), 'H:i') }} น.
        </span>
    </div>
    <x-slot:stats class="grid-cols-2 sm:grid-cols-4">
        @foreach([[$stats['upload'], 'มีคนแนบสลิป (ครั้ง)'], [$stats['approved'], 'อนุมัติแล้ว (บิล)'], [$stats['pending'], 'รอทีมงานตรวจ'], [$stats['rejected'], 'ไม่ผ่านการตรวจ']] as $i => [$value, $label])
            <div class="text-center px-1 {{ $i % 2 ? 'border-l' : ($i ? 'sm:border-l' : '') }}" style="border-color: var(--ag-hero-line)">
                <p class="text-xl sm:text-2xl font-black tabular-nums leading-none {{ $i === 3 && $value > 0 ? 'text-red-700' : 'text-brand-950' }}">{{ number_format($value) }}</p>
                <p class="text-[12px] font-medium mt-1" style="color: var(--ag-hero-muted)">{{ $label }}</p>
            </div>
        @endforeach
    </x-slot:stats>
</x-ag-hero>

{{-- วิธีอ่าน: ความหมายของสถานะ + ป๊อปอัปทำงานอย่างไร (ตอบคำถามที่เคยต้องถามแอดมิน) --}}
<details class="group mb-4 rounded-2xl border border-gray-100 bg-white shadow-sm">
    <summary class="flex cursor-pointer list-none items-center gap-3 px-4 py-3 sm:px-5 [&::-webkit-details-marker]:hidden">
        <span class="w-9 h-9 flex-shrink-0 rounded-xl bg-gradient-to-br from-sky-400 to-sky-600 flex items-center justify-center shadow-sm">
            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        </span>
        <span class="min-w-0 flex-1">
            <span class="block text-sm font-bold text-gray-900">อ่านหน้านี้อย่างไร</span>
            <span class="block text-xs text-gray-500">ความหมายของแต่ละสถานะ ต้องทำอะไรต่อ และป๊อปอัปแจ้งเตือนทำงานอย่างไร</span>
        </span>
        <svg class="w-5 h-5 flex-shrink-0 text-gray-400 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
    </summary>
    <div class="grid gap-5 border-t border-gray-100 px-4 py-4 sm:px-5 lg:grid-cols-2">
        <div>
            <p class="text-xs font-bold text-gray-500 mb-2">สถานะของสลิป และต้องทำอะไรต่อ</p>
            <ul class="space-y-2.5">
                @foreach($legend as [$state, $label, $meaning])
                    <li class="flex flex-col sm:flex-row sm:items-start gap-1 sm:gap-3">
                        <span class="sm:w-52 flex-shrink-0"><span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-bold whitespace-nowrap {{ $tone[$state] }}">{{ $label }}</span></span>
                        <span class="text-sm leading-6 text-gray-700">{{ $meaning }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        <div>
            <p class="text-xs font-bold text-gray-500 mb-2">ป๊อปอัปแจ้งเตือนสลิป</p>
            <ul class="space-y-1.5 text-sm leading-6 text-gray-700 list-disc pl-5 marker:text-brand-500">
                <li>ขึ้นเองภายในประมาณ 15 วินาที ไม่ว่าจะเปิดหน้าไหนอยู่ เมื่อผู้เช่า (เว็บหรือไลน์) แอดมิน ตัวแทน หรือระบบจับคู่สลิป แนบสลิปในบิลของทรัพย์ที่คุณดูแล</li>
                <li>ขึ้นอีกครั้งเมื่อบิลได้รับการอนุมัติ รวมบิลที่คุณแนบสลิปเอง (ตอนคุณแนบเองไม่แจ้ง เพราะคุณรู้อยู่แล้ว)</li>
                <li>ปิดได้ด้วยปุ่ม "รับทราบ" เท่านั้น และรับทราบแยกตามเครื่อง: รับทราบในคอมแล้ว มือถือยังแจ้งจนกว่าจะกดรับทราบในมือถือ</li>
                <li>รับทราบไปแล้วก็ยังดูย้อนหลังได้ที่หน้านี้ กดปุ่ม <span class="font-semibold text-gray-900">ประวัติแจ้งเตือน</span> (รูปกระดิ่ง) บนแถบด้านบน</li>
            </ul>
        </div>
    </div>
</details>

<form method="GET" action="{{ route('slip-alerts.history') }}" class="flex items-center gap-1.5 mb-3 lg:max-w-xl">
    @if($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
    @if($range !== $defaultRange)<input type="hidden" name="range" value="{{ $range }}">@endif
    <div class="flex-1 min-w-0">
        <x-form.input name="search" :value="$search" placeholder="ค้นหารหัสทรัพย์ ชื่อทรัพย์ ผู้เช่า หรือบิล..." aria-label="ค้นหาการแจ้งเตือน" clearable />
    </div>
    <x-btn type="submit" variant="outline" class="h-[42px] !px-4 flex-shrink-0">ค้นหา</x-btn>
</form>

<div class="flex flex-wrap items-center gap-2 mb-2">
    <x-scroll-tabs aria-label="ประเภทการแจ้งเตือน">
        @foreach(SlipAlertController::TABS as $key => $label)
            @php $on = $tab === $key; @endphp
            <a href="{{ route('slip-alerts.history', $query(['tab' => $key === 'all' ? '' : $key, 'page' => null])) }}" @if($on) aria-current="true" @endif
               class="flex-shrink-0 flex items-center gap-1.5 px-3 sm:px-3.5 py-2 sm:py-2.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap {{ $on ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
                {{ $label }}
                <span class="text-[10px] font-bold num-badge rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none flex-shrink-0 text-white {{ $on ? ($key === 'rejected' && $counts[$key] ? 'bg-red-600' : 'bg-brand-600') : ($key === 'rejected' && $counts[$key] ? 'bg-red-400' : 'bg-gray-500') }}">{{ number_format($counts[$key]) }}</span>
            </a>
        @endforeach
    </x-scroll-tabs>
</div>
<div class="flex items-center gap-2 mb-2 min-w-0">
    <span class="text-xs font-semibold text-gray-500 flex-shrink-0">ช่วงเวลา</span>
    <x-scroll-tabs aria-label="ช่วงเวลา" class="min-w-0">
        @foreach(SlipAlerts::HISTORY_RANGES as $rangeDays => $label)
            @php $on = $range === $rangeDays; @endphp
            <a href="{{ route('slip-alerts.history', $query(['range' => $rangeDays === $defaultRange ? '' : (string) $rangeDays, 'page' => null])) }}" @if($on) aria-current="true" @endif
               class="flex-shrink-0 flex items-center px-3 py-2 text-xs font-semibold rounded-lg transition-all whitespace-nowrap {{ $on ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
                {{ $label }}
            </a>
        @endforeach
    </x-scroll-tabs>
    @if($filtered)
        <a href="{{ route('slip-alerts.history') }}" class="tap-target inline-flex flex-shrink-0 items-center gap-1 px-2.5 py-1 rounded-full text-xs text-red-600 hover:bg-red-50 font-semibold transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            ล้างตัวกรอง
        </a>
    @endif
</div>
<p class="mb-4 text-xs leading-5 text-gray-600">{{ $tabNotes[$tab] }}</p>

@if($paginator->total() === 0)
    <div class="rounded-2xl border border-gray-100 bg-white px-6 py-12 text-center shadow-sm">
        <span class="mx-auto mb-3 flex w-14 h-14 items-center justify-center rounded-2xl bg-gray-100 text-gray-400">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
        </span>
        <p class="text-base font-bold text-gray-800">
            {{ $search !== '' ? 'ไม่พบการแจ้งเตือนที่ตรงกับ "' . $search . '"' : 'ยังไม่มีการแจ้งเตือนในช่วงนี้' }}
        </p>
        <p class="mt-1 text-sm text-gray-500">
            @if($range !== 0)
                ลองเลือกช่วงเวลาที่ยาวขึ้น หรือดูทั้งหมดตั้งแต่เริ่มใช้ระบบ
            @else
                เมื่อมีคนแนบสลิปหรือทีมงานอนุมัติบิลของทรัพย์ที่คุณดูแล จะแสดงที่นี่
            @endif
        </p>
        @if($range !== 0)
            <a href="{{ route('slip-alerts.history', $query(['range' => '0', 'page' => null])) }}"
               class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-brand-700 transition-colors">
                ดูทั้งหมด
            </a>
        @endif
    </div>
@else
    @foreach($days as $day => $items)
        @php
            $d = Carbon::parse($day, $tz);
            $dayName = $day === $today ? 'วันนี้' : ($day === $yesterday ? 'เมื่อวาน' : null);
        @endphp
        <section class="mb-5" aria-label="{{ $dayName ?? ThaiDate::format($d, 'l j M Y') }}">
            <div class="flex items-baseline gap-2 mb-2 px-1">
                <h3 class="text-sm font-bold text-gray-900">{{ $dayName ?? ThaiDate::format($d, 'l j M y') }}</h3>
                @if($dayName)<span class="text-xs text-gray-500">{{ ThaiDate::format($d, 'l j M y') }}</span>@endif
                <span class="ml-auto text-xs font-semibold text-gray-500 tabular-nums">{{ number_format($dayTotals[$day] ?? $items->count()) }} รายการ</span>
            </div>
            <ul class="rounded-2xl border border-gray-100 bg-white shadow-sm divide-y divide-gray-100">
                @foreach($items as $a)
                    @php
                        $isOk = $a['kind'] === 'approved';
                        [$hintText, $hintClass] = $hint($a);
                        $time = Carbon::createFromTimestamp($a['ts'], $tz)->format('H:i');
                    @endphp
                    <li class="flex gap-3 px-4 py-3.5 sm:px-5">
                        <span class="mt-0.5 w-10 h-10 flex-shrink-0 rounded-xl flex items-center justify-center {{ $isOk ? 'bg-brand-50 text-brand-600' : 'bg-sky-50 text-sky-600' }}">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$isOk ? 'approved' : 'upload'] !!}</svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-sm font-bold leading-5 {{ $isOk ? 'text-brand-800' : 'text-gray-900' }}">{{ $headline($a) }}</p>
                                <span class="flex-shrink-0 text-xs leading-5 text-gray-500 tabular-nums">{{ $time }} น.</span>
                            </div>
                            <div class="mt-1 flex items-start gap-2">
                                @if($a['code'] !== '')
                                    {{-- ป้ายไทย + รหัส font-mono: ห้าม inline-flex items-center (สองฟอนต์ได้เส้นฐานต่างกัน รหัสห้อยต่ำ ~1px) ใช้ inline-block ให้อยู่บนเส้นฐานเดียวกัน, รหัส leading-none ไม่ดันบรรทัด, leading-4 + pt-0.5 = สูง 20px ตัวอักษรอยู่กลางกรอบ (วัดหมึกแล้ว) --}}
                                    <span class="flex-shrink-0 inline-block whitespace-nowrap rounded-md bg-brand-50 border border-brand-100 px-2 pt-0.5 text-xs leading-4 text-brand-800">รหัสทรัพย์ <span class="font-mono font-bold leading-none">{{ $a['code'] }}</span></span>
                                @endif
                                <p class="min-w-0 text-sm leading-5 text-gray-800 break-words">{{ $a['property'] }}</p>
                            </div>
                            <p class="mt-1 text-xs leading-5 text-gray-600">{!! $parts([$a['bill'] . ' · ฿' . $a['amount'], $a['tenant'] ? 'ผู้เช่า ' . $a['tenant'] : null]) !!}</p>
                            @if($line = $parts($details($a)))
                                <p class="text-xs leading-5 text-gray-500">{!! $line !!}</p>
                            @endif
                            @if(! empty($a['reason']))
                                <p class="mt-1.5 rounded-lg border border-red-100 bg-red-50 px-2.5 py-1.5 text-xs leading-5 text-red-800 break-words">
                                    <span class="font-bold">เหตุผลที่ไม่ผ่าน:</span> {{ $a['reason'] }}
                                </p>
                            @endif
                            <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1.5">
                                <span class="text-xs text-gray-500">สถานะตอนนี้</span>
                                <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-bold whitespace-nowrap {{ $tone[$a['state']] ?? $tone['pending'] }}">{{ $a['state_label'] }}</span>
                                <span class="text-xs {{ $hintClass }}">{{ $hintText }}</span>
                                <a href="{{ route('bookings.show', $a['booking']) }}#pay-{{ $a['record'] }}"
                                   class="tap-target-y ml-auto inline-flex flex-shrink-0 items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-semibold transition-colors {{ $a['state'] === 'rejected' && ! $isOk ? 'border-red-200 bg-white text-red-700 hover:bg-red-50' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' }}">
                                    ดูบิล
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                </a>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    <x-pagination :paginator="$paginator" label="รายการ" />
@endif
@endsection
