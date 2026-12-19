<?php

namespace App\Helpers;

use App\Models\HrAdmin;
use App\Models\HrPaymentRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * ป๊อปอัปแจ้งเตือนสลิปของผู้บริหารโครงการ (layouts/partials/slip-alerts) - ผู้ใช้ 2026-12-19:
 * "ถ้าแอดมินเป็นคนแนบสลิป และอนุมัติแล้วหรือยังไม่อนุมัติ ให้แจ้งเตือน popup แบบเรียลไทม์" → "ผู้เช่าแนบสลิปแล้ว ทำไมไม่แจ้งเตือน"
 * → "แอดมินไม่ได้แนบนะ ผู้เช่าแนบ ปรับคำ title และต้องรองรับกรณีที่อนุมัติแล้วด้วย ต้องแสดงเตือนเพื่อทราบ"
 *
 * เหตุการณ์ 2 แบบ ในบิลของการจองทุกสถานะของทรัพย์ในความดูแล ภายใน DAYS วันล่าสุด:
 *  - kind upload   = สลิป 1 รอบ (payment_slip_batches) ที่คนอื่นแนบ (BY_TYPES) · id = บิล + รอบ + เวลาแนบ
 *                    มีคนแนบใหม่ในบิลเดิม (หลังรับทราบไปแล้ว) = id ใหม่ แจ้งอีกครั้ง
 *  - kind approved = บิลได้รับการอนุมัติ (ชำระครบ หรือยืนยันยอดบางส่วน) ใครแนบสลิปก็ตาม รวมสลิปที่ผู้บริหารแนบเอง
 *                    · id = บิล + เวลาอนุมัติ: ย้อนการอนุมัติแล้วอนุมัติใหม่ = แจ้งอีกครั้ง
 * หน้าเว็บรวมเหตุการณ์ของบิลเดียวกันที่ยังไม่รับทราบเป็นแถวเดียว (แอดมินแนบแทนผู้เช่า = แนบ + อนุมัติพร้อมกัน)
 * การรับทราบเก็บในเบราว์เซอร์ (localStorage) ไม่ได้เก็บที่ server
 * history() = เหตุการณ์ชุดเดียวกัน ย้อนหลังตาม HISTORY_RANGES สำหรับหน้าประวัติ (/slip-alerts/history, ปุ่มกระดิ่งบนแถบบน)
 */
final class SlipAlerts
{
    /** แจ้งเตือนเหตุการณ์ภายในกี่วัน (เบราว์เซอร์ใหม่ = เห็นรายการที่ยังไม่รับทราบในช่วงนี้) */
    public const DAYS = 7;

    /**
     * ใครแนบแล้วต้องแจ้ง = uploaded_by_type ของ happyest appendSlipBatch() ทุกแบบ ยกเว้น agent_manager
     * (ผู้บริหารโครงการแนบเองจากระบบนี้หรือหน้าไลน์ของผู้บริหาร: ไม่ต้องแจ้งว่าแนบแล้ว แต่แจ้งเมื่ออนุมัติ)
     */
    public const BY_TYPES = ['customer', 'agent', 'admin', 'system'];

    /** ช่องทางที่นับเป็น "ผ่านไลน์" (batch via) */
    private const LINE_VIA = ['line', 'line_chat'];

    /** cache สั้น ๆ ต่อผู้บริหาร กันหลายแท็บถามพร้อมกัน (หน้าเว็บถามทุก 15 วินาที) */
    private const CACHE_SECONDS = 5;

    /**
     * ช่วงที่หน้าประวัติแจ้งเตือนสลิป (/slip-alerts/history) เลือกได้ เป็นวัน → ชื่อปุ่ม (ผู้ใช้ 2026-12-19 "เพิ่มปุ่มประวัติการแจ้งเตือนสลิปทั้งหมด")
     * เหตุการณ์ชุดเดียวกับป๊อปอัป แค่ย้อนหลังได้ไกลกว่า 7 วัน · 0 = ทั้งหมด (สลิปในระบบเริ่ม ก.ค. 2026: ผู้บริหารที่มีมากสุด ~850 รายการ ~0.2 วินาที)
     */
    public const HISTORY_RANGES = [7 => '7 วัน', 30 => '30 วัน', 90 => '90 วัน', 0 => 'ทั้งหมด'];

