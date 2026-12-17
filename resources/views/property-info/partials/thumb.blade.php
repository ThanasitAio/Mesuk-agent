{{-- รูปย่อของทรัพย์ - $img = URL|null, $size = คลาสกว้าง/สูง · รูปโหลดไม่ได้ = เหลือไอคอนข้างใต้ --}}
<span class="relative {{ $size }} flex-shrink-0 rounded-xl overflow-hidden bg-gray-100 text-gray-400 flex items-center justify-center">
    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
    @if($img)
        <img src="{{ $img }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">
    @endif
</span>
