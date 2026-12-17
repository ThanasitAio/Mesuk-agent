@extends('layouts.app')

@section('title', 'ทรัพย์')
@section('breadcrumb', 'ข้อมูลทรัพย์ทั้งหมดที่คุณดูแล')

@section('content')
{{-- ทรัพย์ทั้งหมดที่ดูแล ดูอย่างเดียว (PropertyInfoController::index) - ตัวกรองทำฝั่งเซิร์ฟเวอร์ ส่งฟอร์ม GET --}}
@php
    use App\Helpers\ManagedAssets;
    use App\Helpers\PriceTerms;

    $query = fn (array $change = []) => array_filter(array_merge($filters, ['status' => $status, 'incomplete' => $incomplete ? 1 : null, 'need' => $need], $change), fn ($v) => $v !== null && $v !== '');
    $pill = 'flex-shrink-0 flex items-center gap-1.5 px-3 sm:px-3.5 py-2 sm:py-2.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap ';
    $badge = 'text-[10px] font-bold num-badge rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none flex-shrink-0 text-white ';
    $bySlug = fn (string $slug) => (int) ($totals[$statuses->firstWhere('slug', $slug)?->id] ?? 0);
    // เลือกสถานะประกาศได้เมื่อมีมากกว่า 1 สถานะ (ปกติทุกหลัง = อนุมัติ)
    $showListing = $listings->count() > 1;

    // เรื่องที่ค้างในแถว (ประโยคเดียว x-need-chip) + ชื่อเรื่องเมื่อกรอง ?need= (NextSteps)
    $NS = \App\Helpers\NextSteps::class;
@endphp

<x-ag-hero eyebrow="ข้อมูลในความดูแล" title="ทรัพย์ที่คุณดูแล" sub="ตรวจข้อมูลทรัพย์ ราคา เจ้าของ มิเตอร์ และผู้เช่าปัจจุบันของทุกหลัง">
    <x-slot:stats class="grid-cols-4">
        @foreach([['ทั้งหมด', $total], ['ไม่ว่าง', $bySlug('unavailable')], ['จอง', $bySlug('booked')], ['ว่าง', $bySlug('available')]] as [$label, $n])
            <div class="text-center" @if(! $loop->first) style="border-left:1px solid var(--ag-hero-line)" @endif>
                <p class="text-xl sm:text-2xl font-black text-brand-950 tabular-nums leading-none">{{ number_format($n) }}</p>
                <p class="text-[12px] font-medium mt-1" style="color: var(--ag-hero-muted)">{{ $label }}</p>
            </div>
        @endforeach
    </x-slot:stats>
</x-ag-hero>

<x-readonly-note />

<form method="GET" action="{{ route('property-info.index') }}" id="propertyFilter" class="flex flex-col lg:flex-row gap-2.5 mb-3">
    @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    @if($incomplete)<input type="hidden" name="incomplete" value="1">@endif
    @if($need !== '')<input type="hidden" name="need" value="{{ $need }}">@endif
    <div class="flex items-center gap-1.5 flex-1 min-w-0">
        <div class="flex-1 min-w-0">
            <x-form.input name="search" :value="$filters['search'] ?? ''" placeholder="ค้นหารหัส ชื่อทรัพย์ หรือที่ตั้ง..." aria-label="ค้นหาทรัพย์" clearable />
        </div>
        <x-btn type="submit" variant="outline" class="h-[42px] !px-4 flex-shrink-0">ค้นหา</x-btn>
    </div>
    <div class="grid grid-cols-2 lg:flex gap-2.5">
        @if($groups->count() > 1)
            <div class="lg:w-56 {{ $types->count() > 1 ? '' : 'col-span-2' }}">
                <x-form.select name="group" data-autosubmit aria-label="กลุ่มทรัพย์">
                    <option value="">ทุกกลุ่มทรัพย์</option>
                    @foreach($groups as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['group'] ?? null) === $id)>{{ $name }}</option>
                    @endforeach
                </x-form.select>
            </div>
        @endif
        @if($types->count() > 1)
            <div class="lg:w-48 {{ $groups->count() > 1 ? '' : 'col-span-2' }}">
                <x-form.select name="type" data-autosubmit aria-label="ประเภททรัพย์">
                    <option value="">ทุกประเภท</option>
                    @foreach($types as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['type'] ?? null) === $id)>{{ $name }}</option>
                    @endforeach
                </x-form.select>
            </div>
        @endif
        @if($showListing)
            <div class="lg:w-48 col-span-2">
                <x-form.select name="listing" data-autosubmit aria-label="สถานะประกาศ">
                    <option value="">ประกาศทุกสถานะ</option>
                    @foreach(ManagedAssets::LISTING_STATUSES as $key => $l)
                        @continue(! isset($listings[$key]))
                        <option value="{{ $key }}" @selected(($filters['listing'] ?? null) === $key)>{{ $l['label'] }} ({{ $listings[$key] }})</option>
                    @endforeach
                </x-form.select>
            </div>
        @endif
    </div>