    public const HISTORY_DEFAULT = 30;

    public static function forManager(string $agentCode): array
    {
        return Cache::remember('slip_alerts:'.$agentCode, self::CACHE_SECONDS, fn () => self::build($agentCode, now()->subDays(self::DAYS)));
    }

    /** หน้าประวัติ: ใหม่สุดก่อน · cache สั้น ๆ ต่อผู้บริหาร + ช่วง (เปลี่ยนแท็บ/หน้า/ค้นหา ไม่ต้องคำนวณใหม่) */
    public static function history(string $agentCode, int $days): array
    {
        $days = array_key_exists($days, self::HISTORY_RANGES) ? $days : self::HISTORY_DEFAULT;

        $since = $days === 0 ? Carbon::create(2000) : now()->subDays($days);

        return Cache::remember('slip_alerts_history:'.$agentCode.':'.$days, 30, fn () => self::build($agentCode, $since));
    }

    private static function build(string $agentCode, Carbon $since): array
    {
        $recentConfirm = DB::table('hr_payment_record_installments')
            ->where('status', 'confirmed')->where('confirmed_at', '>=', $since)->select('payment_record_id');

        $records = HrPaymentRecord::query()
            ->whereIn('booking_id', ManagedAssets::bookings($agentCode)->select('hr_bookings.id'))
            ->where('is_hidden', false)
            ->where(function ($q) use ($since, $recentConfirm) {
                // แนบ: appendSlipBatch() บันทึกผ่าน model = updated_at ขยับทุกครั้งที่แนบ
                // + กรองหยาบด้วย LIKE (รับทั้ง JSON แบบมี/ไม่มีช่องว่างหลัง :) - เช็กทีละรอบจริงด้านล่าง
                $q->where(function ($u) use ($since) {
                    $u->where('updated_at', '>=', $since)->where(function ($t) {
                        foreach (self::BY_TYPES as $type) {
                            $t->orWhere('payment_slip_batches', 'like', '%"uploaded_by_type":%"'.$type.'"%');
                        }
                    });
                })
                // อนุมัติ: เวลาตรวจของแอดมิน/เจ้าของทรัพย์ หรือยืนยันยอดบางส่วน
                    ->orWhere(function ($a) use ($since, $recentConfirm) {
                        $a->whereIn('payment_status', ['paid', 'partially_paid'])
                            ->where(fn ($w) => $w->where('verified_at', '>=', $since)
                                ->orWhere('investor_verified_at', '>=', $since)
                                ->orWhereIn('id', $recentConfirm));
                    });
            })
            ->with(['booking.property', 'booking.customer'])
            ->get();

        if ($records->isEmpty()) {
            return [];
        }

        // การยืนยันยอด (ชำระบางส่วน) ต่อบิล - ล่าสุดอยู่ท้าย
        $installments = DB::table('hr_payment_record_installments')
            ->whereIn('payment_record_id', $records->pluck('id'))
            ->where('status', 'confirmed')
            ->orderBy('confirmed_at')
            ->get(['payment_record_id', 'confirmed_at', 'confirmed_by_type', 'confirmed_by_id'])
            ->groupBy('payment_record_id');

        $adminIds = $records->pluck('verified_by')
            ->merge($installments->flatten(1)->where('confirmed_by_type', 'admin')->pluck('confirmed_by_id'))
            ->filter()->unique()->values();
        $admins = $adminIds->isEmpty() ? collect() : HrAdmin::query()->whereIn('id', $adminIds)->pluck('name', 'id');

        $alerts = [];
        foreach ($records as $record) {
            $booking = $record->booking;
            $property = $booking?->property;
            if (! $property) {
                continue;
            }

            $lastInst = optional($installments->get($record->id))->last();
            $lastConfirmed = $lastInst?->confirmed_at;
            $code = trim((string) $property->property_code);
            $title = trim((string) $property->title);
            // ชื่อทรัพย์บางรายการขึ้นต้นด้วยรหัสอยู่แล้ว: รหัสแสดงเป็นป้ายแยก จึงตัดออกจากชื่อไม่ให้ซ้ำ
            if ($code !== '' && str_starts_with($title, $code)) {
                $title = ltrim(substr($title, strlen($code)), " \t-·:") ?: $title;
            }
            $base = [
                'record' => $record->id,
                'booking' => $booking->id,
                'code' => $code,
                'property' => $title,
                'tenant' => $booking->customer?->full_name,
                'bill' => $record->getBillLabel(),
                'amount' => PriceTerms::money($record->amount),
            ];

            $batches = array_values(array_filter($record->payment_slip_batches ?? [], 'is_array'));
            foreach ($batches as $i => $batch) {
                $type = $batch['uploaded_by_type'] ?? null;
                if (! in_array($type, self::BY_TYPES, true) || empty($batch['uploaded_at'])) {
                    continue;
                }
                $at = Carbon::parse($batch['uploaded_at'])->timezone(config('app.timezone'));
                if ($at->lt($since)) {
                    continue;
                }
                $state = self::batchState($record, $at, $lastConfirmed);
                $alerts[] = $base + [
                    'id' => $record->id.'-'.$i.'-'.$at->timestamp,
                    'kind' => 'upload',
                    'type' => $type,
                    'ts' => $at->timestamp,
                    'at' => self::when($at),
                    'by' => self::byLabel($batch),
                    'declared' => isset($batch['customer_declared_amount']) ? PriceTerms::money((float) $batch['customer_declared_amount']) : null,
                    'transfer' => ! empty($batch['transfer_date']) ? ThaiDate::format($batch['transfer_date'], 'j M y') : null,
                    'files' => count($batch['paths'] ?? []),
                    'line' => in_array($batch['via'] ?? null, self::LINE_VIA, true),
                    'state' => $state,
                    'state_label' => self::stateLabel($state),
                    // เหตุผลที่ไม่ผ่าน (ล่าสุดของบิล) ให้ผู้บริหารรู้ว่าต้องให้ผู้เช่าแก้อะไร ไม่ต้องถามแอดมิน
                    'reason' => $state === 'rejected' && filled($record->rejection_reason) ? trim((string) $record->rejection_reason) : null,
                ];
            }

            $approval = self::approval($record, $lastInst, $admins);
            if ($approval && $approval['at']->gte($since)) {
                $last = end($batches) ?: null;
                $state = $record->payment_status === 'partially_paid' ? 'partial' : 'approved';
                $alerts[] = $base + [
                    'id' => 'ok-'.$record->id.'-'.$approval['at']->timestamp,
                    'kind' => 'approved',
                    'ts' => $approval['at']->timestamp,
                    'at' => self::when($approval['at']),
                    'by' => $approval['by'],
                    // สลิปรอบล่าสุดของบิล (ให้รู้ว่าอนุมัติสลิปไหน) - ผู้บริหารแนบเอง = "คุณ"
                    'slip_by' => $last ? self::byLabel($last) : null,
                    'slip_at' => $last && ! empty($last['uploaded_at'])
                        ? self::when(Carbon::parse($last['uploaded_at'])->timezone(config('app.timezone')))
                        : null,
                    'state' => $state,
                    'state_label' => self::stateLabel($state),
                ];
            }
        }

        usort($alerts, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return $alerts;
    }

    /**
     * เวลาอนุมัติล่าสุดของบิล + ใครอนุมัติ: แอดมินตรวจ (verified_at / verified_by, หรือระบบตรวจสลิปอัตโนมัติ),
     * เจ้าของทรัพย์ตรวจ (investor_verified_at), ยืนยันยอดบางส่วน (installment confirmed_at) - เอาอันล่าสุด
     */
    private static function approval(HrPaymentRecord $record, ?object $lastInst, $admins): ?array
    {
        if (! in_array($record->payment_status, ['paid', 'partially_paid'], true)) {
            return null;
        }

        // ชำระบางส่วน: verified_at อาจเป็นเวลาที่ปฏิเสธสลิปรอบหลัง (happyest lineSlipRounds $rejectedAt) จึงนับเฉพาะการยืนยันยอด
        $paid = $record->payment_status === 'paid';
        $candidates = [];
        if ($paid && $record->verified_at) {
            $candidates[] = [
                'at' => $record->verified_at->copy(),
                'by' => $record->verification_method === 'auto'
                    ? 'ระบบตรวจสลิปอัตโนมัติ'
                    : (($name = $admins[$record->verified_by] ?? null) ? 'แอดมิน '.$name : 'แอดมิน'),
            ];
        }
        if ($paid && $record->investor_verified_at) {
            $candidates[] = ['at' => Carbon::parse($record->investor_verified_at), 'by' => 'เจ้าของทรัพย์'];
        }
        if ($lastInst?->confirmed_at) {
            $name = $lastInst->confirmed_by_type === 'admin' ? ($admins[$lastInst->confirmed_by_id] ?? null) : null;
            $candidates[] = ['at' => Carbon::parse($lastInst->confirmed_at), 'by' => $name ? 'แอดมิน '.$name : 'ทีมงาน'];
        }
        if (! $candidates) {
            return null;
        }

        usort($candidates, fn ($a, $b) => $b['at'] <=> $a['at']);
        $candidates[0]['at'] = $candidates[0]['at']->timezone(config('app.timezone'));

        return $candidates[0];
    }

    private static function when(Carbon $at): string
    {
        return ThaiDate::format($at, 'j M y H:i').' น.';
    }

    private static function stateLabel(string $state): string
    {
        return match ($state) {
            'approved' => 'อนุมัติแล้ว',
            'partial' => 'อนุมัติแล้ว · ยังชำระไม่ครบ',
            'rejected' => 'ไม่ผ่านการตรวจ',
            default => 'ยังไม่อนุมัติ · รอทีมงานตรวจ',
        };
    }

    /** ผู้แนบ = happyest PaymentReviewContextService::uploaderLabel() (ไลน์ = via line / line_chat) */
    private static function byLabel(array $batch): string
    {
        $name = trim((string) ($batch['uploaded_by_name'] ?? ''));
        $line = in_array($batch['via'] ?? null, self::LINE_VIA, true);

        return match ($batch['uploaded_by_type'] ?? null) {
            'customer' => $line ? 'ผู้เช่า (ผ่านไลน์)' : 'ผู้เช่า',
            'agent_manager' => 'คุณ (ผู้บริหารโครงการ)',
            'agent' => $name !== '' ? "ตัวแทน ({$name})" : 'ตัวแทน',
            'admin' => $name !== '' ? 'แอดมิน '.$name : 'แอดมิน',
            'system' => 'ระบบจับคู่สลิป (จากสลิปที่ผู้เช่าแนบ)',
            default => 'ไม่ระบุผู้แนบ',
        };
    }

    /**
     * สถานะของสลิปรอบนั้น = กติกาเดียวกับ happyest PaymentController::lineSlipRounds() (ยึดเวลา):
     * approved = บิลชำระครบ หรือแนบก่อนการยืนยันยอดล่าสุด · rejected = ถูกปฏิเสธหลังการยืนยันล่าสุด · ที่เหลือ = รอตรวจ
     * partial = approved ของบิลที่ยังชำระไม่ครบ (partially_paid) แยกไว้ให้ผู้บริหารรู้ว่ายังมียอดค้าง
     */
    private static function batchState(HrPaymentRecord $record, Carbon $uploadedAt, ?string $lastConfirmed): string
    {
        $status = $record->payment_status;
        if (in_array($status, ['paid', 'refunded'], true)) {
            return 'approved';
        }

        $lastConfirmedAt = $lastConfirmed ? Carbon::parse($lastConfirmed) : null;
        if ($lastConfirmedAt && $uploadedAt->lte($lastConfirmedAt)) {
            return $status === 'partially_paid' ? 'partial' : 'approved';
        }

        $checked = collect([$record->verified_at, $record->investor_verified_at ? Carbon::parse($record->investor_verified_at) : null])->filter()->max();
        $rejectedAt = null;
        if (filled($record->rejection_reason) && in_array($status, ['failed', 'partially_paid'], true)) {
            $rejectedAt = $checked;
            if ($lastConfirmedAt && $rejectedAt && $rejectedAt->lte($lastConfirmedAt)) {
                $rejectedAt = null;
            }
        }
        if (($rejectedAt && $uploadedAt->lte($rejectedAt)) || $status === 'failed') {
            return 'rejected';
        }

        return 'pending';
    }
}
