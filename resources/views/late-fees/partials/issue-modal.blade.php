{{-- popup ออกใบค่าปรับ (LateFeeController::issue) = popup คิดค่าปรับของแอดมิน (happyest admin/utility-invoices/partials/late-fees):
     เริ่มคิดค่าปรับตั้งแต่วันที่ · คิดค่าปรับถึงวันที่ · จำนวนค่าปรับที่เรียกเก็บ (ระบบคำนวณให้ แก้ได้ เปลี่ยนวันที่แล้วคำนวณใหม่)
     $issueRows = id => ข้อมูลแถวที่ออกใบได้ในหน้านี้ · เปิดด้วย openLateFeeIssue(id[, ค่าเดิมหลังส่งไม่สำเร็จ]) --}}
<x-modal id="late-fee-issue-modal" title="ออกใบแจ้งหนี้ค่าปรับ" size="md">
    <div id="late-fee-issue-scope" x-data="lateFeeIssueForm()" class="overflow-y-auto overscroll-contain" style="max-height: calc(100dvh - 9rem)">
        <form method="POST" :action="row ? row.action : ''" x-on:submit="submit($event)">
            @csrf
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-900" x-text="row ? row.label : ''"></p>
                    <p class="text-xs text-gray-500" x-text="row ? row.property : ''"></p>
                </div>
                <span class="flex-shrink-0 rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-xs font-semibold text-amber-800" x-text="row ? row.type_label : ''"></span>
            </div>

            <dl class="mt-3 grid grid-cols-2 gap-2">
                <div class="rounded-xl bg-gray-50 px-3 py-2">
                    <dt class="text-[12px] text-gray-500">ครบกำหนดชำระ</dt>
                    <dd class="text-sm font-bold text-gray-900" x-text="row ? row.due_label : ''"></dd>
                </div>
                <div class="rounded-xl bg-gray-50 px-3 py-2">
                    <dt class="text-[12px] text-gray-500" x-text="row && row.paid_label ? 'ลูกค้าโอน' : 'สถานะ'"></dt>
                    <dd class="text-sm font-bold text-gray-900" x-text="row ? (row.paid_label || 'ยังไม่ชำระ') : ''"></dd>
                </div>
            </dl>
            <p class="mt-2 text-xs leading-5 text-gray-600" x-show="row">
                <span x-show="row && row.issued_label">ใบแจ้งหนี้ออก <b class="whitespace-nowrap text-gray-800" x-text="row ? row.issued_label : ''"></b> (หลังวันครบกำหนด นับจากวันที่ออกใบ) ·</span>
                ผ่อนผันถึง <b class="whitespace-nowrap text-gray-800" x-text="row ? row.free_until_label : ''"></b>
                · อัตรา <b class="whitespace-nowrap text-gray-800" x-text="row ? row.rate_label : ''"></b>
            </p>

            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.date name="start_date" label="เริ่มคิดค่าปรับตั้งแต่วันที่" value="" placeholder="เลือกวันที่"
                             x-on:change="setStart($event.target.value)" />
                <x-form.date name="end_date" label="คิดค่าปรับถึงวันที่" value="" :max="now()->format('Y-m-d')" placeholder="เลือกวันที่" required
                             x-on:change="setEnd($event.target.value)" />
            </div>
            <p class="mt-1.5 text-xs leading-5 text-gray-500" x-show="row">
                <span x-text="row && row.end_source === 'paid' ? 'ค่าเริ่มต้น = วันที่ลูกค้าโอน' : 'ยังไม่ชำระ ค่าเริ่มต้น = วันนี้ (ค่าปรับเพิ่มทุกวันจนกว่าลูกค้าจะโอน)'"></span>
            </p>

            {{-- คำนวณ: (วันสิ้นสุด - วันเริ่ม + 1) วัน x อัตรา (ครั้งเดียว = อัตรา) = LateFees::calculate() / happyest calculate*LateFee() --}}
            <div class="mt-3 rounded-xl border px-3 py-2.5 text-sm" aria-live="polite"
                 :class="lateDays > 0 ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-gray-200 bg-gray-50 text-gray-600'">
                <template x-if="lateDays > 0">
                    <p>ล่าช้า <b x-text="lateDays"></b> วัน
                        <span x-show="row && row.mode !== 'once'">x <span x-text="money(row ? row.rate : 0)"></span></span>
                        <span x-show="row && row.mode === 'once'">(คิดครั้งเดียวต่อบิล)</span>
                        = <b x-text="money(calcAmount)"></b></p>
                </template>
                <template x-if="lateDays <= 0">
                    <p x-text="start && end ? 'วันสิ้นสุดต้องไม่ก่อนวันเริ่มคิดค่าปรับ' : 'เลือกวันเริ่มและวันสิ้นสุด'"></p>
                </template>
            </div>

            <div class="mt-3">
                <x-form.input name="amount" type="number" label="จำนวนค่าปรับที่เรียกเก็บ" prefix="฿" required
                              step="0.01" min="0.01" inputmode="decimal" x-model="amount" x-on:input="error = ''" />
                <p class="mt-1.5 text-xs leading-5 text-gray-500">ระบบคำนวณให้ แก้เป็นจำนวนอื่นได้ เปลี่ยนวันที่แล้วระบบคำนวณใหม่ · ยอดนี้คือยอดที่ลูกค้าจ่าย</p>
                <p class="mt-1 text-xs font-semibold text-amber-800" x-show="edited" x-cloak>
                    แก้จากที่ระบบคำนวณ <span x-text="money(calcAmount)"></span>
                </p>
            </div>

            <div class="mt-4 rounded-xl border border-brand-100 bg-brand-50/60 px-3 py-2.5 text-xs leading-5 text-gray-700">
                ออกแล้วใบอนุมัติทันที ไม่ต้องรอบัญชี · ชื่อผู้จัดทำบนใบเป็นชื่อคุณ · ลูกค้าเห็นใบและได้รับแจ้งในระบบ
                · ถ้าออกผิด ถอนใบได้ที่แท็บ "ออกใบค่าปรับแล้ว" ก่อนลูกค้าแนบสลิปค่าปรับ
            </div>
            <div class="sticky bottom-0 mt-3 bg-white pt-2">
            <p x-show="error" x-cloak role="alert" class="mb-2 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold leading-5 text-red-700" x-text="error"></p>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                <button type="button" onclick="closeModal('late-fee-issue-modal')"
                        class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors">ยกเลิก</button>
                <button type="submit" :disabled="sending"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold rounded-xl bg-brand-600 hover:bg-brand-700 text-white transition-colors disabled:opacity-60">
                    <svg x-show="sending" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                    <span x-text="sending ? 'กำลังออกใบ...' : 'ออกใบค่าปรับ ' + money(Number(amount) || 0)"></span>
                </button>
            </div>
            </div>
        </form>
    </div>
