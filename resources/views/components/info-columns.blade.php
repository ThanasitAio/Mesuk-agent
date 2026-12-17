{{-- การ์ดข้อมูล 2 คอลัมน์ สูงเท่ากันทั้งสองฝั่ง (ไม่มีช่องว่างใต้คอลัมน์ที่สั้นกว่า - ผู้ใช้ 2026-12-16) · slot: left, right --}}
<div class="grid lg:grid-cols-2 gap-4" data-info-columns>
    <div class="min-w-0 flex flex-col gap-4">{{ $left }}</div>
    <div class="min-w-0 flex flex-col gap-4">{{ $right }}</div>
</div>
