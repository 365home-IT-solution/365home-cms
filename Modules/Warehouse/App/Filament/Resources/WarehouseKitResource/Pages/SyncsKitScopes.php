<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Resources\WarehouseKitResource\Pages;

use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;
use Modules\Warehouse\App\Models\WarehouseKit;

// Phạm vi áp dụng (chi nhánh / phòng) nhập qua 2 Select không lưu thẳng (dehydrated false) — đồng bộ sang bảng
// warehouse_kit_scopes sau khi lưu bộ. partner_id của bộ suy từ chi nhánh / phòng đã chọn khi super_admin tạo.
trait SyncsKitScopes
{
    protected function scopeState(): array
    {
        $state = $this->form->getRawState();

        return [
            array_values(array_filter(array_map('intval', (array) ($state['scope_branch_ids'] ?? [])))),
            array_values(array_filter(array_map('strval', (array) ($state['scope_product_ids'] ?? [])))),
        ];
    }

    protected function partnerFromScopes(): ?string
    {
        [$branchIds, $productIds] = $this->scopeState();

        if ($branchIds !== []) {
            return Category::withoutGlobalScopes()->whereKey($branchIds[0])->value('partner_id');
        }

        if ($productIds !== []) {
            return Product::withoutGlobalScopes()->whereKey($productIds[0])->value('partner_id');
        }

        return null;
    }

    protected function syncScopes(WarehouseKit $kit): void
    {
        [$branchIds, $productIds] = $this->scopeState();

        $kit->scopes()->delete();

        foreach ($branchIds as $branchId) {
            $kit->scopes()->create(['branch_id' => $branchId]);
        }

        foreach ($productIds as $productId) {
            $kit->scopes()->create(['product_id' => $productId]);
        }
    }
}
