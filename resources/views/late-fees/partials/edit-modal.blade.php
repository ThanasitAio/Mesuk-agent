{{-- popup ตรวจ/แก้วันที่โอนของสลิปรอบล่าสุด (LateFeeController::updateTransferDate) · $editRows = id => ข้อมูลแถวที่แก้ได้ในหน้านี้
     เปิดด้วย openTransferDate(id): ใส่วันที่ที่กรอกไว้ให้ (วันเดิม = ปุ่มยืนยันว่าถูกต้อง) · ธนาคารยืนยันวันอื่น = ปุ่ม "ใช้วันที่นี้" --}}
<x-modal id="transfer-date-modal" title="ตรวจวันที่โอน" size="md">
    <div id="transfer-date-scope" x-data="transferDateForm()">
        <form method="POST" :action="row ? row.action : ''" x-on:submit="if (!date) { $event.preventDefault(); error = 'เลือกวันที่ลูกค้าโอนตามสลิปก่อน'; }">
            @csrf
            <p class="text-sm font-bold text-gray-900" x-text="row ? row.label : ''"></p>
            <p class="text-xs text-gray-500 mb-3" x-text="row ? row.property : ''"></p>

            <dl class="grid grid-cols-2 gap-2 mb-3">
                <div class="rounded-xl bg-gray-50 px-3 py-2">
                    <dt class="text-[12px] text-gray-500">วันที่โอนที่กรอกไว้</dt>
                    <dd class="text-sm font-bold text-gray-900" x-text="row ? row.typed_label : ''"></dd>
                </div>
                <div class="rounded-xl bg-gray-50 px-3 py-2">
                    <dt class="text-[12px] text-gray-500">แนบสลิปเมื่อ</dt>
                    <dd class="text-sm font-bold text-gray-900" x-text="row ? row.uploaded_label : ''"></dd>
                </div>
            </dl>

            <template x-if="row && row.bank">
                <div class="mb-3 flex items-center justify-between gap-2 rounded-xl border px-3 py-2 text-xs leading-5"
                     :class="row.bank === row.typed ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800'">
                    <span>ธนาคารยืนยันว่าโอนวันที่ <b class="whitespace-nowrap" x-text="row.bank_label"></b></span>
                    <button type="button" x-show="date !== row.bank" x-on:click="setDate(row.bank)"
                            class="tap-target-y flex-shrink-0 rounded-lg border border-red-200 bg-white px-2.5 py-1 font-semibold text-red-800 hover:bg-red-50">ใช้วันที่นี้</button>
                </div>
            </template>

            <div class="mb-3 flex flex-wrap gap-2" x-show="row && row.files.length">
                <template x-for="(url, i) in (row ? row.files : [])" :key="url">
                    <a :href="url" target="_blank" rel="noopener"
                       class="tap-target-y inline-flex items-center gap-1.5 rounded-full border border-brand-200 px-3 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        <span x-text="row.files.length > 1 ? 'เปิดสลิป ' + (i + 1) : 'เปิดดูสลิป'"></span>
                    </a>
                </template>
            </div>

            <x-form.date name="transfer_date" label="วันที่ลูกค้าโอน (ดูจากสลิป)" value="" :max="now()->format('Y-m-d')"
                         placeholder="เลือกวันที่ตามสลิป" required x-on:change="date = $event.target.value; error = ''" />

            <p class="mt-2 text-xs leading-5 text-gray-600" x-show="row">
                โอนถึง <b class="whitespace-nowrap text-gray-800" x-text="row ? row.free_until_label : ''"></b> ไม่มีค่าปรับ ·
                <span x-show="lateDays > 0" class="font-semibold text-amber-800">วันที่นี้มีค่าปรับ <span x-text="lateDays"></span> วัน ประมาณ ฿<span x-text="amount.toLocaleString('en-US')"></span></span>
                <span x-show="date && lateDays <= 0" class="font-semibold text-emerald-700">วันที่นี้ไม่มีค่าปรับ</span>
            </p>
            <p x-show="error" x-cloak class="mt-2 text-xs font-semibold text-red-700" x-text="error"></p>

            <div class="mt-5 flex flex-col-reverse sm:flex-row justify-end gap-2">
                <button type="button" onclick="closeModal('transfer-date-modal')"
                        class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors">ยกเลิก</button>
                <button type="submit"
                        class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-semibold rounded-xl bg-brand-600 hover:bg-brand-700 text-white transition-colors"
                        x-text="date && row && date === row.typed ? 'ยืนยันว่าวันที่นี้ถูกต้อง' : 'บันทึกวันที่โอนใหม่'"></button>
            </div>
        </form>
    </div>
</x-modal>

@push('scripts')
<script>
    window.lateFeeEditRows = @json($editRows);

    function transferDatePicker() {
        const input = document.querySelector('#transfer-date-scope [name="transfer_date"]');
        const el = input && input.closest('[x-data]');
        return el && el._x_dataStack ? Alpine.$data(el) : null;
    }

    function openTransferDate(id) {
        const scope = document.getElementById('transfer-date-scope');
        const row = window.lateFeeEditRows[id];
        if (!scope || !row) return;
        const form = Alpine.$data(scope);
        form.row = row;
        form.error = '';
        form.setDate(row.typed);
        openModal('transfer-date-modal');
    }

    function transferDateForm() {
        return {
            row: null,
            date: '',
            error: '',
            // = LateFees::calculate(): วันที่โอน - วันสุดท้ายที่ไม่มีค่าปรับ, per_day = วัน x อัตรา, once = อัตราครั้งเดียว
            get lateDays() {
                if (!this.row || !this.date) return 0;
                return Math.max(0, Math.round((Date.parse(this.date) - Date.parse(this.row.free_until)) / 86400000));
            },
            get amount() {
                if (this.lateDays <= 0) return 0;
                return this.row.mode === 'once' ? this.row.rate : this.lateDays * this.row.rate;
            },
            setDate(value) {
                const picker = transferDatePicker();
                if (picker && picker.fp) picker.fp.setDate(value || null, true);
                this.date = value || '';
            },
        };
    }
</script>
@endpush
