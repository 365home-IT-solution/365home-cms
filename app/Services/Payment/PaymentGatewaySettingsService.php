<?php

namespace App\Services\Payment;

use App\Settings\Pay2SSettings;
use App\Settings\SePaySettings;
use App\Support\Pay2SConfig;
use App\Support\SePayConfig;
use Illuminate\Support\Str;
use Modules\Payment\Entities\PartnerSePayAccount;
use Spatie\LaravelSettings\Settings;

// Cấu hình CHUNG của hai cổng chuyển khoản tự động (SePay, Pay2S). Một nguồn duy nhất cho trang CMS ("SePay — cấu hình chung", "Pay2S — cấu hình chung")
// và API admin (/api/admin/payment-gateways): cùng cách chuẩn hoá dữ liệu, cùng quy tắc "khoá bí mật để trống = giữ nguyên", cùng cách báo nguồn giá trị.
// Khoá bí mật và token KHÔNG bao giờ được trả ra ngoài — chỉ báo đã có hay chưa.
class PaymentGatewaySettingsService
{
    public const PROVIDERS = [PartnerSePayAccount::PROVIDER_SEPAY, PartnerSePayAccount::PROVIDER_PAY2S];

    public function settings(string $provider): Settings
    {
        return $provider === PartnerSePayAccount::PROVIDER_PAY2S ? app(Pay2SSettings::class) : app(SePaySettings::class);
    }

    private function forget(string $provider): void
    {
        app()->forgetInstance($provider === PartnerSePayAccount::PROVIDER_PAY2S ? Pay2SSettings::class : SePaySettings::class);
    }

