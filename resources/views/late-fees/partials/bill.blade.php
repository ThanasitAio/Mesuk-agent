{{-- บิล + วันครบกำหนด + วันสุดท้ายที่โอนแล้วไม่มีค่าปรับ ($r = แถวของ LateFees::rows()) --}}
@php $c = $r['calc']; $td = fn ($date) => \App\Helpers\ThaiDate::format($date, 'j M Y'); @endphp
<p class="text-sm font-semibold text-gray-800">{{ $r['record']->getBillLabel() }}</p>
<p class="text-xs text-gray-500">ครบกำหนด <span class="whitespace-nowrap">{{ $td($c['due_date']) }}</span></p>
@if($c['counted_from_issue'])
    <p class="text-xs text-gray-500">ใบแจ้งหนี้ออก <span class="whitespace-nowrap">{{ $td($c['issued_date']) }}</span></p>
@endif
<p class="text-xs text-gray-500">ไม่ปรับถึง <span class="whitespace-nowrap font-semibold text-gray-700">{{ $td($c['grace_end']) }}</span></p>
{{-- เคยออกใบค่าปรับของบิลนี้แล้วถอน (LateFees::history() ล่าสุดของบิล) - กดดูในแท็บประวัติการถอนใบ --}}
@if($r['withdrawn'] ?? null)
    <a href="{{ route('late-fees.index', ['tab' => 'history', 'search' => $r['withdrawn']['code']]) }}" class="block text-xs text-gray-500 hover:text-brand-700">
        เคยออกใบ <span class="font-mono">{{ $r['withdrawn']['code'] }}</span> · ถอนแล้ว <span class="whitespace-nowrap">{{ $td($r['withdrawn']['withdrawn']['at']) }}</span>
    </a>
@endif
