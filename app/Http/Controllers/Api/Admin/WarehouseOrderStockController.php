<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Category\Entities\Category;
use Modules\Payment\Entities\Order;
use Modules\Product\App\Models\Product;
use Modules\Warehouse\App\Filament\Support\WarehouseKitOptions;
use Modules\Warehouse\App\Models\WarehouseStockOut;
use Modules\Warehouse\App\Models\WarehouseStockReturn;
use Modules\Warehouse\App\Services\OrderStockService;

// Kho theo ĐƠN ĐẶT PHÒNG cho app (cùng nghiệp vụ màn "Thu hồi vật tư" trên web — Modules\Warehouse\App\Filament\Pages\
// OrderStockReclaim — và cùng 1 nguồn xử lý Modules\Warehouse\App\Services\OrderStockService).
//
// Luồng nhân viên buồng phòng: chọn kho (stock-groups — chi nhánh dùng chung vật tư gom 1 kho, vd "252 & 254") → danh
// sách đơn cần kiểm phòng (order-stocks?need=todo) → mở 1 đơn (vật tư đã cấp, đã thu, còn thu được) → lưu kiểm phòng:
// + thu hồi (phiếu hoàn trả) / − cấp thêm (phiếu xuất), hoặc "Đầy đủ vật tư" (hoàn lại toàn bộ), hoặc "Không thu hồi".
// Mỗi lần lưu ghi người thao tác + thời điểm trên phiếu (created_by, employee_id, returned_at / issued_at).
//
// Phạm vi: super_admin thấy mọi đơn; tài khoản khác chỉ đơn có phiếu xuất tự động thuộc đúng đối tác + chi nhánh được
// gán (User::rootProductCategoryIds(), rỗng = mọi chi nhánh của đối tác) — cùng quy tắc các controller kho khác.
class WarehouseOrderStockController extends Controller
{
    private const GUEST_STATE_LABELS = [
        'waiting'     => 'Chờ nhận phòng',
        'checked_in'  => 'Đã nhận phòng',
        'staying'     => 'Đang ở',
        'checked_out' => 'Đã trả phòng',
    ];

    private const CHECK_LABELS = [
        OrderStockService::CHECK_PENDING => 'Chờ kiểm tra (huỷ / hoàn tiền)',
        OrderStockService::CHECK_DONE    => 'Đã xử lý',
    ];

    public function __construct(private readonly OrderStockService $stock)
    {
    }

    /**
     * GET /api/admin/warehouse/stock-groups
     * Danh sách "kho" để chọn trước khi xem đơn: các chi nhánh dùng chung vật tư gom thành 1 kho.
     * Response: { data: [{ key: "12,15", branch_ids: [12, 15], name: "252 Xuân Thủy… & 254 Xuân Thủy…" }] }
     */
    public function stockGroups(): JsonResponse
    {
        $groups = collect(WarehouseKitOptions::stockGroups())
            ->map(fn (string $name, $key) => [
                'key'        => (string) $key,
                'branch_ids' => array_map('intval', explode(',', (string) $key)),
                'name'       => $name,
            ])
            ->values();

        return response()->json(['data' => $groups]);
    }

