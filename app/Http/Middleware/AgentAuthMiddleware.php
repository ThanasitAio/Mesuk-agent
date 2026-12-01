<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AgentAuthMiddleware
{
    /** ไม่มีคำขอเลยนานเท่านี้ = เริ่มใช้งานรอบใหม่ (เท่ากับ happyest App\Helpers\UserPresence) */
    private const ACTIVE_GAP_MINUTES = 30;

    /** เขียนฐานข้อมูลไม่เกินนาทีละครั้งต่อ session */
    private const PRESENCE_THROTTLE_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if (!session('agent_logged_in') || !session('agent_id')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login')
                ->with('error', 'กรุณาเข้าสู่ระบบก่อนดำเนินการต่อ');
        }

        $this->touchPresence((int) session('agent_id'));

        return $next($request);
    }

    /**
     * ป๊อปอัป "สถานะผู้ใช้งานระบบ" ของหลังบ้าน happyest แสดงผู้บริหารโครงการที่กำลังใช้ระบบนี้
     * (ดูจังหวะอัปโหลดระบบ) - เขียน hr_agents.manager_app_last_seen_at / manager_app_active_since
     * คอลัมน์มาจาก migration ของ happyest (2026_12_01_000004_add_presence_to_hr_agents)
     * แอดมินที่เข้ามาทาง SSO ไม่นับ (คนใช้จริงคือแอดมิน ซึ่งแสดงในส่วนแอดมินแล้ว)
     */
    private function touchPresence(int $agentId): void
    {
        if ($agentId <= 0 || session('agent_sso_admin_id')) {
            return;
        }

        $now = now();
        if ($now->timestamp - (int) session('presence_touched_at', 0) < self::PRESENCE_THROTTLE_SECONDS) {
            return;
        }
        session(['presence_touched_at' => $now->timestamp]);

        try {
            // MySQL ประเมิน SET จากซ้ายไปขวา active_since จึงต้องมาก่อนเพื่อเทียบกับเวลาล่าสุดเดิม
            // query ตรง ๆ ไม่ผ่าน model เพื่อไม่ให้ updated_at ของบัญชีขยับทุกนาที
            DB::update(
                'UPDATE hr_agents SET manager_app_active_since = CASE'
                . ' WHEN manager_app_active_since IS NULL OR manager_app_last_seen_at IS NULL'
                . ' OR manager_app_last_seen_at < ? OR DATE(manager_app_last_seen_at) <> ?'
                . ' THEN ? ELSE manager_app_active_since END,'
                . ' manager_app_last_seen_at = ? WHERE id = ?',
                [
                    $now->copy()->subMinutes(self::ACTIVE_GAP_MINUTES)->toDateTimeString(),
                    $now->toDateString(),
                    $now->toDateTimeString(),
                    $now->toDateTimeString(),
                    $agentId,
                ]
            );
        } catch (QueryException) {
            // ระบบจริงที่ยังไม่ได้กด "รัน Migrations" ของ happyest ยังไม่มีคอลัมน์ - ไม่ให้ระบบนี้พังเพราะเรื่องนี้
        }
    }
}