</form>

<div class="flex items-center gap-2 flex-wrap mb-4">
    <x-scroll-tabs aria-label="สถานะพื้นที่">
        <a href="{{ route('property-info.index', $query(['status' => null])) }}" @if(! $status) aria-current="true" @endif
           class="{{ $pill }}{{ ! $status ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
            ทั้งหมด <span class="{{ $badge }}{{ ! $status ? 'bg-brand-600' : 'bg-gray-500' }}">{{ number_format($statusCounts->sum()) }}</span>
        </a>
        @foreach($statuses as $ps)
            @continue(! ($statusCounts[$ps->id] ?? 0) && $status !== $ps->id)
            @php $c = ManagedAssets::statusColors($ps); $on = $status === $ps->id; @endphp
            <a href="{{ route('property-info.index', $query(['status' => $ps->id])) }}" @if($on) aria-current="true" @endif
               class="{{ $pill }}{{ $on ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
                <span class="w-1.5 h-1.5 rounded-full flex-shrink-0" style="background: {{ $c['dot'] }};"></span>{{ $ps->name }}
                <span class="{{ $badge }}" style="background: {{ $c['ink'] }};">{{ number_format($statusCounts[$ps->id] ?? 0) }}</span>
            </a>
        @endforeach
    </x-scroll-tabs>
    {{-- ข้อมูลยังไม่ครบ: กด = เหลือเฉพาะที่ข้อมูลยังไม่ครบ (กดอีกครั้ง = เอาออก) · ไม่มีที่ขาด = ชิปเขียว "ข้อมูลครบ" ให้เห็นว่าตรวจแล้ว --}}
    {{-- ตัวเลขบนปุ่มนับตามตัวกรองที่เปิดอยู่: เปิดกลุ่มที่ไม่ตรวจ (เก็บถาวร/โครงการในอนาคต) แล้วได้ 0 = ไม่แสดงปุ่มส้มที่เตือนเรื่องที่ไม่มี (เว้นแต่กดกรองค้างไว้ ต้องมีปุ่มให้เอาออก) --}}
    @if($missingTotal > 0 && ($incompleteCount > 0 || $incomplete))
        <a href="{{ route('property-info.index', $query(['incomplete' => $incomplete ? null : 1])) }}" @if($incomplete) aria-current="true" @endif
           class="tap-target-y inline-flex items-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-semibold transition-colors {{ $incomplete ? 'border-amber-400 bg-amber-100 text-amber-900' : 'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100' }}">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            ข้อมูลทรัพย์ยังไม่ครบ
            <span class="num-badge leading-none inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-amber-500 text-white text-[10px] font-bold tabular-nums">{{ number_format($incompleteCount) }}</span>
        </a>
    @else
        <span class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs font-semibold text-emerald-800"><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>ข้อมูลทรัพย์ครบ</span>
    @endif
    {{-- ว่างแต่ไม่ได้ประกาศ: นับรวมในตัวเลขหลังเมนู "ทรัพย์" (MenuCounts) คู่กับข้อมูลยังไม่ครบ --}}
    @if($unlisted->isNotEmpty())
        <a href="{{ route('property-info.index', $query(['need' => $need === 'unlisted' ? null : 'unlisted'])) }}" @if($need === 'unlisted') aria-current="true" @endif
           class="tap-target-y inline-flex items-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-semibold transition-colors {{ $need === 'unlisted' ? 'border-indigo-400 bg-indigo-100 text-indigo-900' : 'border-indigo-200 bg-indigo-50 text-indigo-800 hover:bg-indigo-100' }}">
            ว่างแต่ไม่ได้ประกาศ
            <span class="num-badge leading-none inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-indigo-600 text-white text-[10px] font-bold tabular-nums">{{ number_format($unlisted->count()) }}</span>
        </a>
    @endif
    {{-- มาจากลิงก์บนหน้าหลัก (?need= เช่น ผู้เช่าค้างชำระ): บอกว่ากรองเรื่องอะไรอยู่ --}}
    @if($need !== '' && $need !== 'unlisted')
        <span class="inline-flex items-center gap-1.5 rounded-xl border border-brand-300 bg-brand-50 px-3 py-2.5 text-xs font-semibold text-brand-900">
            เฉพาะ: {{ $NS::briefLabel($need, $todo['counts'][$need] ?? []) }}
        </span>
    @endif
    @if($filters || $status || $incomplete || $need !== '')
        <a href="{{ route('property-info.index') }}" class="tap-target inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs text-red-600 hover:bg-red-50 font-semibold transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            ล้างตัวกรอง
        </a>
    @endif
