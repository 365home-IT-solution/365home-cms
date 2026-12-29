<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseKitItem extends Model
{
    protected $fillable = [
        'warehouse_kit_id',
        'sku',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'float',
    ];

    public function kit(): BelongsTo
    {
        return $this->belongsTo(WarehouseKit::class, 'warehouse_kit_id');
    }
}
