{{-- สัญญาใกล้หมด 3 เดือน (App\Helpers\ExpiringContracts) - กติกาเดียวกับรายการ "สัญญาใกล้หมด (2 เดือน)" ของแอดมิน happyest
     แต่แจ้งผู้บริหารโครงการ 3 เดือน: เดือนแรกติดต่อผู้เช่าเรื่องต่อสัญญา อีก 2 เดือนแอดมินทำการตลาด (ผู้ใช้ 2026-11-30: ต้องเด่น)
     แถวที่ยังไม่ต่อสัญญาขึ้นก่อน (เรียงวันสิ้นสุดใกล้สุด) · ต่อแล้ว/มีผู้เช่าใหม่ยืนยันแล้ว = จางลงอยู่ท้าย · เกิน 6 แถว = ปุ่มดูทั้งหมด --}}
@php
    $hourglass = '<path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/><path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/>';
    $expRows = collect($expiring['rows'])->sortBy(fn ($r) => [$r['needs_talk'] ? 0 : 1, $r['end']->timestamp, $r['id']])->values();
    $expShow = 6;
    $tiles = [
        'early'  => ['range' => '2-3 เดือน', 'hint' => 'ติดต่อผู้เช่าเรื่องต่อสัญญา', 'hintShort' => 'ติดต่อผู้เช่า', 'box' => 'bg-white/80 border-brand-200', 'num' => 'text-brand-700', 'dot' => 'bg-brand-500'],
        'admin'  => ['range' => '1-2 เดือน', 'hint' => 'แอดมินทำการตลาด',          'hintShort' => 'การตลาด', 'box' => 'bg-white/80 border-amber-200', 'num' => 'text-amber-700', 'dot' => 'bg-amber-500'],
        'urgent' => ['range' => '30 วัน', 'hint' => 'แอดมินทำการตลาด · ด่วน', 'hintShort' => 'ด่วน',    'box' => 'bg-white/80 border-red-200',   'num' => 'text-red-600',   'dot' => 'bg-red-500'],
    ];
    $dayBox = [
        'urgent' => 'bg-gradient-to-br from-red-500 to-rose-600 text-white shadow-md shadow-red-200',
        'admin'  => 'bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-md shadow-amber-200',
        'early'  => 'bg-brand-50 text-brand-800 border border-brand-200',
    ];
    $leftChip = [
        'urgent' => 'bg-red-50 text-red-700',
        'admin'  => 'bg-amber-50 text-amber-800',
        'early'  => 'bg-brand-50 text-brand-800',
    ];
    $toneChip = [
        'success' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
        'info'    => 'bg-sky-50 text-sky-700 border-sky-200',
    ];
@endphp

@if($expiring['total'] === 0)
<div id="expiring-contracts" class="scroll-mt-20 bg-white rounded-2xl shadow-sm border border-gray-100 px-4 sm:px-5 py-3.5 mb-5 flex items-center gap-3">
    <div class="w-9 h-9 rounded-xl bg-emerald-50 flex items-center justify-center flex-shrink-0">
        <svg class="w-5 h-5 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $hourglass !!}</svg>
    </div>
    <div class="min-w-0">
        <p class="text-sm font-bold text-gray-800">สัญญาใกล้หมด · {{ \App\Helpers\ExpiringContracts::WITHIN_MONTHS }} เดือนข้างหน้า</p>
        <p class="text-xs text-gray-500 mt-0.5">ไม่มีสัญญาที่จะหมดใน {{ \App\Helpers\ExpiringContracts::WITHIN_MONTHS }} เดือนข้างหน้า</p>
    </div>