    /**
     * GET /api/admin/warehouse/order-stocks
     * Query params:
     *  - branch_ids: "12,15" (key của stock-groups) hoặc branch_ids[]=12&branch_ids[]=15 — lọc theo kho
     *  - need: todo (mặc định — cần kiểm phòng) | done (đã xử lý) | all
     *  - search: mã đơn / tên / SĐT người đặt
     *  - per_page (mặc định 20)
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'need'     => 'nullable|in:todo,done,all',
            'search'   => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $branchIds = $this->requestBranchIds($request);
        $stockOuts = (new WarehouseStockOut())->getTable();
        $orders = (new Order())->getTable();

        $query = Order::withoutGlobalScopes()
            ->whereExists(function ($q) use ($stockOuts, $orders, $user, $branchIds) {
                $q->select(DB::raw(1))
                    ->from($stockOuts)
                    ->whereColumn($stockOuts . '.order_id', $orders . '.id')
                    ->where($stockOuts . '.source', OrderStockService::SOURCE_ORDER);

                if (! $user->seesAllPartners()) {
                    $q->where($stockOuts . '.partner_id', $user->partner_id);
                    $allowed = array_map('intval', $user->rootProductCategoryIds());
                    if ($allowed !== []) {
                        $q->whereIn($stockOuts . '.branch_id', $allowed);
                    }
                }

                if ($branchIds !== []) {
                    $q->whereIn($stockOuts . '.branch_id', $branchIds);
                }
            })
            ->with(['items' => fn ($q) => $q->select('id', 'order_id', 'product_id', 'extra_fee', 'checkin_date', 'checkout_date')]);

        OrderStockService::applyNeedFilter($query, $data['need'] ?? 'todo');

        if (! empty($data['search'])) {
            $search = $data['search'];
            $query->where(fn ($q) => $q
                ->where('order_code', 'like', "%{$search}%")
                ->orWhere('buyer_name', 'like', "%{$search}%")
                ->orWhere('buyer_phone', 'like', "%{$search}%"));
        }

        $page = $query->orderByDesc('id')->paginate($data['per_page'] ?? 20);

        $roomIds = $page->getCollection()
            ->map(fn (Order $order) => $order->items->firstWhere('extra_fee', 0)?->product_id)
            ->filter()
            ->unique()
            ->values();
        $rooms = Product::withoutGlobalScopes()->whereIn('id', $roomIds)->pluck('name', 'id');

        $branchByOrder = WarehouseStockOut::withoutGlobalScopes()
            ->whereIn('order_id', $page->getCollection()->pluck('id'))
            ->where('source', OrderStockService::SOURCE_ORDER)
            ->pluck('branch_id', 'order_id');
        $branches = Category::withoutGlobalScopes()->whereIn('id', $branchByOrder->unique()->values())->pluck('name', 'id');

        $page->setCollection($page->getCollection()->map(fn (Order $order) => $this->orderRow($order, $rooms, $branchByOrder, $branches)));

        return response()->json($page);
    }

    /**
     * GET /api/admin/warehouse/order-stocks/{order}   ({order} = id hoặc mã đơn)
     * Chi tiết kho của 1 đơn:
     *  - order: thông tin đơn + guest_state (waiting | checked_in | staying | checked_out) + stock_check_status
     *  - lines: từng dòng vật tư đã cấp — stock_out_item_id, mã phiếu, vật tư, đã cấp / đã thu / còn thu được (returnable)
     *  - stock_outs / stock_returns: các phiếu xuất / hoàn trả của đơn (người tạo, thời điểm, ghi chú, dòng chi tiết)
     *  - available_items: vật tư cấp thêm được (của chi nhánh đơn hoặc được dùng chung cho chi nhánh đó) + tồn hiện tại
     */
    public function show(Request $request, string $order): JsonResponse
    {
        $record = $this->findOwned($request, $order);
        if (! $record instanceof Order) {
            return $record;
        }

        return response()->json(['data' => $this->detail($record)]);
    }

