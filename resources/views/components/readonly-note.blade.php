@props(['copy' => null, 'attach' => false])
{{-- แถบบอกว่าหน้านี้ดูอย่างเดียว (เมนูข้อมูลในความดูแล, ผู้ใช้ 2026-12-16): ไม่ถูกต้อง/ต้องการแก้ = แจ้งแอดมินนอกระบบ
     copy = ข้อความอ้างอิงที่คัดลอกไปวางให้แอดมิน (รหัส + ชื่อทรัพย์ / เลขการจอง)
     attach = หน้านี้มีบิลที่แนบสลิปได้ (หน้าการจองเท่านั้น) บอกข้อยกเว้นไว้ด้วย --}}
<div class="mb-4 flex flex-col sm:flex-row sm:items-center gap-2.5 sm:gap-4 rounded-2xl border border-sky-200 bg-sky-50 px-4 py-2.5 text-sm text-sky-900">
    <div class="flex items-start gap-2.5 flex-1 min-w-0">
        <svg class="w-5 h-5 flex-shrink-0 text-sky-700" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5s8.268 2.943 9.542 7c-1.274 4.057-5.064 7-9.542 7s-8.268-2.943-9.542-7z"/></svg>
        @if($attach)
            <p><span class="font-bold">แนบสลิปได้ในหน้านี้</span> ที่หัวข้อการชำระเงิน ข้อมูลอื่นดูได้อย่างเดียว ถ้าไม่ถูกต้องหรือต้องการแก้ ให้แจ้งแอดมิน</p>
        @else
            <p><span class="font-bold">หน้านี้ดูได้อย่างเดียว</span> ใช้ตรวจความถูกต้องของข้อมูล ถ้าไม่ถูกต้องหรือต้องการแก้ ให้แจ้งแอดมิน</p>
        @endif
    </div>
    @if($copy)
        <button type="button" data-copy="{{ $copy }}"
                class="tap-target flex-shrink-0 self-start sm:self-auto inline-flex items-center justify-center gap-1.5 rounded-xl border border-sky-300 bg-white px-3 py-2 text-xs font-bold text-sky-800 hover:bg-sky-100 transition-colors">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
            <span data-copy-label>คัดลอกข้อมูลอ้างอิง</span>
        </button>
    @endif
</div>
@if($copy)
    @include('components.partials.copy-script')
@endif
