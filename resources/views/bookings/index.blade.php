@extends('layouts.app')

@section('title', 'การจอง')
@section('breadcrumb', 'การจองทั้งหมดของทรัพย์ที่คุณดูแล')

@section('content')
{{-- การจองทุกสถานะของทรัพย์ที่ดูแล ดูอย่างเดียว (BookingInfoController::index) --}}
@php
    use App\Helpers\ManagedAssets;
    use App\Helpers\PriceTerms;

    $tabs = ['all' => 'ทั้งหมด'] + array_map(fn ($t) => $t['label'], \App\Http\Controllers\BookingInfoController::TABS);
    $query = fn (array $change = []) => array_filter(array_merge(['search' => $search, 'tab' => $tab === 'all' ? '' : $tab, 'incomplete' => $incomplete ? '1' : '', 'need' => $need, 'todo' => $todoOnly ? '1' : ''], $change), fn ($v) => $v !== '');
    $link = fn (string $key) => route('bookings.index', $query(['tab' => $key === 'all' ? '' : $key]));

    // ชื่อเรื่องเมื่อกรอง ?need= (NextSteps) · เรื่องเงินในแถวอยู่ในช่องการชำระ (partials/pay) ช่องสถานะ = สถานะการจองอย่างเดียว
    $NS = \App\Helpers\NextSteps::class;
@endphp

<x-ag-hero eyebrow="ข้อมูลในความดูแล" title="การจองของทรัพย์ที่คุณดูแล" sub="ตรวจผู้เช่า วันที่สัญญา ค่าเช่า มัดจำ และการชำระเงินของทุกการจอง">
    <x-slot:stats class="grid-cols-4">
        @foreach([['ทั้งหมด', 'all'], ['เข้าใช้แล้ว', 'staying'], ['รอเข้าใช้', 'upcoming'], ['จบแล้ว', 'ended']] as [$label, $key])
            <div class="text-center" @if(! $loop->first) style="border-left:1px solid var(--ag-hero-line)" @endif>
                <p class="text-xl sm:text-2xl font-black text-brand-950 tabular-nums leading-none">{{ number_format($totals[$key]) }}</p>
                <p class="text-[12px] font-medium mt-1" style="color: var(--ag-hero-muted)">{{ $label }}</p>
            </div>
        @endforeach
    </x-slot:stats>
</x-ag-hero>

<x-readonly-note />

