<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\BladeThemeV1\App\Models\AdditionService;
use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;
use Modules\Warehouse\App\Filament\Support\WarehouseKitOptions;
use Modules\Warehouse\App\Models\WarehouseItem;
use Modules\Warehouse\App\Models\WarehouseKit;

// Bộ vật tư (WarehouseKitResource ở Filament) — cấu hình đơn ↔ kho, xem Modules\Warehouse\App\Services\OrderStockService:
//  - free:        bộ cơ bản, mọi đơn
//  - conditional: bộ theo điều kiện, đơn có >= min_hourly_slots khung THEO GIỜ
//  - service:     dịch vụ tính phí (additional_service_id) — khách gọi N lần → vật tư trong bộ × N
// Áp dụng cho chi nhánh (branch_ids) và/hoặc phòng (room_ids — phòng có bộ riêng cùng loại thì thay bộ của chi nhánh).
// Dòng vật tư lưu theo SKU (1 bộ dùng được cho nhiều kho); app có thể gửi sku hoặc warehouse_item_id (tự đổi ra sku).
//
// Phạm vi: super_admin mọi bộ; tài khoản khác chỉ bộ của đúng đối tác mình.
class WarehouseKitController extends Controller
{
    /**
     * GET /api/admin/warehouse/kits/options
     * Dữ liệu cho form tạo / sửa bộ: types, branches, rooms, services, skus (đều trong phạm vi tài khoản).
     */
    public function options(): JsonResponse
    {
        $pairs = fn (array $map, string $key = 'id') => collect($map)->map(fn ($label, $id) => [$key => $id, 'label' => $label])->values();

        return response()->json(['data' => [
            'types'    => $pairs(WarehouseKit::TYPES, 'value'),
            'branches' => $pairs(WarehouseKitOptions::branches()),
            'rooms'    => $pairs(WarehouseKitOptions::rooms()),
            'services' => $pairs(WarehouseKitOptions::services()),
            'skus'     => $pairs(WarehouseKitOptions::skus(), 'sku'),
            'default_min_hourly_slots' => WarehouseKit::DEFAULT_MIN_HOURLY_SLOTS,
        ]]);
    }

    /**
     * GET /api/admin/warehouse/kits
     * Query params: type (free|conditional|service), branch_id, active (0|1), search (tên), per_page
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = WarehouseKit::withoutGlobalScopes()->with(['items', 'scopes', 'service:id,name,price']);

        if (! $user->seesAllPartners()) {
            $query->where('partner_id', $user->partner_id);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }

        if ($request->filled('branch_id')) {
            $query->whereHas('scopes', fn ($q) => $q->where('branch_id', $request->integer('branch_id')));
        }

        if ($request->filled('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->string('search') . '%');
        }

        $kits = $query->orderBy('type')->orderBy('name')->paginate($request->integer('per_page', 20));
        $kits->setCollection($kits->getCollection()->map(fn (WarehouseKit $kit) => $this->present($kit)));

        return response()->json($kits);
    }

    /**
     * GET /api/admin/warehouse/kits/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $kit = $this->findOwned($request, $id);
        if (! $kit instanceof WarehouseKit) {
            return $kit;
        }

        return response()->json(['data' => $this->present($kit)]);
    }

    /**
     * POST /api/admin/warehouse/kits
     * Body: { name, type, min_hourly_slots? (conditional), additional_service_id? (service), is_active?, note?,
     *         branch_ids?: [int], room_ids?: [string]   — cần ít nhất 1 chi nhánh hoặc 1 phòng,
     *         items: [{ sku | warehouse_item_id, quantity }] }
     */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $kit = DB::transaction(function () use ($data) {
            $kit = WarehouseKit::withoutGlobalScopes()->create($data['attributes']);
            $this->syncRelations($kit, $data);

            return $kit;
        });

