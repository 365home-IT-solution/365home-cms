<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LogsAuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Category\Entities\Category;
use Modules\Employee\Entities\Employee;
use Modules\Minihouse\App\Support\HomestayBridge;
use Modules\Product\App\Models\Product;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Partner extends Model implements HasMedia
{
    // Hình thức thanh toán khi đặt phòng (cột booking_payment_mode) — xem App\Services\Payment\BookingPaymentPolicy.
    public const PAYMENT_MODE_BOTH = 'both';

    public const PAYMENT_MODE_CASH_ONLY = 'cash_only';

    public const PAYMENT_MODE_ONLINE_ONLY = 'online_only';

    public const PAYMENT_MODES = [
        self::PAYMENT_MODE_BOTH => 'Cả hai (tiền mặt tại quầy và thanh toán online)',
        self::PAYMENT_MODE_CASH_ONLY => 'Chỉ tiền mặt tại quầy',
        self::PAYMENT_MODE_ONLINE_ONLY => 'Chỉ thanh toán online',
    ];

    public const TYPE_HOMESTAY = 'homestay';

    public const TYPE_MINIHOUSE = 'minihouse';

    use HasUuids, InteractsWithMedia, LogsAuditTrail, SoftDeletes;

    protected $fillable = [
        // Cơ bản
        'name',
        'common_name',        // tên thường gọi — nhập tay, để tra cứu ở danh sách
        'manual_contract_no', // số hợp đồng nhập tay — KHÔNG liên quan contract_code (mã do hệ thống cấp)
        'partner_type',
        'tax_code',
        'phone',
        'email',
        'address',
        'province_code',
        'status',
        'created_by',

        // Người đại diện
        'representative_name',
        'representative_dob',
        'representative_position',
        'representative_id_number',
        'representative_id_issued_at',
        'signup_plan_id',
        'signup_periods',
        'representative_id_issued_place',
        'representative_phone_secondary',

        // Doanh nghiệp
        'legal_name',
        'business_license_date',
        'business_license_issuer',

        // Tài chính
        'bank_name',
        'bank_branch',
        'bank_account_number',
        'bank_account_holder',
        'momo_phone',
        'zalopay_id',
        'vnpay_id',
        'paypal_email',
        'wise_account',
        'swift_code',
        'payment_cycle',
        'booking_payment_mode',
        'contract_template',

        // Xác minh & vận hành
        'verification_status',
        'verification_submitted_at',
        'verified_at',
        'verified_by',
        'verification_note',
        'review_exempt_at',
        'is_platform_partner',
        'count_in_platform_stats',
        'onboarding_token',

        // Hợp đồng
        'contract_code',
        'contract_type',
        'contract_status',
        'contract_signed_at',
        'contract_expires_at',
        'commission_rate',
        'cancellation_policy',
    ];

    // Cờ chỉ dùng cho trang đặt phòng trên website — không bao giờ xuất ra JSON/API.
    protected $hidden = [
        'cccd_two_sides',
        'adult_only_overnight',
    ];

    protected $casts = [
        'status' => 'boolean',
        'is_platform_partner' => 'boolean',
        'count_in_platform_stats' => 'boolean',
        'representative_dob' => 'date',
        'representative_id_issued_at' => 'date',
        'business_license_date' => 'date',
        'contract_signed_at' => 'date',
        'contract_expires_at' => 'date',
        'verification_submitted_at' => 'datetime',
        'verified_at' => 'datetime',
        'review_exempt_at' => 'datetime',
        // Ký quỹ (Homestay) — chỉ App\Services\EscrowService ghi các cột này (không nằm trong $fillable).
        'escrow_min_amount' => 'integer',
        'escrow_balance' => 'integer',
        'payment_flow_effective_at' => 'datetime',
        // Miễn phí tháng đầu (xem App\Services\PartnerTrialService): chỉ service ghi fee_free_until (không nằm trong $fillable).
        'province_code' => 'integer',
        'fee_free_until' => 'datetime',
        'escrow_enforced_from' => 'datetime',
        'escrow_topup_due_at' => 'datetime',
        'escrow_suspended_at' => 'datetime',
        // Khoá phòng do tỷ lệ huỷ đơn tiền mặt cao (xem CancellationGuardService): lúc khoá + các phòng đang đăng lúc khoá (để mở lại đúng các phòng đó).
        'cancel_locked_at' => 'datetime',
        'cancel_locked_product_ids' => 'array',
        'escrow_terminated_at' => 'datetime',
        // Super Admin bật thì chủ đối tác được tự nhập kênh PayOS (không nằm trong $fillable — xem PartnerPayOsChannelService).
        'payos_self_setup_enabled' => 'boolean',
        // Super Admin bật thì đặt phòng trên web phải tải CCCD 2 mặt (không nằm trong $fillable — chỉ bật/tắt ở danh sách Đối tác).
        'cccd_two_sides' => 'boolean',
        // Super Admin bật thì khung giờ qua đêm của đối tác này chỉ nhận khách chính + khách đi cùng đủ 18 tuổi (xem CccdIdentity::requiresAdultOvernight()).
        'adult_only_overnight' => 'boolean',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('representative_id_front')->singleFile();
        $this->addMediaCollection('representative_id_back')->singleFile();
        $this->addMediaCollection('bank_card_image')->singleFile();
        $this->addMediaCollection('contract_file')->singleFile();
        $this->addMediaCollection('verification_documents');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Tài khoản chủ đối tác + toàn bộ nhân viên đăng nhập được của đối tác này.
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    // Tài khoản đăng nhập của chủ đối tác (role 'partner') — dùng hiển thị "Email đăng nhập hệ
    // thống" ở tab Người đại diện, không lưu trùng lặp email đăng nhập trên bảng partners.
    public function owner(): ?User
    {
        return $this->users()->whereHas('roles', fn ($q) => $q->where('name', 'partner'))->first();
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function isPlatformPartner(): bool
    {
        return (bool) $this->is_platform_partner;
    }

    // Chi nhánh (categories loại 'product') do đối tác này quản lý.
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function contractVersions(): HasMany
    {
        return $this->hasMany(PartnerContractVersion::class)->latest()->latest('id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(PartnerStatusLog::class)->latest();
    }

    // Gói dịch vụ hiện tại của đối tác (1 dòng/đối tác) và các lần thanh toán phí gói.
    public function subscription(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PartnerSubscription::class);
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class)->latest('id');
    }

    // Kênh PayOS riêng của đối tác (tiền đặt phòng về thẳng tài khoản đối tác) — xem PayOsAccountResolver.
    public function payOsAccount(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\Modules\Payment\Entities\PartnerPayOsAccount::class);
    }

    /** Tài khoản nhận tiền MẶC ĐỊNH của đối tác (không gắn chi nhánh). Tài khoản riêng của từng chi nhánh: sePayAccounts(). */
    public function sePayAccount(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\Modules\Payment\Entities\PartnerSePayAccount::class)->whereNull('category_id');
    }

    public function sePayAccounts(): HasMany
    {
        return $this->hasMany(\Modules\Payment\Entities\PartnerSePayAccount::class);
    }

    public function escrowEntries(): HasMany
    {
        return $this->hasMany(PartnerEscrowEntry::class)->latest('id');
    }

    public function escrowDeductions(): HasMany
    {
        return $this->hasMany(PartnerEscrowDeduction::class)->latest('id');
    }

    public function legalDocuments(): HasMany
    {
        return $this->hasMany(PartnerLegalDocument::class);
    }

    /** Link chia sẻ tải hợp đồng (kiểu Google Drive) — xem App\Services\ContractShareLinkService. */
    public function contractShareLinks(): HasMany
    {
        return $this->hasMany(ContractShareLink::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** Đối tác có dùng luồng hồ sơ pháp lý + hợp đồng không? MiniHouse chỉ mua gói (ẩn hợp đồng) trừ khi bật MINIHOUSE_CONTRACT_ENABLED. */
    public function usesContract(): bool
    {
        return ! $this->isMinihouse() || (bool) config('partner_flow.minihouse_contract_enabled');
    }

    /**
     * MiniHouse ĐĂNG KÝ DÙNG THỬ trên website có bước giấy tờ pháp lý (không ký hợp đồng): nộp + được duyệt đủ giấy tờ rồi mới tặng dùng thử/cấp tài khoản.
     * signup_plan_id chỉ được ghi ở nhánh đăng ký dùng thử (MinihousePurchaseController::purchase) nên dùng để nhận diện nhánh này.
     */
    public function minihouseDocumentsFlow(): bool
    {
        return $this->isMinihouse() && ! $this->usesContract() && (bool) config('partner_flow.minihouse_trial_documents_required')
            && filled($this->onboarding_token) && filled($this->signup_plan_id);
    }

    /** Có dùng hồ sơ pháp lý (nộp + duyệt giấy tờ) không: mọi đối tác có hợp đồng, và MiniHouse đăng ký dùng thử có bước giấy tờ. */
    public function usesLegalDocuments(): bool
    {
        return $this->usesContract() || $this->minihouseDocumentsFlow();
    }

    /**
     * Lý do KHÔNG được xoá đối tác (null = xoá được) — MỘT quy tắc dùng chung cho API admin và nút Xoá ở trang quản trị:
     * hợp đồng đang có hiệu lực thì phải chấm dứt trước.
     */
    public function deletionBlockedReason(): ?string
    {
        return $this->usesContract() && $this->contract_status === 'active'
            ? 'Hợp đồng đang có hiệu lực — hãy chấm dứt hợp đồng trước khi xoá đối tác.'
            : null;
    }

    /**
     * Hồ sơ do Super Admin TẠO TRỰC TIẾP ở trang quản trị/API admin (không qua trang "Đăng ký hợp tác với 365 HOME"): bỏ bước duyệt giấy tờ và phê duyệt
     * hồ sơ — tạo xong là đã duyệt, giấy tờ không bắt buộc để tạo hợp đồng. Hồ sơ cũ (trước khi có cột review_exempt_at) giữ nguyên luồng duyệt.
     */
    public function isReviewExempt(): bool
    {
        return $this->review_exempt_at !== null && blank($this->onboarding_token);
    }

    /** Đối tác đăng ký trên website KÝ HỢP ĐỒNG TRƯỚC khi 365 Home duyệt hồ sơ (config partner_flow.partner_signs_before_review). */
    public function signsBeforeReview(): bool
    {
        return $this->usesContract() && filled($this->onboarding_token) && (bool) config('partner_flow.partner_signs_before_review');
    }

    /** Đăng ký trên website phải nộp đủ giấy tờ cấp đối tác (PartnerLegalDocument::registrationRequiredFor()): Homestay và MiniHouse đăng ký dùng thử. */
    public function requiresRegistrationDocuments(): bool
    {
        return filled($this->onboarding_token) && (! $this->isMinihouse() || $this->minihouseDocumentsFlow());
    }

    public function isMinihouse(): bool
    {
        return $this->partner_type === self::TYPE_MINIHOUSE;
    }

    /** Mẫu hợp đồng chuẩn của nền tảng: đối tác trong Thành phố Cần Thơ (CT) và ngoài Cần Thơ (VT+ĐL) — xem App\Support\PartnerContractTemplateText. */
    public const TEMPLATE_CT = 'ct';

    public const TEMPLATE_VT_DL = 'vt_dl';

    /** Mẫu theo tỉnh/thành của cơ sở kinh doanh: nằm trong danh sách tỉnh dùng mẫu CT (mặc định Cần Thơ, mã 92; có khoản tiền đảm bảo) → CT; còn lại → VT+ĐL. */
    public static function templateForProvince(int|string|null $provinceCode): string
    {
        $codes = app(\App\Services\PartnerTrialService::class)->immediateProvinceCodes();

        return $provinceCode !== null && $provinceCode !== '' && in_array((int) $provinceCode, $codes, true) ? self::TEMPLATE_CT : self::TEMPLATE_VT_DL;
    }

    /** Mẫu đang áp dụng: đã ghi theo hợp đồng thì dùng giá trị đó, chưa ghi (đối tác mới chưa tạo hợp đồng) thì suy từ tỉnh/thành. */
    public function contractTemplate(): string
    {
        return in_array($this->contract_template, [self::TEMPLATE_CT, self::TEMPLATE_VT_DL], true)
            ? $this->contract_template
            : self::templateForProvince($this->province_code);
    }

    /** Hợp đồng theo mẫu CT (Điều 4.2): Bên B nộp khoản tiền đảm bảo trước khi hợp tác. Luồng tiền giống mẫu VT+ĐL (tiền khách về thẳng Bên B, đối soát ngày 01 và 15). */
    public function hasGuarantee(): bool
    {
        return $this->contract_template === self::TEMPLATE_CT;
    }

    /** Hợp đồng theo mẫu VT+ĐL: không có khoản tiền đảm bảo/ký quỹ. */
    public function hasNoDeposit(): bool
    {
        return $this->contract_template === self::TEMPLATE_VT_DL;
    }

    /** Luồng tiền mới (về thẳng đối tác + ký quỹ + đối soát) đã có hiệu lực chưa? Chưa thì 365home vẫn thu hộ. */
    public function usesDirectPayment(): bool
    {
        return $this->payment_flow_effective_at !== null;
    }

    /**
     * Hồ sơ này được tự tạo tài khoản chủ đối tác + gửi email đăng nhập khi hợp đồng có hiệu lực không? Có với hồ sơ ĐĂNG KÝ CÔNG KHAI (có mã hồ sơ) và với
     * hồ sơ Homestay do admin TẠO (qua API hoặc trang quản trị: created_by) — trước đây hồ sơ admin tạo không bao giờ có tài khoản/email, nên đối tác không đăng nhập
     * được để nộp ký quỹ. MiniHouse giữ nguyên (chỉ hồ sơ đăng ký công khai).
     */
    public function canProvisionOwnerAccount(): bool
    {
        return filled($this->onboarding_token) || ($this->usesContract() && ! $this->isMinihouse() && filled($this->created_by));
    }

    /** Đang trong thời gian MIỄN PHÍ THÁNG ĐẦU (không hoa hồng, không bắt nạp ký quỹ)? */
    public function isInFeeFreePeriod(?\DateTimeInterface $at = null): bool
    {
        return $this->fee_free_until !== null && ($at ? $this->fee_free_until->gt($at) : $this->fee_free_until->isFuture());
    }

    public function isSystemPartner(): bool
    {
        return $this->id === HomestayBridge::PARTNER_ID;
    }

    protected static function booted(): void
    {
        // Homestay mới chưa nhập hoa hồng → mặc định theo cấu hình (20%).
        static::creating(function (Partner $partner): void {
            if (! $partner->isMinihouse() && blank($partner->commission_rate)) {
                $partner->commission_rate = config('partner_flow.default_commission_rate');
            }
        });

        // Hợp đồng có hiệu lực (nền tảng đã ký xong) → tự tạo tài khoản chủ đối tác + gửi email đăng nhập: hồ sơ đăng ký công khai và hồ sơ Homestay do admin tạo (xem canProvisionOwnerAccount()).
        static::updated(function (Partner $partner): void {
            if ($partner->wasChanged('contract_status') && $partner->contract_status === 'active' && $partner->canProvisionOwnerAccount()) {
                // Lỗi tạo tài khoản không được làm hỏng thao tác ký hợp đồng của admin: ghi log để tạo tay.
                try {
                    app(\App\Services\PartnerOnboardingService::class)->provisionAccount($partner);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        static::deleting(function (Partner $partner): void {
            if ($partner->isSystemPartner()) {
                throw new \DomainException('Không thể xóa đối tác MiniHouse nội bộ của hệ thống.');
            }
            // Chốt chặn cuối: API và trang quản trị đã kiểm tra deletionBlockedReason() trước để báo lỗi tử tế.
            if ($reason = $partner->deletionBlockedReason()) {
                throw new \DomainException($reason);
            }
        });
    }

    // Query chi nhánh gốc (categories parent_id=null, category_type=product) được phép gán cho đối
    // tác này ở tab "Chi nhánh"/"Gán tòa nhà" và API branch-/building-assignments. Homestay: chi nhánh
    // của đối tác Homestay + chi nhánh chưa có chủ. MiniHouse: CHỈ tòa nhà đang thuộc đối tác
    // MiniHouse — không nhận chi nhánh chưa có chủ, vì gán vào sẽ biến chi nhánh Homestay đó thành
    // tòa nhà MiniHouse (Building scope lọc theo partner_type của đối tác sở hữu).
    public function assignableBranchesQuery(): Builder
    {
        return Category::query()
            ->where('category_type', 'product')
            ->whereNull('parent_id')
            ->where(function (Builder $q) {
                $q->whereHas('partner', fn (Builder $p) => $p->where('partner_type', $this->partner_type));
                if (! $this->isMinihouse()) {
                    $q->orWhereNull('partner_id');
                }
            });
    }

    // partner_id mới của chi nhánh bị BỎ gán khỏi đối tác này. Homestay: null (chi nhánh chưa có
    // chủ). MiniHouse: tòa nhà không được mồ côi (partner_id=null sẽ làm nó biến khỏi MiniHouse và lọt
    // sang danh sách Homestay) — trả về đối tác MiniHouse nội bộ, nơi giữ toàn bộ dữ liệu MiniHouse cũ.
    public function releasedBranchPartnerId(): ?string
    {
        return $this->isMinihouse() ? HomestayBridge::PARTNER_ID : null;
    }
}