</div>

@if($properties->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <p class="text-gray-700 font-semibold text-sm">{{ $total === 0 ? 'ยังไม่มีทรัพย์ที่คุณดูแล' : 'ไม่พบทรัพย์ตามตัวกรองนี้' }}</p>
        <p class="text-gray-500 text-xs mt-1">{{ $total === 0 ? 'ถ้าควรมีทรัพย์ในความดูแล ให้แจ้งแอดมินตรวจช่องผู้บริหารโครงการของทรัพย์' : 'ลองเปลี่ยนคำค้น หรือกดล้างตัวกรอง' }}</p>
    </div>
@else
    @php
        // ราคา +3% ที่หน้าเว็บแสดงอยู่ (RentIncrease::webPrices) - ไอคอนเดียวกับป้ายค่าเช่าขึ้นในหน้าอื่น
        $rentUpIcon = '<svg class="w-3 h-3 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8M21 7v6M21 7h-6"/></svg>';
        $rows = $properties->getCollection()->map(function ($p) use ($current, $areas, $missing, $byProperty, $vacantSince, $NS, $webPrices) {
            // เก็บถาวร / โครงการในอนาคต = ไม่แสดงผู้เช่าปัจจุบัน (ManagedAssets::hidesTenant) · สองกลุ่มนี้ไม่มี "ข้อมูลยังไม่ระบุ" ด้วย ($missing ว่างจาก missingFields)
            $hideTenant = ManagedAssets::hidesTenant($p);
            $b = $hideTenant ? null : ($current[$p->id] ?? null);

            return (object) [
                'hideTenant' => $hideTenant,
                'p' => $p,
                'web' => $webPrices[$p->id] ?? null,
                'b' => $b,
                'url' => route('property-info.show', $p->id),
                'img' => ManagedAssets::mediaUrl($p->primaryImageMedia?->file_path),
                'kind' => implode(' · ', array_filter([$p->propertyType?->name_th, $areas[$p->id]])),
                'place' => implode(', ', array_filter([$p->subdistrict, $p->district, $p->province])),
                'owner' => $p->subleaseOwner ?? $p->owner,
                'listing' => $p->status !== 'published' ? (ManagedAssets::LISTING_STATUSES[$p->status] ?? null) : null,
                'left' => $b ? ManagedAssets::countdown($b) : null,
                'missing' => count($missing[$p->id] ?? []),
                // พื้นที่ขึ้นว่าว่างทั้งที่ยังมีผู้เช่าเดิม = แอดมินเปิดหาผู้เช่าใหม่แล้ว
                'released' => $b && $b->area_released_at !== null,
                // ตาใคร: เรื่องที่ควรทำก่อนของทรัพย์นี้ (ทุกการจอง + ว่างแต่ไม่ได้ประกาศ)
                'todo' => isset($byProperty[$p->id]) ? $NS::rowLabel($byProperty[$p->id]) : null,
                // ว่างมานานเท่าไร (ไม่มีผู้เช่า/ผู้จอง)
                'vacant' => ! $hideTenant && ! $b && ($vacantSince[$p->id] ?? null) ? \App\Helpers\ExpiringContracts::monthsDaysBetween($vacantSince[$p->id]->copy()->startOfDay(), today()) : null,
            ];
        });
    @endphp

    {{-- มือถือ: การ์ด --}}
    <div class="lg:hidden space-y-3">
        @foreach($rows as $row)
            <a href="{{ $row->url }}" class="meter-card-in block bg-white rounded-2xl shadow-sm border border-gray-100 p-3.5 hover:border-brand-300 transition-colors" style="animation-delay: {{ min($loop->index, 11) * 40 }}ms">
                <div class="flex gap-3">
                    @include('property-info.partials.thumb', ['img' => $row->img, 'size' => 'w-20 h-20'])
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-bold text-sm text-gray-900">{{ $row->p->property_code ?: 'ไม่มีรหัส' }}</p>
                            @include('property-info.partials.area-status', ['ps' => $row->p->propertyStatus])
                        </div>
                        <p class="text-[13px] font-medium text-gray-700 line-clamp-2">{{ $row->p->title }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $row->kind ?: '-' }}</p>
                        @if($row->listing)
                            <span class="mt-1 inline-flex text-[12px] font-semibold px-2 py-0.5 rounded-full border {{ $row->listing['cls'] }}">ประกาศ: {{ $row->listing['label'] }}</span>
                        @endif
                        @if($row->missing)<x-missing :label="'ข้อมูลยังไม่ระบุ '.$row->missing.' ช่อง'" class="mt-1" />@endif
                    </div>
                </div>
                <dl class="mt-3 pt-3 border-t border-gray-100 grid grid-cols-2 gap-x-3 gap-y-2 text-xs">
                    <div class="min-w-0"><dt class="text-gray-500">ค่าเช่า</dt>
                        @if($row->web)
                            {{-- ราคาเดิมขีดฆ่า → ราคาบนเว็บ ให้เห็นว่าขึ้นจากเท่าไร --}}
                            <dd class="text-sm font-bold text-gray-900 tabular-nums"><span class="text-xs font-semibold text-gray-500 line-through">฿{{ PriceTerms::money($row->web['old']) }}</span> <span class="text-xs font-medium text-gray-400" aria-hidden="true">→</span> ฿{{ PriceTerms::money($row->web['new']) }}<span class="text-xs font-medium text-gray-500">/เดือน</span>
                                <span class="flex items-center gap-0.5 text-[12px] font-bold text-sky-700">{!! $rentUpIcon !!}+{{ $row->web['pct_text'] }} ยังไม่ต่อสัญญา</span></dd>
                        @else
                            <dd class="text-sm font-bold text-gray-900">฿{{ PriceTerms::money($row->p->price_per_month) }}<span class="text-xs font-medium text-gray-500">/เดือน</span></dd>
                        @endif
                    </div>
                    <div class="min-w-0"><dt class="text-gray-500">ที่ตั้ง</dt><dd class="font-semibold text-gray-700">{{ $row->place ?: 'ยังไม่ระบุ' }}</dd></div>
                    <div class="min-w-0"><dt class="text-gray-500">ผู้เช่าปัจจุบัน</dt><dd class="font-semibold text-gray-700">{{ $row->hideTenant ? '-' : ($row->b ? ManagedAssets::tenantName($row->b) : 'ไม่มีผู้เช่า') }}@if($row->released)<span class="block font-medium text-gray-500">เปิดหาผู้เช่าใหม่แล้ว</span>@endif @if($row->vacant)<span class="block font-medium text-gray-500">ว่างมา {{ $row->vacant }}</span>@endif</dd></div>
                    <div class="min-w-0"><dt class="text-gray-500">สิ้นสุดสัญญา</dt><dd class="font-semibold text-gray-700">{{ $row->b ? \App\Helpers\ThaiDate::format($row->b->check_out, 'j M Y') : '-' }}@if($row->left)<span class="block {{ $row->left['ended'] ? 'text-red-700' : 'text-gray-900' }}">{{ $row->left['label'] }}</span>@endif</dd></div>
                </dl>
                @if($row->todo)
                    <div class="mt-3 pt-2.5 border-t border-gray-100"><x-need-chip :need="$row->todo['need']" :text="$row->todo['text']" /></div>
                @endif
            </a>
        @endforeach
    </div>

    {{-- จอใหญ่: ตาราง --}}
    <div class="relative hidden lg:block bg-white rounded-2xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full">
            <thead>
                <tr class="bg-gray-50/60">
                    @foreach(['ทรัพย์', 'ค่าเช่า/เดือน', 'สถานะพื้นที่', 'ผู้เช่าปัจจุบัน', 'เจ้าของทรัพย์'] as $th)
                        <th scope="col" class="px-3 first:pl-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap {{ $th === 'ค่าเช่า/เดือน' ? 'text-right' : 'text-left' }}">{{ $th }}</th>
                    @endforeach
                    <th scope="col" class="px-3 first:pl-4 py-3 w-px"><span class="sr-only">เปิดดูข้อมูล</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    <tr class="meter-row-in border-t border-gray-100 align-top hover:bg-brand-50/30 transition-colors" style="animation-delay: {{ min($loop->index, 11) * 40 }}ms">
                        <td class="px-3 first:pl-4 py-3">
                            <div class="flex gap-3">
                                @include('property-info.partials.thumb', ['img' => $row->img, 'size' => 'w-14 h-14'])
                                <div class="min-w-[12rem] max-w-[22rem]">
                                    <a href="{{ $row->url }}" class="font-bold text-sm text-gray-900 hover:text-brand-700">{{ $row->p->property_code ?: 'ไม่มีรหัส' }}</a>
                                    <p class="text-[13px] text-gray-700 line-clamp-2" title="{{ $row->p->title }}">{{ $row->p->title }}</p>
                                    <p class="text-xs text-gray-500 mt-0.5">{{ $row->kind ?: '-' }}</p>
                                    <p class="text-xs text-gray-500">{{ $row->place ?: 'ไม่มีที่ตั้งในระบบ' }}</p>
                                    @if($row->missing)<x-missing :label="'ข้อมูลยังไม่ระบุ '.$row->missing.' ช่อง'" class="mt-1" />@endif
                                </div>
                            </div>
                        </td>
                        <td class="px-3 first:pl-4 py-3 text-right whitespace-nowrap">
                            @if($row->web)
                                {{-- = ราคาบนการ์ดทรัพย์ของหน้าเว็บ: สัญญาผู้เช่าเหลือไม่ถึง 2 เดือน ยังไม่มีใครจองรอบถัดไป --}}
                                <p class="text-sm font-bold text-gray-900 tabular-nums"><span class="text-xs font-semibold text-gray-500 line-through">฿{{ PriceTerms::money($row->web['old']) }}</span> <span class="text-xs font-medium text-gray-400" aria-hidden="true">→</span> ฿{{ PriceTerms::money($row->web['new']) }}</p>
                                <p class="inline-flex items-center gap-0.5 text-[12px] font-bold text-sky-700" title="{{ $row->web['text'] }}">{!! $rentUpIcon !!}+{{ $row->web['pct_text'] }} ยังไม่ต่อสัญญา</p>
                                <p class="text-xs text-gray-500 tabular-nums">มัดจำ ฿{{ PriceTerms::money($row->web['new_deposit']) }}</p>
                            @else
                                <p class="text-sm font-bold text-gray-900 tabular-nums">฿{{ PriceTerms::money($row->p->price_per_month) }}</p>
                                <p class="text-xs text-gray-500 tabular-nums">มัดจำ ฿{{ PriceTerms::money(PriceTerms::deposit($row->p)) }}</p>
                            @endif
                        </td>
                        <td class="px-3 first:pl-4 py-3">
                            @include('property-info.partials.area-status', ['ps' => $row->p->propertyStatus])
                            @if($row->listing)
                                <span class="mt-1 flex w-fit text-[12px] font-semibold px-2 py-0.5 rounded-full border whitespace-nowrap {{ $row->listing['cls'] }}">ประกาศ: {{ $row->listing['label'] }}</span>
                            @endif
                        </td>
                        <td class="px-3 first:pl-4 py-3 min-w-[12rem]">
                            @if($row->b)
                                <p class="text-sm font-semibold text-gray-800">{{ ManagedAssets::tenantName($row->b) }}</p>
                                <p class="text-xs text-gray-500">ถึง {{ \App\Helpers\ThaiDate::format($row->b->check_out, 'j M Y') }}</p>
                                @if($row->left)<p class="text-xs font-semibold {{ $row->left['ended'] ? 'text-red-700' : 'text-gray-900' }}">{{ $row->left['label'] }}</p>@endif
                                @if($row->released)<p class="text-xs text-gray-500">เปิดหาผู้เช่าใหม่แล้ว</p>@endif
                            @elseif($row->hideTenant)
                                <p class="text-xs text-gray-500">-</p>
                            @else
                                <p class="text-xs text-gray-500">ไม่มีผู้เช่า{{ $row->vacant ? ' · ว่างมา '.$row->vacant : '' }}</p>
                            @endif
                            @if($row->todo)
                                {{-- flex: ไม่ให้ช่องรับความสูงบรรทัด 24px ของ td มาเพิ่มช่องว่างเหนือประโยค --}}
                                <div class="mt-1 flex"><x-need-chip :need="$row->todo['need']" :text="$row->todo['text']" /></div>
                            @endif
                        </td>
                        <td class="px-3 first:pl-4 py-3 text-[13px] text-gray-700 min-w-[8rem]">{{ $row->owner ? ManagedAssets::personName($row->owner) : 'ยังไม่ระบุ' }}</td>
                        <td class="px-3 first:pl-4 py-3 whitespace-nowrap">
                            <a href="{{ $row->url }}" aria-label="ดูข้อมูลทรัพย์ {{ $row->p->property_code }}" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-brand-600 text-brand-700 text-xs font-semibold hover:bg-brand-50 transition-colors">ดูข้อมูล</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <x-pagination :paginator="$properties" label="ทรัพย์" />
@endif
@endsection

@push('scripts')
<script>
    // เลือกกลุ่มทรัพย์/ประเภท/สถานะประกาศแล้วกรองทันที ไม่ต้องกดปุ่ม
    // x-form.select (ช่องค้นหาได้) ส่ง change จากช่องซ่อนตอนเลือก/ล้าง - ช่องพิมพ์เองไม่นับ (พิมพ์แล้วออกจากช่อง = ไม่ได้เลือก)
    document.querySelectorAll('#propertyFilter [data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function (e) {
            if (e.target.type === 'hidden') e.target.form.submit();
        });
    });
</script>
@endpush
