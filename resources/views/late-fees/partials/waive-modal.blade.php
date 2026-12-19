{{-- ไม่คิดค่าปรับ / กลับมาคิดค่าปรับ (LateFeeController::waive / restoreWaive, ผู้ใช้ 2026-12-18: "เพิ่มปุ่มไม่คิดค่าปรับบางรายการ
     และทั้งหมดของเดือนนั้น" + "ไม่คิดค่าปรับ สามารถย้อนสถานะได้ เผื่อกรณีกลับมาคิด")
     $bulk = waive (แท็บรอคิดค่าปรับ, $waiveRows) | restore (แท็บไม่คิดค่าปรับ, $restoreRows) · $bulkRows = id => บิลของแท็บนี้ทุกหน้า
     {label, property, amount, month} + restore: {by = ใครตั้งไม่คิด, charged = มีใบค่าปรับเดิม, unbilled = ยังไม่ออกใบแจ้งหนี้ค่าเช่า/น้ำไฟ, closed = สัญญาปิดแล้ว}
     เปิดด้วย openLateFeeBulk(ids, หัวข้อ): ปุ่มในแถว (1 บิล) · แถบบิลที่เลือก · ปุ่ม "...ทั้งเดือน" บนหัวรอบเดือน
     · openLateFeeBulkAll() = "...ทั้งหมด" ตอนดูทุกเดือน (ทุกบิลในแท็บนี้)
     lateFeePick() = ช่องเลือกในแถว (ตารางกับการ์ดมือถือใช้ชุดเดียวกัน) + แถบล่างเมื่อเลือกแล้ว --}}
@php $restoring = $bulk === 'restore'; @endphp
<x-modal id="late-fee-bulk-modal" :title="$bulkVerb" size="md">
    <div id="late-fee-bulk-scope" x-data="lateFeeBulkForm()" class="overflow-y-auto overscroll-contain" style="max-height: calc(100dvh - 9rem)">
        <form method="POST" action="{{ $restoring ? route('late-fees.restore') : route('late-fees.waive') }}" x-on:submit="submit($event)">
            @csrf
            {{-- ช่องเดียวคั่นด้วยจุลภาค: "ทั้งหมด" อาจเกิน max_input_vars ของ PHP (1000 ช่อง) ถ้าส่งเป็น ids[] จะถูกตัดเงียบ ๆ --}}
            <input type="hidden" name="ids" :value="ids.join(',')">

            <p class="text-sm font-bold text-gray-900" x-text="heading"></p>
            <p class="text-xs text-gray-500" x-text="ids.length > 1 ? ids.length + ' บิล · {{ $restoring ? 'ค่าปรับที่จะกลับมาคิด ประมาณ' : 'ค่าปรับโดยประมาณรวม' }} ' + money(total) : ''"></p>

            <ul class="mt-3 max-h-52 overflow-y-auto overscroll-contain rounded-xl border border-gray-200 divide-y divide-gray-100">
                <template x-for="row in rows" :key="row.id">
                    <li class="flex items-start justify-between gap-3 px-3 py-2">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900" x-text="row.label"></p>
                            <p class="text-xs text-gray-500 truncate" x-text="row.property"></p>
                            @if($restoring)<p class="text-xs text-gray-500" x-show="row.by" x-text="row.by"></p>@endif
                        </div>
                        <p class="flex-shrink-0 text-sm font-bold tabular-nums text-gray-900" x-show="!row.charged && Number(row.amount) > 0" x-text="money(row.amount)"></p>
                        <p class="flex-shrink-0 text-xs font-semibold text-gray-500" x-show="row.charged || !(Number(row.amount) > 0)" x-text="row.charged ? 'มีใบค่าปรับเดิม' : (row.unbilled ? 'ยังไม่ออกใบแจ้งหนี้' : 'ไม่มีค่าปรับ')"></p>
                    </li>
                </template>
            </ul>

            <div class="mt-3">
                <x-form.input name="reason" label="เหตุผล (ไม่บังคับ)" :placeholder="$restoring ? 'เช่น ตั้งไม่คิดผิดบิล / ลูกค้าไม่ได้โอนตรงเวลาจริง' : 'เช่น ลูกค้าโอนตรงเวลา แต่แนบสลิปช้า'" maxlength="200" x-model="reason" />
            </div>

            <ul class="mt-3 space-y-1 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs leading-5 text-amber-900 list-disc pl-7">
                @if($restoring)
                    <li>บิลกลับไปอยู่ในรายการคิดค่าปรับตามสถานะการชำระ ค่าปรับนับตามวันจริงเหมือนไม่เคยตั้งไม่คิด บิลที่ยังไม่ชำระ ค่าปรับเพิ่มทุกวัน</li>
                    <li>{{ $canIssue ? 'ยังไม่ได้ออกใบค่าปรับให้ลูกค้า กด "ออกใบค่าปรับ" ที่แถวของบิลอีกครั้ง หรือตั้งไม่คิดใหม่ได้' : 'ยังไม่ได้ออกใบค่าปรับให้ลูกค้า แอดมินเป็นผู้ออกใบ หรือตั้งไม่คิดใหม่ได้' }}</li>
                    <li x-show="closed" x-cloak><span x-text="closed"></span> บิลเป็นสัญญาที่ปิดแล้ว ออกใบค่าปรับเองไม่ได้ ถ้าจะเก็บให้แจ้งแอดมิน</li>
                    <li x-show="charged" x-cloak><span x-text="charged"></span> บิลมีใบค่าปรับเดิมอยู่แล้ว กลับไปที่แท็บ "ออกใบค่าปรับแล้ว"</li>
                    <li x-show="unbilled" x-cloak><span x-text="unbilled"></span> บิลยังไม่ได้ออกใบแจ้งหนี้ค่าเช่า/น้ำไฟ (ยังไม่ได้เรียกเก็บ) จึงไม่มีค่าปรับ และจะไม่อยู่ในรายการ</li>
                @else
                    <li>ลูกค้าไม่ต้องจ่ายค่าปรับของบิลเหล่านี้ บิลที่ยังไม่ชำระ ค่าปรับจะไม่เพิ่มอีกแม้จ่ายช้ากว่านี้</li>
                    <li>บิลย้ายไปแท็บ "ไม่คิดค่าปรับ" ถ้าตั้งผิดหรือเปลี่ยนใจ กด "กลับมาคิดค่าปรับ" ที่แท็บนั้นได้</li>
                @endif
                <li>ทีมงานเห็นชื่อคุณและเหตุผลในประวัติของบิล</li>
            </ul>

            <div class="sticky bottom-0 mt-3 bg-white pt-2">
                <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                    <button type="button" onclick="closeModal('late-fee-bulk-modal')"
                            class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors">ยกเลิก</button>
                    <button type="submit" :disabled="sending || !ids.length"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold rounded-xl bg-brand-600 hover:bg-brand-700 text-white transition-colors disabled:opacity-60">
                        <svg x-show="sending" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                        <span x-text="sending ? 'กำลังบันทึก...' : (ids.length > 1 ? @js($bulkVerb.' ') + ids.length + ' บิล' : @js('ยืนยัน'.$bulkVerb))"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</x-modal>

@push('scripts')
<script>
    window.lateFeeBulkRows = @json($bulkRows->isEmpty() ? new \stdClass : $bulkRows);

    function lateFeeMoney(n) {
        return '฿' + Number(n).toLocaleString('en-US', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
    }

    function openLateFeeBulk(ids, heading) {
        const scope = document.getElementById('late-fee-bulk-scope');
        ids = (ids || []).map(String).filter(id => window.lateFeeBulkRows[id]);
        if (!scope || !ids.length) return;
        Alpine.$data(scope).open(ids, heading);
        openModal('late-fee-bulk-modal');
    }

    // ทุกบิลของเดือนนี้ในแท็บที่ดูอยู่ (ทุกหน้า)
    function openLateFeeBulkMonth(ym, heading) {
        openLateFeeBulk(Object.keys(window.lateFeeBulkRows).filter(id => window.lateFeeBulkRows[id].month === ym), heading);
    }

    // ทุกบิลในแท็บที่ดูอยู่ ทุกเดือน ทุกหน้า (ตอนดูทุกเดือน)
    function openLateFeeBulkAll(heading) {
        openLateFeeBulk(Object.keys(window.lateFeeBulkRows), heading);
    }

    function lateFeeBulkForm() {
        return {
            ids: [],
            heading: '',
            reason: '',
            sending: false,
            get rows() {
                return this.ids.map(id => Object.assign({ id }, window.lateFeeBulkRows[id]));
            },
            get total() {
                return this.rows.reduce((sum, row) => sum + Number(row.amount || 0), 0);
            },
            get closed() {
                return this.rows.filter(row => row.closed && !row.charged).length;
            },
            get charged() {
                return this.rows.filter(row => row.charged).length;
            },
            get unbilled() {
                return this.rows.filter(row => row.unbilled).length;
            },
            money: lateFeeMoney,
            open(ids, heading) {
                this.ids = ids;
                this.heading = heading || (ids.length === 1 ? window.lateFeeBulkRows[ids[0]].label : 'บิลที่เลือก');
                this.reason = '';
                this.sending = false;
            },
            submit(event) {
                if (this.sending || !this.ids.length) {
                    event.preventDefault();
                    return;
                }
                this.sending = true;
            },
        };
    }

    // ช่องเลือกในแถว: pageIds = บิลที่เลือกได้ในหน้านี้ (ช่อง "เลือกทั้งหน้า")
    function lateFeePick(pageIds) {
        return {
            picked: [],
            pageIds: pageIds.map(String),
            get total() {
                return this.picked.reduce((sum, id) => sum + Number((window.lateFeeBulkRows[id] || {}).amount || 0), 0);
            },
            get allPage() {
                return this.pageIds.length > 0 && this.pageIds.every(id => this.picked.includes(id));
            },
            togglePage(on) {
                this.picked = on ? Array.from(new Set(this.picked.concat(this.pageIds))) : this.picked.filter(id => !this.pageIds.includes(id));
            },
            money: lateFeeMoney,
            openPicked() {
                openLateFeeBulk(this.picked, this.picked.length === 1 ? null : 'บิลที่เลือก ' + this.picked.length + ' บิล');
            },
        };
    }
</script>
@endpush
