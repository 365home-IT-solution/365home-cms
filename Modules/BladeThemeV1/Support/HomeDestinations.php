<?php

declare(strict_types=1);

namespace Modules\BladeThemeV1\Support;

use App\Models\Province;
use App\Models\ProvinceBranch;
use App\Services\AvailableProvinceService;
use Illuminate\Support\Facades\Cache;
use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;

// Khối "Các điểm đến thu hút" trên trang chủ (components/home/destinations): mỗi tỉnh/thành ĐANG có chi nhánh
// và phòng mở đặt là 1 card — cùng nguồn với bộ chọn tỉnh (App\Services\AvailableProvinceService), mở tỉnh mới
// thì tự hiện, tỉnh hết phòng thì tự ẩn. Ảnh và tên hiển thị theo ProvinceLabel (vd Tỉnh Lâm Đồng → "Đà Lạt").
class HomeDestinations
{
    private const CACHE_TTL_MINUTES = 60;

    /** @return array<int, array{name: string, province: string, url: string, image: ?string, srcset: ?string, branches: int, rooms: int}> */
    public static function all(): array
    {
        return Cache::remember('home-destinations:v6', now()->addMinutes(self::CACHE_TTL_MINUTES), function () {
            $cards = [];
            foreach (app(AvailableProvinceService::class)->get() as $p) {
                $card = self::card((int) $p['id']);
                if ($card) {
                    $cards[] = $card;
                }
            }
            // Cần Thơ luôn đứng đầu (trang chủ là trang đích "homestay cần thơ", 12/2026), các tỉnh khác nhiều phòng xếp trước.
            usort($cards, fn ($a, $b) => [($b['slug'] ?? '') === 'can-tho', $b['rooms']] <=> [($a['slug'] ?? '') === 'can-tho', $a['rooms']]);

            return $cards;
        });
    }

    private static function card(int $provinceId): ?array
    {
        $province = Province::find($provinceId);
        if (! $province) {
            return null;
        }

        $branches = ProvinceBranch::where('province_id', $provinceId)->where('status', true)
            ->with(['category', 'ward'])->get()
            ->filter(fn ($pb) => $pb->category && $pb->category->status)
            ->sortBy(fn ($pb) => $pb->category->sort_order)
            ->values();

        $branchIds = $branches->pluck('categorie_id');
        $allIds    = $branchIds->merge(Category::whereIn('parent_id', $branchIds)->pluck('id'));
        $rooms     = Product::where(['is_activated' => true, 'is_in_stock' => true, 'type' => 'simple'])
            ->activeBranch()
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $allIds))
            ->count();

        if ($rooms === 0) {
            return null;
        }

        // Ảnh: ảnh điểm đến có sẵn trong public/images/destinations (ProvinceLabel::IMAGES) → ảnh tỉnh nhập trong
        // admin → ảnh chi nhánh đầu tiên của tỉnh.
        $bundled = ProvinceLabel::image($province->slug);
        $thumb   = $bundled ? null : ($province->thumbnail
            ?? $branches->map(fn ($pb) => $pb->category->thumbnail)->filter(fn ($t) => ! empty($t['full']))->first());
        $srcset  = $bundled ? $bundled['srcset'] : ($thumb ? collect([
            ! empty($thumb['card']) ? $thumb['card'] . ' 480w' : null,
            ! empty($thumb['medium']) ? $thumb['medium'] . ' 768w' : null,
        ])->filter()->implode(', ') : null);
        $image   = $bundled ? $bundled['src'] : ($thumb ? ($thumb['card'] ?? $thumb['medium'] ?? $thumb['full']) : null);

        return [
            'id'        => $province->id,
            'slug'      => (string) $province->slug,
            'full_name' => (string) $province->name,
            'subtitle'  => self::subtitle((string) $province->slug, (string) $province->name),
            'name'     => ProvinceLabel::short($province->slug, (string) $province->name),
            'province' => ProvinceLabel::name($province->slug, (string) $province->name),
            // Link thật (crawler / khi JS chưa tải) trỏ URL sạch, trùng canonical của trang tìm phòng theo tỉnh — không
            // đưa link nội bộ vào URL có tham số. Bấm trên trình duyệt thì JS mở danh sách card dài ngay tại trang chủ.
            'url'      => url('/s/' . $province->slug),
            'image'    => $image,
            'srcset'   => $srcset ?: null,
            'branches' => $branches->count(),
            'rooms'    => $rooms,
        ];
    }

    // Dòng phụ giống ô điểm đến của ô tìm kiếm: "Thành phố: Đà Lạt, Lâm Đồng, Việt Nam" / "Thành phố: Cần Thơ, Việt Nam".
    private static function subtitle(string $slug, string $name): string
    {
        $short    = ProvinceLabel::short($slug, $name);
        $province = trim((string) preg_replace('/^(Thành phố|Tỉnh)\s+/u', '', $name));

        if ($short !== $province) {
            return 'Thành phố: ' . $short . ', ' . $province . ', Việt Nam';
        }

        return (str_starts_with($name, 'Thành phố') ? 'Thành phố: ' : 'Tỉnh: ') . $province . ', Việt Nam';
    }
}
