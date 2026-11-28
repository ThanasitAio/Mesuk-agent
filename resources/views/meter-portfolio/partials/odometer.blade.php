{{-- หน้าปัดตัวเลขแบบมิเตอร์จริง (ใช้ทุกจุดที่แสดงหน่วยบนหน้ารายการ /meter-portfolio) - สำเนาของ happyest customer/meters/partials/odometer.blade.php
     $value = หน่วย (float) · $type = electric | water · $size = lg (หัวหน้า) | md (การ์ดโครงการ) | sm (การ์ดรายหลัง)
     $min = จำนวนลูกล้อหลักหน่วยขั้นต่ำ (เลข 0 นำหน้าจาง) · $tag = พิมพ์ kWh / m³ บนหน้าปัด (เฉพาะจอกว้าง)
     ตามมิเตอร์จริง: ไฟ = ลูกล้อดำเลขขาว (มิเตอร์ kWh) · น้ำ = ลูกล้อขาวเลขดำ (มิเตอร์ ลบ.ม.) · ไม่มีหลักทศนิยม (เลขมิเตอร์จดเป็นจำนวนเต็ม)
     ลูกล้อขวาหมุนหลายรอบกว่าล้อซ้ายแบบมิเตอร์จริง (--p = รอบ x 10 + ตัวเลข) · หมุนเมื่อเลื่อนมาเห็น (สคริปต์ท้าย index.blade) · CSS ล้วน --}}
@php
    $whole = (int) round(max(0, (float) $value)); // เลขมิเตอร์ที่ทีมงานจดเป็นจำนวนเต็ม ไม่มีจุดทศนิยม/ล้อแดง (user, 2026-11-27)
    $digits = str_split(str_pad((string) $whole, $min ?? 4, '0', STR_PAD_LEFT));
    $n = count($digits);
    $spin = ['lg' => [2, 1], 'md' => [1, 0], 'sm' => [1, 0]][$size ?? 'sm']; // รอบของ [ล้อขวาสุด, ล้อถัดไป]
    $drums = [];
    $lead = true;
    foreach ($digits as $i => $d) {
        $fromRight = $n - 1 - $i;
        $lead = $lead && $d === '0' && $fromRight > 0;
        $turns = $lead ? 0 : ($fromRight === 0 ? $spin[0] : ($fromRight === 1 ? $spin[1] : 0));
        $drums[] = ['p' => $turns * 10 + (int) $d, 'lead' => $lead, 'gap' => $fromRight % 3 === 0 && $fromRight > 0];
    }
@endphp
<span class="cm-odo is-{{ $type }} cm-odo--{{ $size ?? 'sm' }}" data-cm-odo aria-hidden="true">
    @foreach($drums as $w)
        <span class="cm-odo-d {{ $w['lead'] ? 'is-lead' : '' }} {{ $w['gap'] ? 'is-gap' : '' }}" style="--p: {{ $w['p'] }}"><span class="cm-odo-s">@for($k = 0; $k <= $w['p']; $k++)<span>{{ $k % 10 }}</span>@endfor</span></span>
    @endforeach
    @if(! empty($tag))<span class="cm-odo-tag">{{ $type === 'water' ? 'm³' : 'kWh' }}</span>@endif
</span>
