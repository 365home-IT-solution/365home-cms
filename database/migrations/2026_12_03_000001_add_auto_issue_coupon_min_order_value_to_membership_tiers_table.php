<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_tiers', function (Blueprint $table) {
            // Đơn hàng tối thiểu để áp mã thưởng điểm danh — chỉ gán cho mã cấp SAU khi cấu hình,
            // mã điểm danh đã phát trước đó giữ nguyên (xem MembershipService::grantCheckinReward()).
            $table->decimal('auto_issue_coupon_min_order_value', 12, 2)->nullable()->after('auto_issue_coupon_value_max');
        });
    }

    public function down(): void
    {
        Schema::table('membership_tiers', function (Blueprint $table) {
            $table->dropColumn('auto_issue_coupon_min_order_value');
        });
    }
};
