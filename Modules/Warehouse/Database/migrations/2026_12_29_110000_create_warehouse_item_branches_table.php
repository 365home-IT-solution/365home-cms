<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Kho dùng chung theo TỪNG VẬT TƯ: vật tư thuộc chi nhánh quản lý (warehouse_items.branch_id) có thể được dùng chung
// cho thêm các chi nhánh khác (bảng này) — vd vật tư tạo ở 252, dùng chung cho 254 → 252 & 254 dùng chung tồn kho
// của vật tư đó. Thay cho bảng warehouse_branch_sources (cấu hình kho dùng chung theo chi nhánh) đã bỏ.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('warehouse_branch_sources');

        if (! Schema::hasTable('warehouse_item_branches')) {
            Schema::create('warehouse_item_branches', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('warehouse_item_id');
                $table->unsignedBigInteger('branch_id')->comment('Chi nhánh được dùng chung vật tư (category gốc)');
                $table->timestamps();

                $table->unique(['warehouse_item_id', 'branch_id'], 'wib_item_branch_unique');
                $table->index('branch_id', 'wib_branch_idx');
                $table->foreign('warehouse_item_id', 'wib_item_fk')->references('id')->on('warehouse_items')->cascadeOnDelete();
                $table->foreign('branch_id', 'wib_branch_fk')->references('id')->on('categories')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_item_branches');
    }
};
