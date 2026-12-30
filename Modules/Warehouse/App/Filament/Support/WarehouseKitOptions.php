<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Support;

use App\Models\User;
use Modules\BladeThemeV1\App\Models\AdditionService;
use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;
use Modules\Warehouse\App\Models\WarehouseItem;

// Danh sách chọn dùng chung cho Bộ vật tư / Kho dùng chung / Dịch vụ / màn Thu hồi vật tư — giới hạn theo phạm vi
// tài khoản (super_admin: mọi chi nhánh; còn lại: chi nhánh được phân quyền — User::effectiveBranchIds()).
class WarehouseKitOptions
{
    /** @return array<int> */
    public static function allowedBranchIds(): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        // super_admin xem tất cả đối tác → mọi chi nhánh; super_admin đang chọn 1 đối tác (nút "Chuyển đổi đối tác" ở
        // CMS / header X-Partner-Id ở API — User::actAsPartner()) → chỉ chi nhánh của đối tác đó.
        if ($user->isSuperAdmin()) {
            return Category::withoutGlobalScopes()
                ->where('category_type', 'product')
                ->whereNull('parent_id')
                ->when(! $user->seesAllPartners(), fn ($q) => $q->where('partner_id', $user->partner_id))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return array_map('intval', $user->effectiveBranchIds() ?? []);
    }

    /** @return array<int, string> [branch_id => tên chi nhánh] */
    public static function branches(): array
    {
        return Category::withoutGlobalScopes()
            ->whereIn('id', self::allowedBranchIds())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->map(fn ($name) => trim((string) preg_replace('/\s+/u', ' ', (string) $name)))
            ->all();
    }

    /** @return array<string, string> [room_id => "Phòng — Chi nhánh"] */
    public static function rooms(): array
    {
        $branchNames = self::branches();
        $branchIds = array_keys($branchNames);

        if ($branchIds === []) {
            return [];
        }

        $childToRoot = Category::withoutGlobalScopes()
            ->whereIn('parent_id', $branchIds)
            ->pluck('parent_id', 'id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $allCategoryIds = array_merge($branchIds, array_keys($childToRoot));

        return Product::withoutGlobalScopes()
            ->where('type', 'simple')
            ->whereHas('categories', fn ($q) => $q->withoutGlobalScopes()->whereIn('categories.id', $allCategoryIds))
            ->with(['categories' => fn ($q) => $q->withoutGlobalScopes()->whereIn('categories.id', $allCategoryIds)])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->mapWithKeys(function (Product $room) use ($childToRoot, $branchNames) {
                $categoryId = (int) ($room->categories->first()?->id ?? 0);
                $rootId = $childToRoot[$categoryId] ?? $categoryId;

                return [$room->id => trim((string) $room->name) . ' — ' . ($branchNames[$rootId] ?? '')];
            })
            ->all();
    }

    /**
     * "Kho" cho bộ lọc màn Thu hồi vật tư: gom các chi nhánh dùng chung vật tư với nhau (warehouse_item_branches) thành
     * 1 kho — vd [ "12,15" => "252 Xuân Thủy & 254 Xuân Thủy", "20" => "89 Xuân Thủy" ]. Khoá = danh sách id chi nhánh.
     *
     * @return array<string, string>
     */
    public static function stockGroups(): array
    {
        $allowed = self::allowedBranchIds();
        if ($allowed === []) {
            return [];
        }

        $parent = array_combine($allowed, $allowed);
        $find = function (int $x) use (&$parent, &$find): int {
            return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x]));
        };

        $links = \Illuminate\Support\Facades\DB::table('warehouse_item_branches as wib')
            ->join('warehouse_items as wi', 'wi.id', '=', 'wib.warehouse_item_id')
            ->whereIn('wib.branch_id', $allowed)
            ->whereIn('wi.branch_id', $allowed)
            ->select('wi.branch_id as owner_id', 'wib.branch_id as shared_id')
            ->distinct()
            ->get();

        foreach ($links as $link) {
            $a = $find((int) $link->owner_id);
            $b = $find((int) $link->shared_id);
            if ($a !== $b) {
                $parent[$b] = $a;
            }
        }

        $names = self::branches();
        $groups = [];
        foreach ($allowed as $id) {
            $groups[$find($id)][] = $id;
        }

        return collect($groups)
            ->mapWithKeys(fn ($ids) => [
                implode(',', $ids) => collect($ids)->map(fn ($id) => $names[$id] ?? ('#' . $id))->implode(' & '),
            ])
            ->sort()
            ->all();
    }

    /** @return array<int, string> [additional_service_id => tên dịch vụ] — dịch vụ tính phí để gắn bộ vật tư loại "service". */
    public static function services(): array
    {
        $user = auth()->user();

        return AdditionService::withoutGlobalScopes()
            ->when($user instanceof User && ! $user->seesAllPartners(), fn ($q) => $q->where('partner_id', $user->partner_id))
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'is_active'])
            ->mapWithKeys(fn ($service) => [
                (int) $service->id => trim((string) $service->name)
                    . ' — ' . number_format((int) $service->price, 0, ',', '.') . 'đ'
                    . ($service->is_active ? '' : ' (đang ẩn)'),
            ])
            ->all();
    }

    /** @return array<string, string> [sku => "SKU — Tên vật tư"] — SKU dùng trong bộ vật tư / dịch vụ, mỗi kho tự khớp theo SKU. */
    public static function skus(): array
    {
        $user = auth()->user();

        return WarehouseItem::withoutGlobalScopes()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->when($user instanceof User && ! $user->seesAllPartners(), fn ($q) => $q->where('partner_id', $user->partner_id))
            ->orderBy('sku')
            ->get(['sku', 'name', 'status'])
            ->sortByDesc('status')
            ->unique(fn ($item) => trim((string) $item->sku))
            ->sortBy('sku')
            ->mapWithKeys(fn ($item) => [trim((string) $item->sku) => trim((string) $item->sku) . ' — ' . trim((string) $item->name)])
            ->all();
    }
}
