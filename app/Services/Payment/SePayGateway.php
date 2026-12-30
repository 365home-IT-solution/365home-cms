<?php

namespace App\Services\Payment;

use Carbon\Carbon;
use LogicException;
use Modules\Payment\Entities\Order;
use Modules\Payment\Entities\PartnerSePayAccount;
use Modules\Payment\Entities\SePayPaymentLink;

// "Cổng" SePay có cùng giao diện PayOsGateway để MỌI luồng đang gọi PayOsAccountResolver::forOrder()->createPaymentLink()/
// getPaymentLinkInformation()/cancelPaymentLink() tự chạy qua SePay mà không phải sửa từng chỗ:
//   - createPaymentLink: lưu yêu cầu thanh toán (mã, số tiền, hạn) và trả checkoutUrl = trang QR công khai của 365home;
//   - getPaymentLinkInformation: đọc trạng thái từ DB (webhook SePay đã đánh dấu paid);
//   - cancelPaymentLink: huỷ yêu cầu chưa trả (tiền chuyển nhầm vào mã đã huỷ bị webhook từ chối, ghi để đối soát).
// Tiền luôn về tài khoản ngân hàng của đối tác nên collectedBy() = 'partner'.
class SePayGateway extends PayOsGateway
{
    public function __construct(
        private readonly Order $order,
        private readonly PartnerSePayAccount $account,
        private readonly SePayService $sePay,
    ) {
        parent::__construct('sepay', 'sepay', 'sepay', [], null, $account->isPlatform() ? null : (string) $account->partner_id);
    }

    public function isSePay(): bool
    {
        return true;
    }

    // Tài khoản của đối tác → 'partner'; tài khoản Pay2S của 365home → 'platform' (365 thu hộ).
    public function collectedBy(): string
    {
        return $this->account->isPlatform() ? 'platform' : 'partner';
    }

    public function createPaymentLink(array $paymentData): array
    {
        $expiresAt = isset($paymentData['expiredAt']) ? Carbon::createFromTimestamp((int) $paymentData['expiredAt']) : null;

        // Xác nhận thủ công: đối tác cần thời gian đối chiếu app ngân hàng — giữ ít nhất manual_payment.hold_minutes (lệnh orders:expire-pending giữ đơn theo hạn này).
        if ($this->account->isManual()) {
            $hold = now()->addMinutes(max(15, (int) \App\Support\ManualPaymentConfig::get('hold_minutes', 60)));
            $expiresAt = $expiresAt && $expiresAt->gt($hold) ? $expiresAt : $hold;
        }
        $link = $this->sePay->createLink($this->order, (int) ($paymentData['orderCode'] ?? 0), (int) ($paymentData['amount'] ?? 0), $expiresAt, $this->account);

        return [
            'checkoutUrl' => route('sepay.checkout', ['code' => $link->code]),
            // Giống PayOS: chuỗi QR VietQR (EMV) để mọi nơi lưu vào qr_code / remaining_qr_code / extra_charge_qr_code và app vẽ QR như cũ.
            'qrCode' => $this->sePay->qrCodeFor($link, $this->account),
            // Trả đúng mã luồng đặt phòng đã truyền vào (như PayOS) để nơi gọi lưu vào remaining_payos_code... ; mã khách chuyển khoản là $link->code (ngắn).
            'orderCode' => (int) $link->ref_code,
            'amount' => (int) $link->amount,
            'status' => 'PENDING',
            'paymentLinkId' => 'sepay-' . $link->id,
            'sepay' => $this->sePay->payloadFor($link, $this->account),
        ];
    }

    public function getPaymentLinkInformation(string|int $orderCode): array
    {
        $link = $this->find($orderCode);

        if (! $link) {
            return ['orderCode' => (int) $orderCode, 'amount' => 0, 'amountPaid' => 0, 'status' => 'PENDING'];
        }

        // Giống PayOS (hỏi thẳng cổng khi app hỏi trạng thái): yêu cầu còn chờ thì hỏi API SePay/Pay2S một lần để đơn được xác nhận ngay cả khi webhook chậm/lỡ.
        // Cần API Token đã nhập ở CMS; không có token hoặc lỗi mạng thì đọc DB như cũ.
        if ($link->status === SePayPaymentLink::PENDING && ($link->expires_at === null || $link->expires_at->isFuture())) {
            try {
                $this->sePay->pull($link);
                $link = $link->fresh() ?? $link;
            } catch (\Throwable) {
                // Không làm hỏng việc hỏi trạng thái: webhook / lệnh sepay:sync vẫn xác nhận sau.
            }
        }

        $status = match (true) {
            $link->status === SePayPaymentLink::PAID => 'PAID',
            $link->status === SePayPaymentLink::CANCELLED => 'CANCELLED',
            $link->expires_at !== null && $link->expires_at->isPast() => 'EXPIRED',
            default => 'PENDING',
        };

        return [
            'orderCode' => (int) $link->ref_code, 'amount' => (int) $link->amount, 'status' => $status,
            'amountPaid' => $status === 'PAID' ? (int) $link->amount : 0,
        ];
    }

    public function cancelPaymentLink(string|int $orderCode, ?string $cancellationReason = null): array
    {
        SePayPaymentLink::query()->where('ref_code', (int) $orderCode)->where('order_id', $this->order->id)
            ->where('status', SePayPaymentLink::PENDING)->update(['status' => SePayPaymentLink::CANCELLED]);

        return ['orderCode' => (int) $orderCode, 'status' => 'CANCELLED'];
    }

    /** Yêu cầu thanh toán của đơn theo mã luồng đặt phòng (ref_code) — mới nhất trước. */
    private function find(string|int $orderCode): ?SePayPaymentLink
    {
        return SePayPaymentLink::query()->where('order_id', $this->order->id)->where('ref_code', (int) $orderCode)->latest('id')->first();
    }

    public function verifyPaymentWebhookData(array $webhookBody): array
    {
        throw new LogicException('Webhook SePay được xác thực riêng (HMAC) ở SePayWebhookController.');
    }
}