    /**
     * POST /api/admin/warehouse/order-stocks/{order}/reclaim
     * Lưu kiểm phòng. Body:
     *  { returns: [{ stock_out_item_id, quantity }],      // + thu hồi (khách chưa dùng) — không vượt "returnable"
     *    extras:  [{ warehouse_item_id, quantity }],      // − cấp thêm (khách dùng thêm) — vật tư trong available_items
     *    note?: string }
     * Gửi cả 2 mảng rỗng = đã kiểm tra, không thay đổi gì (tương đương /complete). Xong → stock_check_status = done.
     */
    public function reclaim(Request $request, string $order): JsonResponse
    {
        $record = $this->findOwned($request, $order);
        if (! $record instanceof Order) {
            return $record;
        }

        $data = $request->validate([
            'returns'                      => 'sometimes|array',
            'returns.*.stock_out_item_id'  => 'required|integer',
            'returns.*.quantity'           => 'required|numeric|min:0',
            'extras'                       => 'sometimes|array',
            'extras.*.warehouse_item_id'   => 'required|integer',
            'extras.*.quantity'            => 'required|numeric|min:0',
            'note'                         => 'nullable|string|max:1000',
        ]);

        $returnable = $this->stock->returnableLines($record)->keyBy('stock_out_item_id');

        $returns = [];
        foreach ($data['returns'] ?? [] as $i => $line) {
            $id = (int) $line['stock_out_item_id'];
            $qty = (float) $line['quantity'];
            if (! $returnable->has($id)) {
                return response()->json(['message' => 'Dòng vật tư không thuộc đơn này.', 'errors' => ["returns.$i.stock_out_item_id" => ['Dòng vật tư không thuộc đơn này.']]], 422);
            }
            $returns[$id] = ($returns[$id] ?? 0) + $qty;
            if ($returns[$id] > $returnable[$id]['returnable'] + 0.0001) {
                return response()->json(['message' => 'Thu hồi vượt số còn thu được.', 'errors' => ["returns.$i.quantity" => ['Tối đa ' . $returnable[$id]['returnable'] . '.']]], 422);
            }
        }

        $extras = [];
        foreach ($data['extras'] ?? [] as $line) {
            $id = (int) $line['warehouse_item_id'];
            $extras[$id] = ($extras[$id] ?? 0) + (float) $line['quantity'];
        }

        try {
            $this->stock->reclaim($record, $returns, $extras, $data['note'] ?? null);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Đã lưu kiểm phòng.', 'data' => $this->detail($record->fresh())]);
    }

    /**
     * POST /api/admin/warehouse/order-stocks/{order}/return-all
     * "Đầy đủ vật tư": phòng còn nguyên — cộng lại TOÀN BỘ vật tư đã cấp (còn thu được) vào kho. Body: { note? }
     */
    public function returnAll(Request $request, string $order): JsonResponse
    {
        $record = $this->findOwned($request, $order);
        if (! $record instanceof Order) {
            return $record;
        }

        $data = $request->validate(['note' => 'nullable|string|max:1000']);

        try {
            $this->stock->returnAll($record, $data['note'] ?? null);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Đã cộng lại toàn bộ vật tư vào kho.', 'data' => $this->detail($record->fresh())]);
    }

    /**
     * POST /api/admin/warehouse/order-stocks/{order}/complete
     * "Không thu hồi": đã kiểm phòng, khách dùng hết — không thu hồi, không cấp thêm.
     */
    public function complete(Request $request, string $order): JsonResponse
    {
        $record = $this->findOwned($request, $order);
        if (! $record instanceof Order) {
            return $record;
        }

        $this->stock->markChecked($record);

        return response()->json(['message' => 'Đã đánh dấu đã kiểm tra.', 'data' => $this->detail($record->fresh())]);
    }

    // ── Nội bộ ───────────────────────────────────────────────────────────────────────────────────────────────

    private function detail(Order $order): array
    {
        $context = $this->stock->context($order);
        $roomName = $context ? Product::withoutGlobalScopes()->whereKey($context['room_id'])->value('name') : null;
        $branchName = $context ? Category::withoutGlobalScopes()->whereKey($context['branch_id'])->value('name') : null;
        $guestState = $this->stock->guestState($order);

        $stockOuts = WarehouseStockOut::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->with([
                'creator:id,fullname,email',
                'items.item' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'sku', 'name', 'warehouse_unit_id'),
                'items.item.unit' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name'),
            ])
            ->orderBy('id')
            ->get();

        $stockReturns = WarehouseStockReturn::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->with([
                'creator:id,fullname,email',
                'items.item' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'sku', 'name', 'warehouse_unit_id'),
                'items.item.unit' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name'),
            ])
            ->orderBy('id')
            ->get();

        $lineRow = fn ($line) => [
            'id'                => (int) $line->id,
            'warehouse_item_id' => (int) $line->warehouse_item_id,
            'sku'               => $line->item?->sku,
            'name'              => $line->item?->name,
            'unit'              => $line->item?->unit?->name,
            'quantity'          => (float) $line->quantity,
            'note'              => $line->note ?? null,
        ];
        $creator = fn ($doc) => $doc->creator ? ['id' => $doc->creator->id, 'name' => $doc->creator->fullname ?: $doc->creator->email] : null;

        return [
            'order' => [
                'id'                 => $order->getKey(),
                'order_code'         => $order->order_code,
                'buyer_name'         => $order->buyer_name,
                'buyer_phone'        => $order->buyer_phone,
                'status'             => $order->status,
                'room'               => $context ? ['id' => $context['room_id'], 'name' => $roomName] : null,
                'branch'             => $context ? ['id' => $context['branch_id'], 'name' => $branchName] : null,
                'checkin_at'         => optional($order->items()->where('extra_fee', 0)->min('checkin_date'), fn ($v) => (string) $v),
                'checkout_at'        => (string) ($order->checked_out_at ?? $order->items()->where('extra_fee', 0)->max('checkout_date') ?? '') ?: null,
                'guest_state'        => $guestState,
                'guest_state_label'  => self::GUEST_STATE_LABELS[$guestState] ?? $guestState,
                'stock_check_status' => $order->stock_check_status,
                'stock_check_label'  => self::CHECK_LABELS[$order->stock_check_status] ?? 'Cần kiểm phòng',
                'stock_deducted_at'  => $order->stock_deducted_at?->toIso8601String(),
            ],
            'lines' => $this->stock->returnableLines($order)->values(),
            'stock_outs' => $stockOuts->map(fn (WarehouseStockOut $doc) => [
                'id'               => (int) $doc->id,
                'code'             => $doc->code,
                'source'           => $doc->source,
                'source_label'     => WarehouseStockOut::SOURCES[$doc->source] ?? 'Thủ công',
                'order_kind'       => $doc->order_kind,
                'order_kind_label' => WarehouseStockOut::ORDER_KINDS[$doc->order_kind] ?? null,
                'issued_at'        => $doc->issued_at?->toIso8601String(),
                'created_by'       => $creator($doc),
                'note'             => $doc->note,
                'items'            => $doc->items->map($lineRow)->values(),
            ])->values(),
            'stock_returns' => $stockReturns->map(fn (WarehouseStockReturn $doc) => [
                'id'          => (int) $doc->id,
                'code'        => $doc->code,
                'source'      => $doc->source,
                'returned_at' => $doc->returned_at ? \Illuminate\Support\Carbon::parse($doc->returned_at)->toIso8601String() : null,
                'created_by'  => $creator($doc),
                'note'        => $doc->note,
                'items'       => $doc->items->map($lineRow)->values(),
            ])->values(),
            'available_items' => $this->stock->availableItems($order),
        ];
    }

