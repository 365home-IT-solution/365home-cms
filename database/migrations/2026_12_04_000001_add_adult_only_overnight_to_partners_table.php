<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Super Admin bật cho TỪNG đối tác: với khung giờ qua đêm, CCCD của khách chính và MỌI khách đi cùng phải đủ 18 tuổi (tính tại
    // ngày nhận phòng) — mặc định tắt (mốc chung vẫn là CccdIdentity::MIN_AGE). Xem CccdIdentity::requiresAdultOvernight().
    // Bật sẵn cho nền tảng 365home (is_platform_partner) và 2 đối tác Về Nhà StayCation, Pinus (khớp theo tên — chỉ "về nhà staycation",
    // không phải mọi tên có "về nhà": MySQL so khớp không phân biệt dấu nên "về nhà" còn khớp cả "Ve Nha ..."); đối tác khác bật tay ở danh sách Đối tác.
    public function up(): void
    {
        if (! Schema::hasColumn('partners', 'adult_only_overnight')) {
            Schema::table('partners', function (Blueprint $table) {
                $table->boolean('adult_only_overnight')->default(false);
            });
        }

        DB::table('partners')
            ->where(function ($query) {
                $query->where('is_platform_partner', true)
                    ->orWhere('name', 'like', '%về nhà staycation%')
                    ->orWhere('legal_name', 'like', '%về nhà staycation%')
                    ->orWhere('name', 'like', '%pinus%')
                    ->orWhere('legal_name', 'like', '%pinus%');
            })
            ->update(['adult_only_overnight' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('partners', 'adult_only_overnight')) {
            Schema::table('partners', fn (Blueprint $table) => $table->dropColumn('adult_only_overnight'));
        }
    }
};
