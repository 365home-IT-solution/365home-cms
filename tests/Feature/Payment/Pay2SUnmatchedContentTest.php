<?php

namespace Tests\Feature\Payment;

use App\Models\Partner;
use App\Models\User;
use App\Services\Payment\Pay2SService;
use App\Services\Payment\PayOsAccountResolver;
use App\Services\Payment\SePayService;
use App\Settings\Pay2SSettings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Category\Entities\Category;
use Modules\Payment\Entities\Order;
use Modules\Payment\Entities\PartnerSePayAccount;
use Modules\Payment\Entities\SePayPaymentLink;
use Modules\Payment\Entities\SePayTransaction;
use Tests\Concerns\RestoresSettings;
use Tests\TestCase;

// Khách chuyển khoản ĐÚNG tài khoản, ĐÚNG số tiền nhưng nội dung KHÔNG có mã thanh toán (DH…): trước đây giao dịch bị bỏ qua im lặng, đơn đứng yên và không còn dấu vết.
// Nay: luôn được ghi lại kèm gợi ý; công tắc "tự khớp theo số tiền" bật thì tự xác nhận khi chỉ có đúng một yêu cầu phù hợp; admin gán tay được (CMS + API).
// Kèm: giờ API Pay2S là UTC (lệch 7 tiếng) — đọc đúng múi giờ để lệnh kéo 6 giờ không bỏ qua mọi giao dịch.
class Pay2SUnmatchedContentTest extends TestCase
{
    use DatabaseTransactions;
    use RestoresSettings;

    private const ACCOUNT = '0099887755';

    private const TOKEN = 'pay2s-unmatched-token-aaaaaa';

    private Partner $partner;

    private int $branchId;

    private int $seq = 820000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->snapshotSettings('pay2s');
        // Giá trị mã hoá có sẵn trong DB dev có thể không giải mã được bằng APP_KEY của máy này: đặt về rỗng (tearDown khôi phục nguyên trạng).
        DB::table('settings')->where('group', 'pay2s')->whereIn('name', ['api_token', 'partner_access_key', 'partner_secret_key', 'platform_webhook_token'])->update(['payload' => 'null']);
        DB::table('settings')->where('group', 'pay2s')->where('name', 'auto_match_amount')->update(['payload' => 'null']);
        app()->forgetInstance(Pay2SSettings::class);
        \App\Settings\SePaySettings::fake(['enabled' => null, 'webhook_secret' => null, 'code_prefix' => null, 'api_token' => null, 'min_amount' => null]);
        Cache::flush();
        config(['sepay.code_prefix' => 'DH', 'pay2s.api_token' => null, 'pay2s.enabled' => true, 'pay2s.auto_match_amount' => false, 'pay2s.auto_match_grace_minutes' => 3]);

        $this->partner = Partner::query()->where('partner_type', Partner::TYPE_HOMESTAY)->where('is_platform_partner', false)->firstOrFail();
        $this->partner->forceFill(['payment_flow_effective_at' => now()->subDay()])->save();
        $this->branchId = Category::withoutGlobalScopes()->forceCreate(['name' => 'CN unm ' . Str::random(4), 'slug' => 'cn-unm-' . Str::random(6), 'category_type' => 'product', 'status' => 1, 'partner_id' => $this->partner->id])->id;

        PartnerSePayAccount::query()->where('partner_id', $this->partner->id)->delete();
        PartnerSePayAccount::query()->where('account_number', self::ACCOUNT)->delete();
        PartnerSePayAccount::query()->create([
            'partner_id' => $this->partner->id, 'provider' => 'pay2s', 'is_active' => true, 'bank_code' => 'MB', 'bank_bin' => '970422',
            'account_number' => self::ACCOUNT, 'account_holder' => 'TEST', 'webhook_token' => self::TOKEN,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreSettings();
        app()->forgetInstance(Pay2SSettings::class);
        parent::tearDown();
    }

    private function order(int $amount = 220000): Order
    {
        return Order::withoutGlobalScopes()->forceCreate([
            'partner_id' => $this->partner->id, 'category_id' => $this->branchId, 'status' => 'pending', 'amount' => $amount, 'full_amount' => $amount,
            'buyer_name' => 'Khach ' . Str::random(3), 'buyer_phone' => '0900000000', 'payment_method' => 'PayOS', 'order_status' => 'pending',
        ]);
    }

    private function link(Order $order): SePayPaymentLink
    {
        $res = PayOsAccountResolver::forOrder($order)->createPaymentLink(['orderCode' => (int) $order->order_code, 'amount' => (int) $order->full_amount, 'expiredAt' => now()->addMinutes(15)->timestamp]);

        return SePayPaymentLink::query()->where('order_id', $order->id)->where('ref_code', $res['orderCode'])->firstOrFail();
    }

    /** Giao dịch webhook Pay2S: nội dung tuỳ ý (mặc định KHÔNG có mã thanh toán). */
    private function hook(int $amount, string $content = 'CTA2A OQ2AIBffHFSj Thanh toan hoa don', ?int $id = null)
    {
        $tx = ['id' => $id ?? ++$this->seq, 'gateway' => 'MBB', 'transactionDate' => now()->format('Y-m-d H:i:s'), 'transactionNumber' => (string) random_int(10000, 99999),
            'accountNumber' => self::ACCOUNT, 'content' => $content, 'transferType' => 'IN', 'transferAmount' => $amount, 'checksum' => md5((string) $this->seq)];

        return $this->call('POST', '/api/webhook/pay2s', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN], json_encode(['transactions' => [$tx]]));
    }

