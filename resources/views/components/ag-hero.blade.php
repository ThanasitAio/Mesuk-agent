@props(['eyebrow' => null, 'title', 'sub' => null])
{{-- หัวหน้าเพจการ์ดเขียวอ่อน (ag-hero ใน layout.css) แบบเดียวกับหน้าบันทึกมิเตอร์/ต่อสัญญา
     slot: default = ใต้คำอธิบาย (ป้าย), actions = ปุ่มด้านขวา, stats = แถวตัวเลขด้านล่าง --}}
<div class="ag-hero relative overflow-hidden rounded-2xl mb-4 p-4 sm:p-5 lg:p-6">
    <div class="hero-shimmer-bar"></div>
    <div class="hero-glow" style="width:220px;height:220px;top:-60px;right:-60px;background:rgba(154,216,114,0.12);"></div>
    <div class="hero-blob-1 pointer-events-none absolute -top-10 -right-10 w-44 h-44 rounded-full bg-brand-700 opacity-30"></div>
    <div class="hero-blob-3 pointer-events-none absolute -bottom-8 right-4 w-32 h-32 rounded-full bg-brand-800 opacity-40"></div>

    <div class="relative flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3" style="z-index:2;">
        <div class="hero-text-row min-w-0">
            @if($eyebrow)
                <p class="text-xs font-medium mb-1" style="color: var(--ag-hero-muted)">{{ $eyebrow }}</p>
            @endif
            <h2 class="text-xl lg:text-2xl font-black text-brand-950 leading-tight break-words">{{ $title }}</h2>
            @if($sub)
                <p class="text-sm mt-1.5" style="color: var(--ag-hero-text)">{{ $sub }}</p>
            @endif
            {{ $slot }}
        </div>
        @isset($actions)
            <div class="hero-badge-row flex flex-wrap items-center gap-2 flex-shrink-0">{{ $actions }}</div>
        @endisset
    </div>

    @isset($stats)
        <div class="hero-stats-row relative mt-4 pt-4 grid {{ $stats->attributes->get('class', 'grid-cols-3') }} gap-y-4"
             style="border-top:1px solid var(--ag-hero-line); z-index:2;">{{ $stats }}</div>
    @endisset
</div>
