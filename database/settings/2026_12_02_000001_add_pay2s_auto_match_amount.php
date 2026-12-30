<?php

use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

// Công tắc "tự khớp theo số tiền": khách chuyển khoản đúng tài khoản, đúng số tiền nhưng nội dung KHÔNG có mã thanh toán (DH…) — bật thì hệ thống tự xác nhận
// khi chỉ có đúng một yêu cầu đang chờ phù hợp. Mặc định tắt (null): Super Admin tự bật ở CMS → Pay2S — cấu hình chung.
return new class extends SettingsMigration
{
    public function up(): void
    {
        if (DB::table('settings')->where('group', 'pay2s')->where('name', 'auto_match_amount')->exists()) {
            return;
        }

        $this->migrator->add('pay2s.auto_match_amount', null);
    }
};