<form method="GET" action="{{ route('bookings.index') }}" class="flex items-center gap-1.5 mb-3 lg:max-w-xl">
    @if($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
    @if($incomplete)<input type="hidden" name="incomplete" value="1">@endif
    @if($todoOnly)<input type="hidden" name="todo" value="1">@endif
    <div class="flex-1 min-w-0">
        <x-form.input name="search" :value="$search" placeholder="ค้นหาเลขการจอง ผู้เช่า เบอร์โทร หรือทรัพย์..." aria-label="ค้นหาการจอง" clearable />
    </div>
    <x-btn type="submit" variant="outline" class="h-[42px] !px-4 flex-shrink-0">ค้นหา</x-btn>
</form>

<div class="flex items-center gap-2 flex-wrap mb-4">
    <x-scroll-tabs aria-label="สถานะการจอง">
        @foreach($tabs as $key => $label)
            <a href="{{ $link($key) }}" @if($tab === $key) aria-current="true" @endif
               class="flex-shrink-0 flex items-center gap-1.5 px-3 sm:px-3.5 py-2 sm:py-2.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap {{ $tab === $key ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-800' }}">
                {{ $label }}
                <span class="text-[10px] font-bold num-badge rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none flex-shrink-0 text-white {{ $tab === $key ? 'bg-brand-600' : 'bg-gray-500' }}">{{ number_format($counts[$key]) }}</span>
            </a>
        @endforeach
    </x-scroll-tabs>
    {{-- ต้องจัดการ = ตัวเลขหลังเมนู "การจอง" (MenuCounts::bookingTodo) กด = เหลือเฉพาะการจองพวกนั้น กดอีกครั้ง = เอาออก --}}
    @if($todoTotal > 0)
        <a href="{{ route('bookings.index', $query(['todo' => $todoOnly ? '' : '1'])) }}" @if($todoOnly) aria-current="true" @endif
           class="tap-target-y inline-flex items-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-semibold transition-colors {{ $todoOnly ? 'border-red-400 bg-red-100 text-red-900' : 'border-red-200 bg-red-50 text-red-800 hover:bg-red-100' }}">
            ต้องจัดการ
            <span class="num-badge leading-none inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold tabular-nums">{{ number_format($todoCount) }}</span>
        </a>
    @endif
    {{-- ข้อมูลยังไม่ครบ: กด = เหลือเฉพาะที่ข้อมูลยังไม่ครบ (กดอีกครั้ง = เอาออก) · ไม่มีที่ขาด = ชิปเขียว "ข้อมูลครบ" ให้เห็นว่าตรวจแล้ว --}}
    @if($missingTotal > 0)
        <a href="{{ route('bookings.index', $query(['incomplete' => $incomplete ? '' : '1'])) }}" @if($incomplete) aria-current="true" @endif
           class="tap-target-y inline-flex items-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-semibold transition-colors {{ $incomplete ? 'border-amber-400 bg-amber-100 text-amber-900' : 'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100' }}">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            ข้อมูลการจองยังไม่ครบ
            <span class="num-badge leading-none inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-amber-500 text-white text-[10px] font-bold tabular-nums">{{ number_format($incompleteCount) }}</span>
        </a>
    @else
        <span class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs font-semibold text-emerald-800"><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>ข้อมูลการจองครบ</span>
    @endif
    {{-- มาจากลิงก์บนหน้าหลัก (?need= เช่น ผู้เช่าค้างชำระ): บอกว่ากรองเรื่องอะไรอยู่ --}}
    @if($need !== '')
        <span class="inline-flex items-center gap-1.5 rounded-xl border border-brand-300 bg-brand-50 px-3 py-2.5 text-xs font-semibold text-brand-900">
            เฉพาะ: {{ $NS::briefLabel($need, $todo['counts'][$need] ?? []) }}
        </span>
    @endif
    @if($search !== '' || $tab !== 'all' || $incomplete || $todoOnly || $need !== '')
        <a href="{{ route('bookings.index') }}" class="tap-target inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs text-red-600 hover:bg-red-50 font-semibold transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            ล้างตัวกรอง
        </a>
    @endif
</div>
@if($todoOnly)
    <p class="-mt-1.5 mb-4 text-xs leading-5 text-gray-600">สัญญาใกล้หมดหรือหมดแล้ว มัดจำเลยกำหนด ข้อมูลไม่ครบ และยอดค้างชำระที่ไม่ได้อยู่ในหน้าแนบสลิป · บิลที่รอแนบสลิปดูที่เมนู <a href="{{ route('properties.index') }}" class="font-semibold text-brand-700 hover:underline">แนบสลิป</a></p>
@endif

@if($bookings->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <p class="text-gray-700 font-semibold text-sm">{{ $totals['all'] === 0 ? 'ยังไม่มีการจองของทรัพย์ที่คุณดูแล' : 'ไม่พบการจองตามตัวกรองนี้' }}</p>
        @if($totals['all'] > 0)<p class="text-gray-500 text-xs mt-1">ลองเปลี่ยนคำค้น หรือกดล้างตัวกรอง</p>@endif
    </div>
@else
    {{-- มือถือ: การ์ด --}}
    <div class="lg:hidden space-y-3">
        @foreach($bookings as $b)
            <a href="{{ route('bookings.show', $b->id) }}" class="meter-card-in block bg-white rounded-2xl shadow-sm border border-gray-100 p-3.5 hover:border-brand-300 transition-colors" style="animation-delay: {{ min($loop->index, 11) * 40 }}ms">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-gray-900">{{ ManagedAssets::tenantName($b) }}</p>
                        <p class="text-xs font-mono text-gray-500">{{ $b->booking_code }}</p>
                        @isset($missing[$b->id])<x-missing :label="'ข้อมูลยังไม่ระบุ '.$missing[$b->id].' ช่อง'" class="mt-1" />@endisset
                    </div>
                    @include('bookings.partials.status', ['b' => $b])
                </div>
                <p class="mt-2 text-[13px] text-gray-700 line-clamp-2">{{ $b->property ? ManagedAssets::propertyName($b->property) : '-' }}</p>
                <div class="mt-3 pt-3 border-t border-gray-100 grid grid-cols-2 gap-x-3 gap-y-2.5">
                    <div class="col-span-2 min-w-0">@include('bookings.partials.term', ['b' => $b])</div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-gray-900 tabular-nums">฿{{ PriceTerms::money($b->monthly_rent) }}<span class="text-xs font-medium text-gray-500">/เดือน</span></p>
                        @isset($rentUp[$b->id])<p class="text-xs font-semibold text-sky-800">{{ $rentUp[$b->id]['chip'] }}</p>@endisset
                        <p class="text-xs text-gray-500 tabular-nums">มัดจำ ฿{{ PriceTerms::money($b->deposit) }}</p>
                    </div>
                    <div class="min-w-0">@include('bookings.partials.pay', ['b' => $b, 'p' => $pay->get($b->id), 't' => $todo['bookings'][$b->id] ?? null])</div>
                </div>
            </a>
        @endforeach
    </div>

    {{-- จอใหญ่: ตาราง --}}
    <div class="relative hidden lg:block bg-white rounded-2xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full">
            <thead>
                <tr class="bg-gray-50/60">
                    @foreach(['การจอง', 'ทรัพย์', 'ระยะสัญญา', 'ค่าเช่า/เดือน', 'การชำระ', 'สถานะ'] as $th)
                        <th scope="col" class="px-3 first:pl-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap {{ $th === 'ค่าเช่า/เดือน' ? 'text-right' : 'text-left' }}">{{ $th }}</th>
                    @endforeach
                    <th scope="col" class="px-3 first:pl-4 py-3 w-px"><span class="sr-only">เปิดดูข้อมูล</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($bookings as $b)
                    <tr class="meter-row-in border-t border-gray-100 align-top hover:bg-brand-50/30 transition-colors" style="animation-delay: {{ min($loop->index, 11) * 40 }}ms">
                        <td class="px-3 first:pl-4 py-3">
                            <a href="{{ route('bookings.show', $b->id) }}" class="text-sm font-bold text-gray-900 hover:text-brand-700">{{ ManagedAssets::tenantName($b) }}</a>
                            <p class="text-xs font-mono text-gray-500 whitespace-nowrap">{{ $b->booking_code }}</p>
                            @isset($missing[$b->id])<x-missing :label="'ข้อมูลยังไม่ระบุ '.$missing[$b->id].' ช่อง'" class="mt-1" />@endisset
                        </td>
                        <td class="px-3 first:pl-4 py-3">
                            <div class="min-w-[8rem] max-w-[15rem]">
                                <p class="font-bold text-[13px] text-gray-900">{{ $b->property?->property_code }}</p>
                                <p class="text-xs text-gray-600 line-clamp-2" title="{{ $b->property?->title }}">{{ $b->property?->title }}</p>
                            </div>
                        </td>
                        <td class="px-3 first:pl-4 py-3">@include('bookings.partials.term', ['b' => $b])</td>
                        <td class="px-3 first:pl-4 py-3 text-right whitespace-nowrap">
                            <p class="text-sm font-bold text-gray-900 tabular-nums">฿{{ PriceTerms::money($b->monthly_rent) }}</p>
                            @isset($rentUp[$b->id])<p class="text-xs font-semibold text-sky-800" title="{{ $rentUp[$b->id]['text'] }}">{{ $rentUp[$b->id]['chip'] }}</p>@endisset
                            <p class="text-xs text-gray-500 tabular-nums">มัดจำ ฿{{ PriceTerms::money($b->deposit) }}</p>
                        </td>
                        <td class="px-3 first:pl-4 py-3 min-w-[9.5rem]">@include('bookings.partials.pay', ['b' => $b, 'p' => $pay->get($b->id), 't' => $todo['bookings'][$b->id] ?? null])</td>
                        <td class="px-3 first:pl-4 py-3">
                            @include('bookings.partials.status', ['b' => $b])
                        </td>
                        <td class="px-3 first:pl-4 py-3 whitespace-nowrap">
                            <a href="{{ route('bookings.show', $b->id) }}" aria-label="ดูข้อมูลการจอง {{ $b->booking_code }}" class="inline-flex items-center px-3 py-1.5 rounded-lg border border-brand-600 text-brand-700 text-xs font-semibold hover:bg-brand-50 transition-colors">ดูข้อมูล</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <x-pagination :paginator="$bookings" label="การจอง" />
@endif
@endsection