    private function lastTx(): ?SePayTransaction
    {
        return SePayTransaction::query()->where('provider', 'pay2s')->latest('id')->first();
    }

    // ── Tự khớp theo số tiền ───────────────────────────────────────────────

    public function test_unique_pending_request_is_auto_matched_when_the_switch_is_on(): void
    {
        config(['pay2s.auto_match_amount' => true]);
        $order = $this->order();
        $link = $this->link($order);

        $this->hook(220000)->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(SePayPaymentLink::PAID, $link->fresh()->status);
        $tx = $this->lastTx();
        $this->assertSame('processed', $tx->status);
        $this->assertSame('amount_time', $tx->payload['match']);
        $this->assertSame('DH' . $link->code, $tx->payment_code);
        $this->assertSame($order->id, (int) $tx->order_id);
    }

    public function test_switch_off_records_the_transfer_with_a_hint_and_leaves_the_order_pending(): void
    {
        $order = $this->order();
        $link = $this->link($order);

        $this->hook(220000)->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(SePayPaymentLink::PENDING, $link->fresh()->status);
        $tx = $this->lastTx();
        $this->assertSame('rejected', $tx->status);
        $this->assertStringContainsString('không có mã thanh toán', $tx->failure_reason);
        $this->assertStringContainsString('#' . $order->order_code, $tx->failure_reason);
        $this->assertStringContainsString('đang tắt', $tx->failure_reason, 'chỉ có một yêu cầu phù hợp nhưng công tắc tắt → nói rõ');
    }

    public function test_two_requests_with_the_same_amount_are_never_auto_matched(): void
    {
        config(['pay2s.auto_match_amount' => true]);
        $a = $this->order();
        $b = $this->order();
        $this->link($a);
        $this->link($b);

        $this->hook(220000)->assertOk();

        $this->assertSame('pending', $a->fresh()->status);
        $this->assertSame('pending', $b->fresh()->status);
        $tx = $this->lastTx();
        $this->assertSame('rejected', $tx->status);
        $this->assertStringContainsString('2 yêu cầu cùng số tiền', $tx->failure_reason);
        $this->assertStringContainsString('#' . $a->order_code, $tx->failure_reason);
        $this->assertStringContainsString('#' . $b->order_code, $tx->failure_reason);
    }

    public function test_a_request_past_its_deadline_is_not_auto_matched(): void
    {
        config(['pay2s.auto_match_amount' => true]);
        $order = $this->order();
        $link = $this->link($order);
        SePayPaymentLink::query()->whereKey($link->id)->update(['expires_at' => now()->subMinutes(10)]); // quá hạn 10 phút, lệnh huỷ đơn chưa chạy

        $this->hook(220000)->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('rejected', $this->lastTx()->status);
    }

    public function test_a_different_amount_is_never_matched_and_keeps_the_old_message(): void
    {
        config(['pay2s.auto_match_amount' => true]);
        $order = $this->order();
        $this->link($order);

        $this->hook(219000)->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertStringContainsString('Không tìm thấy yêu cầu thanh toán theo mã', $this->lastTx()->failure_reason);
    }

    public function test_content_with_a_code_still_works_as_before_even_with_the_switch_on(): void
    {
        config(['pay2s.auto_match_amount' => true]);
        $order = $this->order();
        $link = $this->link($order);

        $this->hook(220000, 'NGUYEN VAN A ' . $link->paymentCode() . ' FT1')->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertArrayNotHasKey('match', $this->lastTx()->payload);
    }

    // ── Kéo từ API Pay2S: múi giờ UTC + giao dịch không mã ──────────────────

