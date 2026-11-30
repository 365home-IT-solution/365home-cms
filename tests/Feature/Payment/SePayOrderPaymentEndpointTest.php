<?php

namespace Tests\Feature\Payment;

use App\Models\Partner;
use App\Services\Payment\PayOsAccountResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Category\Entities\Category;
use Modules\Payment\Entities\Order;
use Modules\Payment\Entities\PartnerSePayAccount;
use Modules\Payment\Entities\SePayPaymentLink;
use Tests\TestCase;

// GET /api/public/sepay/orders/{code}/payment: còn yêu cầu chờ → trả như cũ; vừa trả xong (không còn yêu cầu chờ) → 200 status = paid thay vì 404;
// chưa từng có yêu cầu / yêu cầu hết hạn hoặc huỷ → vẫn 404.
class SePayOrderPaymentEndpointTest extends TestCase
{
    use DatabaseTransactions;

    private const ACCOUNT = '0011001234599';

    private Partner $partner;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Settings\SePaySettings::fake(['enabled' => null, 'webhook_secret' => null, 'code_prefix' => null, 'api_token' => null, 'min_amount' => null]);
        Cache::flush();
        // Không có api_token → pull() không gọi mạng; Http::fake chặn mọi cuộc gọi ngoài phòng hờ.
        config(['sepay.webhook_secret' => 'flow-secret', 'sepay.code_prefix' => 'DH', 'sepay.enabled' => true, 'sepay.api_token' => null]);
        Http::fake();

        $this->partner = Partner::query()->where('partner_type', Partner::TYPE_HOMESTAY)->where('is_platform_partner', false)->firstOrFail();
        $this->partner->forceFill(['payment_flow_effective_at' => now()->subDay()])->save();
        $this->branchId = Category::withoutGlobalScopes()->forceCreate(['name' => 'CN ep ' . Str::random(4), 'slug' => 'cn-ep-' . Str::random(6), 'category_type' => 'product', 'status' => 1, 'partner_id' => $this->partner->id])->id;

        PartnerSePayAccount::query()->where('partner_id', $this->partner->id)->delete();
        PartnerSePayAccount::query()->where('account_number', self::ACCOUNT)->delete();
        PartnerSePayAccount::query()->create(['partner_id' => $this->partner->id, 'is_active' => true, 'bank_code' => 'VCB', 'bank_bin' => '970436', 'account_number' => self::ACCOUNT, 'account_holder' => 'T']);
    }

    private function order(): Order
    {
        return Order::withoutGlobalScopes()->forceCreate([
            'partner_id' => $this->partner->id, 'category_id' => $this->branchId, 'status' => 'pending', 'amount' => 1000000, 'full_amount' => 1000000,
            'buyer_name' => 'Khach', 'buyer_phone' => '0900000000', 'payment_method' => 'PayOS', 'order_status' => 'pending',
        ]);
    }

    private function link(Order $order): SePayPaymentLink
    {
        $res = PayOsAccountResolver::forOrder($order)->createPaymentLink(['orderCode' => (int) $order->order_code, 'amount' => 1000000, 'expiredAt' => now()->addMinutes(15)->timestamp]);

        return SePayPaymentLink::query()->where('order_id', $order->id)->where('ref_code', $res['orderCode'])->firstOrFail();
    }

    private function show(Order $order)
    {
        return $this->getJson('/api/public/sepay/orders/' . $order->order_code . '/payment');
    }

    public function test_pending_link_is_returned_as_before(): void
    {
        $order = $this->order();
        $link = $this->link($order);

        $this->show($order)->assertOk()
            ->assertJsonPath('data.status', SePayPaymentLink::PENDING)
            ->assertJsonPath('data.payment_code', $link->paymentCode())
            ->assertJsonPath('data.order_status', 'pending');
    }

    // Giống PayOS: chuỗi QR VietQR (EMV) nằm ở qr_code của đơn và của phản hồi, để FE cũ vẽ QR như trước.
    public function test_qr_code_is_an_emv_string_like_payos(): void
    {
        $order = $this->order();
        $link = $this->link($order);
        $fresh = $order->fresh();
        $content = $link->paymentCode();

        $emv = app(\App\Services\Payment\SePayService::class)->qrCodeFor($link, $link->account);
        $this->assertSame(\App\Support\VietQrPayload::build('970436', self::ACCOUNT, (int) $link->amount, $content), $emv);
        $this->assertStringStartsWith('000201', $emv);
        $this->assertStringContainsString(self::ACCOUNT, $emv);

        // Phản hồi gộp trường thanh toán của đơn: qr_code = chuỗi EMV của yêu cầu đang chờ.
        $fields = app(\App\Services\Payment\SePayService::class)->paymentFields($fresh);
        $this->assertSame($emv, $fields['qr_code']);

        // Cổng giả PayOS cũng trả qrCode (nơi gọi lưu vào qr_code của đơn).
        $res = PayOsAccountResolver::forOrder($order)->createPaymentLink(['orderCode' => 123456, 'amount' => 50000, 'expiredAt' => now()->addMinutes(15)->timestamp]);
        $this->assertStringStartsWith('000201', $res['qrCode']);
        $this->assertNotEmpty($res['checkoutUrl']);
    }

    public function test_paid_link_returns_200_with_paid_status_instead_of_404(): void
    {
        $order = $this->order();
        $link = $this->link($order);
        $link->forceFill(['status' => SePayPaymentLink::PAID])->save();
        $order->forceFill(['status' => 'paid'])->save();

        $this->show($order)->assertOk()
            ->assertJsonPath('data.status', SePayPaymentLink::PAID)
            ->assertJsonPath('data.payment_code', $link->paymentCode())
            ->assertJsonPath('data.order_status', 'paid');
    }

    public function test_no_link_expired_or_cancelled_link_still_returns_404(): void
    {
        // Chưa từng có yêu cầu thanh toán.
        $this->show($this->order())->assertNotFound();

        // Yêu cầu hết hạn.
        $expired = $this->order();
        $this->link($expired)->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->show($expired)->assertNotFound();

        // Yêu cầu đã huỷ.
        $cancelled = $this->order();
        $this->link($cancelled)->forceFill(['status' => SePayPaymentLink::CANCELLED])->save();
        $this->show($cancelled)->assertNotFound();
    }
}
