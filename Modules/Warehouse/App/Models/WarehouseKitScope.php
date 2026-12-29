<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;

// 1 dòng = bộ vật tư áp dụng cho 1 chi nhánh (branch_id) HOẶC 1 phòng (product_id).
class WarehouseKitScope extends Model
{
    protected $fillable = [
        'warehouse_kit_id',
        'branch_id',
        'product_id',
    ];

    public function kit(): BelongsTo
    {
        return $this->belongsTo(WarehouseKit::class, 'warehouse_kit_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'branch_id')->withoutGlobalScopes();
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withoutGlobalScopes();
    }
}
