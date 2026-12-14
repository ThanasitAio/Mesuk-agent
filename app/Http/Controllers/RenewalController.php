<?php

namespace App\Http\Controllers;

use App\Helpers\CommissionLedger;
use App\Helpers\RenewalSteps;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ต่อสัญญาให้ผู้เช่าเอง (ผู้ใช้ 2026-12-14) - หน้าแนะนำทีละขั้นของสัญญาใกล้หมดหนึ่งสัญญา (/renewals/{booking})
 * ใบเสนอราคาต่อสัญญา → จองต่อสัญญา → สัญญาเช่า: หน้านี้บอกว่าถึงขั้นไหน ปุ่มพาไปทำที่หน้าตัวแทนของ happyest
 * ด้วยลิงก์เข้าสู่ระบบครั้งเดียว (ag_manager_sso_tokens → happyest /agent/sso/{token}, AgentAppSsoController)
 */
class RenewalController extends Controller
{
    private const TOKEN_TABLE = 'ag_manager_sso_tokens';

    private const TOKEN_SECONDS = 120;

    public function show(int $booking)
    {
        abort_unless(session('agent_is_manager'), 404);
        $contract = RenewalSteps::contractFor((string) session('agent_code'), $booking);
        abort_unless($contract, 404);

        $renewal = RenewalSteps::build($contract, (int) session('agent_id'));

        return view('renewals.show', [
            'r' => $renewal,
            'viaAdmin' => CommissionLedger::viaAdmin(),
            'adminBookingUrl' => RenewalSteps::happyestBase().'/admin/bookings/'.$contract->id,
        ]);
    }

    /** ปุ่มของแต่ละขั้น: สร้าง token แล้วพาไปหน้าตัวแทนของ happyest (ปลายทางมาจาก RenewalSteps เท่านั้น ไม่รับ path จากเบราว์เซอร์) */
    public function go(int $booking, string $target)
    {
        abort_unless(session('agent_is_manager'), 404);
        $contract = RenewalSteps::contractFor((string) session('agent_code'), $booking);
        abort_unless($contract, 404);

        // แอดมิน happyest ที่เข้ามาแทนผู้บริหารโครงการ: ไม่ล็อกอินหน้าตัวแทนในนามผู้บริหารโครงการ ทำที่หลังบ้านแทน
        if (CommissionLedger::viaAdmin()) {
            return redirect()->route('renewals.show', $booking)->with('error', 'คุณเข้ามาจากหลังบ้านแอดมิน ทำเอกสารต่อสัญญาที่หน้าการจองในหลังบ้านแทน');
        }

        $path = RenewalSteps::build($contract, (int) session('agent_id'))['links'][$target] ?? null;
        if (! $path) {
            return redirect()->route('renewals.show', $booking)->with('error', 'ขั้นนี้ยังทำไม่ได้ ดูขั้นที่ต้องทำก่อนในหน้านี้');
        }
        if (! Schema::hasTable(self::TOKEN_TABLE)) {
            return redirect()->route('renewals.show', $booking)->with('error', 'ระบบยังไม่พร้อม (ยังไม่ได้รัน Migration) แจ้งผู้ดูแลระบบ');
        }

        $raw = Str::random(64);
        DB::table(self::TOKEN_TABLE)->where('expires_at', '<', now()->subDay())->delete();
        DB::table(self::TOKEN_TABLE)->insert([
            'token_hash' => hash('sha256', $raw),
            'agent_id' => (int) session('agent_id'),
            'agent_code' => (string) session('agent_code'),
            'booking_id' => $contract->id,
            'redirect_path' => $path,
            'expires_at' => now()->addSeconds(self::TOKEN_SECONDS),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        logSystem('agent', (int) session('agent_id'), 'Renewal', 'CREATE',
            "เปิดหน้าตัวแทน happyest เพื่อต่อสัญญา {$contract->booking_code} ({$target})");

        return redirect()->away(RenewalSteps::happyestBase().'/agent/sso/'.$raw);
    }
}
