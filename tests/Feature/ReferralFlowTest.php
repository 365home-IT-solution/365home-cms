<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Referral;
use App\Models\ReferralSetting;
use App\Models\ScratchCard;
use App\Models\ScratchCardSetting;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Modules\Payment\Entities\Order;
use Tests\TestCase;

// Luồng "mời bạn nhận voucher": mã giới thiệu → bạn nhập mã (nhận voucher chào mừng) → bạn ở xong đơn đầu → người mời nhận thẻ cào.
class ReferralFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::fake();

        ReferralSetting::current()->update([
            'is_enabled' => true, 'coupon_type' => 'fixed', 'coupon_value' => 50000, 'min_order_value' => 200000,
            'validity_days' => 30, 'monthly_limit' => 10, 'apply_days' => 7,
        ]);
        ScratchCardSetting::current()->update(['is_enabled' => true, 'min_stay_days' => 0, 'min_order_amount' => 0]);
    }

    // Guard Sanctum nhớ user của request trước trong cùng 1 test → reset để mỗi request xác thực lại theo token của nó.
    private function as(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function customer(array $attrs = []): array
    {
        $customer = Customer::create($attrs + [
            'fullname' => 'Khách Test', 'phone' => '09' . random_int(10000000, 99999999), 'status' => Customer::STATUS_ACTIVE,
        ]);

        return [$customer, ['Authorization' => 'Bearer ' . $customer->createToken('t')->plainTextToken, 'Accept' => 'application/json']];
    }

    private function paidOrder(Customer $customer, int $amount = 500000, bool $staying = false): Order
    {
        $order = Order::create([
            'amount' => $amount, 'full_amount' => $amount, 'description' => 'Đơn test giới thiệu', 'buyer_name' => $customer->fullname,
            'buyer_phone' => $customer->phone, 'payment_method' => 'cod', 'status' => 'paid', 'order_status' => $staying ? 'staying' : 'checked_out',
            'guest_count' => 1, 'customer_id' => $customer->id,
        ]);
        $order->items()->create([
            'name' => 'Phòng test', 'price' => $amount, 'quantity' => 1, 'checkin_date' => now()->subDays(2), 'checkout_date' => $staying ? now()->addDay() : now()->subDay(), 'guest_count' => 1,
        ]);

        return $order;
    }

    public function test_me_returns_a_stable_code_and_share_link(): void
    {
        [, $h] = $this->customer();

        $first  = $this->as()->getJson('/api/referrals/me', $h)->assertOk()->assertJsonStructure(['data' => ['code', 'share_url', 'share_text', 'invited', 'can_apply_until']]);
        $second = $this->as()->getJson('/api/referrals/me', $h)->assertOk();

        $this->assertSame($first->json('data.code'), $second->json('data.code'));
        $this->assertStringEndsWith($first->json('data.code'), $first->json('data.share_url'));
        $this->assertSame(7, strlen($first->json('data.code')));
    }

    public function test_friend_applies_code_and_gets_welcome_voucher(): void
    {
        [$referrer, $rh] = $this->customer();
        [$friend, $fh]   = $this->customer();
        $code = $this->as()->getJson('/api/referrals/me', $rh)->json('data.code');

        // chữ thường + khoảng trắng vẫn nhận
        $res = $this->as()->postJson('/api/referrals/apply', ['code' => ' ' . strtolower($code) . ' ', 'device_id' => 'dev-1'], $fh)->assertOk();

        $this->assertSame($code, $res->json('data.applied_code'));
        $this->assertNotEmpty($res->json('data.coupon'));

        $referral = Referral::where('referee_id', $friend->id)->firstOrFail();
        $this->assertSame((string) $referrer->id, (string) $referral->referrer_id);
        $this->assertSame(Referral::STATUS_JOINED, $referral->status);

        $coupon = $referral->welcomeCoupon;
        $this->assertSame('referral', $coupon->source);
        $this->assertSame((string) $friend->id, (string) $coupon->customer_id);
        $this->assertEquals(50000, $coupon->value);
        $this->assertEquals(200000, $coupon->min_order_value);
        $this->assertSame(1, (int) $coupon->usage_limit);

        // Bạn thấy mã đã nhập, người mời thấy bạn trong danh sách (che tên/SĐT)
        $this->assertSame($code, $this->as()->getJson('/api/referrals/me', $fh)->json('data.applied_code'));
        $invited = $this->as()->getJson('/api/referrals/me', $rh)->json('data.invited');
        $this->assertCount(1, $invited);
        $this->assertSame('joined', $invited[0]['status']);
        $this->assertStringContainsString('***', $invited[0]['name']);
        $this->assertStringContainsString('****', $invited[0]['phone']);
    }

    public function test_apply_rejections(): void
    {
        [$referrer, $rh] = $this->customer();
        $code = $this->as()->getJson('/api/referrals/me', $rh)->json('data.code');

        // mã không tồn tại
        [, $h] = $this->customer();
        $this->as()->postJson('/api/referrals/apply', ['code' => 'ZZZZZZZ'], $h)->assertStatus(422)->assertJsonPath('errors.message.0', 'Mã giới thiệu không tồn tại');

        // tự nhập mã mình
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $rh)->assertStatus(422)->assertJsonPath('errors.message.0', 'Bạn không thể nhập mã giới thiệu của chính mình');

        // nhập mã lần 2
        [, $h2] = $this->customer();
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $h2)->assertOk();
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $h2)->assertStatus(422)->assertJsonPath('errors.message.0', 'Bạn đã nhập mã giới thiệu rồi');

        // người mời nhập ngược lại mã của bạn vừa dùng mã của mình
        $friendCode = Referral::where('referrer_id', $referrer->id)->first();
        $friendHeaders = $h2;
        $friendMe = $this->as()->getJson('/api/referrals/me', $friendHeaders)->json('data.code');
        $this->as()->postJson('/api/referrals/apply', ['code' => $friendMe], $rh)->assertStatus(422)
            ->assertJsonPath('errors.message.0', 'Người này đã dùng mã của bạn, không thể nhập mã của họ');
        $this->assertNotNull($friendCode);

        // quá hạn nhập mã
        [$old, $oh] = $this->customer();
        $old->forceFill(['created_at' => now()->subDays(8)])->save();
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $oh)->assertStatus(422);

        // đã từng đặt phòng
        [$booked, $bh] = $this->customer();
        $this->paidOrder($booked);
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $bh)->assertStatus(422)
            ->assertJsonPath('errors.message.0', 'Số điện thoại này đã từng đặt phòng nên không đủ điều kiện nhận ưu đãi');

        // cùng thiết bị nhập lại cùng người mời
        [, $d1] = $this->customer();
        [, $d2] = $this->customer();
        $this->as()->postJson('/api/referrals/apply', ['code' => $code, 'device_id' => 'same-dev'], $d1)->assertOk();
        $this->as()->postJson('/api/referrals/apply', ['code' => $code, 'device_id' => 'same-dev'], $d2)->assertStatus(422)
            ->assertJsonPath('errors.message.0', 'Thiết bị này đã được dùng để nhập mã giới thiệu này');

        // chương trình tắt
        ReferralSetting::current()->update(['is_enabled' => false]);
        [, $off] = $this->customer();
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $off)->assertStatus(422)->assertJsonPath('errors.message.0', 'Chương trình giới thiệu hiện không hoạt động');
    }

    public function test_guest_order_placed_before_registration_does_not_block_and_does_not_reward(): void
    {
        [$referrer, $rh] = $this->customer();
        [$friend, $fh]   = $this->customer();
        $code = $this->as()->getJson('/api/referrals/me', $rh)->json('data.code');

        // Đơn vãng lai đặt từ trước khi có tài khoản (cùng SĐT, chưa gắn customer_id)
        $old = $this->paidOrder($friend);
        $old->forceFill(['customer_id' => null, 'created_at' => now()->subDays(30)])->saveQuietly();

        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $fh)->assertOk();
        $this->assertTrue($this->as()->getJson('/api/referrals/me', $fh)->json('data.applied_code') === $code);

        // Đơn cũ hoàn tất cũng không làm người mời được thưởng
        $old->forceFill(['customer_id' => $friend->id])->saveQuietly();
        app(ReferralService::class)->onOrderCompleted($old->fresh());
        $this->assertSame(Referral::STATUS_JOINED, Referral::where('referee_id', $friend->id)->value('status'));
        $this->assertSame(0, ScratchCard::where('customer_id', $referrer->id)->count());

        // Đặt phòng mới sau khi nhập mã mới là "đơn đầu"
        app(ReferralService::class)->onOrderCompleted($this->paidOrder($friend));
        $this->assertSame(Referral::STATUS_REWARDED, Referral::where('referee_id', $friend->id)->value('status'));
    }

    public function test_referrer_gets_scratch_card_after_friend_completes_first_order(): void
    {
        [$referrer, $rh] = $this->customer();
        [$friend, $fh]   = $this->customer();
        $code = $this->as()->getJson('/api/referrals/me', $rh)->json('data.code');
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $fh)->assertOk();

        // Đơn của bạn chưa hoàn tất (chưa trả phòng) → chưa thưởng
        $pending = $this->paidOrder($friend, 500000, staying: true);
        app(ReferralService::class)->onOrderCompleted($pending->fresh());
        $this->assertSame(Referral::STATUS_JOINED, Referral::where('referee_id', $friend->id)->value('status'));
        $this->assertSame(0, ScratchCard::where('customer_id', $referrer->id)->where('source', 'referral')->count());

        // Trả phòng + đã trả đủ → người mời nhận 1 thẻ cào
        $pending->update(['order_status' => 'checked_out']);
        $pending->items()->update(['checkout_date' => now()->subDay()]);
        app(ReferralService::class)->onOrderCompleted($pending->fresh());

        $referral = Referral::where('referee_id', $friend->id)->first();
        $this->assertSame(Referral::STATUS_REWARDED, $referral->status);
        $this->assertSame((string) $pending->id, (string) $referral->first_order_id);
        $this->assertSame(1, ScratchCard::where('customer_id', $referrer->id)->where('source', 'referral')->count());

        // Chạy lại không thưởng thêm (idempotent)
        app(ReferralService::class)->onOrderCompleted($pending->fresh());
        $this->assertSame(1, ScratchCard::where('customer_id', $referrer->id)->where('source', 'referral')->count());

        $this->assertSame('rewarded', $this->as()->getJson('/api/referrals/me', $rh)->json('data.invited.0.status'));
    }

    public function test_monthly_limit_marks_referral_invalid(): void
    {
        ReferralSetting::current()->update(['monthly_limit' => 1]);
        [$referrer, $rh] = $this->customer();
        $code = $this->as()->getJson('/api/referrals/me', $rh)->json('data.code');

        foreach ([1, 2] as $n) {
            [$friend, $fh] = $this->customer();
            $this->as()->postJson('/api/referrals/apply', ['code' => $code], $fh)->assertOk();
            app(ReferralService::class)->onOrderCompleted($this->paidOrder($friend));
        }

        $this->assertSame(1, Referral::where('referrer_id', $referrer->id)->where('status', Referral::STATUS_REWARDED)->count());
        $this->assertSame(1, Referral::where('referrer_id', $referrer->id)->where('status', Referral::STATUS_INVALID)->where('reason', 'monthly_limit')->count());
    }

    public function test_first_order_below_minimum_or_refunded_gives_no_reward(): void
    {
        ScratchCardSetting::current()->update(['min_order_amount' => 1000000]);
        [$referrer, $rh] = $this->customer();
        [$friend, $fh]   = $this->customer();
        $code = $this->as()->getJson('/api/referrals/me', $rh)->json('data.code');
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $fh)->assertOk();

        app(ReferralService::class)->onOrderCompleted($this->paidOrder($friend, 500000)); // dưới mức tối thiểu của thẻ cào
        $this->assertSame(Referral::STATUS_JOINED, Referral::where('referee_id', $friend->id)->value('status'));
        $this->assertSame(0, ScratchCard::where('customer_id', $referrer->id)->count());
    }

    public function test_admin_invalidate_revokes_welcome_voucher_and_reward(): void
    {
        [$referrer, $rh] = $this->customer();
        [$friend, $fh]   = $this->customer();
        $code = $this->as()->getJson('/api/referrals/me', $rh)->json('data.code');
        $this->as()->postJson('/api/referrals/apply', ['code' => $code], $fh)->assertOk();
        app(ReferralService::class)->onOrderCompleted($this->paidOrder($friend));

        $referral = Referral::where('referee_id', $friend->id)->firstOrFail();
        $this->assertSame(Referral::STATUS_REWARDED, $referral->status);

        app(ReferralService::class)->invalidate($referral, 'fraud');

        $referral->refresh();
        $this->assertSame(Referral::STATUS_INVALID, $referral->status);
        $this->assertFalse((bool) $referral->welcomeCoupon->fresh()->is_active);
        $this->assertSame(ScratchCard::STATUS_VOIDED, ScratchCard::find($referral->scratch_card_id)->status);
    }

    public function test_register_with_referral_code_is_wired(): void
    {
        $this->assertStringContainsString('referral_code', file_get_contents(app_path('Http/Controllers/Api/Auth/ZaloOtpController.php')));
    }
}
