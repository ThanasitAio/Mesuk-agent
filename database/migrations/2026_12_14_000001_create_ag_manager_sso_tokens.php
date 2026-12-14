<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ลิงก์เข้าสู่ระบบครั้งเดียวจากระบบผู้บริหารโครงการไปหน้าตัวแทนของ happyest (ผู้ใช้ 2026-12-14: ต่อสัญญาเอง
 * ทำใบเสนอราคา การจอง และสัญญาเช่าได้เอง) - แอปนี้เขียน (RenewalController::go) happyest อ่านที่ /agent/sso/{token}
 * (AgentAppSsoController) กลับทางกับ hr_admin_agent_sso_tokens
 * token_hash = sha256 ของ token อายุ 2 นาที ใช้ได้ครั้งเดียว (used_at) · redirect_path = หน้า /agent/... ของ happyest
 * Idempotent: รันซ้ำได้ (กด Migration ที่หน้า /deploy ของระบบจริง)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ag_manager_sso_tokens')) {
            return;
        }
        Schema::create('ag_manager_sso_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->unsignedBigInteger('agent_id');                 // hr_agents.id
            $table->string('agent_code', 50);
            $table->unsignedBigInteger('booking_id')->nullable();   // hr_bookings.id ของสัญญาที่จะต่อ
            $table->string('redirect_path', 255);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ag_manager_sso_tokens');
    }
};
