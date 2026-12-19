{{-- popup แนบสลิปแทนลูกค้า: หน้ารอบบิล (/properties/{id}) และหน้าการจอง (/bookings/{id}) ใช้ไฟล์เดียวกัน
     $slipMeta = [record id => ['display_label', 'own_amount', 'payment_type', 'applicable_tags', ...]] · เปิดด้วย openSlipModalAuto(id)
     ส่งไป billing.slip.upload (PropertyBillingController::uploadSlip) ที่ตรวจสิทธิ์ กติกาแนบ และใบแจ้งหนี้ล่าสุดเองทุกครั้ง --}}
<div id="slip-modal_backdrop"
     class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-end sm:items-center justify-center p-0 sm:p-4"
     onclick="closeSlipModal()">

    <div id="slip-modal_panel"
         style="opacity:0; translate: 0 40px; scale: 0.98; transition: all 0.25s cubic-bezier(0.34,1.56,0.64,1);"
         class="bg-white rounded-t-3xl sm:rounded-2xl shadow-2xl ring-1 ring-black/5 w-full sm:max-w-lg max-h-[92vh] flex flex-col overflow-hidden"
         onclick="event.stopPropagation()"
         x-data="slipUploader()"
         x-init="init()">

        <div class="sm:hidden flex justify-center pt-2 pb-0.5 flex-shrink-0">
            <div class="w-10 h-1 bg-gray-200 rounded-full"></div>
        </div>

        {{-- Header (fixed, not part of the scroll area) --}}
        <div class="flex items-center justify-between gap-3 px-4 sm:px-5 py-2.5 border-b border-gray-100 flex-shrink-0">
            <div class="min-w-0 flex-1 flex items-center gap-2">
                <div class="w-7 h-7 bg-brand-600 rounded-lg flex items-center justify-center flex-shrink-0">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-800 leading-tight">แนบสลิปแทนลูกค้า</p>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span id="slip-record-label" class="text-xs text-gray-500 truncate"></span>
                        <span id="slip-record-amount-badge"
                              class="hidden text-xs font-bold text-brand-700 bg-brand-50 border border-brand-200 px-1.5 rounded leading-tight">
                            <span id="slip-record-amount"></span> ฿
                        </span>
                    </div>
                </div>
            </div>
            <button type="button"
                    onclick="closeSlipModal()"
                    class="w-7 h-7 flex items-center justify-center rounded-full text-gray-500 hover:text-gray-600 hover:bg-gray-100 transition-colors flex-shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Scrollable body - only this area scrolls, header/footer stay put --}}
        <form id="slip-form" method="POST" enctype="multipart/form-data" class="flex-1 overflow-y-auto px-4 sm:px-5 py-3 space-y-3">
            @csrf

            <div class="space-y-1">
                {{-- ไม่ใส่วันนี้ไว้ให้: ค่าปรับล่าช้า (happyest) นับถึงวันที่นี้ แนบช้าแล้วไม่แก้วัน = ลูกค้าโดนปรับถึงวันที่แนบ (ผู้ใช้ 2026-12-17)
                     openSlipModal() ล้างค่าทุกครั้งที่เปิด · ส่งไม่ได้ถ้ายังไม่เลือก · เลยวันผ่อนผัน = เตือนสีเหลืองด้านล่าง --}}
                <x-form.date name="transfer_date" label="วันที่ลูกค้าโอน (ดูจากสลิป)" value="" :max="now()->format('Y-m-d')"
                             placeholder="เลือกวันที่ตามสลิป" required x-on:change="transferDate = $event.target.value" />

                <p x-show="dueInfo" x-cloak class="text-[12px] text-gray-500 leading-snug">
                    ใช้วันที่บนสลิป ไม่ใช่วันที่แนบ · <span x-text="dueInfo && dueInfo.from_issue ? 'ใบแจ้งหนี้ออก' : 'ครบกำหนด'"></span>
                    <span class="whitespace-nowrap" x-text="dueInfo ? dueInfo.due_label : ''"></span> · โอนถึง <span class="whitespace-nowrap font-semibold text-gray-700" x-text="dueInfo ? dueInfo.free_until_label : ''"></span> ไม่มีค่าปรับ
                </p>

                <div x-show="lateDays > 0" x-cloak
                     class="flex items-start gap-2 text-[12px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-2 leading-snug">
                    <svg class="w-4 h-4 text-amber-600 flex-shrink-0 mt-px" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <span>
                        <span class="font-bold">ลูกค้าจะมีค่าปรับล่าช้า <span x-text="lateDays"></span> วัน</span> นับถึงวันที่เลือก
                        <span x-show="transferDate === today" class="block mt-0.5">คุณเลือกวันนี้: ถ้าลูกค้าโอนก่อนวันนี้ ให้เปลี่ยนเป็นวันที่บนสลิป</span>
                        <span x-show="transferDate !== today" class="block mt-0.5">ตรวจให้ตรงกับวันที่บนสลิปอีกครั้ง</span>
                    </span>
                </div>

                <div x-show="visibleRentalTypeOptions.length > 0">
                    <p class="text-xs font-semibold text-gray-500 mb-1.5">ประเภทค่าเช่า</p>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="opt in visibleRentalTypeOptions" :key="opt.key">
                            <button type="button"
                                    @click="toggleRentalType(opt.key)"
                                    :class="rentalTypes.includes(opt.key) ? 'border-brand-500 bg-brand-50 text-brand-700' : 'border-gray-200 bg-white text-gray-500'"
                                    class="text-xs font-semibold px-3 py-1.5 rounded-full border-2 transition-all active:scale-95">
                                <span x-text="opt.label"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <div
                class="relative border-2 border-dashed rounded-xl px-4 py-3 text-center transition-all duration-200 cursor-pointer"
                :class="isDragging ? 'border-brand-500 bg-brand-50 scale-[1.01]' : 'border-gray-200 bg-gray-50/50 hover:border-brand-300 hover:bg-brand-50/30'"
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="handleDrop($event)"
                @click="$refs.fileInput.click()">

                <input type="file"
                       x-ref="fileInput"
                       multiple
                       accept="image/jpeg,image/png,application/pdf"
                       class="hidden"
                       @change="handleFileInput($event)">

                <div x-show="files.length === 0" class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-brand-600 rounded-xl flex items-center justify-center flex-shrink-0 shadow-md shadow-brand-700/25">
                        <svg style="width:18px;height:18px" class="text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                        </svg>
                    </div>
                    <div class="min-w-0 text-left">
                        <p class="text-sm font-bold text-gray-700 leading-tight">แตะหรือวางไฟล์ที่นี่</p>
                        <p class="text-[12px] text-gray-500 leading-tight mt-0.5">JPG · PNG · PDF · ไม่เกิน 5MB/ไฟล์</p>
                    </div>
                </div>

                <div x-show="files.length > 0" class="space-y-1.5" @click.stop>
                    <template x-for="(file, index) in files" :key="index">
                        <div class="flex items-center gap-2.5 bg-white rounded-lg px-2.5 py-2 text-left shadow-sm border border-gray-100 hover:border-gray-200 transition-colors">
                            {{-- กดรูปย่อ/ชื่อไฟล์/ปุ่มดู เพื่อเปิดไฟล์ที่เลือกในแท็บใหม่ (blob URL ในเครื่อง ยังไม่อัพโหลด) ตรวจสอบก่อนกดยืนยันส่งสลิป --}}
                            <a :href="file._previewUrl" target="_blank" rel="noopener"
                               class="w-10 h-10 flex-shrink-0 rounded-lg overflow-hidden flex items-center justify-center ring-1 ring-gray-100"
                               :class="file.type === 'application/pdf' ? 'bg-red-100' : 'bg-sky-100'"
                               title="เปิดดูไฟล์ในแท็บใหม่">
                                <template x-if="file.type !== 'application/pdf'">
                                    <img :src="file._previewUrl" :alt="file.name" class="w-full h-full object-cover">
                                </template>
                                <template x-if="file.type === 'application/pdf'">
                                    <svg style="width:16px;height:16px" class="text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                    </svg>
                                </template>
                            </a>
                            <div class="flex-1 min-w-0 text-left">
                                <a :href="file._previewUrl" target="_blank" rel="noopener"
                                   class="block text-xs font-semibold text-gray-800 hover:text-brand-700 hover:underline truncate"
                                   x-text="file.name"></a>
                                <p class="text-[12px] text-gray-500" x-text="formatSize(file.size)"></p>
                            </div>
                            <a :href="file._previewUrl" target="_blank" rel="noopener"
                               class="flex items-center gap-1 text-[12px] font-semibold text-brand-600 hover:text-brand-700 hover:bg-brand-50 border border-brand-200 rounded-full px-2 py-1 transition-colors flex-shrink-0">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                                </svg>
                                ดูไฟล์
                            </a>
                            <button type="button"
                                    @click.stop="removeFile(index)"
                                    class="w-6 h-6 flex items-center justify-center rounded-full text-gray-500 hover:text-red-600 hover:bg-red-50 transition-colors flex-shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </template>

                    <button type="button"
                            x-show="files.length < 5"
                            @click.stop="$refs.fileInput.click()"
                            class="w-full flex items-center justify-center gap-1.5 border-2 border-dashed border-brand-200 text-brand-600 hover:border-brand-400 hover:bg-brand-50 rounded-lg py-1.5 text-[12px] font-semibold transition-colors">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        เพิ่มไฟล์ (<span x-text="5 - files.length"></span> ไฟล์ที่เหลือ)
                    </button>
                </div>
            </div>

            <div x-show="errorMsg" x-cloak class="flex items-start gap-2 text-xs text-red-700 bg-red-50 border border-red-200 rounded-lg px-2.5 py-2">
                <svg class="w-4 h-4 text-red-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span x-text="errorMsg"></span>
            </div>

            <p class="text-[12px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5 leading-snug">
                สลิปที่แนบจะถูกส่งไปรอการตรวจสอบจากทีมงาน และบันทึกในชื่อผู้เช่ารายนั้น
            </p>
        </form>

        {{-- Footer action - always visible, no scrolling needed to reach it. Cancel button removed: the header
             already has an X close button, and a lone full-width button can never get clipped on narrow screens. --}}
        <div class="px-4 sm:px-5 pt-3 border-t border-gray-100 bg-white flex-shrink-0"
             style="padding-bottom: max(env(safe-area-inset-bottom, 0px), 0.75rem)">
            <button type="button"
                    @click="submit()"
                    :disabled="files.length === 0 || submitting"
                    class="w-full py-3 text-sm font-bold text-white bg-brand-600 hover:bg-brand-700 disabled:opacity-40 disabled:cursor-not-allowed active:scale-95 rounded-xl transition-all flex items-center justify-center gap-2 shadow-md shadow-brand-700/25">
                <svg x-show="submitting" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                <svg x-show="!submitting" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span x-text="submitting ? 'กำลังอัพโหลด...' : 'ยืนยันส่งสลิป'"></span>
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
    window.billingRecordMeta = @json($slipMeta);
    let currentRecordId = null;
    const billingUploadBase = '{{ url("billing") }}';

    function openSlipModalAuto(recordId) {
        const meta = window.billingRecordMeta[recordId] || {};
        const isUtilityCombo = !!meta.is_utility_combo;
        const label  = meta.display_label || '';
        const amount = isUtilityCombo
            ? (meta.combo_amount || meta.own_amount || 0)
            : (meta.own_amount || 0);
        openSlipModal(recordId, label, amount.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 }));
    }

    function openSlipModal(recordId, label, amount) {
        currentRecordId = recordId;

        document.getElementById('slip-record-label').textContent = label;

        const amountBadge = document.getElementById('slip-record-amount-badge');
        const amountEl    = document.getElementById('slip-record-amount');
        if (amount) {
            amountEl.textContent = amount;
            amountBadge.classList.remove('hidden');
        } else {
            amountBadge.classList.add('hidden');
        }

        const panel = document.getElementById('slip-modal_panel');
        if (panel._x_dataStack) {
            const alpineData = Alpine.$data(panel);
            alpineData.clearFiles();
            alpineData.errorMsg          = '';
            alpineData.submitting        = false;
            alpineData.applicableTags    = (window.billingRecordMeta[recordId] || {}).applicable_tags || [];
            alpineData.rentalTypes       = defaultRentalTypesFor(recordId);
            alpineData.dueInfo           = (window.billingRecordMeta[recordId] || {}).late_fee || null;
            alpineData.transferDate      = '';
        }
        // วันที่โอนเริ่มว่างทุกครั้ง (บิลก่อนหน้าที่แนบไปในหน้าเดียวกันอาจโอนคนละวัน)
        const dateInput = document.querySelector('#slip-form [name="transfer_date"]');
        const datePicker = dateInput && dateInput.closest('[x-data]');
        if (datePicker && datePicker._x_dataStack) {
            const picker = Alpine.$data(datePicker);
            if (picker.fp) picker.fp.clear(); else picker.v = '';
        }

        openModal('slip-modal');
    }

    // ค่าเริ่มต้น = ติ๊กทุกประเภทที่มีอยู่จริงในบิลนี้ (applicable_tags) เหมือน popup อนุมัติสลิปฝั่งแอดมิน
    function defaultRentalTypesFor(recordId) {
        const meta = window.billingRecordMeta[recordId] || {};
        if ((meta.applicable_tags || []).length > 0) {
            return [...meta.applicable_tags];
        }
        switch (meta.payment_type) {
            case 'deposit':
                return ['deposit'];
            case 'processing_fee':
                return ['processing_fee'];
            default:
                return [];
        }
    }

    function closeSlipModal() {
        closeModal('slip-modal');
        currentRecordId = null;
    }

    function slipUploader() {
        return {
            files: [],
            isDragging: false,
            submitting: false,
            errorMsg: '',
            rentalTypes: [],
            applicableTags: [],
            transferDate: '',
            dueInfo: null,
            today: @js(now()->toDateString()),

            // จำนวนวันที่ happyest จะคิดค่าปรับ ถ้าวันที่โอนคือวันที่เลือก (= late_days ของ LateFeeService: วันที่โอน - วันสุดท้ายที่ไม่มีค่าปรับ)
            get lateDays() {
                if (!this.dueInfo || !this.transferDate) return 0;
                return Math.max(0, Math.round((Date.parse(this.transferDate) - Date.parse(this.dueInfo.free_until)) / 86400000));
            },
            rentalTypeOptions: Object.entries(@json(\App\Models\HrPaymentRecord::rentalTypeLabels()))
                .map(([key, label]) => ({ key, label })),

            // แสดงเฉพาะปุ่มประเภทที่มีรายการจริงในบิลนี้ (applicable_tags จาก HrPaymentRecord::applicableRentalTypeTags())
            get visibleRentalTypeOptions() {
                return this.rentalTypeOptions.filter(o => this.applicableTags.includes(o.key));
            },

            toggleRentalType(key) {
                const idx = this.rentalTypes.indexOf(key);
                if (idx === -1) this.rentalTypes.push(key);
                else this.rentalTypes.splice(idx, 1);
            },

            init() {
                this.$watch('transferDate', v => { if (v && this.errorMsg === 'เลือกวันที่ลูกค้าโอนตามสลิปก่อน (ไม่ใช่วันที่แนบ)') this.errorMsg = ''; });
            },

            handleDrop(e) {
                this.isDragging = false;
                this.addFiles(e.dataTransfer.files);
            },

            handleFileInput(e) {
                this.addFiles(e.target.files);
                e.target.value = '';
            },

            addFiles(fileList) {
                const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
                const maxSize = 5 * 1024 * 1024;

                for (const file of Array.from(fileList)) {
                    if (this.files.length >= 5) {
                        this.errorMsg = 'อัพโหลดได้สูงสุด 5 ไฟล์';
                        break;
                    }
                    if (!allowed.includes(file.type)) {
                        this.errorMsg = `ไฟล์ "${file.name}" ไม่รองรับ - กรุณาใช้ JPG, PNG หรือ PDF`;
                        continue;
                    }
                    if (file.size > maxSize) {
                        this.errorMsg = `ไฟล์ "${file.name}" ขนาดเกิน 5MB`;
                        continue;
                    }
                    this.errorMsg = '';
                    file._previewUrl = URL.createObjectURL(file);
                    this.files.push(file);
                }
            },

            removeFile(index) {
                const [removed] = this.files.splice(index, 1);
                if (removed && removed._previewUrl) URL.revokeObjectURL(removed._previewUrl);
                if (this.files.length < 5) this.errorMsg = '';
            },

            clearFiles() {
                this.files.forEach(f => f._previewUrl && URL.revokeObjectURL(f._previewUrl));
                this.files = [];
            },

            formatSize(bytes) {
                if (bytes < 1024)        return bytes + ' B';
                if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
                return (bytes / 1024 / 1024).toFixed(1) + ' MB';
            },

            submit() {
                if (this.files.length === 0 || !currentRecordId) return;
                const transferDateInput = document.querySelector('#slip-form [name="transfer_date"]');
                const transferDate = transferDateInput ? transferDateInput.value : '';
                if (!transferDate) {
                    this.errorMsg = 'เลือกวันที่ลูกค้าโอนตามสลิปก่อน (ไม่ใช่วันที่แนบ)';
                    return;
                }
                this.submitting = true;
                this.errorMsg   = '';

                const formData = new FormData();
                formData.append('_token', document.querySelector('meta[name="csrf-token"]').content);
                formData.append('transfer_date', transferDate);
                this.rentalTypes.forEach(t => formData.append('rental_types[]', t));
                this.files.forEach(f => formData.append('payment_slips[]', f));

                // redirect: 'manual' = ไม่ให้ fetch ตาม redirect ไปเปิดหน้าเอง (คำขอนั้นอ่านข้อความผลลัพธ์ flash ทิ้ง แล้วการโหลดหน้าซ้ำ
                // ไม่เหลือข้อความ: ข้อความสำเร็จ/เหตุผลที่แนบไม่ได้ เช่น ใบแจ้งหนี้ต้องออกใหม่ งาน #81 หายทุกครั้ง) - สำเร็จหรือไม่ผ่าน
                // ก็โหลดหน้าที่กดแนบอยู่ใหม่ (หน้ารอบบิลคง ?booking= ของสัญญาที่ดูอยู่ · หน้าการจองอยู่หน้าเดิม) ข้อความแสดงในหน้านั้น
                fetch(`${billingUploadBase}/${currentRecordId}/slip`, {
                    method: 'POST',
                    body: formData,
                    redirect: 'manual',
                })
                .then(res => {
                    if (res.type === 'opaqueredirect') {
                        window.location.reload();
                        return;
                    }
                    return res.text().then(html => {
                        document.open();
                        document.write(html);
                        document.close();
                    });
                })
                .catch(() => {
                    this.submitting = false;
                    this.errorMsg = 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง';
                });
            }
        };
    }
</script>
@endpush
