<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToPartner;
use App\Models\Concerns\LogsAuditTrail;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Modules\Employee\Entities\Employee;
use Modules\Product\App\Models\Product;

class WarehouseStockOut extends Model
{
    use BelongsToPartner;
    use BelongsToBranch;
    use LogsAuditTrail;

    public const REASONS = [
        'housekeeping' => 'Buồng phòng / Dọn phòng',
        'guest_usage'  => 'Sử dụng cho khách/phòng',
        'damaged'      => 'Hao hụt / Hư hỏng',
        'other'        => 'Khác',
    ];

    // Phiếu tự động theo đơn đặt phòng (OrderStockService) — cột "source".
    public const SOURCES = [
        'order'         => 'Theo đơn (bộ vật tư + dịch vụ khi đặt)',
        'order_service' => 'Dịch vụ gọi thêm khi đang ở',
        'order_extra'   => 'Cấp thêm khi kiểm phòng',
    ];

    // Loại đơn của phiếu xuất theo đơn — cột "order_kind".
    public const ORDER_KINDS = [
        'normal'              => 'Đơn thường',
        'conditional'         => 'Đơn theo điều kiện',
        'service'             => 'Đơn có dịch vụ gọi thêm',
        'conditional_service' => 'Điều kiện + dịch vụ',
    ];

    protected $fillable = [
        'partner_id',
        'branch_id',
        'code',
        'employee_id',
        'product_id',
        'order_id',
        'source',
        'order_kind',
        'issued_to',
        'issued_at',
        'note',
        'created_by',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (WarehouseStockOut $stockOut) {
            if (empty($stockOut->code)) {
                $stockOut->code = static::generateCode();
            }

            if (empty($stockOut->created_by) && auth()->check()) {
                $stockOut->created_by = auth()->id();
            }

            // "Ngày xuất" chốt CỨNG theo đúng thời điểm lưu phiếu — không cho client (cả form
            // Filament lẫn API) tự truyền ngày khác, tránh khai man thời điểm xuất hàng thực tế.
            // Đồng nhất với WarehouseStockIn::creating().
            $stockOut->issued_at = now();
        });

        // Xóa từng dòng qua Eloquent (thay vì để FK cascadeOnDelete xóa thẳng ở tầng DB) để
        // WarehouseStockOutItem::deleted() kịp hoàn tác tồn kho đã trừ khi tạo phiếu.
        static::deleting(function (WarehouseStockOut $stockOut) {
            $stockOut->items->each->delete();
        });
    }

    public static function generateCode(): string
    {
        // "code" là unique TOÀN HỆ THỐNG (không tách theo đối tác) nhưng BelongsToPartner tự lọc
        // query theo đối tác đang đăng nhập — nếu kiểm tra trùng qua static::where() bình thường,
        // 2 đối tác khác nhau có thể cùng sinh ra "PX000001" (mỗi bên chỉ thấy phiếu của mình) rồi
        // vỡ ràng buộc unique khi lưu. Phải bỏ qua global scope 'partner' khi kiểm tra trùng.
        $number = static::withoutGlobalScope('partner')->count() + 1;

        do {
            $code = 'PX' . str_pad((string) $number, 6, '0', STR_PAD_LEFT);
            $number++;
        } while (static::withoutGlobalScope('partner')->where('code', $code)->exists());

        return $code;
    }

    public function items(): HasMany
    {
        return $this->hasMany(WarehouseStockOutItem::class);
    }

    // Toàn bộ dòng hoàn trả (mọi phiếu hoàn) trỏ về BẤT KỲ dòng xuất nào của phiếu xuất này — dùng
    // withExists()/withCount() ở danh sách để biết ngay phiếu xuất nào đã có hoàn trả mà không cần
    // tải hết items (xem WarehouseStockOutController::index()).
    public function returnItems(): HasManyThrough
    {
        return $this->hasManyThrough(
            WarehouseStockReturnItem::class,
            WarehouseStockOutItem::class,
            'warehouse_stock_out_id',
            'warehouse_stock_out_item_id',
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    // Đơn đặt phòng sinh ra phiếu (phiếu tự động — xem Modules\Warehouse\App\Services\OrderStockService).
    public function order(): BelongsTo
    {
        return $this->belongsTo(\Modules\Payment\Entities\Order::class, 'order_id')->withoutGlobalScopes();
    }

    public function room(): BelongsTo
    {
        // Lịch sử/tham chiếu tới phòng vẫn phải đọc được khi phòng mất chi nhánh (scope has_branch chỉ để ẩn khỏi danh sách).
        return $this->belongsTo(Product::class, 'product_id')->withoutGlobalScope('has_branch');
    }

    // "Lý do xuất" giờ thuộc về TỪNG DÒNG (warehouse_stock_out_items.reason) — trong cùng 1 phiếu
    // các vật tư có thể tiêu hao vì lý do khác nhau (vừa hao hụt vừa housekeeping bình thường
    // trong cùng 1 lượt dọn phòng), gộp chung 1 lý do cho cả phiếu là sai bản chất. Dùng hàm này ở
    // bảng danh sách để tóm tắt nhanh các lý do khác nhau đang có trong phiếu.
    public function reasonsSummary(): string
    {
        return $this->items
            ->pluck('reason')
            ->filter()
            ->unique()
            ->map(fn (string $reason) => self::REASONS[$reason] ?? $reason)
            ->implode(', ');
    }
}
