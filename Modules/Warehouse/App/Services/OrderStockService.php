<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Services;

use App\Services\OrderCommissionService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Category\Entities\Category;
use Modules\Employee\Entities\Employee;
use Modules\Payment\App\Models\OrderService;
use Modules\Payment\Entities\Order;
use Modules\Product\App\Models\Product;
use Modules\Warehouse\App\Models\WarehouseItem;
use Modules\Warehouse\App\Models\WarehouseKit;
use Modules\Warehouse\App\Models\WarehouseKitItem;
use Modules\Warehouse\App\Models\WarehouseStockOut;
use Modules\Warehouse\App\Models\WarehouseStockOutItem;
use Modules\Warehouse\App\Models\WarehouseStockReturn;
use Modules\Warehouse\App\Models\WarehouseStockReturnItem;

/**
 * Liên kết ĐƠN ĐẶT PHÒNG ↔ KHO. Gọi từ Modules\Warehouse\App\Observers\OrderStockObserver (sau commit), màn "Thu hồi
 * vật tư" (web), action "Hoàn tiền đơn hàng" và API app (App\Http\Controllers\Api\Admin\WarehouseOrderStockController).
 *
 * Cấu hình duy nhất là BỘ VẬT TƯ (WarehouseKit): bộ cơ bản (mọi đơn), bộ theo điều kiện (>= N khung THEO GIỜ), dịch vụ
 * tính phí (khách gọi N lần → vật tư trong bộ × N).
 *
 *  1. Đơn THANH TOÁN ĐỦ hoặc khách NHẬN PHÒNG (cái nào tới trước) → trừ 1 lần (orders.stock_deducted_at), gộp 1 PHIẾU
 *     XUẤT: bộ cơ bản + bộ theo điều kiện + dịch vụ khách chọn khi đặt; trùng vật tư thì cộng dồn. Ghi chú phiếu tóm
 *     tắt đơn (số khung, bộ đã áp, dịch vụ), order_kind = normal | conditional | service | conditional_service.
 *  2. Dịch vụ gọi thêm KHI ĐANG Ở → phiếu xuất riêng khi khoản phát sinh được thanh toán (extra_charge_paid_at). Thu
 *     tiền mặt thì nhân viên xuất kho thủ công.
 *  3 + 4. HUỶ đơn / HOÀN TIỀN toàn bộ:
 *     - khách CHỜ NHẬN PHÒNG (chưa nhận phòng, chưa mở khoá) → tự tạo PHIẾU HOÀN TRẢ toàn bộ;
 *     - khách ĐÃ NHẬN PHÒNG / ĐANG Ở / ĐÃ TRẢ PHÒNG → chờ kiểm tra (stock_check_status = pending): nhân viên kiểm
 *       phòng rồi + (thu hồi) / − (cấp thêm) thủ công trên web hoặc app.
 *     Hoàn MỘT PHẦN → giữ nguyên.
 *  5. Thu hồi khi dọn phòng: + thu hồi (phiếu hoàn trả gắn dòng xuất) / − cấp thêm bất kỳ vật tư nào của kho (phiếu xuất).
 *
 * Phiếu xuất tự động được phép làm TỒN ÂM (không chặn khách đặt phòng — tồn dưới ngưỡng tối thiểu đã có cảnh báo ở
 * danh mục vật tư). Lỗi ở luồng tự động chỉ ghi log, KHÔNG làm hỏng việc cập nhật đơn.
 */
class OrderStockService
{
    public const SOURCE_ORDER = 'order';
    public const SOURCE_SERVICE = 'order_service';
    public const SOURCE_EXTRA = 'order_extra';
    public const SOURCE_CANCEL = 'order_cancel';
    public const SOURCE_REFUND = 'order_refund';
    public const SOURCE_RECLAIM = 'order_reclaim';

    public const CHECK_PENDING = 'pending';
    public const CHECK_DONE = 'done';

    public const CANCELLED_STATUSES = ['failed', 'cancelled_payment'];

    // Trạng thái nhận/trả phòng coi như khách ĐÃ VÀO Ở → trừ bộ vật tư dù đơn chưa thanh toán đủ (đã nhận phòng,
    // đang ở; gồm cả đã trả phòng phòng khi lễ tân bấm thẳng sang trả phòng).
    public const STAYING_ORDER_STATUSES = ['checked_in', 'staying', 'checked_out'];

