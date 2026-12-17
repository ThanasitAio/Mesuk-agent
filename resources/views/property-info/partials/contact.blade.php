{{-- เบอร์โทร (กดโทรได้) + อีเมล - $phone, $email · แยกเป็นก้อน ตัดบรรทัดระหว่างก้อน ไม่ตัดกลางอีเมล --}}
@php $phone = trim((string) $phone); $dial = preg_replace('/[^0-9+]/', '', $phone); @endphp
@if($phone !== '')<a href="tel:{{ $dial }}" class="inline-block text-brand-700 hover:text-brand-800 hover:underline">{{ $phone }}</a>@endif
@if($phone !== '' && $email !== '') · @endif
@if($email !== '')<span class="inline-block max-w-full">{{ $email }}</span>@endif
@if($phone === '' && $email === '')ไม่มีเบอร์โทรในระบบ@endif
