{{-- แท็บ "ประวัติการถอนใบ" (ผู้ใช้ 2026-12-19: "เพิ่มประวัติการถอนใบแจ้งหนี้หรือการลบเพื่อให้ทราบ") $paginator = แถวของ LateFees::history()
     ใบค่าปรับที่ถอนแล้ว (โดยคุณ ผู้บริหารโครงการคนอื่น หรือแอดมิน): ใบ + ยอด + ใครเปิดเมื่อไร · ใครถอนเมื่อไร + เหตุผล · หัวรอบเดือนเหมือนแท็บอื่น --}}
@php
    use App\Helpers\LateFees;
    use App\Helpers\ThaiDate;

    $at = fn ($date) => ThaiDate::format($date, 'j M y H:i').' น.';
    $bill = fn ($h) => $h['record']?->getBillLabel() ?? $h['type_label'].' '.ThaiDate::format($h['month'].'-01', 'M y');
@endphp

{{-- มือถือ: การ์ด --}}
<div class="lg:hidden space-y-3">
    @foreach($paginator->items() as $h)
        @if($loop->first || $monthOf($paginator->items()[$loop->index - 1]) !== $monthOf($h))
            @include('late-fees.partials.month-head', ['ym' => $monthOf($h), 'table' => false])
        @endif
        <div class="meter-card-in bg-white rounded-2xl shadow-sm border border-gray-100 p-3.5" style="animation-delay: {{ min($loop->index, 11) * 40 }}ms">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">@include('late-fees.partials.who', ['r' => $h])</div>
                <div class="text-right flex-shrink-0">
                    <p class="text-sm font-bold tabular-nums text-gray-400 line-through">{{ $baht($h['amount']) }}</p>
                    <p class="text-xs font-mono text-gray-500">{{ $h['code'] }}</p>
                    <span class="inline-block mt-0.5 rounded-full bg-red-50 border border-red-200 px-2 py-0.5 text-xs font-semibold text-red-700">ถอนแล้ว</span>
                </div>
            </div>
            <div class="mt-3 pt-3 border-t border-gray-100 grid grid-cols-2 gap-x-3 gap-y-2">
                <div class="min-w-0">
                    <p class="text-xs text-gray-500">บิล</p>
                    <p class="text-sm font-semibold text-gray-800">{{ $bill($h) }}</p>
                    <p class="text-xs text-gray-500">เปิดใบ {{ $at($h['issued']['at']) }}</p>
                    <p class="text-xs truncate {{ $h['issued']['by'] === 'mine' ? 'font-semibold text-brand-700' : 'text-gray-500' }}" title="{{ LateFees::byLabel($h['issued']) }}">{{ LateFees::byLabel($h['issued']) }}</p>
                </div>
                <div class="min-w-0">
                    <p class="text-xs text-gray-500">ถอนใบ</p>
                    <p class="text-sm font-semibold text-gray-800">{{ $at($h['withdrawn']['at']) }}</p>
                    <p class="text-xs truncate {{ $h['withdrawn']['by'] === 'mine' ? 'font-semibold text-brand-700' : 'text-gray-500' }}" title="{{ LateFees::byLabel($h['withdrawn']) }}">{{ LateFees::byLabel($h['withdrawn']) }}</p>
                </div>
            </div>
            <p class="mt-2 rounded-xl bg-gray-50 px-3 py-2 text-xs leading-5 {{ $h['reason'] ? 'text-gray-700' : 'text-gray-500' }}">
                <span class="font-semibold text-gray-600">เหตุผล:</span> {{ $h['reason'] ?: 'ไม่ได้ระบุ' }}
            </p>
        </div>
    @endforeach
</div>

{{-- จอใหญ่: ตาราง (5 คอลัมน์ = colspan ของหัวรอบเดือนเมื่อไม่มีช่องเลือก) --}}
<div class="relative hidden lg:block bg-white rounded-2xl shadow-sm border border-gray-100 overflow-x-auto">
    <table class="w-full">
        <thead>
            <tr class="bg-gray-50/60">
                @foreach(['ทรัพย์ / ผู้เช่า', 'บิล', 'ใบค่าปรับที่ถอน', 'ถอนใบ', 'เหตุผล'] as $th)
                    <th scope="col" class="px-3 first:pl-4 last:pr-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap text-left">{{ $th }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($paginator->items() as $h)
                @if($loop->first || $monthOf($paginator->items()[$loop->index - 1]) !== $monthOf($h))
                    @include('late-fees.partials.month-head', ['ym' => $monthOf($h), 'table' => true])
                @endif
                <tr class="meter-row-in border-t border-gray-100 align-top hover:bg-brand-50/30 transition-colors" style="animation-delay: {{ min($loop->index, 11) * 40 }}ms">
                    <td class="pl-4 pr-3 py-3 max-w-xs">@include('late-fees.partials.who', ['r' => $h])</td>
                    <td class="px-3 py-3 whitespace-nowrap">
                        <p class="text-sm font-semibold text-gray-800">{{ $bill($h) }}</p>
                        <p class="text-xs text-gray-500">{{ $h['type_label'] }}</p>
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap">
                        <p class="text-sm font-bold text-gray-900"><span class="font-mono">{{ $h['code'] }}</span> <span class="tabular-nums text-gray-400 line-through">{{ $baht($h['amount']) }}</span></p>
                        <p class="text-xs text-gray-500">เปิดใบ {{ $at($h['issued']['at']) }}</p>
                        <p class="text-xs truncate max-w-[14rem] {{ $h['issued']['by'] === 'mine' ? 'font-semibold text-brand-700' : 'text-gray-500' }}" title="{{ LateFees::byLabel($h['issued']) }}">{{ LateFees::byLabel($h['issued']) }}</p>
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap">
                        <p class="text-sm font-semibold text-gray-800">{{ $at($h['withdrawn']['at']) }}</p>
                        <p class="text-xs truncate max-w-[14rem] {{ $h['withdrawn']['by'] === 'mine' ? 'font-semibold text-brand-700' : 'text-gray-500' }}" title="{{ LateFees::byLabel($h['withdrawn']) }}">{{ LateFees::byLabel($h['withdrawn']) }}</p>
                    </td>
                    <td class="px-3 pr-4 py-3 text-xs leading-5 min-w-[12rem] max-w-xs {{ $h['reason'] ? 'text-gray-700' : 'text-gray-500' }}">{{ $h['reason'] ?: 'ไม่ได้ระบุ' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<x-pagination :paginator="$paginator" label="ใบ" />