    // Công tắc liên kết đơn ↔ kho (config warehouse.order_sync — mặc định TẮT). Tắt, hoặc đơn tạo trước mốc "since",
    // thì observer không làm gì: không trừ, không hoàn, không đổi trạng thái kiểm phòng.
    public static function syncEnabledFor(Order $order): bool
    {
        if (! config('warehouse.order_sync.enabled', false)) {
            return false;
        }

        $since = config('warehouse.order_sync.since');
        if (! $since || ! $order->created_at) {
            return true;
        }

        try {
            return $order->created_at->greaterThanOrEqualTo(\Illuminate\Support\Carbon::parse($since));
        } catch (\Throwable) {
            return true;
        }
    }

    // ── 1 + 2: trừ kho ───────────────────────────────────────────────────────────────────────────────────────

    // Đơn vừa thanh toán đủ / khách vừa nhận phòng. Lần đầu: bộ vật tư + dịch vụ tính phí khách chọn khi đặt gộp
    // chung 1 PHIẾU XUẤT — trùng vật tư thì cộng dồn (vd bộ có 1 Coca + khách đặt 2 Coca → 1 dòng Coca = 3). Các lần
    // sau chỉ còn dịch vụ phát sinh chưa trừ → phiếu xuất riêng.
    public function deductForPaidOrder(Order $order): void
    {
        $this->safely('deductForPaidOrder', $order, function () use ($order) {
            $order = $order->fresh() ?? $order;
            $context = $this->context($order);

            if ($context === null) {
                return;
            }

            if ($order->stock_deducted_at === null) {
                $kits = $this->kitLines($order, $context);
                $services = $this->pendingServiceLines($order, $context);
                $lines = [...$kits['lines'], ...$services['lines']];
                $kind = $this->orderKind($kits, $services);
                $note = $this->orderNote($order, $context, $kits, $services, $kind);

                DB::transaction(function () use ($order, $context, $lines, $services, $note, $kind) {
                    $this->createStockOut($order, $context, $lines, self::SOURCE_ORDER, $note, $kind);
                    $this->markServicesDeducted($services['ids']);
                    // Query builder (không bắn event Order) — tránh gọi lại observer.
                    Order::withoutGlobalScopes()->whereKey($order->getKey())->update(['stock_deducted_at' => now()]);
                });

                return;
            }

            $this->deductPendingServices($order, $context);
        });
    }

    // Khoản phát sinh (dịch vụ thêm khi đang ở) vừa thanh toán.
    public function deductPaidExtraServices(Order $order): void
    {
        $this->safely('deductPaidExtraServices', $order, function () use ($order) {
            $order = $order->fresh() ?? $order;
            $context = $this->context($order);

            if ($context !== null) {
                $this->deductPendingServices($order, $context);
            }
        });
    }

    private function deductPendingServices(Order $order, array $context): void
    {
        $services = $this->pendingServiceLines($order, $context);

        if ($services['ids'] === []) {
            return;
        }

        $note = 'Đơn #' . $order->order_code . ' — dịch vụ khách gọi thêm khi đang ở: ' . $this->servicesText($services['summary']);

        DB::transaction(function () use ($order, $context, $services, $note) {
            if ($services['lines'] !== []) {
                $this->createStockOut($order, $context, $services['lines'], self::SOURCE_SERVICE, $note, 'service');
            }
            $this->markServicesDeducted($services['ids']);
        });
    }

    /**
     * Dịch vụ của đơn chưa trừ kho → vật tư theo bộ vật tư loại "service" của dịch vụ đó (phòng / chi nhánh của đơn),
     * mỗi vật tư × số lượng khách gọi. Dịch vụ chưa có bộ vẫn được đánh dấu đã xét (không xét lại) và ghi vào ghi chú
     * phiếu là "chưa cấu hình kho".
     *
     * @return array{lines: array<int, array{sku: string, quantity: float, label: string}>, ids: array<int, int>, summary: array<int, array{name: string, quantity: int, mapped: bool}>}
     */
    private function pendingServiceLines(Order $order, array $context): array
    {
        $services = OrderService::query()
            ->where('order_id', $order->getKey())
            ->whereNull('stock_deducted_at')
            ->get();

        $lines = [];
        $summary = [];

        foreach ($services as $service) {
            $qty = (int) $service->quantity;
            if ($qty <= 0) {
                continue;
            }

            $kitItems = $this->kitsFor(WarehouseKit::TYPE_SERVICE, $context['room_id'], $context['branch_id'], (int) $service->service_id)
                ->flatMap(fn (WarehouseKit $kit) => $kit->items)
                ->filter(fn (WarehouseKitItem $item) => (float) $item->quantity > 0 && trim((string) $item->sku) !== '');

            $name = trim((string) $service->service_name) ?: ('Dịch vụ #' . $service->service_id);
            $summary[] = ['name' => $name, 'quantity' => $qty, 'mapped' => $kitItems->isNotEmpty()];

            foreach ($kitItems as $item) {
                $lines[] = [
                    'sku'      => trim($item->sku),
                    'quantity' => round((float) $item->quantity * $qty, 2),
                    'label'    => 'Dịch vụ ' . $name . ' ×' . $qty,
                ];
            }
        }

        return [
            'lines'   => $lines,
            'ids'     => $services->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'summary' => $summary,
        ];
    }