    /**
     * Dữ liệu form/API → giá trị ghi vào cài đặt. Khoá bí mật và token để trống = giữ nguyên giá trị đang lưu (giá trị đã lưu không hiện lại nên không thể "lưu lại nguyên").
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function normalize(string $provider, array $data, Settings $current): array
    {
        $data['enabled'] = (bool) ($data['enabled'] ?? false);
        $data['api_token'] = filled($data['api_token'] ?? null) ? trim((string) $data['api_token']) : $current->api_token;

        if ($provider === PartnerSePayAccount::PROVIDER_PAY2S) {
            foreach (['partner_access_key', 'partner_secret_key'] as $key) {
                $data[$key] = filled($data[$key] ?? null) ? trim((string) $data[$key]) : $current->{$key};
            }
            foreach (['partner_api_url', 'partner_parent_origin'] as $key) {
                $data[$key] = filled($data[$key] ?? null) ? rtrim(trim((string) $data[$key]), '/') : null;
            }

            // Cổng chuyển khoản mặc định + tài khoản ngân hàng Pay2S của 365home (nhận các khoản 365 thu hộ). Token webhook của tài khoản này để trống = giữ nguyên.
            $data['default_gateway'] = in_array($data['default_gateway'] ?? null, ['payos', 'pay2s'], true) ? $data['default_gateway'] : null;
            // Công tắc tự khớp theo số tiền (khách ghi sai nội dung): không gửi / null = giữ nguyên giá trị đang lưu.
            $data['auto_match_amount'] = array_key_exists('auto_match_amount', $data) && $data['auto_match_amount'] !== null ? (bool) $data['auto_match_amount'] : $current->auto_match_amount;
            $data['platform_webhook_token'] = filled($data['platform_webhook_token'] ?? null) ? trim((string) $data['platform_webhook_token']) : $current->platform_webhook_token;
            foreach (['platform_bank_code', 'platform_bank_bin', 'platform_account_number', 'platform_account_holder'] as $key) {
                $data[$key] = filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;
            }

            return array_intersect_key($data, array_flip(['enabled', 'api_token', 'partner_access_key', 'partner_secret_key', 'partner_api_url', 'partner_parent_origin',
                'default_gateway', 'platform_bank_code', 'platform_bank_bin', 'platform_account_number', 'platform_account_holder', 'platform_webhook_token', 'auto_match_amount']));
        }

        $data['webhook_secret'] = filled($data['webhook_secret'] ?? null) ? trim((string) $data['webhook_secret']) : $current->webhook_secret;
        $data['code_prefix'] = filled($data['code_prefix'] ?? null) ? Str::upper(trim((string) $data['code_prefix'])) : null;
        $data['min_amount'] = filled($data['min_amount'] ?? null) ? (int) $data['min_amount'] : null;
        return array_intersect_key($data, array_flip(['enabled', 'webhook_secret', 'code_prefix', 'api_token', 'min_amount']));
    }

    /**
     * Cập nhật từng phần cho API: khoá nào không gửi thì giữ nguyên. Gửi null/rỗng cho tiền tố hoặc số tiền tối thiểu = bỏ giá trị CMS, quay về .env.
     * generate_webhook_secret = true (chỉ SePay): tạo khoá ngẫu nhiên, trả về MỘT LẦN để chép sang SePay.
     *
     * @param array<string,mixed> $input
     * @return array{generated_webhook_secret: ?string}
     */
    public function update(string $provider, array $input): array
    {
        $settings = $this->settings($provider);
        $generated = null;

        if ($provider === PartnerSePayAccount::PROVIDER_SEPAY && ! empty($input['generate_webhook_secret'])) {
            $generated = Str::random(40);
            $input['webhook_secret'] = $generated;
        }

        $data = [
            'enabled' => $input['enabled'] ?? $settings->enabled,
            'api_token' => $input['api_token'] ?? null,
        ];

        if ($provider === PartnerSePayAccount::PROVIDER_PAY2S) {
            foreach (['partner_access_key', 'partner_secret_key'] as $key) {
                $data[$key] = $input[$key] ?? null;
            }
            foreach (['partner_api_url', 'partner_parent_origin', 'default_gateway', 'platform_bank_code', 'platform_bank_bin', 'platform_account_number', 'platform_account_holder'] as $key) {
                $data[$key] = array_key_exists($key, $input) ? $input[$key] : $settings->{$key};
            }
            $data['platform_webhook_token'] = $input['platform_webhook_token'] ?? null;
            $data['auto_match_amount'] = array_key_exists('auto_match_amount', $input) ? $input['auto_match_amount'] : null;
        }

        if ($provider === PartnerSePayAccount::PROVIDER_SEPAY) {
            $data += [
                'webhook_secret' => $input['webhook_secret'] ?? null,
                'code_prefix' => array_key_exists('code_prefix', $input) ? $input['code_prefix'] : $settings->code_prefix,
                'min_amount' => array_key_exists('min_amount', $input) ? $input['min_amount'] : $settings->min_amount,
            ];
        }

        $normalized = $this->normalize($provider, $data, $settings);

        // Không gửi enabled = giữ nguyên giá trị đã lưu (null = chưa chỉnh ở CMS, theo .env), không ép thành false.
        if (! array_key_exists('enabled', $input)) {
            $normalized['enabled'] = $settings->enabled;
        }

        $settings->fill($normalized)->save();
        $this->forget($provider);

        return ['generated_webhook_secret' => $generated];
    }

    /** @return array<string,mixed> */
    public function status(string $provider): array
    {
        return $provider === PartnerSePayAccount::PROVIDER_PAY2S ? $this->pay2sStatus() : $this->sepayStatus();
    }

    /** @return array<string,array<string,mixed>> */
    public function all(): array
    {
        return ['sepay' => $this->sepayStatus(), 'pay2s' => $this->pay2sStatus()];
    }

    private function sepayStatus(): array
    {
        return [
            'provider' => 'sepay',
            'label' => 'SePay',
            'enabled' => SePayConfig::enabled(),
            'enabled_source' => SePayConfig::source('enabled'),
            'webhook_url' => SePayConfig::get('webhook_url') ?: route('webhook.sepay'),
            'webhook_secret' => ['configured' => filled(SePayConfig::get('webhook_secret')), 'source' => SePayConfig::source('webhook_secret')],
            'code_prefix' => ['value' => Str::upper((string) SePayConfig::get('code_prefix', 'DH')), 'source' => SePayConfig::source('code_prefix')],
            'api_token' => ['configured' => filled(SePayConfig::get('api_token')), 'source' => SePayConfig::source('api_token')],
            'min_amount' => ['value' => max(1, (int) SePayConfig::get('min_amount', 1000)), 'source' => SePayConfig::source('min_amount')],
            'can_pull' => app(SePayService::class)->canPull(),
            'accounts' => $this->accountCounts(PartnerSePayAccount::PROVIDER_SEPAY),
        ];
    }

