@props(['title', 'icon', 'id' => null, 'count' => null])
{{-- การ์ดหัวข้อข้อมูลแบบดูอย่างเดียว (หน้าทรัพย์ / การจอง) · icon = path ของ svg 24x24
     อยู่ใน x-info-columns: ฝั่งที่สั้นกว่ายืดเท่าอีกฝั่ง ความสูงที่เหลือแบ่งเฉลี่ยให้ทุกแถว (--rows = จำนวนแถวของการ์ด) ขอบล่างจึงตรงกันเสมอ --}}
<section @if($id) id="{{ $id }}" @endif style="--rows: {{ substr_count($slot->toHtml(), 'data-info-row') }}"
    {{ $attributes->merge(['class' => 'info-card relative flex flex-col lg:grow-[var(--rows)] [&>dl]:grow [&>dl]:flex [&>dl]:flex-col bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-5 scroll-mt-32']) }}>
    <h3 class="flex items-center gap-2.5 text-base font-bold text-gray-900 mb-2">
        <span class="w-9 h-9 flex-shrink-0 rounded-xl bg-gradient-to-br from-brand-100 to-brand-50 text-brand-700 flex items-center justify-center">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icon }}"/></svg>
        </span>
        <span class="min-w-0">{{ $title }}</span>
        @if($count !== null)
            <span class="text-xs font-semibold text-gray-500">{{ $count }}</span>
        @endif
    </h3>
    {{ $slot }}
</section>
