<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Liên kết ĐƠN ĐẶT PHÒNG ↔ KHO (xem Modules\Warehouse\App\Services\OrderStockService):
//  - Bộ vật tư (warehouse_kits + items + scopes): miễn phí tiêu hao / miễn phí có điều kiện (>= N khung theo giờ),
//    áp dụng cho 1 phòng, 1 chi nhánh hoặc nhiều chi nhánh. Dòng vật tư trỏ theo SKU (không theo id vật tư) để 1
//    bộ dùng được cho nhiều kho — vật tư mỗi kho là bản ghi riêng theo chi nhánh.
//  - Kho dùng chung: xem migration 2026_12_29_110000 (1 vật tư dùng chung cho nhiều chi nhánh).
//  - order_id / source trên phiếu xuất + phiếu hoàn trả: biết phiếu nào sinh tự động từ đơn nào.
//  - Dịch vụ tính phí ↔ kho: bộ vật tư loại 'service' (migration 2026_12_29_130000).
//  - order_services.stock_deducted_at, orders.stock_deducted_at / stock_check_status: chống trừ kho 2 lần + trạng
//    thái "cần kiểm tra vật tư" sau khi hoàn tiền / trả phòng.
// Tên FK/index đặt NGẮN tường minh — tên Laravel tự sinh cộng tiền tố bảng "cms_" dễ vượt 64 ký tự của MySQL.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('warehouse_kits')) {
            Schema::create('warehouse_kits', function (Blueprint $table) {
                $table->id();
                $table->uuid('partner_id')->nullable();
                $table->string('name');
                $table->string('type', 20)->default('free')->comment('free = miễn phí tiêu hao, conditional = miễn phí có điều kiện');
                $table->unsignedTinyInteger('min_hourly_slots')->nullable()->comment('conditional: số khung THEO GIỜ tối thiểu của đơn');
                $table->boolean('is_active')->default(true);
                $table->text('note')->nullable();
                $table->timestamps();

                $table->foreign('partner_id', 'wk_partner_fk')->references('id')->on('partners')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('warehouse_kit_items')) {
            Schema::create('warehouse_kit_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('warehouse_kit_id');
                $table->string('sku', 100);
                $table->decimal('quantity', 15, 2)->default(1);
                $table->timestamps();

                $table->foreign('warehouse_kit_id', 'wki_kit_fk')->references('id')->on('warehouse_kits')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('warehouse_kit_scopes')) {
            Schema::create('warehouse_kit_scopes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('warehouse_kit_id');
                $table->unsignedBigInteger('branch_id')->nullable()->comment('Chi nhánh (category gốc)');
                $table->uuid('product_id')->nullable()->comment('Phòng (products.id) — ưu tiên hơn chi nhánh');
                $table->timestamps();

                $table->foreign('warehouse_kit_id', 'wks_kit_fk')->references('id')->on('warehouse_kits')->cascadeOnDelete();
                $table->foreign('branch_id', 'wks_branch_fk')->references('id')->on('categories')->cascadeOnDelete();
                $table->foreign('product_id', 'wks_product_fk')->references('id')->on('products')->cascadeOnDelete();
                $table->index(['branch_id'], 'wks_branch_idx');
                $table->index(['product_id'], 'wks_product_idx');
            });
        }

        foreach (['warehouse_stock_outs' => 'wso', 'warehouse_stock_returns' => 'wsr'] as $tableName => $short) {
            if (! Schema::hasColumn($tableName, 'order_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($short) {
                    $table->unsignedBigInteger('order_id')->nullable()->after('product_id')->comment('Đơn đặt phòng sinh ra phiếu (tự động)');
                    $table->string('source', 30)->nullable()->after('order_id')->comment('order | order_service | order_extra | order_cancel | order_refund | order_reclaim');
                    $table->index('order_id', $short . '_order_idx');
                });
            }
        }


        if (! Schema::hasColumn('order_services', 'stock_deducted_at')) {
            Schema::table('order_services', function (Blueprint $table) {
                $table->timestamp('stock_deducted_at')->nullable();
            });
        }

        if (! Schema::hasColumn('orders', 'stock_deducted_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('stock_deducted_at')->nullable()->comment('Đã trừ bộ vật tư (1 lần / đơn)');
                $table->string('stock_check_status', 20)->nullable()->comment('pending = chờ kiểm tra/thu hồi vật tư, done = đã xử lý');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'stock_deducted_at')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['stock_deducted_at', 'stock_check_status']));
        }

        if (Schema::hasColumn('order_services', 'stock_deducted_at')) {
            Schema::table('order_services', fn (Blueprint $table) => $table->dropColumn('stock_deducted_at'));
        }


        foreach (['warehouse_stock_outs' => 'wso', 'warehouse_stock_returns' => 'wsr'] as $tableName => $short) {
            if (Schema::hasColumn($tableName, 'order_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($short) {
                    $table->dropIndex($short . '_order_idx');
                    $table->dropColumn(['order_id', 'source']);
                });
            }
        }

        Schema::dropIfExists('warehouse_kit_scopes');
        Schema::dropIfExists('warehouse_kit_items');
        Schema::dropIfExists('warehouse_kits');
    }
};