</div>
@else
<section id="expiring-contracts" aria-labelledby="expiring-title"
         class="scroll-mt-20 relative bg-white rounded-2xl shadow-md shadow-amber-100 border-2 {{ $expiring['urgent'] > 0 ? 'border-red-200' : 'border-amber-200' }} overflow-hidden mb-5">

    {{-- หัวการ์ด: ตัวเลขใหญ่ = ยังไม่ต่อสัญญา --}}
    <div class="relative bg-gradient-to-br from-amber-50 via-orange-50 to-white px-4 sm:px-5 pt-4 pb-4 border-b border-amber-100">
        <div class="pointer-events-none absolute -top-10 -right-10 w-36 h-36 rounded-full bg-orange-100 opacity-60"></div>
        <div class="relative flex items-start gap-3">
            <div class="w-11 h-11 sm:w-12 sm:h-12 flex-shrink-0 rounded-xl bg-orange-500 bg-gradient-to-br from-amber-400 to-orange-600
                        flex items-center justify-center shadow-md shadow-orange-200">
                <svg class="w-6 h-6 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $hourglass !!}</svg>
            </div>
            <div class="min-w-0 flex-1">
                <h3 id="expiring-title" class="text-base sm:text-lg font-black text-gray-900 leading-snug">
                    สัญญาใกล้หมด<span class="hidden sm:inline"> · {{ \App\Helpers\ExpiringContracts::WITHIN_MONTHS }} เดือนข้างหน้า</span>
                </h3>
                <p class="text-xs sm:text-sm text-amber-900/80 mt-0.5 leading-relaxed">
                    {{-- แจ้งล่วงหน้า 3 เดือน: เดือนแรก = ผู้บริหารโครงการติดต่อผู้เช่าเรื่องต่อสัญญา · 2 เดือนสุดท้าย = แอดมินทำการตลาด (ผู้ใช้ 2026-11-30) --}}
                    <span class="sm:hidden"><span class="block whitespace-nowrap">เดือนแรก ติดต่อผู้เช่า</span><span class="block whitespace-nowrap">อีก 2 เดือน แอดมินทำการตลาด</span></span>
                    <span class="hidden sm:inline">เดือนแรกติดต่อผู้เช่าเรื่องต่อสัญญา · อีก 2 เดือนแอดมินทำการตลาด</span>
                </p>
            </div>
            <div class="flex-shrink-0 text-right">
                <p class="text-3xl sm:text-4xl font-black tabular-nums leading-none {{ $expiring['urgent'] > 0 ? 'text-red-600' : 'text-orange-600' }}">{{ number_format($expiring['needs_talk']) }}</p>
                <p class="text-xs font-bold text-amber-900 mt-1 whitespace-nowrap">ยังไม่ต่อสัญญา</p>
            </div>
        </div>

        {{-- ช่วงเวลา: เหลือ 2-3 เดือน (ผู้บริหารโครงการติดต่อผู้เช่า) → 1-2 เดือน (แอดมินทำการตลาด) → 30 วัน (ทำการตลาด · ด่วน) --}}
        <div class="relative mt-4 grid grid-cols-3 gap-2">
            @foreach($tiles as $key => $t)
                <div class="rounded-xl border {{ $t['box'] }} px-2.5 py-2 min-w-0">
                    <p class="text-[12px] font-semibold text-gray-600 truncate">
                        <span class="inline-block align-middle w-1.5 h-1.5 rounded-full mr-1 {{ $t['dot'] }}"></span>@if($key === 'urgent')<span class="sm:hidden">≤ </span><span class="hidden sm:inline">ไม่เกิน </span>@else<span class="hidden sm:inline">เหลือ </span>@endif{{ $t['range'] }}
                    </p>
                    <p class="mt-1 flex items-baseline gap-1">
                        <span class="text-xl font-black tabular-nums leading-none {{ $expiring['buckets'][$key] > 0 ? $t['num'] : 'text-gray-300' }}">{{ $expiring['buckets'][$key] }}</span>
                        <span class="text-[12px] text-gray-500">สัญญา</span>
                    </p>
                    <p class="text-[12px] text-gray-500 pt-[0.4em] mt-[calc(0.125rem_-_0.4em)] truncate"><span class="sm:hidden">{{ $t['hintShort'] }}</span><span class="hidden sm:inline">{{ $t['hint'] }}</span></p>
                </div>
            @endforeach
        </div>

        {{-- ค่าเช่าที่จะหายถ้าไม่ต่อ (สัญญาที่ยังไม่ต่อ) · ผู้เช่าที่ค้างชำระ · ต่อแล้วกี่สัญญา --}}
        <div class="relative mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-xl bg-white/80 border border-amber-100 px-3 py-2.5">
            @if($expiring['rent_at_stake'] > 0)
                <p class="flex items-baseline gap-1.5 text-xs text-gray-600">
                    ค่าเช่าที่ต้องรักษาไว้
                    <span class="text-base sm:text-lg font-black text-gray-900 tabular-nums leading-none">{{ number_format($expiring['rent_at_stake']) }}</span>
                    บาท/เดือน
                </p>
            @endif
            @if($expiring['overdue_contracts'] > 0)
                <p class="inline-flex items-center gap-1.5 text-xs font-semibold text-red-700">
                    <span class="w-1.5 h-1.5 rounded-full bg-red-500 flex-shrink-0"></span>
                    ผู้เช่าค้างชำระ {{ number_format($expiring['overdue_contracts']) }} สัญญา
                </p>
            @endif
            @if($expiring['handled'] > 0)
                <p class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 flex-shrink-0"></span>
                    ต่อแล้ว {{ number_format($expiring['handled']) }} จาก {{ number_format($expiring['total']) }} สัญญา
                </p>
            @endif
        </div>
    </div>

    {{-- รายการสัญญา --}}
    <ol class="divide-y divide-gray-100" id="expiring-list">
        @foreach($expRows as $i => $r)
            @php
                $handled = ! $r['needs_talk'];
                $propLabel = trim(($r['property_code'] !== '' ? $r['property_code'] . ' · ' : '') . $r['property']);
            @endphp
            @php $tel = (! $handled && $r['mobile'] !== '') ? preg_replace('/[^0-9+]/', '', $r['mobile']) : ''; @endphp
            <li class="px-4 sm:px-5 py-3.5 {{ $handled ? 'bg-gray-50/70' : '' }} {{ $i >= $expShow ? 'hidden' : '' }}"
                @if($i >= $expShow) data-exp-more @endif>
                {{-- ไอคอนวัน | ข้อความ | ปุ่มโทร อยู่กึ่งกลางแนวเดียวกัน (items-center)
                     มือถือ: ป้ายลงบรรทัดใหม่เต็มความกว้าง · จอ sm ขึ้นไป: ป้ายอยู่ใต้ข้อความ ไอคอนวัน/ปุ่มโทรคร่อมสองบรรทัด --}}
                <div class="grid {{ $tel !== '' ? 'grid-cols-[auto_minmax(0,1fr)_auto]' : 'grid-cols-[auto_minmax(0,1fr)]' }} items-center gap-x-3 gap-y-2.5 sm:gap-y-1.5">
                    {{-- เหลือกี่วัน --}}
                    <div class="sm:row-span-2 w-12 h-12 rounded-2xl flex flex-col items-center justify-center {{ $handled ? 'bg-gray-100 text-gray-500' : $dayBox[$r['bucket']] }}"
                         title="เหลือ {{ $r['days'] }} วันก่อนสัญญาหมด">
                        <span class="num-badge text-lg font-black tabular-nums leading-none">{{ $r['days'] }}</span>
                        <span class="text-[12px] leading-none mt-1 opacity-90">วัน</span>
                    </div>

                    <div class="min-w-0 sm:self-end">
                        <a href="{{ route('properties.show', ['property' => $r['property_id'], 'booking' => $r['id']]) }}"
                           class="block text-sm font-bold truncate {{ $handled ? 'text-gray-600' : 'text-gray-900' }} hover:text-brand-700 transition-colors"
                           title="{{ $propLabel }}">
                            {{ $propLabel }}
                        </a>
                        <p class="text-xs text-gray-600 pt-[0.4em] mt-[calc(0.125rem_-_0.4em)] truncate">
                            {{ $r['customer'] }}
                            <span class="text-gray-400">·</span> <span class="font-mono text-gray-500">{{ $r['code'] }}</span>
                            @if($r['mobile'] !== '')
                                <span class="hidden sm:inline"><span class="text-gray-400">·</span> {{ $r['mobile'] }}</span>
                            @endif
                        </p>
                    </div>

                    {{-- โทรหาผู้เช่า (สัญญาที่ยังไม่ต่อเท่านั้น) - มือถือแสดงแค่ไอคอน --}}
                    @if($tel !== '')
                        <a href="tel:{{ $tel }}"
                           class="sm:row-span-2 tap-target inline-flex items-center justify-center gap-1.5 w-10 sm:w-auto h-10 sm:px-3 rounded-xl bg-brand-600 text-white text-xs font-bold shadow-sm hover:bg-brand-700 transition-colors"
                           aria-label="โทรหา {{ $r['customer'] }} {{ $r['mobile'] }}" title="โทร {{ $r['mobile'] }}">
                            <svg class="w-4 h-4 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                            </svg>
                            <span class="hidden sm:inline">โทร</span>
                        </a>
                    @endif

                    <div class="col-span-full sm:col-span-1 sm:col-start-2 sm:self-start flex flex-wrap items-center gap-1.5">
                        <span class="inline-flex items-center text-[12px] font-semibold text-gray-700 bg-gray-100 px-2 py-0.5 rounded-md whitespace-nowrap">
                            หมด {{ \App\Helpers\ThaiDate::format($r['end'], 'j M Y') }}
                        </span>
                        <span class="inline-flex items-center text-[12px] font-bold px-2 py-0.5 rounded-md whitespace-nowrap {{ $handled ? 'bg-gray-100 text-gray-500' : $leftChip[$r['bucket']] }}">
                            {{ $r['left'] }}
                        </span>
                        @if($r['rent'] > 0)
                            <span class="inline-flex items-center text-[12px] font-semibold text-gray-700 bg-white border border-gray-200 px-2 py-0.5 rounded-md whitespace-nowrap">
                                ค่าเช่า <span class="font-black tabular-nums mx-1">{{ number_format($r['rent']) }}</span> ฿/เดือน
                            </span>
                        @endif
                        @if($r['overdue'] > 0)
                            {{-- กด = หน้าแนบสลิปของสัญญานี้ เลื่อนลงที่รอบบิล (เปิดแท็บ "ต้องแนบสลิป" เองเมื่อมีบิลที่แนบได้) --}}
                            <a href="{{ route('properties.show', ['property' => $r['property_id'], 'booking' => $r['id']]) }}#billing-records"
                               class="tap-target-y inline-flex items-center gap-1 text-[12px] font-bold text-red-700 bg-red-50 border border-red-200 px-2 py-0.5 rounded-md whitespace-nowrap hover:bg-red-100 hover:border-red-300 transition-colors"
                               title="เลยกำหนดชำระตั้งแต่ {{ \App\Helpers\ThaiDate::format($r['overdue_since'], 'j M Y') }} · กดเพื่อไปแนบสลิป">
                                <svg class="w-3 h-3 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                                ค้างชำระ {{ $r['overdue'] }} รายการ
                                <span class="text-red-300" aria-hidden="true">·</span>
                                <span class="underline underline-offset-2 decoration-red-300">แนบสลิป</span>
                                <svg class="w-3 h-3 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>
                            </a>
                        @endif
                        @if($r['released'])
                            <span class="inline-flex items-center text-[12px] font-semibold text-violet-700 bg-violet-50 px-2 py-0.5 rounded-md whitespace-nowrap">หาผู้เช่าใหม่</span>
                        @endif
                        @if($r['notice'])
                            <span class="inline-flex items-center gap-1 text-[12px] font-semibold border px-2 py-0.5 rounded-md whitespace-nowrap {{ $toneChip[$r['notice']['tone']] }}"
                                  title="สัญญาถัดไป {{ $r['notice']['code'] }} เริ่ม {{ \App\Helpers\ThaiDate::format($r['notice']['start'], 'j M Y') }}">
                                @if($r['notice']['tone'] === 'success')
                                    <svg class="w-3 h-3 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                                @endif
                                {{ $r['notice']['label'] }}
                            </span>
                        @endif
                    </div>
                </div>
            </li>
        @endforeach
    </ol>

    @if($expRows->count() > $expShow)
        <div class="border-t border-gray-100">
            <button type="button" id="expiring-more-btn" aria-controls="expiring-list" aria-expanded="false"
                    onclick="agExpiringToggle(this)"
                    class="w-full flex items-center justify-center gap-1.5 px-4 py-3 text-sm font-bold text-orange-700 hover:bg-orange-50 transition-colors"
                    data-more="ดูทั้งหมด {{ $expRows->count() }} สัญญา" data-less="ย่อรายการ">
                <span>ดูทั้งหมด {{ $expRows->count() }} สัญญา</span>
                <svg class="w-4 h-4 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 9l-7 7-7-7"/></svg>
            </button>
        </div>
        <script>
            function agExpiringToggle(btn) {
                var open = btn.getAttribute('aria-expanded') !== 'true';
                document.querySelectorAll('#expiring-list [data-exp-more]').forEach(function (li) { li.classList.toggle('hidden', ! open); });
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                btn.querySelector('span').textContent = open ? btn.dataset.less : btn.dataset.more;
                btn.querySelector('svg').style.transform = open ? 'rotate(180deg)' : '';
            }
        </script>
    @endif
</section>
@endif
