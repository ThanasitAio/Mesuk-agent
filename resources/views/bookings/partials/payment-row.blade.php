{{-- หนึ่งรายการชำระ (BookingInfoController::show): $record, $amount, $invoices, $slips, $overdue, $future
     $attach = แนบสลิปจากหน้านี้ได้ (popup properties.partials.slip-modal) · $block = ใบแจ้งหนี้ต้องออกใหม่ก่อน ['code', 'reason']
     $need = NextSteps::bill() ของรายการนี้ · เลยกำหนดแต่ตาแอดมิน (ยังไม่ออกใบ ฯลฯ) = สีม่วงคราม ไม่ใช่สีแดงค้างชำระ --}}
@php
    // การจองที่ยังรอมัดจำ: งวดอื่นยังไม่เริ่มเก็บ = สีเทา "รอมัดจำก่อน" ไม่ใช่แดงเลยกำหนด
    $waitDeposit = ($waitDeposit ?? false) && in_array($record->payment_status, ['pending', 'failed'], true);
    $overdue = $overdue && ! $waitDeposit;
    $held = $overdue && (($need ?? null)['who'] ?? null) === 'admin';
    $heldLabel = ['noinvoice' => 'ยังไม่ออกใบ', 'invoice_pending' => 'ใบรออนุมัติ', 'reissue' => 'รอออกใบใหม่', 'locked' => 'รอยืนยันมัดจำ'][$held ? $need['key'] : ''] ?? 'รอแอดมิน';
@endphp
<div id="pay-{{ $record->id }}" class="relative scroll-mt-36 grid grid-cols-[minmax(0,1fr)_auto] lg:grid-cols-[minmax(0,1.5fr)_7rem_7rem_minmax(0,1.5fr)_7.5rem_8rem] gap-x-4 gap-y-1 lg:items-center px-2 py-3 border-t border-gray-100 {{ $held ? 'bg-indigo-50/60' : ($overdue ? 'bg-red-50/60' : '') }}">
    <div class="min-w-0">
        <p class="text-sm font-semibold text-gray-900">{{ $record->payment_type === 'deposit' ? $record->getTypeLabel() : $record->getBillLabel() }}</p>
        @if($record->payment_type === 'monthly_rent' && $record->month_number)
            <p class="text-xs text-gray-500">เดือนที่ {{ $record->month_number }}</p>
        @endif
        @if($record->payment_status === 'failed' && filled($record->rejection_reason))
            <p class="text-xs leading-5 text-red-700">ทีมงานปฏิเสธสลิป: {{ $record->rejection_reason }}</p>
        @endif
    </div>
    <p class="order-3 lg:order-none text-[13px] whitespace-nowrap {{ $held ? 'font-semibold text-indigo-700' : ($overdue ? 'font-semibold text-red-700' : 'text-gray-600') }}"><span class="lg:hidden">ครบกำหนด </span>{{ $record->due_date ? \App\Helpers\ThaiDate::format($record->due_date, 'j M y') : '-' }}</p>
    <p class="text-sm font-bold text-gray-900 tabular-nums text-right whitespace-nowrap">฿{{ \App\Helpers\PriceTerms::money($amount) }}</p>
    <div class="order-5 lg:order-none min-w-0 flex flex-wrap gap-x-3 text-xs">
        @forelse($invoices as $invoice)
            <a href="{{ route('invoices.print', $invoice->id) }}" target="_blank" rel="noopener" class="tap-target-y font-mono font-semibold leading-6 text-brand-700 hover:text-brand-800 hover:underline">{{ $invoice->invoice_code }}</a>
        @empty
            <span class="leading-6 text-gray-500">ยังไม่มีใบแจ้งหนี้</span>
        @endforelse
        @if($block)
            <p class="w-full leading-5 text-red-700">ใบต้องออกใหม่ แจ้งแอดมินก่อนแนบสลิป{{ $block['reason'] !== '' ? ': '.$block['reason'] : '' }}</p>
        @endif
    </div>
    <div class="order-4 lg:order-none text-right lg:text-left">
        @if($waitDeposit)
            <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full border whitespace-nowrap text-gray-600 bg-gray-50 border-gray-200" title="เริ่มเก็บหลังแอดมินยืนยันเงินมัดจำ">รอมัดจำก่อน</span>
        @elseif($held)
            <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full border whitespace-nowrap text-indigo-700 bg-indigo-50 border-indigo-200">{{ $heldLabel }}</span>
        @elseif($overdue)
            <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full border whitespace-nowrap {{ \App\Helpers\ManagedAssets::PAYMENT_TONES['failed'] }}">เลยกำหนด</span>
        @else
            <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full border whitespace-nowrap {{ \App\Helpers\ManagedAssets::PAYMENT_TONES[$record->payment_status] ?? \App\Helpers\ManagedAssets::PAYMENT_TONES['pending'] }}">{{ $record->getStatusLabel() }}</span>
        @endif
        {{-- ตาใครทำอะไรต่อ (NextSteps::HINTS) เช่น เลยกำหนดแต่ยังไม่ออกใบ = รอแอดมินออกใบ ไม่ใช่ผู้เช่าค้าง --}}
        @if(($need ?? null) && $need['hint'])
            <p class="mt-1 text-xs leading-5 font-semibold {{ ['you' => 'text-brand-700', 'admin' => 'text-indigo-700', 'tenant' => 'text-sky-700', 'accounting' => 'text-blue-700'][$need['who']] ?? 'text-gray-600' }}">{{ $held ? 'เลยกำหนด '.$need['days'].' วัน · ไม่ใช่ผู้เช่าค้าง' : $need['hint'] }}</p>
        @endif
    </div>
    <div class="order-6 lg:order-none flex flex-wrap items-center justify-end lg:justify-start gap-x-3 gap-y-1 text-xs">
        @for($i = 0; $i < $slips; $i++)
            <a href="{{ route('billing.slip.view', $record->id) }}?index={{ $i }}" target="_blank" rel="noopener" class="tap-target-y font-semibold leading-6 text-brand-700 hover:text-brand-800 hover:underline">สลิป{{ $slips > 1 ? ' '.($i + 1) : '' }}</a>
        @endfor
        @if($attach)
            <button type="button" data-attach-slip onclick="openSlipModalAuto({{ $record->id }})" aria-label="แนบสลิป {{ $record->payment_type === 'deposit' ? $record->getTypeLabel() : $record->getBillLabel() }}"
                    class="tap-target mt-1 lg:mt-0 inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3 py-2 text-xs font-bold text-white whitespace-nowrap hover:bg-brand-700 transition-colors">
                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                {{ $record->payment_status === 'failed' ? 'แนบใหม่' : 'แนบสลิป' }}
            </button>
        @elseif($slips === 0)
            <span class="hidden lg:inline leading-6 text-gray-500">-</span>
        @endif
    </div>
</div>
