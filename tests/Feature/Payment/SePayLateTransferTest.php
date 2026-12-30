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
use Modules\Payment\Entities\SePayTransaction;
use Tests\TestCase;

// Khách chuyển khoản rồi thoát ra / vào lại trang trong lúc cổng báo tiền chậm: app tạo lại mã (mã cũ bị huỷ) nhưng tiền vào mã cũ vẫn phải xác nhận đơn;
// mã cũ huỷ đã lâu / không có mã thay thế / đổi giá vẫn bị từ chối để đối soát. App hỏi trạng thái thì hỏi cổng (như PayOS), "tạo lại link" dùng lại mã còn dùng được.
class SePayLateTransferTest extends TestCase
{
    use DatabaseTransactions;

    private const ACCOUNT = '0011001234588';

    private Partner $partner;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Settings\SePaySettings::fake(['enabled' => null, 'webhook_secret' => null, 'code_prefix' => null, 'api_token' => null, 'min_amount' => null]);
        Cache::flush();
        config(['sepay.webhook_secret' => 'flow-secret', 'sepay.code_prefix' => 'DH', 'sepay.enabled' => true, 'sepay.api_token' => null, 'sepay.api_url' => 'https://my.sepay.vn']);
        // Không Http::fake() chung ở đây: test cần cuộc gọi API tới SePay được giả lập riêng (api_token null → không test nào gọi mạng).

        $this->partner = Partner::query()->where('partner_type', Partner::TYPE_HOMESTAY)->where('is_platform_partner', false)->firstOrFail();
        $this->partner->forceFill(['payment_flow_effective_at' => now()->subDay()])->save();
        $this->branchId = Category::withoutGlobalScopes()->forceCreate(['name' => 'CN late ' . Str::random(4), 'slug' => 'cn-late-' . Str::random(6), 'category_type' => 'product', 'status' => 1, 'partner_id' => $this->partner->id])->id;

