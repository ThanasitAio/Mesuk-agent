{{-- popup ถอนใบค่าปรับ (LateFeeController::withdraw, ผู้ใช้ 2026-12-19: "เมื่อเปิดใบแจ้งหนี้ค่าปรับแล้ว สามารถถอนใบแจ้งหนี้ค่าปรับได้")
     = ปุ่มถอนค่าปรับของแอดมิน (happyest revertLateFee): ใบค่าปรับไปถังขยะ บิลกลับไปรอคิดค่าปรับ · เหตุผลบังคับ (ทีมงานเห็นในประวัติ)
     $withdrawRows = id ของบิลต้นทาง => {label, property, code, amount, issued_at, issued_by, mine, late_id, action, back_amount, closed}
     เปิดด้วย openLateFeeWithdraw(id[, ค่าเดิมหลังส่งไม่สำเร็จ]) --}}
<x-modal id="late-fee-withdraw-modal" title="ถอนใบแจ้งหนี้ค่าปรับ" size="md">
    <div id="late-fee-withdraw-scope" x-data="lateFeeWithdrawForm()" class="overflow-y-auto overscroll-contain" style="max-height: calc(100dvh - 9rem)">
        <form method="POST" :action="row ? row.action : ''" x-on:submit="submit($event)">
            @csrf
            <input type="hidden" name="late_record_id" :value="row ? row.late_id : ''">

            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-900" x-text="row ? row.label : ''"></p>
                    <p class="text-xs text-gray-500 truncate" x-text="row ? row.property : ''"></p>
                </div>
                <p class="flex-shrink-0 text-sm font-bold tabular-nums text-gray-900" x-text="row ? money(row.amount) : ''"></p>
            </div>
            <div class="mt-3 rounded-xl bg-gray-50 px-3 py-2">
                <p class="text-[12px] text-gray-500">ใบที่จะถอน</p>
                <p class="text-sm font-bold text-gray-900 font-mono" x-text="row ? (row.code || 'ไม่มีใบแจ้งหนี้ (มีแต่รายการค่าปรับ)') : ''"></p>
                <p class="text-xs" :class="row && row.mine ? 'font-semibold text-brand-700' : 'text-gray-600'">เปิดใบ <span class="whitespace-nowrap" x-text="row ? row.issued_at : ''"></span> <span class="whitespace-nowrap" x-text="row ? row.issued_by : ''"></span></p>
            </div>

            <div class="mt-3">
                <x-form.input name="reason" label="เหตุผลที่ถอน" placeholder="เช่น คิดยอดผิด / วันที่โอนผิด ต้องออกใบใหม่ / ลูกค้าโอนตรงเวลา" required
                              maxlength="200" x-model="reason" x-on:input="error = ''" />
            </div>

            <ul class="mt-3 space-y-1 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs leading-5 text-amber-900 list-disc pl-7">
                <li>ใบนี้ถูกลบออกจากระบบ ลูกค้าไม่เห็นใบนี้แล้วและไม่ต้องจ่ายค่าปรับนี้ ถ้าส่งใบให้ลูกค้าไปแล้ว แจ้งลูกค้าว่ายกเลิก</li>
                <li x-show="row && !row.closed">บิลกลับไปอยู่ในรายการรอคิดค่าปรับ<span x-show="row && row.back_amount > 0"> (ค่าปรับตามวันจริงตอนนี้ประมาณ <b x-text="row ? money(row.back_amount) : ''"></b>)</span> ออกใบใหม่ แก้วันที่และยอดได้ หรือไม่คิดค่าปรับก็ได้</li>
                <li x-show="row && row.closed" x-cloak>สัญญานี้ปิดแล้ว ถอนแล้วออกใบใหม่เองไม่ได้ (แจ้งแอดมิน) แต่ตั้งไม่คิดค่าปรับได้</li>
                <li>ทีมงานเห็นชื่อคุณและเหตุผลในประวัติ ดูย้อนหลังได้ที่แท็บ "ประวัติการถอนใบ"</li>
            </ul>

            <div class="sticky bottom-0 mt-3 bg-white pt-2">
                <p x-show="error" x-cloak role="alert" class="mb-2 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold leading-5 text-red-700" x-text="error"></p>
                <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                    <button type="button" onclick="closeModal('late-fee-withdraw-modal')"
                            class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors">ยกเลิก</button>
                    <button type="submit" :disabled="sending"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold rounded-xl bg-red-600 hover:bg-red-700 text-white transition-colors disabled:opacity-60">
                        <svg x-show="sending" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                        <span x-text="sending ? 'กำลังถอนใบ...' : 'ยืนยันถอนใบค่าปรับ'"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</x-modal>

@push('scripts')
<script>
    window.lateFeeWithdrawRows = @json($withdrawRows);

    // prefill = ค่าที่กรอกไว้ก่อนส่งไม่สำเร็จ (เปิด popup เดิมให้แก้ต่อ)
    function openLateFeeWithdraw(id, prefill) {
        const scope = document.getElementById('late-fee-withdraw-scope');
        const row = window.lateFeeWithdrawRows[id];
        if (!scope || !row) return;
        Alpine.$data(scope).open(row, prefill || null);
        openModal('late-fee-withdraw-modal');
    }

    function lateFeeWithdrawForm() {
        return {
            row: null,
            reason: '',
            error: '',
            sending: false,
            money(n) {
                return '฿' + Number(n).toLocaleString('en-US', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
            },
            open(row, prefill) {
                this.row = row;
                this.reason = prefill && prefill.reason ? String(prefill.reason) : '';
                this.error = prefill && prefill.error ? prefill.error : '';
                this.sending = false;
            },
            submit(event) {
                if (this.reason.trim().length < 3) this.error = 'ระบุเหตุผลที่ถอนใบค่าปรับอย่างน้อย 3 ตัวอักษร ทีมงานจะเห็นเหตุผลนี้ในประวัติ';
                else if (this.sending) this.error = 'กำลังถอนใบ รอสักครู่';
                if (this.error) {
                    event.preventDefault();
                    return;
                }
                this.sending = true;
            },
        };
    }

    @if(session('late_fee_withdraw_reopen') && isset($withdrawRows[session('late_fee_withdraw_reopen')]))
        // ส่งไม่สำเร็จ: เปิด popup ของบิลเดิมพร้อมเหตุผลที่กรอก + ข้อความผิดพลาดในตัว popup (แถบบนหน้าอยู่หลังฉากมืด)
        (function () {
            const reopen = () => setTimeout(() => openLateFeeWithdraw(@json((int) session('late_fee_withdraw_reopen')), {
                reason: @json(old('reason')), error: @json(session('error')),
            }), 50);
            const scope = document.getElementById('late-fee-withdraw-scope');
            scope && scope._x_dataStack ? reopen() : document.addEventListener('alpine:initialized', reopen);
        })();
    @endif
</script>
@endpush
