{{-- จุดของขั้นในหน้าต่อสัญญา: done = ติ๊กเขียว · current = วงเขียวเข้ม · todo = วงเทา (เส้นเชื่อมลงไปขั้นถัดไป) --}}
<div class="relative flex flex-col items-center flex-shrink-0" aria-hidden="true">
    <span class="num-badge leading-none w-8 h-8 rounded-full flex items-center justify-center text-sm font-black
        {{ $state === 'done' ? 'bg-emerald-500 text-white' : ($state === 'current' ? 'bg-brand-600 text-white ring-4 ring-brand-100' : 'bg-gray-100 text-gray-400') }}">
        @if($state === 'done')
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
        @else
            {{ $n }}
        @endif
    </span>
    @unless($last)
        <span class="absolute top-9 -bottom-5 w-0.5 {{ $state === 'done' ? 'bg-emerald-200' : 'bg-gray-100' }}"></span>
    @endunless
</div>
<span class="sr-only">ขั้นที่ {{ $n }}{{ $state === 'done' ? ' เสร็จแล้ว' : ($state === 'current' ? ' ทำตอนนี้' : '') }}</span>