</x-modal>

@push('scripts')
<script>
    window.lateFeeIssueRows = @json($issueRows);

    function lateFeeIssuePicker(name) {
        const input = document.querySelector('#late-fee-issue-scope [name="' + name + '"]');
        const el = input && input.closest('[x-data]');
        return el && el._x_dataStack ? Alpine.$data(el) : null;
    }

    // prefill = ค่าที่กรอกไว้ก่อนส่งไม่สำเร็จ (เปิด popup เดิมให้แก้ต่อ)
    function openLateFeeIssue(id, prefill) {
        const scope = document.getElementById('late-fee-issue-scope');
        const row = window.lateFeeIssueRows[id];
        if (!scope || !row) return;
        const form = Alpine.$data(scope);
        form.open(row, prefill || null);
        openModal('late-fee-issue-modal');
    }

    function lateFeeIssueForm() {
        return {
            row: null,
            start: '',
            end: '',
            amount: '',
            error: '',
            sending: false,
            // วันที่ตั้งจากโค้ดยิง change ของ flatpickr ซ้ำ: ไม่ต้องคำนวณยอดทับค่าที่กรอกไว้
            quiet: false,
            get lateDays() {
                if (!this.start || !this.end) return 0;
                return Math.max(0, Math.round((Date.parse(this.end) - Date.parse(this.start)) / 86400000) + 1);
            },
            get calcAmount() {
                if (!this.row || this.lateDays <= 0) return 0;
                return this.row.mode === 'once' ? this.row.rate : this.lateDays * this.row.rate;
            },
            get edited() {
                return this.lateDays > 0 && this.amount !== '' && Math.abs(Number(this.amount) - this.calcAmount) >= 0.01;
            },
            money(n) {
                return '฿' + Number(n).toLocaleString('en-US', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
            },
            open(row, prefill) {
                this.row = row;
                this.error = '';
                this.sending = false;
                this.quiet = true;
                this.pick('start_date', prefill && prefill.start ? prefill.start : row.start);
                this.pick('end_date', prefill && prefill.end ? prefill.end : row.end);
                this.quiet = false;
                this.amount = prefill && prefill.amount ? String(prefill.amount) : String(this.calcAmount);
                // หลังตั้งวันที่ (recalc ล้างข้อความ)
                if (prefill && prefill.error) this.error = prefill.error;
            },
            pick(name, value) {
                const picker = lateFeeIssuePicker(name);
                if (picker && picker.fp) picker.fp.setDate(value || null, true);
                if (name === 'start_date') this.start = value || ''; else this.end = value || '';
            },
            setStart(value) {
                this.start = value || '';
                this.recalc();
            },
            setEnd(value) {
                this.end = value || '';
                this.recalc();
            },
            recalc() {
                this.error = '';
                if (!this.quiet && this.lateDays > 0) this.amount = String(this.calcAmount);
            },
            submit(event) {
                const amount = Number(this.amount);
                if (!this.end) this.error = 'เลือกวันสิ้นสุดค่าปรับ';
                else if (this.lateDays <= 0) this.error = 'วันสิ้นสุดต้องไม่ก่อนวันเริ่มคิดค่าปรับ';
                else if (!(amount > 0)) this.error = 'ใส่จำนวนค่าปรับมากกว่า 0';
                else if (this.sending) this.error = 'กำลังออกใบ รอสักครู่';
                if (this.error) {
                    event.preventDefault();
                    return;
                }
                this.sending = true;
            },
        };
    }

    @if(session('late_fee_reopen') && isset($issueRows[session('late_fee_reopen')]))
        // ส่งไม่สำเร็จ: เปิด popup ของบิลเดิมพร้อมค่าที่กรอกไว้ + ข้อความผิดพลาดในตัว popup (แถบบนหน้าอยู่หลังฉากมืด)
        (function () {
            const reopen = () => setTimeout(() => openLateFeeIssue(@json((int) session('late_fee_reopen')), {
                start: @json(old('start_date')), end: @json(old('end_date')), amount: @json(old('amount')), error: @json(session('error')),
            }), 50);
            const scope = document.getElementById('late-fee-issue-scope');
            scope && scope._x_dataStack ? reopen() : document.addEventListener('alpine:initialized', reopen);
        })();
    @endif
</script>
@endpush
