<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class HrPaymentRecord extends Model
{
    use SoftDeletes;

    protected $table = 'hr_payment_records';

    protected $guarded = [];

    protected $casts = [
        'payment_slips'         => 'array',
        'payment_slip_batches'  => 'array',
        'rental_type_tags'      => 'array',
        'due_date'              => 'date',
        'paid_at'               => 'datetime',
        'verified_at'           => 'datetime',
        'amount'                => 'decimal:2',
    ];

    public function booking()
    {
        return $this->belongsTo(HrBooking::class, 'booking_id');
    }

    /**
     * แอดมินผู้อนุมัติ/ตรวจสอบสลิปโอนเงินของรายการนี้ (verified_by) - คนละคนกับ hr_invoices.approved_by
     * ที่เป็นผู้อนุมัติตัวใบแจ้งหนี้ ดู happyest PaymentRecord::verifiedBy()
     */
    public function verifiedBy()
    {
        return $this->belongsTo(HrAdmin::class, 'verified_by');
    }

    public static function rentalTypeLabels(): array
    {
        return [
            'rent'           => 'ค่าเช่า',
            'land_tax'       => 'ค่าภาษีที่ดิน',
            'side_area'      => 'ค่าเช่าพื้นที่ด้านข้าง',
            'utility'        => 'ค่าน้ำ/ไฟ',
            'deposit'        => 'เงินมัดจำ',
            'processing_fee' => 'ค่าดำเนินการ',
        ];
    }

    /**
     * ประเภทค่าเช่าที่เลือกได้จริงสำหรับบิลนี้เท่านั้น (ไม่ใช่โชว์ครบทุกปุ่มเสมอ) - เหมือนกับ $pmtApplicableTags
     * ใน happyest admin/payments/index.blade.php (SlipVerificationPanelService::applicableTags())
     * ฝั่ง agent ไม่มีการแนบสลิปรวมค่าเช่า+ค่าน้ำ/ไฟ (ดู PropertyBillingController::uploadSlip()) จึงไม่มี 'utility' ในค่าเช่า
     */
    public function applicableRentalTypeTags(): array
    {
        return match (true) {
            in_array($this->payment_type, ['deposit', 'processing_fee', 'late_fee'], true) => [],
            $this->payment_type === 'utility' => ['utility'],
            default => array_values(array_filter([
                'rent',
                ((float) ($this->land_tax_amount ?? 0) > 0) ? 'land_tax' : null,
                ((float) ($this->side_area_amount ?? 0) > 0) ? 'side_area' : null,
            ])),
        };
    }

    public function getTypeLabel(): string
    {
        if ($this->payment_type === 'deposit') {
            $phase = (int) $this->deposit_phase;
            if ($phase === 1) {
                return 'เงินมัดจำงวดที่ 1';
            }
            if ($phase === 2) {
                return 'เงินมัดจำงวดที่ 2';
            }

            return 'เงินมัดจำ';
        }

        return match ($this->payment_type) {
            'monthly_rent'   => "ค่าเช่ารายเดือน เดือนที่ {$this->month_number}",
            'processing_fee' => 'ค่าดำเนินการ',
            'late_fee'       => "ค่าปรับ{$this->lateFeeSourceName()}ล่าช้า" . ($this->month_number ? " เดือนที่ {$this->month_number}" : ''),
            'utility'        => 'ค่าน้ำ/ไฟ' . ($this->month_number ? " เดือนที่ {$this->month_number}" : ''),
            default          => $this->payment_type,
        };
    }

    public function getStatusLabel(): string
    {
        return match ($this->payment_status) {
            'pending'              => 'รอชำระ',
            'pending_verification' => 'รอตรวจสอบ',
            'partially_paid'       => 'ชำระบางส่วน',
            'paid'                 => 'ชำระแล้ว',
            'failed'               => 'ถูกปฏิเสธ',
            'refunded'             => 'คืนเงิน',
            default                => $this->payment_status,
        };
    }

    public function getStatusColor(): string
    {
        return match ($this->payment_status) {
            'pending'              => 'yellow',
            'pending_verification' => 'blue',
            'partially_paid'       => 'orange',
            'paid'                 => 'green',
            'failed'               => 'red',
            'refunded'             => 'gray',
            default                => 'gray',
        };
    }

    /**
     * ชื่อบิลสั้น ๆ ที่ระบุเดือนชัดเจน เช่น "ค่าเช่า พ.ย. 69" / "ค่าน้ำ/ไฟ พ.ย. 69" - ใช้แสดงในรายการสถานะสลิป
     * ให้ผู้บริหารโครงการรู้ทันทีว่าบิลไหนแนบแล้ว บิลไหนยังค้าง (เดือนอ้างอิงจาก due_date เหมือนตัวกรองเดือน)
     */
    public function getBillLabel(): string
    {
        $months = [1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.', 5 => 'พ.ค.', 6 => 'มิ.ย.',
            7 => 'ก.ค.', 8 => 'ส.ค.', 9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.'];
        $period = $this->due_date
            ? ' ' . $months[(int) $this->due_date->format('n')] . ' ' . substr((string) ((int) $this->due_date->format('Y') + 543), -2)
            : '';

        return match ($this->payment_type) {
            'monthly_rent'   => 'ค่าเช่า' . $period,
            'utility'        => 'ค่าน้ำ/ไฟ' . $period,
            'late_fee'       => ($this->lateFeeSourceName() ? "ค่าปรับ{$this->lateFeeSourceName()}" : 'ค่าปรับล่าช้า') . $period,
            'deposit'        => 'เงินมัดจำงวดที่ ' . ((int) $this->deposit_phase ?: 1),
            'processing_fee' => 'ค่าดำเนินการ',
            default          => $this->getTypeLabel(),
        };
    }

    /**
     * สถานะสลิปสำหรับแสดงผลให้ผู้บริหารโครงการ - ใช้ร่วมกันทั้งหน้ารายการ (/properties) และหน้ารอบบิล
     * (/properties/{id}) เพื่อให้ตัวเลขและคำอธิบายตรงกันทุกจุด:
     *   needed    = ถึงกำหนดแล้ว ยังไม่แนบ และแนบได้ตอนนี้
     *   rejected  = ทีมงานปฏิเสธสลิปเดิม ต้องแนบใหม่ (ไฟล์เดิมยังเก็บไว้ดูได้)
     *   noinvoice = ถึงกำหนดแล้วแต่ยังไม่เปิดใบแจ้งหนี้ ผู้บริหารยังแนบไม่ได้
     *   locked    = ถึงกำหนดแล้วแต่แนบไม่ได้ด้วยขั้นตอนอื่น (เช่น รอสัญญา/ชำระมัดจำก่อน)
     *   verify    = แนบแล้ว รอทีมงานตรวจสอบ
     *   partial   = ทีมงานอนุมัติบางส่วนแล้ว ยังชำระไม่ครบ (partially_paid ของ happyest)
     *   paid      = ตรวจสอบเสร็จ ชำระแล้ว
     *   future    = ยังไม่ถึงรอบ (ครบกำหนดหลังสิ้นเดือนนี้)
     *   null      = ไม่ต้องแสดง (เช่น คืนเงินแล้ว หรือไม่อยู่ในเงื่อนไขแนบสลิป)
     *
     * $eligible = false เมื่อทรัพย์ว่าง / การจองยังเป็น deposit_confirmed (ไม่นับว่าค้างแนบ เหมือนเดิม)
     * ยกเว้นค่าปรับที่ออกใบแจ้งหนี้ค่าปรับแล้ว: ผู้เช่าต้องจ่ายตอนนี้ จึงนับว่าต้องแนบเสมอ แม้การจองยังเป็น deposit_confirmed
     * ทรัพย์ว่าง หรือครบกำหนด (ออกใบ + 7 วัน) เลยสิ้นเดือนไปแล้ว (ผู้ใช้ 2026-12-18 "ถ้ามีการสร้างใบแจ้งหนี้ค่าปรับ ต้องแสดงจำนวน")
     */
    public function slipUiState(HrBooking $booking, bool $eligible = true, ?\Carbon\Carbon $dueUntil = null): ?string
    {
        $dueUntil ??= now()->endOfMonth();

        switch ($this->payment_status) {
            case 'paid':
                return 'paid';
            case 'pending_verification':
                return 'verify';
            case 'partially_paid':
                return 'partial';
            case 'pending':
            case 'failed':
                $issuedLateFee = $this->payment_type === 'late_fee' && $this->hasIssuedLateFeeInvoice($booking);
                if (! $eligible && ! $issuedLateFee) {
                    return null;
                }
                if (! $issuedLateFee && $this->due_date && $this->due_date->gt($dueUntil)) {
                    return 'future';
                }
                if ($this->canUploadSlip($booking)) {
                    $hadSlip = filled($this->rejection_reason) || $this->payment_slip_path || ! empty($this->payment_slips);

                    return ($this->payment_status === 'failed' && $hadSlip) ? 'rejected' : 'needed';
                }

                return (in_array($this->payment_type, ['monthly_rent', 'utility'], true) && ! $this->hasIssuedInvoice($booking))
                    ? 'noinvoice'
                    : 'locked';
        }

        return null;
    }

    /**
     * เวลาที่แนบสลิปรอบล่าสุดจริง (uploaded_at ของ batch) - ไม่ใช่วันที่โอน ใช้บอกผู้บริหารว่า "แนบเมื่อไหร่"
     * ข้อมูลเก่าที่ไม่มี batch ใช้ paid_at แทน
     */
    public function lastSlipUploadedAt(): ?\Carbon\Carbon
    {
        $batches = $this->payment_slip_batches ?? [];
        $last = end($batches);
        if (is_array($last) && ! empty($last['uploaded_at'])) {
            return \Carbon\Carbon::parse($last['uploaded_at']);
        }

        return $this->paid_at;
    }

    /**
     * ใครแนบสลิปแต่ละรอบ และแนบเมื่อไหร่ - อ่านจาก payment_slip_batches (ผู้แนบ = uploaded_by_type แบบเดียวกับ happyest
     * PaymentReviewContextService::uploaderLabel()) · ช่องทาง (ไลน์/เว็บ) บอกเฉพาะรอบที่ผู้เช่าแนบเอง (ผู้ใช้ 2026-12-19):
     *   customer ไม่มี via = หน้าชำระเงินบนเว็บไซต์ · via line = ปุ่มแนบสลิปในการ์ดไลน์ · line_chat = ส่งรูปสลิปในแชทไลน์
     * "คุณ" = รอบของผู้บริหารที่ดูอยู่ (uploaded_by_agent_id ของรอบจากหน้าไลน์ผู้บริหาร หรือชื่อตรงกับ session agent_name
     * ที่แอปนี้บันทึก) · สลิปเก่าก่อนมี batch = 1 รอบ legacy ไม่รู้ผู้แนบ/เวลาแนบ (paid_at คือวันที่โอน ไม่ใช่เวลาแนบ)
     * คืน [tone, label (ประโยค), name (ชื่อผู้แนบ ถ้ามี), channel line|web|null, channel_detail, at, legacy, files]
     */
    public function slipRounds(?int $viewerAgentId = null, ?string $viewerName = null): array
    {
        $batches = array_values(array_filter((array) ($this->payment_slip_batches ?? []), 'is_array'));
        if (! $batches) {
            $paths = $this->payment_slips ?: ($this->payment_slip_path ? [$this->payment_slip_path] : []);

            return $paths ? [[
                'tone' => 'legacy', 'label' => 'ไม่มีข้อมูลผู้แนบ', 'name' => null, 'channel' => null,
                'channel_detail' => null, 'at' => null, 'legacy' => true, 'files' => count($paths),
            ]] : [];
        }

        $viewerName = trim((string) $viewerName);
        $rounds = [];
        foreach ($batches as $b) {
            $type = $b['uploaded_by_type'] ?? null;
            $via = (string) ($b['via'] ?? '');
            $name = trim((string) ($b['uploaded_by_name'] ?? '')) ?: null;
            $channel = null;
            $detail = null;

            if ($type === 'agent_manager') {
                $mine = isset($b['uploaded_by_agent_id'])
                    ? $viewerAgentId && (int) $b['uploaded_by_agent_id'] === $viewerAgentId
                    : $viewerName !== '' && $name === $viewerName;
                [$tone, $label] = $mine ? ['you', 'คุณแนบเอง'] : ['manager', 'ผู้บริหารโครงการแนบให้'];
                if ($mine) {
                    $name = null;
                }
            } else {
                [$tone, $label] = match ($type) {
                    'customer' => ['tenant', 'ผู้เช่าแนบเอง'],
                    'admin' => ['admin', 'แอดมินแนบให้'],
                    'agent' => ['agent', 'ตัวแทนแนบให้'],
                    'system' => ['system', 'ระบบแนบให้อัตโนมัติ'],
                    default => ['unknown', 'ไม่ทราบผู้แนบ'],
                };
                if ($type === 'customer') {
                    [$channel, $detail] = match ($via) {
                        'line_chat' => ['line', 'ผู้เช่าส่งรูปสลิปในแชทไลน์'],
                        'line' => ['line', 'ผู้เช่ากดแนบสลิปจากการ์ดในไลน์'],
                        default => ['web', 'ผู้เช่าแนบที่หน้าชำระเงินบนเว็บไซต์'],
                    };
                }
                if (! in_array($type, ['admin', 'agent'], true)) {
                    $name = null; // ชื่อบอกเฉพาะแอดมิน/ตัวแทน (ผู้เช่าไม่มีชื่อในรอบ, ระบบเขียนชื่อ "ระบบจับคู่สลิป")
                }
            }

            $rounds[] = [
                'tone' => $tone,
                'label' => $label,
                'name' => $name,
                'channel' => $channel,
                'channel_detail' => $detail,
                'at' => ! empty($b['uploaded_at'])
                    ? \Carbon\Carbon::parse($b['uploaded_at'])->timezone(config('app.timezone'))
                    : null,
                'legacy' => false,
                'files' => count((array) ($b['paths'] ?? [])),
            ];
        }

        return $rounds;
    }

    /** ยอดคงเหลือของรายการที่ชำระบางส่วน = ยอดตามใบแจ้งหนี้ - ยอดที่ทีมงานยืนยันแล้ว */
    public function remainingAfterPartial(float $effectiveAmount): float
    {
        return max(0.0, round($effectiveAmount - (float) $this->amount_paid, 2));
    }

    public function isPhase2Deposit(): bool
    {
        return $this->payment_type === 'deposit' && (int) $this->deposit_phase === 2;
    }

    /**
     * แนบสลิปรอบใหม่ (batch) เข้า payment_slip_batches - รองรับหลายรอบโอน/หลายวันที่ต่อ 1 บิลเดียวกัน
     * (เช่น จ่ายค่าเช่าบางส่วนวันนี้ ส่วนที่เหลือวันหลัง) โดยไม่ล้างของเดิม ต่างจาก update() ตรงๆ
     * ที่เขียนทับ payment_slips/paid_at ทั้งก้อน - ยังคง mirror payment_slips/payment_slip_path (flat)
     * ไว้เหมือนเดิมเพื่อไม่ให้โค้ดจุดอื่นที่อ่าน field เดิม (viewSlip by index ฯลฯ) พัง
     */
    public function appendSlipBatch(array $paths, \Carbon\Carbon $transferDate, array $tags = [], string $uploadedByType = 'agent_manager', ?string $uploadedByName = null): void
    {
        $batches = $this->payment_slip_batches ?? [];
        $batches[] = [
            'paths' => $paths,
            'transfer_date' => $transferDate->toDateString(),
            'rental_type_tags' => array_values($tags),
            'uploaded_by_type' => $uploadedByType,
            'uploaded_by_name' => $uploadedByName,
            'uploaded_at' => now()->toIso8601String(),
        ];

        $existingSlips = $this->payment_slips ?? [];
        $allSlips = array_merge($existingSlips, $paths);

        $this->update([
            'payment_slip_batches' => $batches,
            'payment_slips' => $allSlips,
            'payment_slip_path' => $allSlips[0] ?? null,
            'payment_status' => 'pending_verification',
            'paid_at' => $transferDate,
        ]);
    }

    /**
     * ค่าเช่ารายเดือนและค่าน้ำ/ไฟต้องมีใบแจ้งหนี้ (hr_invoices, status=approved)
     * ของงวดนั้นก่อนถึงจะแนบสลิปได้ mirror ของ resolveInvoiceMatch() ฝั่ง happyest -
     * ประเภทอื่น (มัดจำ/ค่าดำเนินการ) ไม่ต้องมีใบแจ้งหนี้
     */
    public function hasIssuedInvoice(?HrBooking $booking = null): bool
    {
        if (! in_array($this->payment_type, ['monthly_rent', 'utility'], true) || ! $this->due_date) {
            return true;
        }

        $booking = $booking ?? $this->booking;
        if (! $booking) {
            return false;
        }

        $invoices = $booking->relationLoaded('invoices')
            ? $booking->invoices
            : $booking->invoices()->get();

        $invoiceType = $this->payment_type === 'utility' ? 'utility' : 'monthly_rent';
        $billingMonth = $this->payment_type === 'utility'
            ? $this->due_date->copy()->subMonth()->format('Y-m')
            : $this->due_date->format('Y-m');

        return $invoices->contains(fn ($inv) => $inv->invoice_type === $invoiceType
            && $inv->status === 'approved'
            && $inv->billing_month === $billingMonth);
    }

    /**
     * ค่าปรับรายการนี้มีใบแจ้งหนี้ค่าปรับที่อนุมัติแล้ว (ออกจาก /late-fees หรือแอดมิน) - จับคู่ด้วย key ของบิลต้นทาง
     * เหมือน resolveInvoiceMatch() · ใช้ invoices/paymentRecords ที่โหลดมากับการจอง ไม่ถามฐานข้อมูลต่อรายการ
     */
    public function hasIssuedLateFeeInvoice(HrBooking $booking): bool
    {
        if ($this->payment_type !== 'late_fee') {
            return false;
        }

        $invoices = ($booking->relationLoaded('invoices') ? $booking->invoices : $booking->invoices()->get())
            ->where('invoice_type', 'late_fee')
            ->where('status', 'approved');
        if ($invoices->isEmpty()) {
            return false;
        }

        $source = $this->source_payment_record_id && $booking->relationLoaded('paymentRecords')
            ? $booking->paymentRecords->firstWhere('id', $this->source_payment_record_id)
            : null;
        $key = ($source ?? ($this->source_payment_record_id ? self::find($this->source_payment_record_id) : null))?->lateFeeInvoiceKey();

        return $key ? $invoices->contains(fn ($inv) => $inv->matchesLateFeeKey($key)) : true;
    }

    /**
     * วันสุดท้ายที่ลูกค้าโอนแล้วยังไม่มีค่าปรับ (popup แนบสลิปเตือนเมื่อวันที่โอนที่เลือกเลยวันนี้) = grace_end ของ
     * LateFees::calculate() (สำเนา happyest LateFeeService) ค่าปรับนับถึงวันที่โอน (paid_at) ที่ผู้บริหารกรอก
     * null = บิลนี้ไม่มีค่าปรับ (ไม่ใช่ค่าเช่า/ค่าน้ำไฟ ไม่มีวันครบกำหนด หรือแอดมินยกเว้นค่าปรับแล้ว)
     */
    public function lateFeeFreeUntil(?HrBooking $booking = null): ?array
    {
        if (! in_array($this->payment_type, ['monthly_rent', 'utility'], true) || ! $this->due_date || $this->late_fee_waived || $this->late_fee_waived_at) {
            return null;
        }

        $calc = \App\Helpers\LateFees::calculate($this, $booking ?? $this->booking);

        return [
            'due' => $calc['due_date']->toDateString(),
            'due_label' => \App\Helpers\ThaiDate::format($calc['due_date'], 'j M Y'),
            'from_issue' => $calc['counted_from_issue'],
            'free_until' => $calc['grace_end']->toDateString(),
            'free_until_label' => \App\Helpers\ThaiDate::format($calc['grace_end'], 'j M Y'),
        ];
    }

    public function canUploadSlip(?HrBooking $booking = null, bool $ignoreInvoiceCheck = false): bool
    {
        if (! in_array($this->payment_status, ['pending', 'failed', 'pending_verification'], true)) {
            return false;
        }

        $booking = $booking ?? $this->booking;
        if (! $booking) {
            return false;
        }

        $isPhase2Deposit = $this->isPhase2Deposit();

        if (
            (in_array($this->payment_type, HrBooking::finalPaymentTypes(), true) || $isPhase2Deposit)
            && ! $booking->isContractSent()
            && ! $booking->allow_pay_before_contract
        ) {
            return false;
        }

        if (! $isPhase2Deposit && ! in_array($this->payment_type, $booking->allowedPaymentTypesForCurrentPhase(), true)) {
            return false;
        }

        if (! $ignoreInvoiceCheck && ! $this->hasIssuedInvoice($booking)) {
            return false;
        }

        return true;
    }

    /** บิลที่ชำระช้าจนเกิดค่าปรับรายการนี้ (ค่าเช่า หรือค่าน้ำ/ไฟ) - ใช้รายการที่โหลดมากับการจองก่อน ไม่มีค่อยถามฐานข้อมูล */
    public function lateFeeSource(): ?self
    {
        if ($this->payment_type !== 'late_fee' || ! $this->source_payment_record_id) {
            return null;
        }
        if (! $this->relationLoaded('lateFeeSourceRecord')) {
            $booking = $this->relationLoaded('booking') ? $this->booking : null;
            $source = $booking?->relationLoaded('paymentRecords')
                ? $booking->paymentRecords->firstWhere('id', $this->source_payment_record_id)
                : null;
            $this->setRelation('lateFeeSourceRecord', $source ?? self::find($this->source_payment_record_id));
        }

        return $this->getRelation('lateFeeSourceRecord');
    }

    /** "ค่าเช่า" / "ค่าน้ำ/ไฟ" ('' = ไม่พบต้นทาง) - เดือนเดียวกันโดนปรับได้ทั้งสองอย่าง ไม่ระบุแล้วดูเหมือนรายการซ้ำ */
    private function lateFeeSourceName(): string
    {
        $source = $this->lateFeeSource();

        return $source ? ($source->payment_type === 'utility' ? 'ค่าน้ำ/ไฟ' : 'ค่าเช่า') : '';
    }

    /** "ปรับจากค่าน้ำ/ไฟ งวด พ.ย. 2569" - งวดเดียวกับที่ใบแจ้งหนี้ค่าปรับเขียน (น้ำ/ไฟ = เดือนที่ใช้) */
    public function lateFeeDetailLabel(): ?string
    {
        $key = $this->lateFeeSource()?->lateFeeInvoiceKey();

        return $key
            ? "ปรับจาก{$this->lateFeeSourceName()} งวด " . \App\Helpers\ThaiDate::format($key[1] . '-01', 'M Y')
            : null;
    }

    /**
     * เรียกบนรายการต้นทางของค่าปรับ (ค่าเช่า หรือค่าน้ำ/ไฟ ที่ชำระช้า): ใบค่าปรับที่คู่กันคือ [invoice_sub_type, billing_month]
     * ค่าเช่า = [null, เดือนครบกำหนด] · น้ำ/ไฟ = ['utility', เดือนที่ใช้จริง] - เหมือน happyest PaymentRecord::lateFeeInvoiceKey()
     */
    public function lateFeeInvoiceKey(): ?array
    {
        if (! $this->due_date) {
            return null;
        }

        return $this->payment_type === 'utility'
            ? ['utility', $this->due_date->copy()->subMonthNoOverflow()->format('Y-m')]
            : [null, $this->due_date->format('Y-m')];
    }

    /**
     * จับคู่กับใบแจ้งหนี้จริง (hr_invoices) ถ้ามี แล้วคืนยอดสุทธิ/ผู้รับเงินจริงจากใบแจ้งหนี้นั้น แทนการคำนวณสด
     * จาก Property/Booking config - พอร์ตมาจาก happyest PaymentRecord::resolveInvoiceMatch() (ดู
     * C:\laragon\www\happyest\app\Models\PaymentRecord.php) เพื่อให้หน้ารอบบิลของ agent ยึดยอด/ผู้รับเงินตาม
     * ใบแจ้งหนี้จริงในระบบ admin/invoices เหมือนฝั่งลูกค้า ไม่ใช่ config สดที่อาจเปลี่ยนไปแล้วหลังออกใบ
     *
     * ต้อง setRelation('booking', ...) ไว้ก่อนเรียกเป็นชุด กัน lazy-load ต่อ record (ดู
     * PropertyBillingController::show())
     *
     * $approvedOnly = true จำกัดเฉพาะใบแจ้งหนี้ที่อนุมัติแล้ว (status=approved) - ใช้เสมอที่นี่เพราะหน้ารอบบิล
     * ของ agent แสดงยอด/บัญชีให้ผู้จัดการทรัพย์เห็นตรง ไม่ควรอิงใบที่ยังไม่อนุมัติซึ่งอาจเปลี่ยนได้
     */
    public function resolveInvoiceMatch(bool $approvedOnly = false): array
    {
        $pool = $this->booking?->invoices?->whereNotIn('status', ['cancelled', 'voided']) ?? collect();
        if ($approvedOnly) {
            $pool = $pool->where('status', 'approved');
        }
        $list = match ($this->payment_type) {
            // ไม่ ->take(1) เพราะ billing_route='both' ตอนสร้างใบแยกเป็น 2 แถวเสมอ (company + investor) -
            // เอาแค่ 1 จะทิ้งอีกฝั่งไป ทำให้ยอดรวมจริงต่ำกว่าความเป็นจริง
            'deposit' => $pool->where('invoice_type', 'deposit')
                ->filter(fn ($inv) => is_null($this->deposit_phase) || is_null($inv->deposit_phase) || $inv->deposit_phase == $this->deposit_phase)
                ->values(),
            'processing_fee' => $pool->where('invoice_type', 'service_fee')->values(),
            'monthly_rent' => $pool->where('invoice_type', 'monthly_rent')
                ->when($this->due_date, fn ($c) => $c->where('billing_month', $this->due_date->format('Y-m')))
                ->values(),
            'utility' => $pool->where('invoice_type', 'utility')
                ->when($this->due_date, fn ($c) => $c->filter(
                    fn ($inv) => $inv->billing_month === $this->due_date->copy()->subMonth()->format('Y-m')
                ))
                ->values(),
            'late_fee' => $pool->where('invoice_type', 'late_fee')
                ->when($this->source_payment_record_id, function ($c) {
                    // key แยกค่าเช่า/น้ำไฟ (ครบกำหนดวันเดียวกัน) - เทียบแค่เดือนจะหยิบใบค่าปรับสลับกัน เหมือน happyest
                    $key = $this->booking?->paymentRecords?->firstWhere('id', $this->source_payment_record_id)?->lateFeeInvoiceKey();

                    return $key ? $c->filter(fn ($inv) => $inv->matchesLateFeeKey($key)) : $c;
                })
                ->values(),
            default => collect(),
        };

        if ($list->isEmpty()) {
            // ยังไม่มีใบแจ้งหนี้จริงผูกอยู่ - พรีวิวยอดที่ใบแจ้งหนี้จะออกจริงด้วยสูตรเดียวกัน (เฉพาะค่าเช่ารายเดือน)
            // แทนการคืน null เฉยๆ กันไม่ให้ต่ำกว่ายอดจริงที่ใบแจ้งหนี้จะออกในที่สุด (เช่นภาษีที่ดินที่ไม่ได้หัก
            // ณ ที่จ่ายของตัวเอง)
            return [
                'invoices' => $list,
                'net_total' => $this->payment_type === 'monthly_rent' ? $this->previewNetTotal() : null,
                'split' => null,
            ];
        }

        $list->each(function ($inv) {
            $inv->setRelation('booking', $this->booking);
            $inv->setRelation('property', $this->booking?->property);
        });

        $netTotal = 0.0;
        $split = ['company' => 0.0, 'investor' => 0.0];
        foreach ($list as $inv) {
            $bd = \App\Services\InvoiceBreakdownService::computeDisplayBreakdown($inv);
            // ยอดที่ต้องโอนจริงเสมอคือ net (หลังหัก ณ ที่จ่าย) + VAT ไม่ว่า billing_route ใด - ห้ามใช้ total_due
            // แบบ happyest เพราะฝั่ง company ไม่ได้หัก WHT ออก (คือยอดตามใบกำกับภาษี ไม่ใช่ยอดเงินที่โอนจริง)
            $bdNetWithVat = round($bd['net_payable'] + $bd['vat_amount'], 2);
            $routeKey = $inv->billing_route === 'investor' ? 'investor' : 'company';
            $split[$routeKey] += $bdNetWithVat;
            $netTotal += $bdNetWithVat;
        }
        $netTotal = round($netTotal, 2);
        $split['company'] = round($split['company'], 2);
        $split['investor'] = round($split['investor'], 2);

        return [
            'invoices' => $list,
            'net_total' => $netTotal,
            'split' => $split,
        ];
    }

    /**
     * ยอด net_total แบบพรีวิว สำหรับ monthly_rent record ที่ยังไม่มีใบแจ้งหนี้จริงผูกอยู่ - พอร์ตมาจาก happyest
     * PaymentRecord::previewNetTotal() คืน null เมื่อไม่ใช่นิติบุคคล/ไม่มีอัตราหัก ณ ที่จ่าย (grossFactor=1 →
     * เท่ากับ amount ดิบอยู่แล้ว ไม่ต้อง override)
     */
    public function previewNetTotal(): ?float
    {
        $booking = $this->booking;
        $property = $booking?->property;
        if (! $booking || ! $property) {
            return null;
        }

        $isJuristic = ($booking->renter_type ?? '') === 'juristic';
        $whtRateRaw = (float) ($booking->withholding_tax_rate ?? 0);
        if (! $isJuristic || $whtRateRaw <= 0) {
            return null;
        }

        $items = [];
        if ((float) ($this->base_rent_amount ?? 0) > 0) {
            $items[] = ['label' => 'ค่าเช่ารายเดือน', 'amount' => (float) $this->base_rent_amount];
        }
        if ((float) ($this->land_tax_amount ?? 0) > 0) {
            $items[] = ['label' => 'ภาษีที่ดินและสิ่งปลูกสร้าง', 'amount' => (float) $this->land_tax_amount];
        }
        if ((float) ($this->stamp_duty_amount ?? 0) > 0) {
            $items[] = ['label' => 'อากรแสตมป์', 'amount' => (float) $this->stamp_duty_amount];
        }
        if (empty($items)) {
            return null;
        }

        $bd = \App\Services\InvoiceBreakdownService::computeDisplayBreakdownPreview(
            $items,
            'monthly_rent',
            $booking->renter_type ?? 'individual',
            $whtRateRaw,
            (bool) ($property->show_withholding_tax_rent ?? true),
            (bool) ($property->show_withholding_tax_land ?? true),
            (bool) ($property->show_withholding_tax_side_area ?? true),
            (bool) ($property->rent_has_vat ?? false),
            (bool) ($property->land_tax_has_vat ?? false),
        );

        return round($bd['net_payable'] + $bd['vat_amount'], 2);
    }

    /**
     * ผู้รับเงินตัวเดียวของรายการนี้ (company/investor) ถ้าระบุได้ชัดเจน - พอร์ตจาก happyest
     * PaymentRecord::singlePaymentRecipient() เพื่อเช็คว่าค่าเช่า+ค่าน้ำ/ไฟงวดเดียวกันแนบสลิปใบเดียวกัน
     * (รวมแถวเดียวกัน) ได้จริงไหม - ดู canShareUtilitySlipWith() คืน null เมื่อแยกจ่าย 2 ผู้รับพร้อมกัน
     */
    public function singlePaymentRecipient(): ?string
    {
        $booking = $this->booking;
        if (! $booking) {
            return null;
        }

        $invoiceMatch = $this->resolveInvoiceMatch(approvedOnly: true);
        if (($invoiceMatch['net_total'] ?? null) !== null && is_array($invoiceMatch['split'] ?? null)) {
            $companyAmount  = round((float) ($invoiceMatch['split']['company'] ?? 0), 2);
            $investorAmount = round((float) ($invoiceMatch['split']['investor'] ?? 0), 2);
            if ($companyAmount > 0 && $investorAmount > 0) {
                return null;
            }
            if ($investorAmount > 0) {
                return 'investor';
            }
            if ($companyAmount > 0) {
                return 'company';
            }
        }

        $property = $booking->property;
        if (! $property) {
            return null;
        }

        if ($this->payment_type === 'utility') {
            return ($property->utility_payment_route ?? 'customer_company') === 'customer_investor'
                ? 'investor'
                : 'company';
        }

        if ($this->payment_type !== 'monthly_rent') {
            return null;
        }

        $routes = [];
        $rentRoute = ($property->payment_condition ?? 'customer_company_investor') === 'customer_investor_company'
            ? 'investor'
            : 'company';
        $routes[] = $rentRoute;

        if ((float) ($this->land_tax_amount ?? 0) > 0) {
            $routes[] = (bool) ($booking->land_tax_to_investor ?? $property->land_tax_to_investor ?? false)
                ? 'investor'
                : 'company';
        }

        if ((float) ($this->stamp_duty_amount ?? 0) > 0) {
            $routes[] = (bool) ($booking->stamp_duty_to_investor ?? $property->stamp_duty_to_investor ?? false)
                ? 'investor'
                : 'company';
        }

        if ((float) ($this->side_area_amount ?? 0) > 0) {
            $routes[] = 'company';
        }

        $routes = array_values(array_unique($routes));

        return count($routes) === 1 ? $routes[0] : null;
    }

    /**
     * เช็คว่ารายการนี้กับอีกรายการ (ค่าเช่า <-> ค่าน้ำ/ไฟ งวดเดียวกัน) แนบสลิปใบเดียวกัน/รวมแสดงแถวเดียวกัน
     * ได้จริงหรือไม่ - due_date ตรงกันและผู้รับเงินเป็นบัญชีเดียวกัน พอร์ตจาก happyest
     * PaymentRecord::canShareUtilitySlipWith()
     */
    public function canShareUtilitySlipWith(HrPaymentRecord $other): bool
    {
        $types = [$this->payment_type, $other->payment_type];
        sort($types);
        if ($types !== ['monthly_rent', 'utility']) {
            return false;
        }

        if (! $this->due_date || ! $other->due_date || $this->due_date->format('Y-m-d') !== $other->due_date->format('Y-m-d')) {
            return false;
        }

        $recipient      = $this->singlePaymentRecipient();
        $otherRecipient = $other->singlePaymentRecipient();

        return $recipient !== null && $recipient === $otherRecipient;
    }
}
