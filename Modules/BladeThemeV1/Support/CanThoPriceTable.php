<?php

declare(strict_types=1);

namespace Modules\BladeThemeV1\Support;

use App\Models\ProvinceBranch;
use App\Services\PromotionCalculator;
use App\Support\MediaThumbnailUrls;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\RoomTimeSlot;

// Dữ liệu trang /bang-gia: giá TỪNG KHUNG GIỜ của từng phòng homestay Cần Thơ cho ngày hôm nay, kèm
// giá sau khuyến mãi. Giá lấy đúng chỗ trang đặt phòng lấy: room_time_slots (date = null, price > 0,
// bỏ slot 'booked' như BuildsRoomCard::hourlyRoomSlots()), RoomTimeSlot::priceOn(hôm nay) cho bảng giá
// ngày lễ/cuối tuần, rồi PromotionCalculator::calculate() — cùng hàm tính tiền khi đặt phòng — nên số
// in ra trang này khớp số khách thấy khi chọn khung giờ. Khung "theo ngày" (TimeSlot type 'date', nhãn
// là ngày cụ thể) không liệt kê từng dòng, chỉ lấy giá thấp nhất. Cache theo ngày, 10 phút.
class CanThoPriceTable
{
    private const CACHE_TTL_MINUTES = 10;

    /**
     * @return array{date: string, branches: array<int, array{name: string, url: string, hourly_from: ?int, overnight_from: ?int, daily_from: ?int, rooms: array<int, array{
     *   name: string, url: string, image: ?string, image_thumb: ?string,
     *   slots: array<int, array{label: string, overnight: bool, base: int, final: int, promo: ?string}>,
     *   daily_from: ?int, has_promo: bool
     * }>}>}
     */
    public static function get(): array
    {
        $today = now()->toDateString();

        return Cache::remember('can-tho-price-table:v2:' . $today, now()->addMinutes(self::CACHE_TTL_MINUTES), fn () => [
            'date'     => $today,
            'branches' => self::branches($today),
        ]);
    }

    public static function vnd(?int $amount): string
    {
        return $amount ? number_format($amount, 0, ',', '.') . 'đ' : '';
    }

    private static function branches(string $today): array
    {
        $calculator = new PromotionCalculator();

        return ProvinceBranch::where('status', true)
            ->with(['category', 'province'])
            ->get()
            ->filter(fn ($pb) => $pb->category && $pb->category->status
                && str_contains((string) $pb->province?->name, 'Cần Thơ'))
            ->sortBy(fn ($pb) => $pb->category->sort_order)
            ->map(fn ($pb) => self::branch($pb, $today, $calculator))
            ->filter()
            ->values()
            ->all();
    }

    private static function branch(ProvinceBranch $pb, string $today, PromotionCalculator $calculator): ?array
    {
        $branch = $pb->category;
        $loc    = BranchBookConfig::resolveTypeAndLocationForBranch($branch);

        // Cùng phạm vi khối chi nhánh trang chủ (HomeBranchCards): chỉ homestay.
        if (! $loc || ($loc['type_url_slug'] ?? null) !== 'homestay') {
            return null;
        }

        $branchUrl = url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $branch->slug);

        // Chỉ chi nhánh "Đang hoạt động" (categories.status = true) — gồm cả chi nhánh CON (vd LUMEN trong
        // toà 254, bật/tắt riêng ở tab Chi nhánh con). Chi nhánh chính đã lọc ở branches(); activeBranch()
        // chỉ loại con của chi nhánh chính đang tắt, KHÔNG loại chi nhánh con tự tắt — nên lọc thêm ở đây:
        // phòng gắn với bất kỳ chi nhánh con nào đang tắt thì không hiện.
        $children          = Category::where('parent_id', $branch->id)->get(['id', 'status']);
        $activeCategoryIds = $children->where('status', true)->pluck('id')->push($branch->id);
        $inactiveChildIds  = $children->where('status', false)->pluck('id');