    private function pay2sStatus(): array
    {
        return [
            'provider' => 'pay2s',
            'label' => 'Pay2S',
            'enabled' => Pay2SConfig::enabled(),
            'enabled_source' => Pay2SConfig::source('enabled'),
            'webhook_url' => Pay2SConfig::get('webhook_url') ?: route('webhook.pay2s'),
            'api_token' => ['configured' => filled(Pay2SConfig::get('api_token')), 'source' => Pay2SConfig::source('api_token')],
            'can_pull' => app(Pay2SService::class)->canPull(),
            'partner_access_key' => ['configured' => filled(Pay2SConfig::get('partner_access_key')), 'source' => Pay2SConfig::source('partner_access_key')],
            'partner_secret_key' => ['configured' => filled(Pay2SConfig::get('partner_secret_key')), 'source' => Pay2SConfig::source('partner_secret_key')],
            'partner_api_url' => ['value' => Pay2SConfig::get('partner_api_url'), 'source' => Pay2SConfig::source('partner_api_url')],
            'partner_parent_origin' => ['value' => Pay2SConfig::get('partner_parent_origin') ?: config('app.url'), 'source' => Pay2SConfig::source('partner_parent_origin')],
            'can_link_bank' => app(\App\Services\Payment\Pay2SBankHubService::class)->configured(),
            // Cổng chuyển khoản mặc định của khoản thu mới (payos | pay2s) và tài khoản Pay2S của 365home nhận các khoản 365 thu hộ.
            'default_gateway' => ['value' => Pay2SConfig::gateway(), 'source' => Pay2SConfig::source('default_gateway')],
            // Khách ghi sai nội dung chuyển khoản: tự xác nhận khi chỉ có đúng một yêu cầu đang chờ phù hợp (số tiền + tài khoản + thời gian).
            'auto_match_amount' => ['value' => Pay2SConfig::autoMatchByAmount(), 'source' => Pay2SConfig::source('auto_match_amount')],
            'collecting_via_pay2s' => Pay2SConfig::collectsViaPay2S() && Pay2SConfig::platformAccount() !== null,
            'platform_account' => $this->platformAccountStatus(),
            'accounts' => $this->accountCounts(PartnerSePayAccount::PROVIDER_PAY2S),
        ];
    }

    private function platformAccountStatus(): array
    {
        $account = Pay2SConfig::platformAccount(false);

        return [
            'configured' => $account !== null,
            'bank_code' => $account?->bank_code,
            'bank_bin' => $account?->bank_bin,
            'account_number' => $account?->account_number,
            'account_holder' => $account?->account_holder,
            'webhook_token' => ['configured' => filled($account?->webhook_token)],
        ];
    }

    /** Số tài khoản đối tác đang dùng cổng; Pay2S cần token webhook riêng cho từng tài khoản nên báo số tài khoản còn thiếu token. */
    private function accountCounts(string $provider): array
    {
        $query = PartnerSePayAccount::query()->where('provider', $provider);
        $counts = ['total' => (clone $query)->count(), 'active' => (clone $query)->where('is_active', true)->count()];

        if ($provider === PartnerSePayAccount::PROVIDER_PAY2S) {
            $counts['missing_webhook_token'] = (clone $query)->where(fn ($q) => $q->whereNull('webhook_token')->orWhere('webhook_token', ''))->count();
        }

        return $counts;
    }

    /** @return array{ok: bool, message: string} */
    public function testConnection(string $provider): array
    {
        return $provider === PartnerSePayAccount::PROVIDER_PAY2S ? app(Pay2SService::class)->testApi() : app(SePayService::class)->testApi();
    }
}
