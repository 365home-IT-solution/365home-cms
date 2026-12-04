<?php

namespace Tests\Feature;

use App\Exceptions\CccdIntakeException;
use App\Models\Partner;
use App\Services\CccdIntakeService;
use App\Support\CccdIdentity;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

// Đối tác bật "Qua đêm ≥ 18 tuổi" (partners.adult_only_overnight — 365home, Về Nhà StayCation, Pinus...): khung giờ qua đêm chỉ nhận khách
// chính + mọi khách đi cùng đủ 18 tuổi (CCCD, tính tại ngày nhận phòng). Đối tác không bật giữ nguyên mốc chung.
class CccdAdultOvernightTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function partner(bool $adultOnly): Partner
    {
        $partner = Partner::withoutGlobalScopes()->first();

        if (! $partner) {
            $this->markTestSkipped('Không có đối tác nào trong DB.');
        }

        Partner::withoutGlobalScopes()->whereKey($partner->id)->update(['adult_only_overnight' => $adultOnly]);

        return $partner;
    }

    private function cccd(string $dob): array
    {
        return ['cccd' => '087204016918', 'full_name' => 'Nguyễn Văn A', 'dob' => $dob, 'gender' => 'Nam', 'source' => 'qr'];
    }

    public function test_min_age_is_18_only_for_flagged_partner_on_overnight(): void
    {
        $partner = $this->partner(true);

        $this->assertTrue(CccdIdentity::requiresAdultOvernight((string) $partner->id));
        $this->assertSame(CccdIdentity::ADULT_AGE, CccdIdentity::minAgeFor((string) $partner->id, true));
        $this->assertSame(CccdIdentity::MIN_AGE, CccdIdentity::minAgeFor((string) $partner->id, false), 'khung không qua đêm giữ mốc chung');
        $this->assertSame(CccdIdentity::MIN_AGE, CccdIdentity::minAgeFor(null, true));

        $this->partner(false);
        $this->assertSame(CccdIdentity::MIN_AGE, CccdIdentity::minAgeFor((string) $partner->id, true), 'đối tác không bật giữ mốc chung');
    }

    public function test_companion_under_18_is_rejected_for_flagged_partner(): void
    {
        Carbon::setTestNow('2026-12-04');
        $partner = $this->partner(true);

        $rows = [
            ['guest_index' => 2, 'data' => $this->cccd('04/12/2008')], // đúng 18 tuổi
            ['guest_index' => 3, 'data' => $this->cccd('05/12/2009')], // 17 tuổi
        ];

        $error = CccdIntakeService::adultOvernightError((string) $partner->id, $rows);

        $this->assertInstanceOf(CccdIntakeException::class, $error);
        $this->assertSame(CccdIntakeException::UNDER_AGE, $error->errorCode);
        $this->assertSame('guests.1.qr_image', $error->field);
        $this->assertStringContainsString('Người đi cùng #3 chưa đủ 18 tuổi', $error->getMessage());

        // Tất cả đủ 18 → qua.
        $this->assertNull(CccdIntakeService::adultOvernightError((string) $partner->id, [$rows[0]]));
    }

    public function test_booker_under_18_is_rejected_for_flagged_partner(): void
    {
        Carbon::setTestNow('2026-12-04');
        $partner = $this->partner(true);

        $error = CccdIntakeService::adultOvernightError((string) $partner->id, [], null, $this->cccd('05/12/2009'));

        $this->assertInstanceOf(CccdIntakeException::class, $error);
        $this->assertSame('cccd_qr_image', $error->field);
        $this->assertStringContainsString('Người đặt phòng chưa đủ 18 tuổi', $error->getMessage());
    }

    public function test_age_is_measured_on_the_checkin_date(): void
    {
        Carbon::setTestNow('2026-12-04');
        $partner = $this->partner(true);
        $rows    = [['guest_index' => 2, 'data' => $this->cccd('05/12/2009')]]; // đủ 18 vào 05/12/2027

        $this->assertNull(CccdIntakeService::adultOvernightError((string) $partner->id, $rows, Carbon::parse('2027-12-05')));
        $this->assertNotNull(CccdIntakeService::adultOvernightError((string) $partner->id, $rows, Carbon::parse('2027-12-04')));
    }

    private function overnightGuestOrder(string $partnerId): \Modules\Payment\Entities\Order
    {
        $order = \Modules\Payment\Entities\Order::create([
            'amount'         => 100000,
            'full_amount'    => 100000,
            'description'    => 'Đơn test qua đêm ≥ 18 tuổi',
            'buyer_name'     => 'Khách Vãng Lai',
            'buyer_phone'    => '09' . random_int(10000000, 99999999),
            'payment_method' => 'cod',
            'status'         => 'pending',
            'guest_count'    => 1,
            'customer_id'    => null,
            'partner_id'     => $partnerId,
        ]);

        $order->items()->create([
            'name'          => 'Khung qua đêm',
            'price'         => 100000,
            'quantity'      => 1,
            'over_night'    => true,
            'checkin_date'  => now()->addDay(),
            'checkout_date' => now()->addDays(2),
            'guest_count'   => 1,
        ]);

        return $order;
    }

    private function addGuestWithQr(\Modules\Payment\Entities\Order $order, string $dob): \Illuminate\Testing\TestResponse
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Http::fake();
        $this->mock(\Modules\Payment\App\Services\CccdScannerService::class, function ($mock) use ($dob) {
            $mock->shouldReceive('scanQrImage')->andReturn(array_merge($this->cccd($dob), [
                'cccd'        => '087209016918', // 087 + 2 (nam, thế kỷ 21) + 09 (năm sinh 2009)
                'issued_date' => '01/01/2025',
            ]));
        });

        return $this->post("/api/guest/orders/{$order->order_code}", [
            'buyer_phone' => $order->buyer_phone,
            'guest_count' => 2,
            'guests'      => [['qr_image' => \Illuminate\Http\UploadedFile::fake()->image('guest.jpg', 1200, 800)]],
        ], ['Accept' => 'application/json']);
    }

    public function test_guest_update_rejects_new_companion_under_18_for_flagged_partner(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));
        $partner = $this->partner(true);
        $order   = $this->overnightGuestOrder((string) $partner->id);

        $this->addGuestWithQr($order, '05/12/2009') // 17 tuổi
            ->assertStatus(422)
            ->assertJson(['code' => 'cccd_under_age'])
            ->assertJsonPath('field', 'guests.0.qr_image');

        $this->assertSame(0, $order->guestCccds()->count());
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('public')->allFiles(), 'ảnh vừa upload phải bị xoá');
    }

    public function test_guest_update_accepts_new_companion_under_18_for_unflagged_partner(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));
        $partner = $this->partner(false);
        $order   = $this->overnightGuestOrder((string) $partner->id);

        $this->addGuestWithQr($order, '05/12/2009')->assertOk();

        $this->assertSame(1, $order->guestCccds()->count());
    }

    public function test_unflagged_partner_does_not_check_companion_age(): void
    {
        $partner = $this->partner(false);
        $rows    = [['guest_index' => 2, 'data' => $this->cccd('05/12/2015')]]; // trẻ em đi cùng phụ huynh

        $this->assertNull(CccdIntakeService::adultOvernightError((string) $partner->id, $rows, null, $this->cccd('05/12/2015')));
    }
}