        $rooms = Product::where(['is_activated' => true, 'is_in_stock' => true, 'type' => 'simple'])
            ->activeBranch()
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $activeCategoryIds))
            ->when($inactiveChildIds->isNotEmpty(), fn ($q) => $q->whereDoesntHave(
                'categories', fn ($c) => $c->whereIn('categories.id', $inactiveChildIds)
            ))
            ->with([
                'media',
                'roomTimeSlots' => fn ($q) => $q->whereNull('date')
                    ->where('price', '>', 0)
                    ->whereNotIn('status', ['booked']),
                'roomTimeSlots.timeSlot',
                'roomTimeSlots.promotions',
            ])
            ->orderBy('sort_order')
            ->get();

        $roomRows = $rooms
            ->map(fn (Product $room) => self::room($room, $branchUrl, $today, $calculator))
            ->filter(fn ($r) => $r['slots'] !== [] || $r['daily_from'] !== null)
            ->values()
            ->all();

        if ($roomRows === []) {
            return null;
        }

        // Giá "từ" của chi nhánh cho bảng tổng hợp đầu trang — tính từ chính các phòng ở trên (cùng điều kiện
        // đang hoạt động, giá hôm nay sau khuyến mãi) thay vì HomeBranchCards (không lọc chi nhánh con đang tắt).
        $allSlots = collect($roomRows)->flatMap(fn ($r) => $r['slots']);
        $minOf    = fn ($c) => $c->isEmpty() ? null : (int) $c->min('final');

        return [
            'name'           => trim((string) preg_replace('/\s+/u', ' ', (string) $branch->name)),
            'url'            => $branchUrl,
            'rooms'          => $roomRows,
            'hourly_from'    => $minOf($allSlots->where('overnight', false)),
            'overnight_from' => $minOf($allSlots->where('overnight', true)),
            'daily_from'     => collect($roomRows)->pluck('daily_from')->filter()->min() ?: null,
        ];
    }

    private static function room(Product $room, string $branchUrl, string $today, PromotionCalculator $calculator): array
    {
        $media = $room->getFirstMedia('Ảnh bìa') ?? $room->getFirstMedia('Ảnh chính') ?? $room->getFirstMedia();
        $thumb = $media ? MediaThumbnailUrls::build($media) : null;

        $slots = $room->roomTimeSlots->filter(fn (RoomTimeSlot $rts) => $rts->timeSlot !== null);

        $isDaily = fn (RoomTimeSlot $rts) => $rts->timeSlot->type === 'date';

        $rows = $slots->reject($isDaily)
            ->map(function (RoomTimeSlot $rts) use ($today, $calculator) {
                $overnight = (bool) $rts->over_night || (bool) $rts->timeSlot->over_night;

                try {
                    $result = $calculator->calculate($rts, $today);
                    $base   = (int) round($result['base_price'] + $result['increase_amount']);
                    $final  = (int) round($result['final_price']);
                } catch (\Throwable $e) {
                    // Không tính được khuyến mãi (dữ liệu khung giờ lỗi...) thì in giá gốc, không bỏ dòng.
                    Log::warning('CanThoPriceTable: không tính được giá khung giờ', ['rts' => $rts->id, 'error' => $e->getMessage()]);
                    $result = ['applied' => [], 'promo_discount' => 0];
                    $base   = (int) $rts->price;
                    $final  = $base;
                }

                $promo = null;
                if ($result['promo_discount'] > 0) {
                    $appliedIds = collect($result['applied'])->pluck('id')->all();
                    $promoModel = $rts->promotions->first(fn ($p) => in_array($p->id, $appliedIds, true)
                        && in_array($p->type, ['fixed', 'percentage'], true));
                    $promo = trim((string) ($promoModel?->lable_client ?: '')) ?: 'Khuyến mãi';
                }

                return [
                    'label'     => self::slotLabel($rts),
                    'overnight' => $overnight,
                    'start'     => (string) $rts->timeSlot->start_time,
                    'base'      => $base,
                    'final'     => $final,
                    'promo'     => $promo,
                ];
            })
            ->filter(fn ($row) => $row['final'] > 0)
            // Khung trong ngày theo giờ bắt đầu, khung qua đêm xếp cuối.
            ->sortBy(fn ($row) => ($row['overnight'] ? '1' : '0') . $row['start'])
            ->map(fn ($row) => array_diff_key($row, ['start' => true]))
            ->values()
            ->all();

        $daily = $slots->filter($isDaily);

        return [
            'name'        => trim((string) preg_replace('/\s+/u', ' ', (string) $room->name)),
            'url'         => $branchUrl . '/' . $room->slug,
            'image'       => $thumb['card'] ?? null,
            'image_thumb' => $thumb['thumb'] ?? null,
            'slots'       => $rows,
            'daily_from'  => $daily->isEmpty() ? null : (int) $daily->min('price'),
            'has_promo'   => collect($rows)->contains(fn ($r) => $r['promo'] !== null),
        ];
    }

    // Nhãn khung giờ: ưu tiên TimeSlot::label (vd "7h-9h"), thiếu thì dựng từ giờ bắt đầu - kết thúc.
    private static function slotLabel(RoomTimeSlot $rts): string
    {
        $label = trim((string) $rts->timeSlot->label);
        if ($label !== '') {
            return $label;
        }

        $fmt = fn (?string $t) => $t ? ltrim(substr($t, 0, 5), '0') : '';

        return trim($fmt($rts->timeSlot->start_time) . ' - ' . $fmt($rts->timeSlot->end_time), ' -');
    }
}
