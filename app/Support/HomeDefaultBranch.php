<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Controllers\Api\SearchController;
use App\Models\Province;
use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;

// Tỉnh + chi nhánh MẶC ĐỊNH của bảng đặt phòng trang chủ khi khách chưa chọn khu vực. Trước đây lấy
// thẳng tỉnh đầu tiên của AvailableProvinceService (sắp theo mã tỉnh => Lâm Đồng đứng trước Cần Thơ)
// và chi nhánh đầu tiên của tỉnh đó — Enjoy Villa chỉ cho thuê theo ngày, nên trang chủ mặc định
// hiện card villa thay vì lưới khung giờ. Giờ ưu tiên tỉnh/chi nhánh có phòng đặt theo KHUNG GIỜ
// (cùng điều kiện "bookable" với Modules\BladeThemeV1\Support\BranchBookConfig::build()); không tỉnh
// nào có thì giữ nguyên hành vi cũ. Thứ tự tỉnh trong danh sách chọn KHÔNG đổi (app dùng chung).
// Tỉnh trong PREFERRED_SLUGS (Cần Thơ — nơi có hầu hết chi nhánh) được xét TRƯỚC: từ khi Đà Lạt cũng có
// phòng khung giờ, khách mới (máy/phiên chưa lưu home_province_id) bị mặc định vào Đà Lạt.
class HomeDefaultBranch
{
    /** Slug tỉnh ưu tiên làm mặc định, theo thứ tự (so khớp kiểu "chứa"). */
    private const PREFERRED_SLUGS = ['can-tho'];

    /**
     * @param  array<int, array{id: int|string}>  $provinces  AvailableProvinceService::get()
     * @return array{province: ?Province, branches: array}  branches: cấu trúc của
     *         SearchController::branchesDataForProvince(), chi nhánh có khung giờ được đưa lên trước
     */
    public static function resolve(array $provinces): array
    {
        $fallback = null;

        foreach (self::orderedProvinces($provinces) as $province) {
            $data = SearchController::branchesDataForProvince($province);
            // branchesDataForProvince() trả 'data' là Collection — đưa về mảng thường để lọc/sắp lại.
            $branches = collect($data['data'] ?? [])->map(fn ($b) => (array) $b)->values()->all();
            $data['data'] = $branches;
            $fallback ??= ['province' => $province, 'branches' => $data];

            $hourly = array_values(array_filter($branches, fn ($b) => self::hasHourlyRooms((int) ($b['id'] ?? 0))));
            if ($hourly === []) {
                continue;
            }

            $others = array_values(array_filter($branches, fn ($b) => ! in_array($b, $hourly, true)));
            $data['data'] = array_merge($hourly, $others);

            return ['province' => $province, 'branches' => $data];
        }

        return $fallback ?? ['province' => null, 'branches' => ['data' => []]];
    }

    /**
     * Province model theo thứ tự xét: tỉnh trong PREFERRED_SLUGS trước, còn lại giữ thứ tự gốc.
     *
     * @return array<int, Province>
     */
    private static function orderedProvinces(array $provinces): array
    {
        $models = Province::whereIn('id', array_column($provinces, 'id'))->get()->keyBy('id');
        $list   = [];
        foreach ($provinces as $row) {
            if ($m = $models->get($row['id'])) {
                $list[] = $m;
            }
        }

        // So khớp kiểu "chứa" (slug có thể là can-tho hoặc thanh-pho-can-tho), giống search.blade.php.
        $rank = function (Province $p): int {
            foreach (self::PREFERRED_SLUGS as $i => $slug) {
                if (str_contains((string) $p->slug, $slug)) {
                    return $i;
                }
            }

            return count(self::PREFERRED_SLUGS);
        };
        $keys = array_keys($list);
        usort($keys, fn ($a, $b) => [$rank($list[$a]), $a] <=> [$rank($list[$b]), $b]);

        return array_map(fn ($k) => $list[$k], $keys);
    }

    private static function hasHourlyRooms(int $branchId): bool
    {
        if ($branchId <= 0) {
            return false;
        }

        $categoryIds = array_merge([$branchId], Category::where('parent_id', $branchId)->pluck('id')->all());

        return Product::where('is_activated', true)
            ->where('is_in_stock', true)
            ->where(fn ($q) => $q->where('styles', 1)->orWhereNull('styles'))
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
            ->whereHas('roomTimeSlots.timeSlot')
            ->exists();
    }
}