        return response()->json(['data' => $this->present($kit->fresh())], 201);
    }

    /**
     * PUT /api/admin/warehouse/kits/{id}
     * Body giống store(). Gửi "items" / "branch_ids" + "room_ids" thì THAY TOÀN BỘ danh sách cũ; không gửi = giữ nguyên.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $kit = $this->findOwned($request, $id);
        if (! $kit instanceof WarehouseKit) {
            return $kit;
        }

        $data = $this->validated($request, $kit);

        DB::transaction(function () use ($kit, $data) {
            $kit->update($data['attributes']);
            $this->syncRelations($kit, $data);
        });

        return response()->json(['data' => $this->present($kit->fresh())]);
    }

    /**
     * DELETE /api/admin/warehouse/kits/{id}
     * Xoá cấu hình bộ — phiếu xuất đã tạo trước đó giữ nguyên. Muốn tạm ngưng thì PUT is_active = false.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $kit = $this->findOwned($request, $id);
        if (! $kit instanceof WarehouseKit) {
            return $kit;
        }

        $kit->delete();

        return response()->json(['message' => 'Đã xoá.']);
    }

    // ── Nội bộ ───────────────────────────────────────────────────────────────────────────────────────────────

    private function validated(Request $request, ?WarehouseKit $kit = null): array
    {
        /** @var User $user */
        $user = $request->user();
        $isUpdate = $kit !== null;
        $prefix = $isUpdate ? 'sometimes|required|' : 'required|';

        $data = $request->validate([
            'name'                  => $prefix . 'string|max:255',
            'type'                  => [$isUpdate ? 'sometimes' : 'required', Rule::in(array_keys(WarehouseKit::TYPES))],
            'min_hourly_slots'      => 'nullable|integer|min:1|max:24',
            'additional_service_id' => 'nullable|integer',
            'is_active'             => 'sometimes|boolean',
            'note'                  => 'nullable|string|max:2000',
            'branch_ids'            => 'sometimes|array',
            'branch_ids.*'          => 'integer',
            'room_ids'              => 'sometimes|array',
            'room_ids.*'            => 'string',
            'items'                 => ($isUpdate ? 'sometimes|' : 'required|') . 'array|min:1',
            'items.*.sku'           => 'nullable|string|max:100|required_without:items.*.warehouse_item_id',
            'items.*.warehouse_item_id' => 'nullable|integer|required_without:items.*.sku',
            'items.*.quantity'      => 'required|numeric|min:0.01',
        ]);

        $type = $data['type'] ?? $kit?->type;

        // Phạm vi — chỉ chi nhánh / phòng tài khoản được phép (WarehouseKitOptions, cùng nguồn với form web).
        $scopeGiven = array_key_exists('branch_ids', $data) || array_key_exists('room_ids', $data);
        $branchIds = array_values(array_unique(array_map('intval', $data['branch_ids'] ?? [])));
        $roomIds = array_values(array_unique(array_map('strval', $data['room_ids'] ?? [])));

        if ($scopeGiven || ! $isUpdate) {
            if ($branchIds === [] && $roomIds === []) {
                throw ValidationException::withMessages(['branch_ids' => 'Chọn ít nhất 1 chi nhánh hoặc 1 phòng.']);
            }
            if (array_diff($branchIds, array_keys(WarehouseKitOptions::branches())) !== []) {
                throw ValidationException::withMessages(['branch_ids' => 'Có chi nhánh không thuộc phạm vi tài khoản.']);
            }
            if ($roomIds !== [] && array_diff($roomIds, array_map('strval', array_keys(WarehouseKitOptions::rooms()))) !== []) {
                throw ValidationException::withMessages(['room_ids' => 'Có phòng không thuộc phạm vi tài khoản.']);
            }
        }

        $partnerId = $kit?->partner_id
            ?? ($branchIds !== [] ? Category::withoutGlobalScopes()->whereKey($branchIds[0])->value('partner_id') : null)
            ?? ($roomIds !== [] ? Product::withoutGlobalScopes()->whereKey($roomIds[0])->value('partner_id') : null)
            ?? $user->partner_id;

        // Loại "service" bắt buộc gắn 1 dịch vụ cùng đối tác.
        $serviceId = $type === WarehouseKit::TYPE_SERVICE
            ? ($data['additional_service_id'] ?? $kit?->additional_service_id)
            : null;
        if ($type === WarehouseKit::TYPE_SERVICE) {
            $serviceOk = $serviceId && AdditionService::withoutGlobalScopes()
                ->whereKey($serviceId)
                ->when($partnerId, fn ($q) => $q->where('partner_id', $partnerId))
                ->exists();
            if (! $serviceOk) {
                throw ValidationException::withMessages(['additional_service_id' => 'Chọn dịch vụ tính phí (cùng đối tác) cho bộ loại dịch vụ.']);
            }
        }

        // Dòng vật tư: warehouse_item_id → SKU của vật tư đó (vật tư phải có SKU, cùng đối tác).
        $items = null;
        if (array_key_exists('items', $data)) {
            $items = [];
            foreach ($data['items'] as $i => $line) {
                $sku = trim((string) ($line['sku'] ?? ''));
                if ($sku === '' && ! empty($line['warehouse_item_id'])) {
                    $sku = trim((string) WarehouseItem::withoutGlobalScopes()
                        ->whereKey((int) $line['warehouse_item_id'])
                        ->when($partnerId, fn ($q) => $q->where('partner_id', $partnerId))
                        ->value('sku'));
                }
                if ($sku === '') {
                    throw ValidationException::withMessages(["items.$i" => 'Vật tư chưa có SKU — đặt SKU cho vật tư trước khi thêm vào bộ.']);
                }
                $items[] = ['sku' => $sku, 'quantity' => (float) $line['quantity']];
            }
        }

        $attributes = collect($data)->only(['name', 'type', 'is_active', 'note'])->all();
        if (! $isUpdate) {
            $attributes['partner_id'] = $partnerId;
            $attributes['is_active'] = $attributes['is_active'] ?? true;
        }
        if (array_key_exists('type', $data) || array_key_exists('min_hourly_slots', $data)) {
            $attributes['min_hourly_slots'] = $type === WarehouseKit::TYPE_CONDITIONAL
                ? ($data['min_hourly_slots'] ?? $kit?->min_hourly_slots ?? WarehouseKit::DEFAULT_MIN_HOURLY_SLOTS)
                : null;
        }
        if (array_key_exists('type', $data) || array_key_exists('additional_service_id', $data)) {
            $attributes['additional_service_id'] = $serviceId;
        }

        return [
            'attributes'  => $attributes,
            'scope_given' => $scopeGiven || ! $isUpdate,
            'branch_ids'  => $branchIds,
            'room_ids'    => $roomIds,
            'items'       => $items,
        ];
    }

    private function syncRelations(WarehouseKit $kit, array $data): void
    {
        if ($data['scope_given']) {
            $kit->scopes()->delete();
            foreach ($data['branch_ids'] as $branchId) {
                $kit->scopes()->create(['branch_id' => $branchId]);
            }
            foreach ($data['room_ids'] as $roomId) {
                $kit->scopes()->create(['product_id' => $roomId]);
            }
        }

        if ($data['items'] !== null) {
            $kit->items()->delete();
            foreach ($data['items'] as $item) {
                $kit->items()->create($item);
            }
        }
    }

    private function present(WarehouseKit $kit): array
    {
        $kit->loadMissing(['items', 'scopes', 'service:id,name,price']);

        $skus = $kit->items->pluck('sku')->filter()->unique()->values();
        $names = WarehouseItem::withoutGlobalScopes()
            ->whereIn('sku', $skus)
            ->when($kit->partner_id, fn ($q) => $q->where('partner_id', $kit->partner_id))
            ->orderByDesc('status')
            ->get(['sku', 'name'])
            ->unique('sku')
            ->pluck('name', 'sku');

        $branchIds = $kit->scopes->pluck('branch_id')->filter()->values();
        $roomIds = $kit->scopes->pluck('product_id')->filter()->values();

        return [
            'id'                    => (int) $kit->id,
            'partner_id'            => $kit->partner_id,
            'name'                  => $kit->name,
            'type'                  => $kit->type,
            'type_label'            => $kit->typeLabel(),
            'min_hourly_slots'      => $kit->type === WarehouseKit::TYPE_CONDITIONAL ? $kit->minHourlySlots() : null,
            'additional_service_id' => $kit->additional_service_id,
            'service'               => $kit->service ? ['id' => (int) $kit->service->id, 'name' => $kit->service->name, 'price' => (int) $kit->service->price] : null,
            'is_active'             => (bool) $kit->is_active,
            'note'                  => $kit->note,
            'branches'              => Category::withoutGlobalScopes()->whereIn('id', $branchIds)->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name])->values(),
            'rooms'                 => Product::withoutGlobalScopes()->whereIn('id', $roomIds)->get(['id', 'name'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
            'items'                 => $kit->items->map(fn ($item) => [
                'id'       => (int) $item->id,
                'sku'      => $item->sku,
                'name'     => $names[$item->sku] ?? null,
                'quantity' => (float) $item->quantity,
            ])->values(),
            'updated_at'            => $kit->updated_at?->toIso8601String(),
        ];
    }

    private function findOwned(Request $request, int $id): WarehouseKit|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $kit = WarehouseKit::withoutGlobalScopes()->find($id);

        if (! $kit || (! $user->seesAllPartners() && $kit->partner_id !== $user->partner_id)) {
            return response()->json(['message' => 'Không tìm thấy.'], 404);
        }

        return $kit;
    }
}
