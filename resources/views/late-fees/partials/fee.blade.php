{{-- ค่าปรับ: รอคิด = ค่าประมาณตามวันที่โอน (ยังไม่ชำระ = ถึงวันนี้) · ออกใบแล้ว = ยอดในใบค่าปรับ · ไม่คิด ($r = แถวของ LateFees::rows()) --}}
@php
    $c = $r['calc'];
    $money = fn ($n) => '฿'.number_format((float) $n, fmod((float) $n, 1) ? 2 : 0);
@endphp
@if($r['state'] === 'waived')
    {{-- ใครตั้งไม่คิดค่าปรับ (LateFees::waivers): คุณ / ผู้บริหารโครงการคนอื่น / แอดมิน + วันที่ + เหตุผลที่ผู้บริหารกรอก --}}
    @php
        $w = $r['waiver'];
        $by = match (true) {
            ! $w => null,
            $w['mine'] => 'โดยคุณ',
            $w['by_manager'] => 'โดย '.($w['name'] ?: 'ผู้บริหารโครงการ'),
            default => 'โดยแอดมิน'.($w['name'] ? ' '.$w['name'] : ''),
        };
    @endphp
    <p class="text-sm font-semibold text-gray-500">ไม่คิดค่าปรับ</p>
    {{-- ชื่อกับวันที่คนละบรรทัด: บรรทัดเดียวกว้างจนชื่อทรัพย์ในการ์ดมือถือเหลือที่นิดเดียว --}}
    @if($by)<p class="text-xs whitespace-nowrap {{ $w['mine'] ? 'font-semibold text-brand-700' : 'text-gray-500' }}">{{ $by }}</p>@endif
    @if($by && $w['at'])<p class="text-xs whitespace-nowrap text-gray-500">{{ \App\Helpers\ThaiDate::format($w['at'], 'j M y') }}</p>@endif
    @if($w['reason'] ?? null)<p class="text-xs text-gray-500 line-clamp-2 max-w-[13rem] ml-auto" title="{{ $w['reason'] }}">"{{ $w['reason'] }}"</p>@endif
@elseif($r['state'] === 'charged')
    {{-- วันที่เปิดใบ + ผู้เปิด (LateFees::issuer(): คุณ / ผู้บริหารโครงการคนอื่น / แอดมิน, ผู้ใช้ 2026-12-19) ชื่อกับวันที่คนละบรรทัดเหมือนผู้ตั้งไม่คิด --}}
    @php
        $lr = $r['late_record'];
        $who = $r['issued'];
        $paid = [
            'paid' => ['ลูกค้าชำระแล้ว', 'text-emerald-700'],
            'pending_verification' => ['แนบสลิปแล้ว รอทีมงานตรวจ', 'text-blue-700'],
            'partially_paid' => ['ลูกค้าชำระบางส่วน', 'text-blue-700'],
        ][$lr?->payment_status] ?? ['ลูกค้ายังไม่ชำระ', 'text-gray-600'];
    @endphp
    <p class="text-sm font-bold text-gray-900 tabular-nums">{{ $lr ? $money($lr->amount) : '-' }}</p>
    @if($r['late_invoice'])<p class="text-xs font-mono text-gray-500">{{ $r['late_invoice']->invoice_code }}</p>@endif
    @if($who)
        <p class="text-xs whitespace-nowrap text-gray-500">เปิดใบ {{ \App\Helpers\ThaiDate::format($who['at'], 'j M y H:i') }} น.</p>
        <p class="text-xs truncate max-w-[10rem] lg:max-w-[13rem] ml-auto {{ $who['by'] === 'mine' ? 'font-semibold text-brand-700' : 'text-gray-500' }}" title="{{ \App\Helpers\LateFees::byLabel($who) }}">{{ \App\Helpers\LateFees::byLabel($who) }}</p>
    @endif
    @if($lr)
        <p class="text-xs font-semibold {{ $paid[1] }}">{{ $paid[0] }}</p>
    @endif
@else
    <p class="text-sm font-bold tabular-nums {{ $r['needs_check'] ? 'text-amber-800' : 'text-gray-900' }}">{{ $money($c['amount']) }}</p>
    <p class="text-xs text-gray-500 whitespace-nowrap">ล่าช้า {{ number_format($c['late_days']) }} วัน{{ $c['end_source'] === 'today' ? ' ถึงวันนี้' : '' }}</p>
    @if($r['bank_calc'])
        <p class="text-xs font-semibold text-red-700 whitespace-nowrap">ตามวันธนาคาร {{ $r['bank_calc']['amount'] > 0 ? $money($r['bank_calc']['amount']) : 'ไม่มีค่าปรับ' }}</p>
    @endif
@endif
