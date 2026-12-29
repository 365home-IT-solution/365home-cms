<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bộ vật tư là NƠI DUY NHẤT cấu hình đơn ↔ kho:
//  - warehouse_kits.additional_service_id: bộ loại 'service' gắn 1 dịch vụ tính phí (mì gói, Coca...) — khách gọi
//    dịch vụ bao nhiêu thì trừ vật tư trong bộ × bấy nhiêu. Thay cho cột additional_services.warehouse_sku (bỏ).
//  - warehouse_stock_outs.order_kind: loại đơn của phiếu xuất tự động — normal | conditional | service |
//    conditional_service (đơn thường / theo điều kiện / có dịch vụ / điều kiện + dịch vụ).
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('warehouse_kits') && ! Schema::hasColumn('warehouse_kits', 'additional_service_id')) {
            Schema::table('warehouse_kits', function (Blueprint $table) {
                $table->unsignedBigInteger('additional_service_id')->nullable()->after('min_hourly_slots')
                    ->comment("type = service: dịch vụ tính phí (additional_services) dùng bộ này");
                $table->index('additional_service_id', 'wk_service_idx');
                $table->foreign('additional_service_id', 'wk_service_fk')->references('id')->on('additional_services')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('warehouse_stock_outs') && ! Schema::hasColumn('warehouse_stock_outs', 'order_kind')) {
            Schema::table('warehouse_stock_outs', function (Blueprint $table) {
                $table->string('order_kind', 30)->nullable()->after('source')
                    ->comment('normal | conditional | service | conditional_service');
            });
        }

        if (Schema::hasTable('additional_services') && Schema::hasColumn('additional_services', 'warehouse_sku')) {
            Schema::table('additional_services', fn (Blueprint $table) => $table->dropColumn('warehouse_sku'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('warehouse_stock_outs') && Schema::hasColumn('warehouse_stock_outs', 'order_kind')) {
            Schema::table('warehouse_stock_outs', fn (Blueprint $table) => $table->dropColumn('order_kind'));
        }

        if (Schema::hasTable('warehouse_kits') && Schema::hasColumn('warehouse_kits', 'additional_service_id')) {
            Schema::table('warehouse_kits', function (Blueprint $table) {
                $table->dropForeign('wk_service_fk');
                $table->dropIndex('wk_service_idx');
                $table->dropColumn('additional_service_id');
            });
        }
    }
};