    private function markServicesDeducted(array $serviceIds): void
    {
        if ($serviceIds !== []) {
            OrderService::query()->whereIn('id', $serviceIds)->update(['stock_deducted_at' => now()]);
        }
    }

    // ── 3 + 4: huỷ / hoàn tiền ───────────────────────────────────────────────────────────────────────────────

    // Đơn bị huỷ: khách chờ nhận phòng → tự hoàn toàn bộ; khách đã nhận phòng / đang ở / đã trả phòng → chờ kiểm tra.
    public function revertForCancelledOrder(Order $order): void
    {
        $this->safely('revertForCancelledOrder', $order, function () use ($order) {
            $order = $order->fresh() ?? $order;

            if (! $this->hasAutoStockOut($order)) {
                return;
            }

            if ($this->guestMayHaveStayed($order)) {
                $this->setCheckStatus($order, self::CHECK_PENDING);

                return;
            }

            $this->revertAll($order, self::SOURCE_CANCEL, 'Đơn #' . $order->order_code . ' bị huỷ khi khách chờ nhận phòng — hoàn lại toàn bộ vật tư đã trừ');
        });
    }

    // Gọi khi đơn chuyển sang "Hoàn tiền".
    public function handleRefund(Order $order): void
    {
        $this->safely('handleRefund', $order, function () use ($order) {
            $order = $order->fresh() ?? $order;

            if (! $this->hasAutoStockOut($order)) {
                return;
            }

            // Hoàn MỘT PHẦN (vd đền bù sau khi khách đã ở) — khách vẫn dùng phòng, không hoàn kho.
            $paid = app(OrderCommissionService::class)->paidAmount($order);
            if ((int) $order->refund_amount > 0 && (int) $order->refund_amount < $paid) {
                return;
            }

            if (! $this->guestMayHaveStayed($order)) {
                $this->revertAll($order, self::SOURCE_REFUND, 'Đơn #' . $order->order_code . ' hoàn tiền khi khách chờ nhận phòng — hoàn lại toàn bộ vật tư');

                return;
            }

            $this->setCheckStatus($order, self::CHECK_PENDING);
        });
    }

    // Lựa chọn của nhân viên khi hoàn tiền đơn đã nhận phòng: "full" = Đầy đủ vật tư (hoàn đủ), "check" = Kiểm tra
    // lại (để ở danh sách thu hồi).
    public function applyRefundChoice(Order $order, string $choice): void
    {
        $this->safely('applyRefundChoice', $order, function () use ($order, $choice) {
            $order = $order->fresh() ?? $order;

            if ($choice === 'full') {
                $this->revertAll($order, self::SOURCE_REFUND, 'Hoàn tiền đơn #' . $order->order_code . ' — xác nhận đầy đủ vật tư, hoàn lại kho');
            } elseif ($this->hasAutoStockOut($order)) {
                $this->setCheckStatus($order, self::CHECK_PENDING);
            }
        });
    }

    // Hoàn lại MỌI dòng xuất tự động của đơn còn chưa hoàn.
    public function revertAll(Order $order, string $source, string $note): void
    {
        $lines = $this->returnableLines($order)
            ->filter(fn (array $line) => $line['returnable'] > 0)
            ->map(fn (array $line) => ['stock_out_item_id' => $line['stock_out_item_id'], 'quantity' => $line['returnable']])
            ->values()
            ->all();

        DB::transaction(function () use ($order, $source, $note, $lines) {
            if ($lines !== []) {
                $this->createStockReturn($order, $lines, $source, $note);
            }
            $this->setCheckStatus($order, self::CHECK_DONE);
        });
    }

