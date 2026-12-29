<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Observers;

use Illuminate\Support\Facades\DB;
use Modules\Payment\Entities\Order;
use Modules\Warehouse\App\Services\OrderStockService;

// Gắn kho vào vòng đời đơn (đăng ký ở WarehouseServiceProvider). Xác định VIỆC CẦN LÀM ngay trong event (lúc
// wasChanged()/getOriginal() còn đúng), rồi mới chạy SAU COMMIT: nơi gọi đang trong transaction mà rollback thì
// không trừ/hoàn kho cho thay đổi không có thật. Lỗi kho không làm hỏng việc lưu đơn (OrderStockService::safely).
class OrderStockObserver
{
    public function created(Order $order): void
    {
        // Công tắc config warehouse.order_sync (mặc định TẮT) — tắt thì đơn chạy y như chưa có liên kết kho.
        if (! OrderStockService::syncEnabledFor($order)) {
            return;
        }

        // Đơn tạo thẳng ở trạng thái đã trả đủ (admin tạo đơn thu tiền mặt...). Lúc event 'created' bắn, các dòng
        // phòng (order_items) CHƯA được lưu — chỉ trừ kho khi việc tạo đơn đã xong hẳn: sau commit nếu đang trong
        // transaction, không thì sau khi trả response (terminating).
        if ($order->status === 'paid') {
            $run = fn () => app(OrderStockService::class)->deductForPaidOrder($order);

            DB::transactionLevel() > 0 ? DB::afterCommit($run) : app()->terminating($run);
        }
    }

    public function updated(Order $order): void
    {
        if (! OrderStockService::syncEnabledFor($order)) {
            return;
        }

        $statusChanged = $order->wasChanged('status');
        $newStatus = $order->status;
        $oldStatus = $order->getOriginal('status');

        $becamePaid = $statusChanged && $newStatus === 'paid';
        // Lễ tân chuyển sang "Đã nhận phòng" / "Đang ở" → trừ vật tư ngay, không chờ thanh toán đủ (đơn cọc, thu tiền
        // mặt sau...). Đã trừ rồi (stock_deducted_at) hoặc đơn đã huỷ / hoàn tiền thì bỏ qua.
        $checkedIn = $order->wasChanged('order_status')
            && in_array($order->order_status, OrderStockService::STAYING_ORDER_STATUSES, true)
            && $order->stock_deducted_at === null
            && ! in_array($newStatus, [...OrderStockService::CANCELLED_STATUSES, 'refunded'], true);
        $extraPaid = $order->wasChanged('extra_charge_paid_at') && $order->extra_charge_paid_at !== null;
        $cancelled = $statusChanged
            && in_array($newStatus, OrderStockService::CANCELLED_STATUSES, true)
            // Đã trả đủ / đặt cọc, hoặc đã trừ kho do khách nhận phòng trước khi thanh toán.
            && (in_array($oldStatus, ['paid', 'deposit'], true) || $order->stock_deducted_at !== null);
        $refunded = $statusChanged && $newStatus === 'refunded';

        if (! $becamePaid && ! $checkedIn && ! $extraPaid && ! $cancelled && ! $refunded) {
            return;
        }

        DB::afterCommit(function () use ($order, $becamePaid, $checkedIn, $extraPaid, $cancelled, $refunded) {
            $service = app(OrderStockService::class);

            if ($becamePaid || $checkedIn) {
                $service->deductForPaidOrder($order);
            } elseif ($extraPaid) {
                $service->deductPaidExtraServices($order);
            }

            if ($cancelled) {
                $service->revertForCancelledOrder($order);
            }

            if ($refunded) {
                $service->handleRefund($order);
            }
        });
    }
}
