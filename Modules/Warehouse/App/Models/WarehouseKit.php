<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Models;

use App\Models\Concerns\BelongsToPartner;
use App\Models\Concerns\LogsAuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\BladeThemeV1\App\Models\AdditionService;

// Bộ vật tư = CẤU HÌNH liên kết đơn đặt phòng ↔ vật tư trong kho (xem OrderStockService). Trừ 1 lần khi đơn thanh
// toán đủ hoặc khách nhận phòng, gộp 1 phiếu xuất:
//  - free:        bộ cơ bản — cấp cho MỌI đơn (nước, BCS, sữa, dầu gội, bàn chải, lược, túi rác...).
//  - conditional: bộ theo điều kiện — chỉ cấp khi đơn có >= min_hourly_slots khung THEO GIỜ (khung qua đêm /
//                 theo ngày không tính), vd snack + Coca + Sting cho đơn từ 2 khung.
//  - service:     dịch vụ tính phí — gắn 1 dịch vụ (additional_service_id); khách gọi dịch vụ N lần thì trừ vật tư
//                 trong bộ × N (vd dịch vụ "Coca" → 1 lon Coca; "Combo snack" → 1 snack + 1 nước).
// Phạm vi (scopes): 1 phòng, 1 hoặc nhiều chi nhánh. Phòng có bộ riêng cùng loại thì bộ của phòng THAY cho bộ của
// chi nhánh (không cộng dồn). Dòng vật tư trỏ theo SKU để 1 bộ dùng được cho nhiều kho.
class WarehouseKit extends Model
{
    use BelongsToPartner;
    use LogsAuditTrail;

    public const TYPE_FREE = 'free';
    public const TYPE_CONDITIONAL = 'conditional';
    public const TYPE_SERVICE = 'service';

    public const TYPES = [
        self::TYPE_FREE        => 'Bộ cơ bản (mọi đơn)',
        self::TYPE_CONDITIONAL => 'Bộ theo điều kiện (từ N khung giờ)',
        self::TYPE_SERVICE     => 'Dịch vụ tính phí (khách gọi thêm)',
    ];

    public const DEFAULT_MIN_HOURLY_SLOTS = 2;

    protected $fillable = [
        'partner_id',
        'name',
        'type',
        'min_hourly_slots',
        'additional_service_id',
        'is_active',
        'note',
    ];

    protected $casts = [
        'is_active'        => 'boolean',
        'min_hourly_slots' => 'integer',
        'additional_service_id' => 'integer',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(AdditionService::class, 'additional_service_id')->withoutGlobalScopes();
    }

    public function items(): HasMany
    {
        return $this->hasMany(WarehouseKitItem::class);
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(WarehouseKitScope::class);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_CONDITIONAL => 'Theo điều kiện (≥ ' . $this->minHourlySlots() . ' khung giờ)',
            self::TYPE_SERVICE     => 'Dịch vụ: ' . ($this->service?->name ?? '—'),
            default                => 'Bộ cơ bản',
        };
    }

    public function minHourlySlots(): int
    {
        return max(1, (int) ($this->min_hourly_slots ?: self::DEFAULT_MIN_HOURLY_SLOTS));
    }
}