    // ── 5: thu hồi khi dọn phòng ─────────────────────────────────────────────────────────────────────────────

    /**
     * Nhân viên kiểm phòng (web / app): + thu hồi vật tư còn nguyên (phiếu hoàn trả gắn đúng dòng đã xuất, không vượt
     * số đã xuất) và − cấp thêm vật tư khách dùng thêm (phiếu xuất, bất kỳ vật tư nào của kho chi nhánh — kể cả vật tư
     * không có trong bộ). Ghi người thao tác + thời điểm (created_by / employee_id của phiếu). Xong → đã kiểm tra.
     *
     * @param  array<int, float>  $returns  [warehouse_stock_out_item_id => số thu hồi]
     * @param  array<int, float>  $extras   [warehouse_item_id => số cấp thêm]
     *
     * @throws \RuntimeException vật tư cấp thêm không thuộc kho của chi nhánh / không xác định được chi nhánh đơn
     */
    public function reclaim(Order $order, array $returns, array $extras = [], ?string $note = null): void
    {
        $order = $order->fresh() ?? $order;

        $extraLines = collect($extras)->filter(fn ($qty) => (float) $qty > 0);
        $context = null;
        if ($extraLines->isNotEmpty()) {
            $context = $this->context($order) ?? throw new \RuntimeException('Không xác định được chi nhánh của đơn để cấp thêm vật tư.');
            $allowed = $this->availableItemsQuery((int) $context['stock_branch_id'])->whereIn('id', $extraLines->keys())->pluck('id')->map(fn ($id) => (int) $id);
            $invalid = $extraLines->keys()->map(fn ($id) => (int) $id)->diff($allowed);
            if ($invalid->isNotEmpty()) {
                throw new \RuntimeException('Vật tư #' . $invalid->implode(', #') . ' không thuộc kho của chi nhánh đơn này.');
            }
        }

        DB::transaction(function () use ($order, $returns, $extraLines, $context, $note) {
            $returnLines = collect($returns)
                ->filter(fn ($qty) => (float) $qty > 0)
                ->map(fn ($qty, $stockOutItemId) => ['stock_out_item_id' => (int) $stockOutItemId, 'quantity' => (float) $qty])
                ->values()
                ->all();

            if ($returnLines !== []) {
                $this->createStockReturn($order, $returnLines, self::SOURCE_RECLAIM, trim('Thu hồi vật tư khi kiểm phòng — đơn #' . $order->order_code . ($note ? '. ' . $note : '')));
            }

            if ($extraLines->isNotEmpty() && $context !== null) {
                $lines = $extraLines->map(fn ($qty, $itemId) => [
                    'warehouse_item_id' => (int) $itemId,
                    'quantity'          => (float) $qty,
                    'label'             => 'Khách dùng thêm',
                ])->values()->all();

                $this->createStockOut($order, $context, $lines, self::SOURCE_EXTRA, trim('Cấp thêm vật tư khi kiểm phòng — đơn #' . $order->order_code . ($note ? '. ' . $note : '')));
            }

            $this->setCheckStatus($order, self::CHECK_DONE);
        });
    }

    // Phòng còn đầy đủ vật tư → cộng lại TOÀN BỘ vật tư đã cấp của đơn vào kho (vd đơn huỷ / hoàn tiền sau khi khách
    // đã nhận phòng nhưng không dùng gì).
    public function returnAll(Order $order, ?string $note = null): void
    {
        $order = $order->fresh() ?? $order;
        $this->revertAll($order, self::SOURCE_RECLAIM, trim('Kiểm phòng — đầy đủ vật tư, hoàn lại toàn bộ — đơn #' . $order->order_code . ($note ? '. ' . $note : '')));
    }

