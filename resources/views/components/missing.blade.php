@props(['label' => 'ยังไม่ระบุ'])
{{-- ป้ายส้ม "ข้อมูลยังขาด" ที่เดียวของหน้าทรัพย์/การจอง - สีส้มบนหน้านี้ใช้เรื่องเดียว คือช่องที่ยังไม่ได้กรอก (ผู้ใช้ 2026-12-16)
     $hideMissing (View::share จาก PropertyInfoController::show) = เก็บถาวร/โครงการในอนาคต ไม่แสดงป้ายส้ม ขึ้น "-" สีเทาแทน (ผู้ใช้ 2026-12-17) --}}
@if($hideMissing ?? false)
    <span class="font-medium text-gray-500">-</span>
@else
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-md border border-amber-300 bg-amber-50 px-1.5 text-xs leading-5 font-semibold text-amber-800 whitespace-nowrap align-middle']) }}>
    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>{{ $label }}
</span>
@endif
