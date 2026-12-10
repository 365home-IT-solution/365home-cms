<?php

declare(strict_types=1);

namespace Modules\BladeThemeV1\Support;

use App\Models\ProvinceBranch;
use Illuminate\Support\Facades\Cache;
use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\RoomTimeSlot;

// Thẻ chi nhánh HOMESTAY Cần Thơ cho trang chủ (components/home/branch-cards): số phòng đang mở đặt + giá
// thấp nhất theo khung giờ / qua đêm / theo ngày. Giá lấy cùng nguồn với AggregateOffer ở trang phòng
// (room_time_slots, date = null, price > 0 — xem BladeThemeV1Controller::renderProductDetail): giá khung
// giờ THƯỜNG, chưa tính bảng giá ngày lễ/cuối tuần nên view luôn ghi "giá tham khảo". Không có khung giá
// nào > 0 thì không hiện giá (không bịa số).
class HomeBranchCards
{
    private const CACHE_TTL_MINUTES = 60;

    /** @return array<int, array{name: string, url: string, ward: ?string, rooms: int, hourly: ?int, overnight: ?int, daily: ?int}> */
    public static function canTho(): array
    {
        return Cache::remember('home-branch-cards:v1:can-tho', now()->addMinutes(self::CACHE_TTL_MINUTES), function () {
            return ProvinceBranch::where('status', true)
                ->with(['category', 'province', 'ward'])
                ->get()
                ->filter(fn ($pb) => $pb->category && $pb->category->status
                    && str_contains((string) $pb->province?->name, 'Cần Thơ'))
                ->sortBy(fn ($pb) => $pb->category->sort_order)
                ->map(fn ($pb) => self::card($pb))
                ->filter()
                ->values()
                ->all();
        });
    }

    // Giá thấp nhất trong mọi thẻ (câu FAQ / đoạn mở đầu). null nếu không chi nhánh nào có giá.
    public static function lowestPrice(): ?int
    {
        $prices = collect(self::canTho())->flatMap(fn ($c) => [$c['hourly'], $c['overnight'], $c['daily']])->filter();

        return $prices->isEmpty() ? null : (int) $prices->min();
    }

    public static function vnd(?int $amount): string
    {
        return $amount ? number_format($amount, 0, ',', '.') . 'đ' : '';
    }

    private static function card(ProvinceBranch $pb): ?array
    {
        $branch = $pb->category;
        $loc    = BranchBookConfig::resolveTypeAndLocationForBranch($branch);

        // Khối này chỉ dành cho homestay — khách sạn / villa vẫn có trong khối "Khu vực có phòng".
        if (! $loc || ($loc['type_url_slug'] ?? null) !== 'homestay') {
            return null;
        }

        $categoryIds = Category::where('parent_id', $branch->id)->pluck('id')->push($branch->id);
        $roomIds = Product::where(['is_activated' => true, 'is_in_stock' => true, 'type' => 'simple'])
            ->activeBranch()
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
            ->pluck('id');

        if ($roomIds->isEmpty()) {
            return null;
        }

        $slots = RoomTimeSlot::whereIn('room_id', $roomIds)
            ->whereNull('date')
            ->where('price', '>', 0)
            ->with('timeSlot:id,over_night,type')
            ->get(['id', 'room_id', 'timeslot_id', 'price', 'over_night']);

        $min = fn ($c) => $c->isEmpty() ? null : (int) $c->min('price');
        $isOvernight = fn ($s) => (bool) $s->over_night || (bool) $s->timeSlot?->over_night;
        $isDaily = fn ($s) => $s->timeSlot?->type === 'date';

        return [
            'name'      => trim((string) preg_replace('/\s+/u', ' ', (string) $branch->name)),
            'url'       => url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $branch->slug),
            'ward'      => $pb->ward?->name,
            'rooms'     => $roomIds->count(),
            'hourly'    => $min($slots->reject(fn ($s) => $isOvernight($s) || $isDaily($s))),
            'overnight' => $min($slots->filter(fn ($s) => $isOvernight($s) && ! $isDaily($s))),
            'daily'     => $min($slots->filter($isDaily)),
        ];
    }
}