    /**
     * Vật tư cấp thêm được cho đơn: của chi nhánh đơn hoặc được dùng chung cho chi nhánh đó, đang dùng.
     *
     * @return Collection<int, array{id: int, sku: ?string, name: string, unit: ?string, quantity: float}>
     */
    public function availableItems(Order $order): Collection
    {
        $context = $this->context($order);
        if ($context === null) {
            return collect();
        }

        return $this->availableItemsQuery((int) $context['stock_branch_id'])
            ->with(['unit' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('name')
            ->get()
            ->map(fn (WarehouseItem $item) => [
                'id'       => (int) $item->id,
                'sku'      => $item->sku,
                'name'     => (string) $item->name,
                'unit'     => $item->unit?->name,
                'quantity' => (float) $item->quantity,
            ])
            ->values();
    }

    private function availableItemsQuery(int $branchId)
    {
        return WarehouseItem::withoutGlobalScopes()
            ->where('status', true)
            ->where(fn ($q) => $q
                ->where('branch_id', $branchId)
                ->orWhereHas('sharedBranches', fn ($b) => $b->withoutGlobalScopes()->where('categories.id', $branchId)));
    }

    /**
     * Dòng đã xuất tự động của đơn kèm số còn thu hồi được — cho màn thu hồi.
     *
     * @return Collection<int, array{stock_out_item_id: int, stock_out_code: ?string, source: ?string, warehouse_item_id: int, sku: ?string, name: string, unit: ?string, note: ?string, issued: float, returned: float, returnable: float}>
     */
    public function returnableLines(Order $order): Collection
    {
        $stockOutIds = WarehouseStockOut::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->pluck('id');

        if ($stockOutIds->isEmpty()) {
            return collect();
        }

        $lines = WarehouseStockOutItem::query()
            ->whereIn('warehouse_stock_out_id', $stockOutIds)
            ->with(['item' => fn ($q) => $q->withoutGlobalScopes()->with('unit'), 'stockOut' => fn ($q) => $q->withoutGlobalScopes()])
            ->get();

        $returned = WarehouseStockReturnItem::query()
            ->whereIn('warehouse_stock_out_item_id', $lines->pluck('id'))
            ->selectRaw('warehouse_stock_out_item_id, SUM(quantity) as qty')
            ->groupBy('warehouse_stock_out_item_id')
            ->pluck('qty', 'warehouse_stock_out_item_id');

        return $lines->map(fn (WarehouseStockOutItem $line) => [
            'stock_out_item_id' => (int) $line->id,
            'stock_out_code'    => $line->stockOut?->code,
            'source'            => $line->stockOut?->source,
            'warehouse_item_id' => (int) $line->warehouse_item_id,
            'sku'               => $line->item?->sku,
            'name'              => (string) ($line->item?->name ?? ('#' . $line->warehouse_item_id)),
            'unit'              => $line->item?->unit?->name,
            'note'              => $line->note,
            'issued'            => (float) $line->quantity,
            'returned'          => (float) ($returned[$line->id] ?? 0),
            'returnable'        => max(0, round((float) $line->quantity - (float) ($returned[$line->id] ?? 0), 2)),
        ])->values();
    }

    // Khách KHÔNG còn "chờ nhận phòng": đã nhận phòng / đang ở / đã trả phòng (order_status), hoặc đã mở khoá lần đầu
    // (checked_in_at — đơn tự check-in thường không ai bấm "nhận phòng" nên dựa thêm vào lần mở khoá).
    public function guestMayHaveStayed(Order $order): bool
    {
        return ! in_array($order->order_status, [null, '', 'pending'], true) || $order->checked_in_at !== null;
    }

    // Trạng thái khách cho màn thu hồi / API: waiting (chờ nhận phòng) | checked_in | staying | checked_out.
    public function guestState(Order $order): string
    {
        if (in_array($order->order_status, ['checked_in', 'staying', 'checked_out'], true)) {
            return (string) $order->order_status;
        }

        return $order->checked_in_at !== null ? 'checked_in' : 'waiting';
    }

    /**
     * Lọc đơn theo việc cần làm ở màn thu hồi (web + API app):
     *  - todo: chờ kiểm tra (huỷ / hoàn tiền sau khi khách đã nhận phòng) HOẶC chưa xử lý mà khách đã trả phòng (đơn tự
     *          check-in thường không bấm "trả phòng" — coi là đã trả khi đã qua giờ trả của mọi khung). Bỏ đơn huỷ /
     *          hoàn tiền chưa có yêu cầu kiểm tra (đã tự hoàn kho).
     *  - done: đã xử lý.   - all: tất cả.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query  query trên bảng orders
     */
    public static function applyNeedFilter($query, ?string $need)
    {
        return match ($need ?: 'todo') {
            'done'  => $query->where('stock_check_status', self::CHECK_DONE),
            'all'   => $query,
            default => $query->where(fn ($q) => $q
                ->where('stock_check_status', self::CHECK_PENDING)
                ->orWhere(fn ($q) => $q->whereNull('stock_check_status')
                    ->whereNotIn('status', [...self::CANCELLED_STATUSES, 'refunded'])
                    ->where(fn ($q) => $q->where('order_status', 'checked_out')
                        ->orWhereDoesntHave('items', fn ($i) => $i->where('checkout_date', '>', now()))))),
        };
    }

    // Đã kiểm tra phòng, không có gì thu hồi / cấp thêm.
    public function markChecked(Order $order): void
    {
        $this->setCheckStatus($order, self::CHECK_DONE);
    }

    public function hasAutoStockOut(Order $order): bool
    {
        return WarehouseStockOut::withoutGlobalScopes()->where('order_id', $order->getKey())->exists();
    }

    // ── Nội bộ ───────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Phòng + chi nhánh + kho cấp hàng của đơn. null nếu không xác định được (đơn không có phòng / phòng chưa gắn
     * chi nhánh) — khi đó không trừ kho.
     *
     * @return array{room_id: string, branch_id: int, stock_branch_id: int, partner_id: ?string}|null
     */
    public function context(Order $order): ?array
    {
        // Đơn nhiều phòng: theo yêu cầu, chỉ lấy phòng đầu tiên của đơn.
        $roomId = $order->items()->where('extra_fee', 0)->whereNotNull('product_id')->orderBy('id')->value('product_id');

        if (! $roomId) {
            return null;
        }

        $room = Product::withoutGlobalScopes()->with(['categories' => fn ($q) => $q->withoutGlobalScopes()])->find($roomId);
        $category = $room?->categories->firstWhere('category_type', 'product') ?? $room?->categories->first();

        if (! $category) {
            return null;
        }

        $branchId = (int) $category->id;
        $guard = 0;
        while ($category && $category->parent_id && $guard++ < 5) {
            $category = Category::withoutGlobalScopes()->find($category->parent_id);
            $branchId = (int) ($category?->id ?? $branchId);
        }

        // Phiếu xuất ghi theo chi nhánh của đơn; vật tư lấy của chi nhánh đó HOẶC vật tư chi nhánh khác dùng chung cho
        // chi nhánh đó (warehouse_item_branches — kho dùng chung theo từng vật tư, vd 252 & 254).
        return [
            'room_id'         => (string) $roomId,
            'branch_id'       => $branchId,
            'stock_branch_id' => $branchId,
            'partner_id'      => Category::withoutGlobalScopes()->whereKey($branchId)->value('partner_id'),
        ];
    }

    /**
     * Bộ cơ bản + bộ theo điều kiện áp cho đơn.
     *
     * @return array{lines: array<int, array{sku: string, quantity: float, label: string}>, free: array<int, string>, conditional: array<int, string>, hourly_slots: int, overnight_slots: int}
     */
    private function kitLines(Order $order, array $context): array
    {
        $roomItems = $order->items()
            ->where('extra_fee', 0)
            ->where('product_id', $context['room_id'])
            ->get(['id', 'over_night']);
        $hourlySlots = $roomItems->filter(fn ($item) => ! $item->over_night)->count();

        $result = ['lines' => [], 'free' => [], 'conditional' => [], 'hourly_slots' => $hourlySlots, 'overnight_slots' => $roomItems->count() - $hourlySlots];

        foreach ([WarehouseKit::TYPE_FREE, WarehouseKit::TYPE_CONDITIONAL] as $type) {
            foreach ($this->kitsFor($type, $context['room_id'], $context['branch_id']) as $kit) {
                if ($type === WarehouseKit::TYPE_CONDITIONAL && $hourlySlots < $kit->minHourlySlots()) {
                    continue;
                }
                $result[$type][] = $kit->name . ($type === WarehouseKit::TYPE_CONDITIONAL ? ' (≥ ' . $kit->minHourlySlots() . ' khung giờ)' : '');
                foreach ($kit->items as $item) {
                    if ((float) $item->quantity > 0 && trim((string) $item->sku) !== '') {
                        $result['lines'][] = ['sku' => trim($item->sku), 'quantity' => (float) $item->quantity, 'label' => $kit->name];
                    }
                }
            }
        }

        return $result;
    }

    private function orderKind(array $kits, array $services): string
    {
        $conditional = $kits['conditional'] !== [];
        $service = $services['summary'] !== [];

        return match (true) {
            $conditional && $service => 'conditional_service',
            $conditional             => 'conditional',
            $service                 => 'service',
            default                  => 'normal',
        };
    }

    // Ghi chú phiếu xuất tự động: đủ thông tin để đối chiếu đơn mà không cần mở đơn.
    private function orderNote(Order $order, array $context, array $kits, array $services, string $kind): string
    {
        $room = Product::withoutGlobalScopes()->whereKey($context['room_id'])->value('name');
        $slots = $kits['hourly_slots'] . ' khung giờ' . ($kits['overnight_slots'] > 0 ? ' + ' . $kits['overnight_slots'] . ' qua đêm' : '');

        $rows = [
            'Đơn #' . $order->order_code . ($room ? ' · Phòng ' . trim((string) $room) : '') . ' · ' . $slots,
            'Loại đơn: ' . (WarehouseStockOut::ORDER_KINDS[$kind] ?? $kind),
            'Bộ cơ bản: ' . ($kits['free'] !== [] ? implode(', ', $kits['free']) : 'chưa cấu hình'),
        ];
        if ($kits['conditional'] !== []) {
            $rows[] = 'Bộ theo điều kiện: ' . implode(', ', $kits['conditional']);
        }
        if ($services['summary'] !== []) {
            $rows[] = 'Dịch vụ khách gọi: ' . $this->servicesText($services['summary']);
        }

        return implode("\n", $rows);
    }

    private function servicesText(array $summary): string
    {
        $mapped = collect($summary)->where('mapped', true)->map(fn ($s) => $s['name'] . ' ×' . $s['quantity']);
        $unmapped = collect($summary)->where('mapped', false)->map(fn ($s) => $s['name'] . ' ×' . $s['quantity']);

        return trim($mapped->implode(', ') . ($unmapped->isNotEmpty() ? ' (chưa cấu hình kho: ' . $unmapped->implode(', ') . ')' : ''));
    }

    // Bộ của PHÒNG thay cho bộ của CHI NHÁNH (cùng loại) — không cộng dồn.
    private function kitsFor(string $type, string $roomId, int $branchId, ?int $serviceId = null): Collection
    {
        $base = fn () => WarehouseKit::withoutGlobalScopes()
            ->where('is_active', true)
            ->where('type', $type)
            ->when($serviceId !== null, fn ($q) => $q->where('additional_service_id', $serviceId))
            ->with('items');

        $roomKits = $base()->whereHas('scopes', fn ($q) => $q->where('product_id', $roomId))->get();

        return $roomKits->isNotEmpty()
            ? $roomKits
            : $base()->whereHas('scopes', fn ($q) => $q->where('branch_id', $branchId))->get();
    }

    /**
     * @param  array<int, array{sku?: string, warehouse_item_id?: int, quantity: float, label?: string}>  $lines
     */
    private function createStockOut(Order $order, array $context, array $lines, string $source, string $note, ?string $kind = null): ?WarehouseStockOut
    {
        $resolved = [];
        $missing = [];

        foreach ($lines as $line) {
            $item = isset($line['warehouse_item_id'])
                ? WarehouseItem::withoutGlobalScopes()->find($line['warehouse_item_id'])
                : WarehouseItem::withoutGlobalScopes()
                    ->where('sku', $line['sku'])
                    ->where(fn ($q) => $q
                        ->where('branch_id', $context['stock_branch_id'])
                        ->orWhereHas('sharedBranches', fn ($b) => $b->withoutGlobalScopes()->where('categories.id', $context['stock_branch_id'])))
                    // Ưu tiên vật tư của chính chi nhánh, rồi mới tới vật tư dùng chung; vật tư đang dùng trước.
                    ->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [$context['stock_branch_id']])
                    ->orderByDesc('status')
                    ->first();

            if (! $item) {
                $missing[] = $line['sku'] ?? ('#' . ($line['warehouse_item_id'] ?? '?'));
                continue;
            }

            // Cùng vật tư → 1 dòng, cộng dồn số lượng; ghi chú liệt kê nguồn từng phần, vd
            // "Miễn phí từ 2 khung giờ - 252 & 254: 1 · Khách đặt: Coca: 2".
            $key = $item->id;
            $parts = $resolved[$key]['parts'] ?? [];
            $label = trim((string) ($line['label'] ?? ''));
            if ($label !== '') {
                $parts[$label] = round(($parts[$label] ?? 0) + (float) $line['quantity'], 2);
            }
            $resolved[$key] = [
                'warehouse_item_id' => $item->id,
                'quantity'          => round(($resolved[$key]['quantity'] ?? 0) + (float) $line['quantity'], 2),
                'parts'             => $parts,
            ];
        }

        if ($missing !== []) {
            Log::warning('OrderStockService: SKU không có trong kho của chi nhánh, bỏ qua', [
                'order_code' => $order->order_code,
                'branch_id' => $context['stock_branch_id'],
                'skus' => array_values(array_unique($missing)),
            ]);
        }

        if ($resolved === []) {
            return null;
        }

        $stockOut = WarehouseStockOut::create([
            'partner_id' => $context['partner_id'] ?? null,
            'branch_id'  => $context['stock_branch_id'],
            'product_id' => $context['room_id'] ?? null,
            'order_id'   => $order->getKey(),
            'source'     => $source,
            'order_kind' => $kind,
            'issued_to'  => trim('Đơn #' . $order->order_code . ' — ' . ($order->buyer_name ?? '')),
            'employee_id' => $this->currentEmployeeId(),
            'note'       => $note . ($missing !== [] ? "\n" . 'Thiếu trong kho chi nhánh (SKU): ' . implode(', ', array_unique($missing)) : ''),
        ]);

        WarehouseStockOutItem::withoutStockGuard(function () use ($stockOut, $resolved) {
            foreach ($resolved as $line) {
                $stockOut->items()->create([
                    'warehouse_item_id' => $line['warehouse_item_id'],
                    'reason'            => 'guest_usage',
                    'quantity'          => $line['quantity'],
                    'note'              => $this->lineNote($line['parts']),
                ]);
            }
        });

        return $stockOut;
    }

