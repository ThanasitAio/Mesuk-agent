{{-- งาน #81: ผลตรวจใบแจ้งหนี้กับระบบหลักก่อนแสดงยอด (HappyestInvoiceBridge::prepareSlip) - $invoiceCheck, $class = ระยะห่างรอบกล่อง --}}
@if(! empty($invoiceCheck['refreshed']))
    <div class="{{ $class }}"><div class="flex items-start gap-2 px-3.5 py-2.5 rounded-xl text-xs leading-relaxed" role="status" style="color:#1e40af; background:#eff6ff; border:1px solid #bfdbfe">
        <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
        <span>ระบบอัปเดตใบแจ้งหนี้ตามข้อมูลล่าสุดแล้ว: {{ \App\Helpers\HappyestInvoiceBridge::refreshedText($invoiceCheck['refreshed']) }} · ยอดและใบด้านล่างเป็นฉบับล่าสุด @if(collect($invoiceCheck['refreshed'])->contains(fn ($r) => $r['resend'] ?? false)) ถ้าลูกค้าได้ใบเดิมไปแล้ว ส่งใบล่าสุดให้อีกครั้ง@endif</span>
    </div></div>
@elseif(! ($invoiceCheck['ok'] ?? true))
    <div class="{{ $class }}"><div class="flex items-start gap-2 px-3.5 py-2.5 rounded-xl text-xs leading-relaxed" role="status" style="color:#92400e; background:#fffbeb; border:1px solid #fde68a">
        <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
        <span>ตรวจใบแจ้งหนี้กับระบบหลักไม่สำเร็จ ยอดด้านล่างอาจยังไม่ใช่ใบล่าสุด ระบบจะตรวจอีกครั้งตอนแนบสลิป</span>
    </div></div>
@endif
