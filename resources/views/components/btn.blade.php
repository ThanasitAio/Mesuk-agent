@props([
    'variant' => 'primary',
    'type'    => 'button',
    'href'    => null,
    'size'    => 'md',
])

@php
    $variants = [
        'primary'      => 'bg-brand-600 hover:bg-brand-700 text-white',
        'secondary'    => 'bg-gray-100 hover:bg-gray-200 text-gray-700',
        'danger'       => 'bg-red-50 hover:bg-red-100 text-red-700',
        'danger-fill'  => 'bg-red-600 hover:bg-red-700 text-white',
        'amber'        => 'bg-[#FFA02E] hover:bg-[#f5951d] text-[#3d2600]',
        'amber-ghost'  => 'bg-[#FFEF91] hover:bg-[#ffe566] text-[#6b4900]',
        'success'      => 'bg-brand-600 hover:bg-brand-700 text-white',
        'outline'      => 'border border-gray-300 hover:bg-gray-50 text-gray-700',
        'blue'         => 'bg-blue-600 hover:bg-blue-700 text-white',
        // ไม่ใช้ hover:from-/hover:to- เพราะ background-image (gradient) เปลี่ยนสีแบบ transition ไม่ได้ (จะกระตุก/สะดุด
        // ตอนชี้เมาส์) - ให้ .meter-export-btn (app.css) จัดการเอฟเฟกต์ hover ด้วย overlay opacity แทน
        'excel'        => 'bg-gradient-to-r from-emerald-700 to-green-700 text-white',
    ];
    $sizes = [
        'sm' => 'text-xs px-3 py-1.5 rounded-lg',
        'md' => 'text-sm px-6 py-2.5 rounded-xl',
    ];
    $colorClass = $variants[$variant] ?? $variants['primary'];
    $sizeClass  = $sizes[$size] ?? $sizes['md'];
    // จอสัมผัส: ปุ่มสูงอย่างน้อย 44px (Apple HIG) - ยกเว้นปุ่มที่ส่งความสูงมาเอง (เช่น ค้นหา h-[42px] ให้สูงเท่าช่องกรอกข้างๆ)
    $touchClass = preg_match('/(^|\s)!?(min-)?h-/', (string) $attributes->get('class', '')) ? '' : 'pointer-coarse:min-h-11';
    $baseClass  = "inline-flex items-center justify-center gap-2 font-semibold transition-colors $colorClass $sizeClass $touchClass";
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $baseClass]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $baseClass]) }}>{{ $slot }}</button>
@endif