    private function fakePay2sApi(array $transactions): void
    {
        config(['pay2s.api_token' => 'api-token-xyz', 'pay2s.api_url' => 'https://api.pay2s.vn']);
        Http::fake(['api.pay2s.vn/*' => Http::response(['status' => true, 'transactions' => $transactions], 200)]);
    }

    private function apiTx(int $amount, string $description, ?int $id = null): array
    {
        // Pay2S trả giờ theo UTC (không phải giờ Việt Nam của ứng dụng).
        return ['id' => $id ?? ++$this->seq, 'transaction_date' => now('UTC')->format('Y-m-d H:i:s'), 'transaction_id' => 'FT' . random_int(100000, 999999), 'account_number' => self::ACCOUNT,
            'vaNumber' => null, 'bank' => 'MBB', 'amount' => $amount, 'description' => $description, 'type' => 'IN'];
    }

    public function test_the_six_hour_sync_no_longer_skips_every_pay2s_transaction_because_of_the_timezone(): void
    {
        $order = $this->order();
        $link = $this->link($order);
        $this->fakePay2sApi([$this->apiTx(220000, $link->paymentCode() . ' FT1')]);

        // Lệnh sepay:sync --hours=6 (không có $link): trước đây giờ UTC bị đọc như giờ VN → giao dịch vừa xảy ra trông cũ 7 tiếng → bị bỏ qua.
        $this->assertSame(1, app(Pay2SService::class)->pull(null, 6));
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_the_api_pull_records_and_auto_matches_a_transfer_without_a_code(): void
    {
        config(['pay2s.auto_match_amount' => true]);
        $order = $this->order();
        $this->link($order);
        $this->fakePay2sApi([$this->apiTx(220000, 'CTA2A OQ2AIBffHFSj Thanh toan hoa don')]);

        $this->assertSame(1, app(Pay2SService::class)->pull(null, 6));

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame('amount_time', $this->lastTx()->payload['match']);
    }

    public function test_the_api_pull_records_a_no_code_transfer_for_the_admin_when_the_switch_is_off_but_ignores_unrelated_money(): void
    {
        $order = $this->order();
        $this->link($order);
        $related = $this->apiTx(220000, 'CTA2A OQ2AIBffHFSj Thanh toan hoa don');
        $unrelated = $this->apiTx(777000, 'tien nha thang 12');
        $this->fakePay2sApi([$related, $unrelated]);

        app(Pay2SService::class)->pull(null, 6);

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('rejected', SePayTransaction::query()->where('sepay_id', $related['id'])->value('status'));
        $this->assertNull(SePayTransaction::query()->where('sepay_id', $unrelated['id'])->first(), 'tiền không liên quan (không có yêu cầu cùng số tiền) vẫn không ghi nhật ký');
    }

    // ── Admin gán tay ──────────────────────────────────────────────────────

    public function test_admin_can_assign_a_rejected_transfer_to_the_matching_request(): void
    {
        $order = $this->order();
        $link = $this->link($order);
        $other = $this->link($this->order(180000)); // khác số tiền: không nằm trong danh sách
        $this->hook(220000)->assertOk();
        $tx = $this->lastTx();
        $svc = app(SePayService::class);

        $this->assertSame([$link->id], $svc->assignableLinks($tx)->pluck('id')->all());
        $this->assertSame('rejected', $svc->assignTransaction($tx, $other, 'admin@test')['status'], 'yêu cầu khác số tiền không gán được');

        $result = $svc->assignTransaction($tx, $link, 'admin@test');

        $this->assertSame('processed', $result['status']);
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(SePayPaymentLink::PAID, $link->fresh()->status);
        $tx = $tx->fresh();
        $this->assertSame('processed', $tx->status);
        $this->assertSame($order->id, (int) $tx->order_id);
        $this->assertSame('manual', $tx->payload['match']);
        $this->assertSame('admin@test', $tx->payload['assigned_by']);

        // Gán lần hai: không còn là giao dịch bị từ chối → từ chối, đơn không bị xử lý lại.
        $this->assertSame('rejected', $svc->assignTransaction($tx, $link, 'admin@test')['status']);
    }

    public function test_assigning_to_an_order_that_cannot_take_the_payment_rolls_everything_back(): void
    {
        $order = $this->order();
        $link = $this->link($order);
        $this->hook(220000)->assertOk();
        $tx = $this->lastTx();
        Order::withoutGlobalScopes()->whereKey($order->id)->update(['status' => 'failed']); // đơn đã hết hạn nhưng yêu cầu chưa kịp huỷ

        $result = app(SePayService::class)->assignTransaction($tx, $link, 'admin@test');

        $this->assertSame('rejected', $result['status']);
        $this->assertSame('failed', $order->fresh()->status);
        $tx = $tx->fresh();
        $this->assertSame('rejected', $tx->status);
        $this->assertNull($tx->order_id, 'hoàn tác: giao dịch vẫn chưa gắn đơn');
        $this->assertSame(SePayPaymentLink::PENDING, $link->fresh()->status);
    }

    private function admin(): array
    {
        return ['Authorization' => 'Bearer ' . User::role('super_admin')->firstOrFail()->createToken('t')->plainTextToken, 'Accept' => 'application/json'];
    }

    public function test_the_admin_api_lists_candidates_and_assigns(): void
    {
        $order = $this->order();
        $link = $this->link($order);
        $this->hook(220000)->assertOk();
        $tx = $this->lastTx();

        $this->getJson("/api/admin/sepay-transactions/{$tx->id}/candidates", $this->admin())->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.link_id', $link->id)->assertJsonPath('data.0.order_code', (string) $order->order_code);

        $this->postJson("/api/admin/sepay-transactions/{$tx->id}/assign", ['link_id' => $link->id], $this->admin())->assertOk()
            ->assertJsonPath('data.status', 'processed')->assertJsonPath('data.match', 'manual')->assertJsonPath('data.order_code', (string) $order->order_code);
        $this->assertSame('paid', $order->fresh()->status);

        // Đã xử lý → gán lại 422.
        $this->postJson("/api/admin/sepay-transactions/{$tx->id}/assign", ['link_id' => $link->id], $this->admin())->assertStatus(422);
    }

    public function test_the_cms_assign_action_confirms_the_order_and_hides_when_nothing_can_be_assigned(): void
    {
        $this->actingAs(User::role('super_admin')->firstOrFail());
        $order = $this->order();
        $link = $this->link($order);
        $this->hook(220000)->assertOk();
        $tx = $this->lastTx();
        $this->hook(555000)->assertOk(); // không có yêu cầu nào cùng số tiền → không có gì để gán
        $lonely = $this->lastTx();

        \Livewire\Livewire::test(\Modules\Payment\App\Filament\Resources\SePayTransactionResource\Pages\ListSePayTransactions::class)
            ->assertTableActionVisible('assign', $tx)
            ->assertTableActionHidden('assign', $lonely)
            ->callTableAction('assign', $tx, ['link_id' => $link->id])
            ->assertHasNoTableActionErrors();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame('manual', $tx->fresh()->payload['match']);
    }

    public function test_the_cms_settings_page_saves_the_switch(): void
    {
        $this->actingAs(User::role('super_admin')->firstOrFail());

        \Livewire\Livewire::test(\App\Filament\Pages\Setting\ManagePay2SSettings::class)
            ->assertFormSet(['auto_match_amount' => false])
            ->fillForm(['auto_match_amount' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        app()->forgetInstance(Pay2SSettings::class);
        $this->assertTrue(\App\Support\Pay2SConfig::autoMatchByAmount());
    }

    public function test_the_assign_api_is_super_admin_only(): void
    {
        $order = $this->order();
        $link = $this->link($order);
        $this->hook(220000)->assertOk();
        $tx = $this->lastTx();

        $this->postJson("/api/admin/sepay-transactions/{$tx->id}/assign", ['link_id' => $link->id])->assertStatus(401);
        $this->assertSame('pending', $order->fresh()->status);
    }

    // ── Công tắc ở cấu hình ────────────────────────────────────────────────

    public function test_the_switch_is_saved_and_read_through_the_gateway_api(): void
    {
        $this->assertFalse(\App\Support\Pay2SConfig::autoMatchByAmount());

        $this->putJson('/api/admin/payment-gateways/pay2s', ['auto_match_amount' => true], $this->admin())->assertOk()
            ->assertJsonPath('data.auto_match_amount.value', true)->assertJsonPath('data.auto_match_amount.source', 'cms');
        $this->assertTrue(\App\Support\Pay2SConfig::autoMatchByAmount());

        // Lưu cấu hình khác không kèm công tắc: giữ nguyên giá trị đã bật.
        $this->putJson('/api/admin/payment-gateways/pay2s', ['enabled' => true], $this->admin())->assertOk()->assertJsonPath('data.auto_match_amount.value', true);

        $this->putJson('/api/admin/payment-gateways/pay2s', ['auto_match_amount' => false], $this->admin())->assertOk()->assertJsonPath('data.auto_match_amount.value', false);
        $this->assertFalse(\App\Support\Pay2SConfig::autoMatchByAmount());
    }
}
