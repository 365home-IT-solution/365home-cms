<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payment\SePayService;
use Illuminate\Http\JsonResponse;
use Modules\Payment\Entities\Order;
use Modules\Payment\Entities\SePayPaymentLink;

// Dữ liệu thanh toán SePay công khai cho app / trang QR: số tiền, nội dung chuyển khoản, ngân hàng, ảnh QR, trạng thái.
// Không trả gì ngoài thông tin khách cần để chuyển khoản. Mỗi lần hỏi khi yêu cầu còn chờ, hệ thống tự hỏi SePay (nếu có SEPAY_API_TOKEN) nên đơn
// được xác nhận ngay sau khi khách chuyển dù webhook chậm — xem SePayService::pull().
class SePayPaymentController extends Controller
{
    // GET /api/public/sepay/orders/{code}/payment — yêu cầu thanh toán đang chờ MỚI NHẤT của đơn (cọc, phần còn lại hoặc phát sinh).
    public function show(string $code, SePayService $sePay): JsonResponse
    {
        $order = Order::withoutGlobalScopes()->where('order_code', $code)->firstOrFail();

        $link = SePayPaymentLink::query()->where('order_id', $order->id)->where('status', SePayPaymentLink::PENDING)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('id')->first();

        if (! $link) {
            // Khách vừa chuyển khoản xong: yêu cầu đã chuyển sang "paid" nên không còn yêu cầu chờ. App hay hỏi lại đúng lúc này —
            // trả yêu cầu đã trả mới nhất (status = paid, kèm order_status) thay vì 404 để app chuyển sang màn thành công, không ghi lỗi.
            $paid = SePayPaymentLink::query()->where('order_id', $order->id)->where('status', SePayPaymentLink::PAID)->latest('id')->first();

            abort_unless($paid, 404, 'Đơn chưa có yêu cầu thanh toán SePay đang chờ.');

            return response()->json(['data' => $sePay->payloadFor($paid) + ['order_status' => $order->status]]);
        }

        $sePay->pull($link);

        return response()->json(['data' => $sePay->payloadFor($link->fresh()) + ['order_status' => $order->fresh()->status]]);
    }

    // GET /api/public/sepay/payments/{code} — 1 yêu cầu thanh toán theo mã (trang QR dùng để hiển thị và hỏi trạng thái).
    public function link(int $code, SePayService $sePay): JsonResponse
    {
        $link = SePayPaymentLink::query()->where('code', $code)->firstOrFail();

        if ($link->status === SePayPaymentLink::PENDING) {
            $sePay->pull($link);
            $link = $link->fresh();
        }

        $order = Order::withoutGlobalScopes()->findOrFail($link->order_id);

        return response()->json(['data' => $sePay->payloadFor($link) + ['order_status' => $order->status]]);
    }

    // POST /api/public/sepay/payments/{code}/claim — khách báo "Tôi đã chuyển khoản" (chỉ yêu cầu của đối tác xác nhận thủ công): báo đối tác đối chiếu
    // và giữ đơn lâu hơn trong lúc chờ. Gọi lại nhiều lần không báo lại. Yêu cầu không phải thủ công / đã trả / đã huỷ → 422.
    public function claim(int $code, SePayService $sePay): JsonResponse
    {
        $link = SePayPaymentLink::query()->where('code', $code)->firstOrFail();

        if (! $sePay->claim($link)) {
            return response()->json(['message' => 'Yêu cầu thanh toán này không cần báo đã chuyển khoản (đã xác nhận, đã huỷ hoặc được xác nhận tự động).'], 422);
        }

        $order = Order::withoutGlobalScopes()->findOrFail($link->order_id);

        return response()->json(['message' => 'Đã báo chủ nhà. Đơn sẽ được xác nhận ngay khi chủ nhà kiểm tra thấy tiền về.', 'data' => $sePay->payloadFor($link->fresh()) + ['order_status' => $order->status]]);
    }
}
