<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToPartner;
use App\Models\Concerns\LogsAuditTrail;
use App\Models\User;
use App\Support\AdminPanelContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Category\Entities\Category;

class WarehouseItem extends Model
{
    use BelongsToPartner;
    use BelongsToBranch;
    use LogsAuditTrail;

    protected static function boot()
    {
        parent::boot();

        // Ghi đè scope 'branch' của BelongsToBranch (cùng tên → thay thế): ngoài vật tư của chi nhánh quản lý
        // (branch_id), tài khoản còn thấy vật tư được DÙNG CHUNG cho chi nhánh của mình (warehouse_item_branches) —
        // vd vật tư tạo ở 252, dùng chung cho 254 thì nhân viên 254 cũng thấy / xuất được. Cách xác định "chi nhánh
        // của tài khoản" giữ nguyên như BelongsToBranch.
        static::addGlobalScope('branch', function (Builder $builder) {
            $branchIds = static::scopedBranchIds();

            if ($branchIds === null) {
                return;
            }

            $table = $builder->getModel()->getTable();
            $builder->where(fn (Builder $q) => $q
                ->whereIn($table . '.branch_id', $branchIds)
                ->orWhereHas('sharedBranches', fn (Builder $b) => $b->withoutGlobalScopes()->whereIn('categories.id', $branchIds)));
        });

        // Ghi lại MỌI lần "quantity" bị sửa TRỰC TIẾP qua trang "Sửa vật tư" (không qua phiếu
        // nhập/xuất/kiểm kê) — chống nhân viên tự ý sửa số tồn để che gian lận mà không để lại dấu
        // vết. CHỈ bắt được thay đổi qua $item->save()/update() (Eloquent event thật) — các lệnh
        // WarehouseItem::whereKey($id)->increment('quantity', $delta) mà
        // WarehouseStock{In,Out,Check}Item dùng nội bộ là query builder increment(), KHÔNG bắn
        // Eloquent event, nên hoàn toàn không có nguy cơ ghi trùng lặp với sổ nhật ký nhập/xuất/kiểm
        // kê đã có. Dùng updated() (sau khi UPDATE đã chạy thành công) thay vì updating() để chỉ ghi
        // log cho thay đổi THẬT SỰ đã lưu — updated() vẫn đọc được getOriginal() đúng giá trị CŨ vì
        // Eloquent chỉ syncOriginal() sau khi event 'updated' đã bắn xong.
        static::updated(function (WarehouseItem $item) {
            if (! $item->wasChanged('quantity')) {
                return;
            }

            $item->adjustments()->create([
                'partner_id'   => $item->partner_id,
                'old_quantity' => (float) $item->getOriginal('quantity'),
                'new_quantity' => (float) $item->quantity,
                'difference'   => round((float) $item->quantity - (float) $item->getOriginal('quantity'), 2),
                'created_by'   => auth()->id(),
            ]);
        });
    }

    protected $fillable = [
        'partner_id',
        'branch_id',
        'sku',
        'name',
        'warehouse_category_id',
        'warehouse_unit_id',
        'quantity',
        'quantity_in_use',
        'min_quantity',
        'unit_price',
        'description',
        'status',
    ];

    protected $casts = [
        // 'float' thay vì 'decimal:2' — xem giải thích ở WarehouseStockIn::$casts.
        'quantity'        => 'float',
        'quantity_in_use' => 'float',
        'min_quantity'    => 'float',
        'unit_price'      => 'float',
        'status'          => 'boolean',
    ];

    // "Dự phòng" KHÔNG lưu cột riêng — luôn tính = tổng tồn - phần đang dùng, để không bao giờ
    // lệch với quantity thật (được cập nhật tự động qua phiếu nhập/xuất/kiểm kê). $appends để API
    // (toArray()/toJson()) tự trả về field này, không chỉ hiện trên Filament (vốn gọi thẳng qua
    // accessor trong Blade/Placeholder nên không cần $appends).
    protected $appends = ['quantity_reserve'];

    public function getQuantityReserveAttribute(): float
    {
        return round($this->quantity - $this->quantity_in_use, 2);
    }

    // Chi nhánh được dùng chung vật tư này (ngoài chi nhánh quản lý branch_id) — "kho dùng chung" theo từng vật tư.
    public function sharedBranches(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'warehouse_item_branches', 'warehouse_item_id', 'branch_id')
            ->withTimestamps();
    }

    // Toàn bộ chi nhánh dùng vật tư: chi nhánh quản lý + chi nhánh dùng chung.
    public function allBranchIds(): array
    {
        return collect([(int) $this->branch_id])
            ->merge($this->sharedBranches()->withoutGlobalScopes()->pluck('categories.id')->map(fn ($id) => (int) $id))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    // null = không lọc theo chi nhánh (ngoài admin panel, chưa đăng nhập, super_admin chưa thu hẹp...) — cùng quy tắc
    // App\Models\Concerns\BelongsToBranch.
    private static function scopedBranchIds(): ?array
    {
        if (! AdminPanelContext::isActive()) {
            return null;
        }

        $user = auth()->user();

        if (! $user instanceof User) {
            return null;
        }

        if ($user->seesAllPartners()) {
            $selected = session('active_branch_ids');

            return empty($selected) ? null : array_map('intval', (array) $selected);
        }

        $branchIds = $user->effectiveBranchIds();

        return empty($branchIds) ? null : array_map('intval', $branchIds);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(WarehouseCategory::class, 'warehouse_category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(WarehouseUnit::class, 'warehouse_unit_id');
    }

    public function stockInItems(): HasMany
    {
        return $this->hasMany(WarehouseStockInItem::class);
    }

    public function stockOutItems(): HasMany
    {
        return $this->hasMany(WarehouseStockOutItem::class);
    }

    public function stockCheckItems(): HasMany
    {
        return $this->hasMany(WarehouseStockCheckItem::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(WarehouseItemAdjustment::class);
    }

    // Sổ nhật ký biến động tồn kho (nhập + xuất + kiểm kê gộp chung, sắp theo thời gian) — xem
    // WarehouseStockMovement, dùng cho tab "Lịch sử biến động" trên trang sửa vật tư.
    public function movements(): HasMany
    {
        return $this->hasMany(WarehouseStockMovement::class, 'warehouse_item_id');
    }

    public function isLowStock(): bool
    {
        return $this->min_quantity > 0 && $this->quantity <= $this->min_quantity;
    }
}
