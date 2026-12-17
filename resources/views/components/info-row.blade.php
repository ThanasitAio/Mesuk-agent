@props(['label', 'value' => null, 'hint' => null, 'none' => null, 'field' => null])
{{-- หนึ่งบรรทัดข้อมูลใน <dl>: ไม่มีค่า = ป้ายส้ม "ยังไม่ระบุ" (x-missing, แจ้งแอดมินได้) · none="ไม่มี" = เรื่องที่ไม่มีก็ปกติ ใช้สีเทา
     แถวที่ไม่มี none ต้องมี field = key ใน ManagedAssets::missingFields() / missingBookingFields() ให้กล่องสรุปกดมาถึงแถวนี้ได้ --}}
@php $filled = $slot->isNotEmpty() || ($value !== null && trim((string) $value) !== ''); @endphp
<div data-info-row @if($field) id="f-{{ $field }}" @endif {{ $attributes->merge(['class' => 'relative grow grid content-center scroll-mt-36 grid-cols-[7.25rem_minmax(0,1fr)] sm:grid-cols-[10rem_minmax(0,1fr)] gap-x-3 sm:gap-x-4 py-2.5 border-b border-gray-100 last:border-b-0 last:pb-0']) }}>
    <dt class="text-[13px] leading-6 text-gray-500">{{ $label }}</dt>
    <dd class="min-w-0 text-sm leading-6 font-semibold text-gray-800 break-words">
        @if($slot->isNotEmpty())
            {{ $slot }}
        @elseif($filled)
            {{ $value }}
        @elseif($none !== null)
            <span class="font-medium text-gray-500">{{ $none }}</span>
        @else
            <x-missing />
        @endif
        @if($hint && $filled)
            <span class="block text-xs leading-5 font-medium text-gray-500">{{ $hint }}</span>
        @endif
    </dd>
</div>