        PartnerSePayAccount::query()->where('partner_id', $this->partner->id)->delete();
        PartnerSePayAccount::query()->where('account_number', self::ACCOUNT)->delete();
        PartnerSePayAccount::query()->create(['partner_id' => $this->partner->id, 'is_active' => true, 'bank_code' => 'VCB', 'bank_bin' => '970436', 'account_number' => self::ACCOUNT, 'account_holder' => 'T']);
    }

    private function order(int $amount = 1000000): Order
    {
        return Order::withoutGlobalScopes()->forceCreate([
            'partner_id' => $this->partner->id, 'category_id' => $this->branchId, 'status' => 'pending', 'amount' => $amount, 'full_amount' => $amount,
            'buyer_name' => 'Khach', 'buyer_phone' => '0900000000', 'payment_method' => 'PayOS', 'order_status' => 'pending',
        ]);
    }

    /** Giống buildPayOSLink: huỷ mã cũ của đơn rồi tạo mã mới (mã luồng ngẫu nhiên, lưu vào current_payos_code). */
    private function issueLink(Order $order, ?int $amount = null): SePayPaymentLink
    {
        $gateway = PayOsAccountResolver::forOrder($order->fresh());
        $old = $order->fresh()->current_payos_code ?? (int) $order->order_code;
        $gateway->cancelPaymentLink((int) $old);

        $ref = random_int(100000000, 999999999);
        $res = $gateway->createPaymentLink(['orderCode' => $ref, 'amount' => $amount ?? (int) $order->full_amount, 'expiredAt' => now()->addMinutes(15)->timestamp]);
        $order->forceFill(['current_payos_code' => $ref])->save();

        return SePayPaymentLink::query()->where('order_id', $order->id)->where('ref_code', $res['orderCode'])->firstOrFail();
    }

    private function webhook(int $id, SePayPaymentLink $link, int $amount)
    {
        $code = 'DH' . $link->code;
        $body = json_encode(['id' => $id, 'gateway' => 'MBBank', 'transactionDate' => now()->format('Y-m-d H:i:s'), 'accountNumber' => self::ACCOUNT, 'code' => $code, 'content' => $code, 'transferType' => 'in', 'transferAmount' => $amount, 'accumulated' => 0, 'referenceCode' => 'FT1']);
        $ts = now()->timestamp;

        return $this->call('POST', '/api/webhook/sepay', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SEPAY_SIGNATURE' => 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, 'flow-secret'), 'HTTP_X_SEPAY_TIMESTAMP' => (string) $ts,
        ], $body);
    }

    private function rejectionReason(int $sepayId): ?string
    {
        return SePayTransaction::query()->where('sepay_id', $sepayId)->value('failure_reason');
    }

    public function test_money_sent_to_a_just_replaced_code_still_confirms_the_order(): void
    {
        $order = $this->order();
        $old = $this->issueLink($order);
        $new = $this->issueLink($order); // khách vào lại trang → app tạo mã mới, mã cũ bị huỷ

        $this->assertSame(SePayPaymentLink::CANCELLED, $old->fresh()->status);

        $this->webhook(8100001, $old, 1000000)->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(SePayPaymentLink::PAID, $old->fresh()->status);
        $this->assertSame(SePayPaymentLink::CANCELLED, $new->fresh()->status, 'Mã thay thế phải bị huỷ để không nhận tiền lần hai.');
    }

    public function test_replaced_code_cancelled_long_ago_is_rejected(): void
    {
        $order = $this->order();
        $old = $this->issueLink($order);
        $this->issueLink($order);
        SePayPaymentLink::query()->whereKey($old->id)->update(['updated_at' => now()->subHour()]);

        $this->webhook(8100002, $old, 1000000)->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertStringContainsString('đã bị huỷ', (string) $this->rejectionReason(8100002));
    }

    public function test_cancelled_code_without_a_pending_replacement_is_rejected(): void
    {
        // Đơn hết hạn: lệnh huỷ đơn huỷ luôn yêu cầu chờ, không có mã thay thế.
        $order = $this->order();
        $link = $this->issueLink($order);
        SePayPaymentLink::query()->whereKey($link->id)->update(['status' => SePayPaymentLink::CANCELLED]);

        $this->webhook(8100003, $link, 1000000)->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertStringContainsString('đã bị huỷ', (string) $this->rejectionReason(8100003));
    }

    public function test_price_change_between_codes_is_not_accepted_at_the_old_amount(): void
    {
        $order = $this->order();
        $old = $this->issueLink($order);
        $order->forceFill(['full_amount' => 800000, 'amount' => 800000])->save();
        $this->issueLink($order, 800000);

        $this->webhook(8100004, $old, 1000000)->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertStringContainsString('đã bị huỷ', (string) $this->rejectionReason(8100004));
    }

    public function test_pending_code_is_reused_instead_of_replaced(): void
    {
        $order = $this->order();
        $link = $this->issueLink($order);

        $this->assertSame($link->id, app(\App\Services\Payment\SePayService::class)->reusablePendingLink($order->fresh())?->id);

        // Đổi giá → không dùng lại.
        $order->forceFill(['full_amount' => 900000])->save();
        $this->assertNull(app(\App\Services\Payment\SePayService::class)->reusablePendingLink($order->fresh()));
    }

    public function test_status_poll_asks_the_gateway_and_confirms_a_missed_transfer(): void
    {
        config(['sepay.api_token' => 'api-token-xyz']);
        $order = $this->order();
        $link = $this->issueLink($order);
        $tx = [
            'id' => '8100005', 'bank_brand_name' => 'MBBank', 'account_number' => self::ACCOUNT, 'transaction_date' => now()->format('Y-m-d H:i:s'),
            'amount_out' => '0.00', 'amount_in' => '1000000.00', 'accumulated' => '5000000.00', 'transaction_content' => 'NGUYEN VAN A DH' . $link->code . ' FT1',
            'reference_number' => 'FT1', 'code' => null, 'sub_account' => null, 'bank_account_id' => '19',
        ];
        Http::fake(['my.sepay.vn/*' => Http::response(['status' => 200, 'error' => null, 'messages' => ['success' => true], 'transactions' => [$tx]], 200)]);

        // Webhook lỡ: chỉ app hỏi trạng thái (cổng giống PayOS) cũng đủ để xác nhận đơn.
        $info = PayOsAccountResolver::forOrder($order->fresh())->getPaymentLinkInformation((int) $link->ref_code);

        $this->assertSame('PAID', $info['status']);
        $this->assertSame('paid', $order->fresh()->status);
    }
}
