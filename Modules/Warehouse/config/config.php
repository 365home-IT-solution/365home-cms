<?php

return [
    'name' => 'Warehouse',

    // Đơn đặt phòng ↔ kho (Modules\Warehouse\App\Services\OrderStockService). MẶC ĐỊNH TẮT: deploy xong đặt phòng
    // và kho chạy y như cũ, không phiếu xuất / hoàn trả tự động nào được tạo. Bật khi đã kiểm kho + nhập tồn đầu +
    // tạo bộ vật tư:
    //   WAREHOUSE_ORDER_SYNC=true
    //   WAREHOUSE_ORDER_SYNC_SINCE="2026-12-30 14:00:00"  (tuỳ chọn — đơn TẠO TRƯỚC mốc này bỏ qua hẳn, kể cả khi
    //                                                      thanh toán / nhận phòng / huỷ sau khi bật)
    // Đổi .env xong chạy php artisan optimize:clear.
    'order_sync' => [
        'enabled' => (bool) env('WAREHOUSE_ORDER_SYNC', false),
        'since'   => env('WAREHOUSE_ORDER_SYNC_SINCE'),
    ],
];
