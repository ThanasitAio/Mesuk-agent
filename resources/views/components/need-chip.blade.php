@props(['need', 'text' => null])
{{-- เรื่องที่ค้างในแถวของหน้ารายการทรัพย์ (NextSteps::rowLabel()): ประโยคเดียว ไม่มีป้าย "คุณต้องทำ / รอแอดมิน" แยก
     (ผู้ใช้ 2026-12-17: "ดูสถานะแล้วงง") คำว่ารอใครอยู่ในประโยคแล้ว · สี: แดง = เลยกำหนด/ต้องตาม · เขียว = คุณทำได้ · คราม = รอแอดมิน · เทา = รอผู้เช่า/บัญชี --}}
@php
    $who = \App\Helpers\NextSteps::NEEDS[$need]['who'];
    [$ink, $dot] = match (true) {
        in_array($need, ['rejected', 'chase', 'ended', 'deposit_late'], true) => ['text-red-700', 'bg-red-500'],
        $who === 'you' => ['text-brand-800', 'bg-brand-600'],
        $who === 'admin' => ['text-indigo-700', 'bg-indigo-500'],
        default => ['text-gray-600', 'bg-gray-400'],
    };
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-start gap-1.5 text-xs leading-5 font-semibold '.$ink]) }}>
    <span class="mt-[7px] w-1.5 h-1.5 flex-shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
    <span>{{ $text ?? \App\Helpers\NextSteps::NEEDS[$need]['short'] }}</span>
</span>