    private function orderRow(Order $order, $rooms, $branchByOrder, $branches): array
    {
        $roomItems = $order->items->where('extra_fee', 0);
        $roomId = $roomItems->first()?->product_id;
        $branchId = $branchByOrder[$order->id] ?? null;
        $guestState = $this->stock->guestState($order);

        return [
            'id'                 => $order->id,
            'order_code'         => $order->order_code,
            'buyer_name'         => $order->buyer_name,
            'buyer_phone'        => $order->buyer_phone,
            'status'             => $order->status,
            'room'               => $roomId ? ['id' => $roomId, 'name' => $rooms[$roomId] ?? null] : null,
            'branch'             => $branchId ? ['id' => (int) $branchId, 'name' => $branches[$branchId] ?? null] : null,
            'checkin_at'         => optional($roomItems->min('checkin_date'), fn ($v) => (string) $v),
            'checkout_at'        => (string) ($order->checked_out_at ?? $roomItems->max('checkout_date') ?? '') ?: null,
            'guest_state'        => $guestState,
            'guest_state_label'  => self::GUEST_STATE_LABELS[$guestState] ?? $guestState,
            'stock_check_status' => $order->stock_check_status,
            'stock_check_label'  => self::CHECK_LABELS[$order->stock_check_status] ?? 'Cần kiểm phòng',
        ];
    }

    /** @return array<int> */
    private function requestBranchIds(Request $request): array
    {
        $raw = $request->input('branch_ids');
        $ids = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map('intval', $ids)));
    }

    private function findOwned(Request $request, string $key): Order|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $order = ctype_digit($key)
            ? Order::withoutGlobalScopes()->where(fn ($q) => $q->whereKey((int) $key)->orWhere('order_code', $key))->first()
            : Order::withoutGlobalScopes()->where('order_code', $key)->first();

        if (! $order) {
            return response()->json(['message' => 'Không tìm thấy đơn.'], 404);
        }

        if ($user->seesAllPartners()) {
            return $order;
        }

        $context = $this->stock->context($order);
        $allowed = array_map('intval', $user->rootProductCategoryIds());

        if (! $context
            || $context['partner_id'] !== $user->partner_id
            || ($allowed !== [] && ! in_array((int) $context['branch_id'], $allowed, true))) {
            return response()->json(['message' => 'Không tìm thấy đơn.'], 404);
        }

        return $order;
    }
}