    // 1 nguồn → giữ tên nguồn như cũ; nhiều nguồn (bộ vật tư + khách đặt) → "nguồn: số lượng · nguồn: số lượng".
    private function lineNote(array $parts): ?string
    {
        if ($parts === []) {
            return null;
        }

        $fmt = fn ($qty) => rtrim(rtrim(number_format((float) $qty, 2, ',', ''), '0'), ',');
        $note = count($parts) === 1
            ? (string) array_key_first($parts)
            : collect($parts)->map(fn ($qty, $label) => $label . ': ' . $fmt($qty))->implode(' · ');

        return mb_substr($note, 0, 255);
    }

    /**
     * @param  array<int, array{stock_out_item_id: int, quantity: float}>  $lines
     */
    private function createStockReturn(Order $order, array $lines, string $source, string $note): ?WarehouseStockReturn
    {
        $issued = WarehouseStockOutItem::query()
            ->whereIn('id', collect($lines)->pluck('stock_out_item_id'))
            ->get()
            ->keyBy('id');

        $first = $issued->first();
        $stockOut = $first ? WarehouseStockOut::withoutGlobalScopes()->find($first->warehouse_stock_out_id) : null;

        if (! $stockOut) {
            return null;
        }

        $stockReturn = WarehouseStockReturn::create([
            'partner_id'  => $stockOut->partner_id,
            'branch_id'   => $stockOut->branch_id,
            'product_id'  => $stockOut->product_id,
            'order_id'    => $order->getKey(),
            'source'      => $source,
            'returned_by' => trim('Đơn #' . $order->order_code),
            'employee_id' => $this->currentEmployeeId(),
            'note'        => mb_substr($note, 0, 1000),
        ]);

        foreach ($lines as $line) {
            $outItem = $issued[$line['stock_out_item_id']] ?? null;
            if (! $outItem) {
                continue;
            }
            $stockReturn->items()->create([
                'warehouse_item_id'           => $outItem->warehouse_item_id,
                'warehouse_stock_out_item_id' => $outItem->id,
                'quantity'                    => (float) $line['quantity'],
            ]);
        }

        return $stockReturn;
    }

    private function setCheckStatus(Order $order, string $status): void
    {
        Order::withoutGlobalScopes()->whereKey($order->getKey())->update(['stock_check_status' => $status]);
    }

    private function currentEmployeeId(): ?int
    {
        $userId = auth()->id();

        return $userId ? Employee::withoutGlobalScopes()->where('user_id', $userId)->value('id') : null;
    }

    private function safely(string $action, Order $order, callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::error('OrderStockService: ' . $action . ' lỗi — đơn vẫn cập nhật bình thường', [
                'order_id'   => $order->getKey(),
                'order_code' => $order->order_code,
                'error'      => $e->getMessage(),
            ]);
            report($e);
        }
    }
}
