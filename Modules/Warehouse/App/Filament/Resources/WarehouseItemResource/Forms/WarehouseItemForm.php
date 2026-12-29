<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Resources\WarehouseItemResource\Forms;

use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Illuminate\Support\Number;
use Illuminate\Support\HtmlString;
use Modules\Category\Entities\Category;
use Modules\Warehouse\App\Filament\Support\WarehousePrinter;
use Modules\Warehouse\App\Models\WarehouseItem;

class WarehouseItemForm
{
    public static function form(Form $form): Form
    {
        return $form->schema([
            self::partnerHidden(),
            self::branchHidden(),
            self::branchesInput(),

            // Ép rõ 'default' => 1 cho MỌI Grid/columnSpan trong module kho — dùng số nguyên đơn
            // (vd Grid::make(2)) chỉ gán cột cho breakpoint "lg" (Filament\Forms\Concerns\HasColumns),
            // KHÔNG hề gán gì cho mobile mặc định. Field nào có ->columnSpan(2) dạng số nguyên thì lại
            // áp dụng cho breakpoint "default" (Filament\Forms\Components\Concerns\CanSpanColumns) —
            // tức LUÔN chiếm 2 cột kể cả trên mobile dù container chưa có cột nào được định nghĩa cho
            // mobile, khiến các field 1-cột còn lại bị dồn ép chung hàng với nó. Phải khai báo mảng
            // tường minh cho cả 2 phía mới chắc chắn đúng: mobile 1 cột, desktop giữ nguyên bố cục.
            Grid::make(['default' => 1, 'lg' => 2])->schema([
                TextInput::make('name')
                    ->label('Tên vật tư / hàng hóa')
                    ->placeholder('VD: Khăn tắm, Nước suối, Giấy vệ sinh')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),

                TextInput::make('sku')
                    ->label('Mã vật tư (SKU)')
                    ->placeholder('Để trống sẽ không kiểm tra trùng')
                    ->maxLength(100),

                // Chọn từ danh mục "Nhóm vật tư" (WarehouseCategoryResource) — bấm "+" để thêm
                // nhanh nhóm mới ngay tại đây, hoặc vào menu "Quản lý kho > Nhóm vật tư" để
                // sửa/xóa toàn bộ danh sách.
                Select::make('warehouse_category_id')
                    ->label('Nhóm')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('Tên nhóm')
                            ->required()
                            ->maxLength(150),
                    ])
                    ->createOptionModalHeading('Thêm nhóm mới')
                    ->editOptionForm([
                        TextInput::make('name')
                            ->label('Tên nhóm')
                            ->required()
                            ->maxLength(150),
                    ])
                    ->editOptionModalHeading('Sửa nhóm'),

                // Chọn từ danh mục "Đơn vị tính" (WarehouseUnitResource) — cùng cơ chế thêm/sửa
                // nhanh như trên.
                Select::make('warehouse_unit_id')
                    ->label('Đơn vị tính')
                    ->relationship('unit', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('Tên đơn vị tính')
                            ->required()
                            ->maxLength(50),
                    ])
                    ->createOptionModalHeading('Thêm đơn vị tính mới')
                    ->editOptionForm([
                        TextInput::make('name')
                            ->label('Tên đơn vị tính')
                            ->required()
                            ->maxLength(50),
                    ])
                    ->editOptionModalHeading('Sửa đơn vị tính'),

                TextInput::make('unit_price')
                    ->label('Đơn giá tham chiếu')
                    ->numeric()
                    ->minValue(0)
                    ->prefix('₫'),

                // Cột trái: các ô số liệu tồn kho. Cột phải: mã QR to (xem trước SKU đang lưu).
                Grid::make(['default' => 1, 'lg' => 2])
                    ->schema([
                        Group::make([
                            TextInput::make('quantity')
                                ->label('Tồn kho hiện tại')
                                ->numeric()
                                ->default(0)
                                ->live(onBlur: true)
                                ->helperText('Chỉ nên chỉnh trực tiếp khi khởi tạo dữ liệu ban đầu — sau đó số này sẽ được cập nhật tự động qua phiếu nhập / xuất / kiểm kê. Mọi lần sửa trực tiếp tại đây đều được ghi lại vào "Lịch sử biến động" bên dưới (ai sửa, lúc nào, từ bao nhiêu → bao nhiêu).'),

                            // "Đang dùng" tự nhập; "Dự phòng" tự tính = tổng - đang dùng (không lưu cột riêng —
                            // xem WarehouseItem::getQuantityReserveAttribute()). NHẬP TAY để theo dõi/báo cáo,
                            // không tự đổi theo phiếu nhập/xuất/kiểm kê.
                            TextInput::make('quantity_in_use')
                                ->label('Đang sử dụng')
                                ->numeric()
                                ->minValue(0)
                                ->default(0)
                                ->live(onBlur: true)
                                ->maxValue(fn (Get $get) => (float) $get('quantity'))
                                ->helperText('Không được lớn hơn Tồn kho hiện tại.'),

                            TextInput::make('min_quantity')
                                ->label('Ngưỡng tồn tối thiểu')
                                ->numeric()
                                ->default(0)
                                ->helperText('Cảnh báo khi tồn kho chạm ngưỡng này.'),

                            Placeholder::make('quantity_reserve_display')
                                ->label('Dự phòng')
                                ->content(fn (Get $get) => Number::format(
                                    max(0, (float) $get('quantity') - (float) $get('quantity_in_use')),
                                    maxPrecision: 2
                                )),

                            Toggle::make('status')
                                ->label('Đang sử dụng')
                                ->default(true),
                        ]),

                        Placeholder::make('qr_preview')
                            ->label('Mã QR')
                            ->content(fn (?WarehouseItem $record) => $record && filled($record->sku)
                                ? new HtmlString('<img src="data:image/png;base64,' . WarehousePrinter::qrPng((string) $record->sku) . '" alt="QR ' . e($record->sku) . '" style="width:100%;max-width:400px;aspect-ratio:1/1;background:#fff;">')
                                : 'Nhập SKU và lưu để có mã QR.')
                            ->visibleOn('edit'),
                    ])
                    ->columnSpanFull(),

                Textarea::make('description')
                    ->label('Ghi chú')
                    ->rows(3)
                    ->columnSpanFull(),
            ]),
        ]);
    }

    // Chi nhánh đang ACTIVE ở header "Chuyển đổi chi nhánh" — CHỈ tính khi admin đã chủ động thu
    // hẹp qua switcher (session('active_branch_ids') không rỗng); nếu switcher đang để "Chọn tất
    // cả" (session rỗng), coi như CHƯA thu hẹp gì, trả về [] để giữ nguyên luồng chọn tay Đối tác →
    // Chi nhánh cũ (danh sách chi nhánh toàn hệ thống quá lớn để liệt kê phẳng một lần).
    private static function headerActiveBranchIds(): array
    {
        if (empty(session('active_branch_ids'))) {
            return [];
        }

        return auth()->user()?->effectiveBranchIds() ?? [];
    }

    // Header đã thu hẹp còn ĐÚNG 1 chi nhánh — coi như xác định xong, tự suy luôn cả Đối tác lẫn
    // Chi nhánh, ẩn cả 2 field.
    private static function singleActiveBranch(): ?Category
    {
        $ids = self::headerActiveBranchIds();

        return count($ids) === 1 ? Category::find($ids[0]) : null;
    }

    // Không còn Select "Đối tác" cho super_admin nữa (theo yêu cầu: chỉ cần chọn Chi nhánh, dù
    // header đang "Chọn tất cả" hay đã thu hẹp) — nhưng bảng dữ liệu vẫn cần cột partner_id để lọc
    // đúng theo BelongsToPartner, nên vẫn phải GỬI giá trị này lên, chỉ là không hỏi tay nữa: luôn
    // suy ngầm từ chi nhánh đã/đang chọn ở branchesInput() (default khi có sẵn 1 chi nhánh active,
    // hoặc gán lại qua afterStateUpdated() ngay khi super_admin chọn 1 chi nhánh bất kỳ).
    private static function partnerHidden(): Hidden
    {
        return Hidden::make('partner_id')
            ->default(fn () => self::singleActiveBranch()?->partner_id)
            ->dehydrated();
    }

    // Chi nhánh QUẢN LÝ vật tư (warehouse_items.branch_id) — không hỏi riêng nữa, luôn suy từ ô "Chi nhánh" (chọn
    // nhiều) bên dưới: giữ nguyên chi nhánh cũ nếu vẫn còn được chọn, ngược lại lấy chi nhánh chọn đầu tiên.
    private static function branchHidden(): Hidden
    {
        return Hidden::make('branch_id')
            ->default(fn () => self::defaultBranchId())
            ->dehydrated();
    }

    // MỘT ô "Chi nhánh" chọn được nhiều: chọn 1 chi nhánh = vật tư riêng của chi nhánh đó; chọn nhiều = các chi nhánh
    // DÙNG CHUNG tồn kho của vật tư này (vd chọn 252 + 254 → 2 chi nhánh dùng chung). Chi nhánh đầu tiên làm chi nhánh
    // quản lý (branch_id), các chi nhánh còn lại lưu vào warehouse_item_branches (quan hệ sharedBranches) — đơn ở bất kỳ
    // chi nhánh nào trong số đó đều tự trừ đúng vật tư này, nhân viên các chi nhánh đó đều thấy / xuất được.
    //
    // super_admin: liệt kê THẲNG danh sách chi nhánh (header đã thu hẹp → các chi nhánh cùng đối tác với chi nhánh đang
    // chọn ở header; "Chọn tất cả" → mọi chi nhánh). Đã chọn 1 chi nhánh thì chỉ còn liệt kê chi nhánh CÙNG ĐỐI TÁC, và
    // tự gán partner_id ngầm theo chi nhánh quản lý. Tài khoản thường: các chi nhánh mình được quản lý. Ô tự ẩn khi chỉ
    // có đúng 1 chi nhánh để chọn — tự gán, không cần chọn.
    private static function branchesInput(): Select
    {
        return Select::make('branch_ids')
            ->label('Chi nhánh')
            ->multiple()
            ->options(fn (Get $get) => self::branchOptions((array) $get('branch_ids')))
            ->default(fn () => array_filter([self::defaultBranchId()]))
            ->afterStateHydrated(function (Select $component, $record) {
                if (! $record instanceof WarehouseItem || ! $record->exists) {
                    return;
                }

                $component->state($record->allBranchIds());
            })
            ->searchable()
            ->preload()
            ->required()
            ->live()
            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                $ids = array_values(array_map('intval', array_filter((array) $state)));
                $current = (int) $get('branch_id');
                $ownerId = in_array($current, $ids, true) ? $current : ($ids[0] ?? null);

                $set('branch_id', $ownerId);

                if ($ownerId && (auth()->user()?->isSuperAdmin() ?? false)) {
                    $set('partner_id', Category::withoutGlobalScopes()->whereKey($ownerId)->value('partner_id'));
                }
            })
            ->dehydrated(false)
            ->saveRelationshipsUsing(function (WarehouseItem $record, $state) {
                $shared = collect((array) $state)
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => $id && $id !== (int) $record->branch_id)
                    ->unique()
                    ->values()
                    ->all();

                $record->sharedBranches()->sync($shared);
            })
            ->visible(fn () => count(self::branchOptions([])) > 1)
            ->helperText('Chọn 1 chi nhánh nếu vật tư chỉ dùng riêng. Chọn nhiều chi nhánh (vd 252 và 254) nếu các chi nhánh đó dùng chung tồn kho của vật tư này.')
            ->columnSpanFull();
    }

    /** @return array<int|string, string> [id => tên chi nhánh] */
    private static function branchOptions(array $selected): array
    {
        $user = auth()->user();
        $query = Category::withoutGlobalScopes()
            ->where('category_type', 'product')
            ->whereNull('parent_id');

        if ($user?->isSuperAdmin()) {
            $narrowedIds = self::headerActiveBranchIds();

            if (! empty($narrowedIds)) {
                $partnerIds = Category::withoutGlobalScopes()->whereIn('id', $narrowedIds)->pluck('partner_id')->filter()->unique()->all();
                $query->where(fn ($q) => $q->whereIn('id', $narrowedIds)->orWhereIn('partner_id', $partnerIds));
            }
        } else {
            $query->whereIn('id', $user?->effectiveBranchIds() ?? []);
        }

        // Đã chọn chi nhánh → chỉ cho chọn thêm chi nhánh cùng đối tác (kho dùng chung không vượt đối tác).
        $firstId = collect($selected)->filter()->first();
        if ($firstId) {
            $partnerId = Category::withoutGlobalScopes()->whereKey($firstId)->value('partner_id');
            if ($partnerId) {
                $query->where(fn ($q) => $q->where('partner_id', $partnerId)->orWhereIn('id', array_filter($selected)));
            }
        }

        return $query->orderBy('name')->pluck('name', 'id')->all();
    }

    private static function defaultBranchId(): ?int
    {
        $user = auth()->user();
        if ($user?->isSuperAdmin()) {
            return self::singleActiveBranch()?->id;
        }
        $branchIds = $user?->effectiveBranchIds() ?? [];

        return count($branchIds) === 1 ? (int) $branchIds[0] : null;
    }
}
