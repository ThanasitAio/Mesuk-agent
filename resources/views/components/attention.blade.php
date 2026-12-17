@props(['items'])
{{-- กล่อง "เรื่องที่ควรดูก่อน" ใต้หัวหน้าเพจ (หน้าทรัพย์ / การจอง) - ไม่มีเรื่อง = ไม่แสดง
     items = [['tone' => 'red'|'amber'|'blue'|'green', 'who' => ?NextSteps::WHO key, 'title' =>, 'text' => ?, 'lines' => ?[ข้อความทีละบรรทัด],
               'links' => ?[[href, ข้อความ]] (ชิปส้ม: ช่องที่ยังไม่ระบุ), 'actions' => ?[['href', 'label', 'primary' => bool]],
               'action' => ?[href, ข้อความ] (แบบเดิม), 'copy' => ?ข้อความให้คัดลอก, 'copy_label' => ?ข้อความบนปุ่ม]]
     ลิงก์ในหน้า (#...) เลื่อนไปหาและไฮไลต์จุดนั้น (data-jump ใน x-section-nav) · tel: = โทรออก · mailto: = อีเมล (ผู้เช่าไม่มีเบอร์) --}}
@php
    $tones = [
        'red' => ['bg-red-50 text-red-700', 'text-red-800', 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        'amber' => ['bg-amber-50 text-amber-800', 'text-amber-900', 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
        'blue' => ['bg-blue-50 text-blue-700', 'text-gray-900', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
        'green' => ['bg-emerald-50 text-emerald-700', 'text-emerald-900', 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
    ];
    $button = 'tap-target inline-flex items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-bold whitespace-nowrap transition-colors ';
    $phone = 'M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z';
@endphp
@if($items)
    <section data-attention class="mb-4 bg-white rounded-2xl shadow-sm border border-gray-100 divide-y divide-gray-100" aria-label="เรื่องที่ควรดูก่อน">
        @foreach($items as $item)
            @php
                [$chip, $ink, $path] = $tones[$item['tone']];
                $actions = $item['actions'] ?? [];
                if ($item['action'] ?? null) {
                    $actions[] = ['href' => $item['action'][0], 'label' => $item['action'][1]];
                }
                $who = ($item['who'] ?? null) ? \App\Helpers\NextSteps::WHO[$item['who']] : null;
                $hasButtons = $actions || ($item['copy'] ?? null);
            @endphp
            <div class="flex flex-col sm:flex-row gap-3 sm:gap-4 px-4 py-3">
                <div class="flex gap-3 flex-1 min-w-0">
                    <span class="w-9 h-9 flex-shrink-0 rounded-xl flex items-center justify-center {{ $chip }} {{ ($item['text'] ?? null) || ($item['lines'] ?? null) ? 'mt-1' : '' }}">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $path }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1 self-center {{ ($item['links'] ?? null) ? 'sm:flex sm:flex-wrap sm:items-center sm:gap-x-3 sm:gap-y-1.5' : '' }}">
                        <p class="text-sm leading-6 font-bold {{ $ink }}">
                            @if($who)<span class="mr-1 inline-flex items-center rounded-md border px-1.5 text-xs leading-5 font-bold align-[1px] {{ $who['cls'] }}">{{ $who['label'] }}</span>@endif{{ $item['title'] }}
                        </p>
                        @if($item['text'] ?? null)
                            <p class="text-[13px] leading-5 text-gray-600">{{ $item['text'] }}</p>
                        @endif
                        @if($item['lines'] ?? null)
                            <ul class="mt-1 space-y-0.5 text-[13px] leading-5 text-gray-700">
                                @foreach(array_slice($item['lines'], 0, 4) as $line)
                                    <li class="flex gap-1.5"><span class="text-gray-400" aria-hidden="true">•</span><span class="min-w-0">{{ $line }}</span></li>
                                @endforeach
                                @if(count($item['lines']) > 4)
                                    <li class="pl-3 text-gray-500">และอีก {{ count($item['lines']) - 4 }} รายการ</li>
                                @endif
                            </ul>
                        @endif
                        @if($item['links'] ?? null)
                            <p class="mt-1.5 sm:mt-0 flex flex-wrap gap-1.5">
                                @foreach($item['links'] as [$href, $label])
                                    <a href="{{ $href }}" data-jump class="inline-flex items-center rounded-lg border border-amber-200 bg-amber-50 px-2 py-1.5 sm:py-0.5 text-xs leading-5 font-semibold text-amber-900 hover:border-amber-400 transition-colors">{{ $label }}</a>
                                @endforeach
                            </p>
                        @endif
                    </div>
                </div>
                @if($hasButtons)
                    <div class="flex flex-wrap gap-2 ml-12 sm:ml-0 sm:flex-col sm:items-stretch sm:justify-center flex-shrink-0 sm:max-w-[15rem]">
                        @foreach($actions as $a)
                            @php $isTel = str_starts_with($a['href'], 'tel:'); @endphp
                            <a href="{{ $a['href'] }}" @if(str_starts_with($a['href'], '#')) data-jump @endif
                               class="{{ $button }}{{ ($a['primary'] ?? false) ? 'border-brand-600 bg-brand-600 text-white hover:bg-brand-700' : 'border-gray-300 bg-white text-gray-800 hover:bg-gray-50' }}">
                                @if($isTel)<svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $phone }}"/></svg>
                                @elseif(str_starts_with($a['href'], 'mailto:'))<svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>@endif
                                {{ $a['label'] }}
                            </a>
                        @endforeach
                        @if($item['copy'] ?? null)
                            <button type="button" data-copy="{{ $item['copy'] }}" class="{{ $button }}{{ $item['tone'] === 'amber' ? 'border-amber-300 bg-white text-amber-900 hover:bg-amber-50' : 'border-gray-300 bg-white text-gray-800 hover:bg-gray-50' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                <span data-copy-label>{{ $item['copy_label'] ?? 'คัดลอกส่งแอดมิน' }}</span>
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </section>
    @include('components.partials.copy-script')
@endif
