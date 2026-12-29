<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Resources\WarehouseStockOutResource\Forms;

use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Modules\Category\Entities\Category;
use Modules\Warehouse\App\Filament\Support\CurrentUserDisplay;
use Modules\Warehouse\App\Filament\Support\WarehouseBarcodeScan;
use Modules\Warehouse\App\Filament\Support\WarehouseCardStyle;
use Modules\Warehouse\App\Filament\Support\WarehouseItemOptions;
use Modules\Warehouse\App\Filament\Support\WarehouseRoomOptions;
use Modules\Warehouse\App\Models\WarehouseItem;
use Modules\Warehouse\App\Models\WarehouseStockOut;

class WarehouseStockOutForm
{
    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Thông tin phiếu')
                ->schema([
                    self::partnerHidden(),
                    self::branchInput(),

                    // CHỈ hiện khi SỬA — lúc TẠO MỚI "Ngày xuất" chưa có giá trị thật (tự chốt SAU
                    // khi lưu, xem WarehouseStockOut::creating()) nên không có gì đáng xem trước khi
                    // lưu. 1 dòng gọn duy nhất thay vì 2 ô tách rời — cả 2 đều CHỈ ĐỂ ĐỌC, không
                    // field nào chỉnh được.
                    Placeholder::make('stockout_meta_display')
                        ->hiddenLabel()
                        ->content(fn (WarehouseStockOut $record) => new HtmlString(sprintf(
                            '<div class="flex flex-wrap items-center gap-x-8 gap-y-1 text-sm">
                                <span><span class="text-gray-500 dark:text-gray-400">Ngày xuất:</span> <span class="font-medium text-gray-950 dark:text-white">%s</span></span>
                                <span><span class="text-gray-500 dark:text-gray-400">Người xuất kho:</span> <span class="font-medium text-gray-950 dark:text-white">%s</span></span>
                            </div>',
                            e($record->issued_at?->format('d/m/Y H:i') ?? '—'),
                            e(CurrentUserDisplay::forUser($record->creator))
                        )))
                        ->visibleOn('edit'),

                    // Phiếu tự động theo đơn (OrderStockService): đơn, nguồn, loại đơn + ghi chú tóm tắt (số khung, bộ đã
                    // áp, dịch vụ khách gọi). Chỉ để đọc.
                    Placeholder::make('stockout_order_display')
                        ->label('Phiếu theo đơn đặt phòng')
                        ->content(function (WarehouseStockOut $record) {
                            $order = $record->order()->withoutGlobalScopes()->first(['id', 'order_code', 'buyer_name', 'buyer_phone']);

                            return new HtmlString(sprintf(
                                '<div class="space-y-1 text-sm"><div><span class="font-semibold">Đơn #%s</span> — %s %s</div><div>%s · %s</div><div class="text-gray-600 dark:text-gray-300">%s</div></div>',
                                e($order?->order_code ?? '?'),
                                e($order?->buyer_name ?? ''),
                                e($order?->buyer_phone ?? ''),
                                e(WarehouseStockOut::SOURCES[$record->source] ?? $record->source),
                                e(WarehouseStockOut::ORDER_KINDS[$record->order_kind] ?? '—'),
                                nl2br(e((string) $record->note)),
                            ));
                        })
                        ->visible(fn (?WarehouseStockOut $record) => $record?->order_id !== null)
                        ->columnSpanFull(),

                    // Xem giải thích 'default' => 1 ở WarehouseItemForm — Grid::make(N)/->columns(N)/
                    // ->columnSpan(N) dạng số nguyên không tự có mobile, phải khai báo tường minh.
                    Grid::make(['default' => 1, 'lg' => 2])->schema([
                        // "Menu" chọn phòng theo cột chi nhánh (yêu cầu cụ thể — KHÔNG dùng 1 Select
                        // thường) — xem HasRoomBranchPicker::selectStockOutRoom() (đăng ký ở
                        // Create/EditWarehouseStockOut) và view
                        // 'warehouse::filament.forms.room-branch-picker'. Chỉ hiện chi nhánh/phòng
                        // mà user hiện tại được phép truy cập, tái dùng
                        // User::rootProductCategoryIds() — cùng nguồn xác thực quyền chi nhánh với
                        // CouponResource/DataPermission.
                        ViewField::make('room_picker')
                            ->label('Chọn phòng nhận hàng')
                            ->dehydrated(false)
                            ->live()
                            ->view('warehouse::filament.forms.room-branch-picker')
                            ->viewData(fn (Get $get) => [
                                'label'             => 'Chọn phòng nhận hàng',
                                'branches'          => WarehouseRoomOptions::branchesWithRooms(),
                                'selectedProductId' => $get('product_id'),
                            ]),

                        TextInput::make('issued_to')
                            ->label('Bộ phận / ghi chú nơi nhận (nếu không gắn 1 phòng cụ thể)')
                            ->placeholder('VD: Buồng phòng, Văn phòng, Bếp')
                            ->maxLength(255),
                    ]),

                    Hidden::make('product_id'),
                ])
                ->compact(),

            Section::make('Chi tiết hàng xuất')
                ->compact()
                ->schema([
                    // Cùng khối <style> tô viền thẻ + tên vật tư primary như phiếu kiểm kê — xem
                    // WarehouseCardStyle (lớp riêng .fi-warehouse-stockout-repeater).
                    Placeholder::make('warehouse_stockout_repeater_style')
                        ->hiddenLabel()
                        ->content(WarehouseCardStyle::styleBlock('fi-warehouse-stockout-repeater'))
                        ->extraAttributes(['class' => 'hidden']),

                    // Chọn 1 LẦN trước khi quét hàng loạt — mọi dòng được TẠO MỚI qua quét mã vạch
                    // (bên dưới) tự nhận đúng lý do này, khỏi phải bấm chọn tay lại cho từng dòng khi
                    // quét chục món liền (yêu cầu thực tế: quét 10 món thì không thể bắt chọn tay 10
                    // lần). KHÔNG ép buộc cùng 1 lý do cho cả phiếu — mỗi dòng vẫn tự sửa riêng được
                    // (VD 9 món dùng bình thường, 1 món hư hỏng thì đổi riêng dòng đó), chỉ là điền
                    // SẴN thay vì để trống bắt chọn từ đầu.
                    Select::make('default_reason')
                        ->label('Lý do (áp dụng cho vật tư quét tiếp theo)')
                        ->options(WarehouseStockOut::REASONS)
                        // Mặc định "Hao hụt / Hư hỏng" — đúng nhu cầu thực tế đa số phiếu xuất đang
                        // lập, khỏi phải bấm chọn tay nữa. Vẫn đổi được bình thường nếu phiếu này
                        // thật ra là lý do khác (VD dùng cho khách/phòng).
                        ->default('damaged')
                        ->dehydrated(false)
                        ->live()
                        ->helperText('Chọn trước khi quét — vật tư quét mới tự điền đúng lý do này, vẫn đổi được riêng từng dòng.'),

                    // Quét/nhập mã vạch — thêm nhanh vật tư vào phiếu bằng camera điện thoại hoặc máy
                    // quét mã vạch vật lý. "reason" lấy từ ô "default_reason" ở trên (nếu đã chọn),
                    // không thì để trống như cũ — bắt chọn tay ngay lúc đó.
                    WarehouseBarcodeScan::field(fn (WarehouseItem $item, Get $get) => [
                        'warehouse_item_id'  => $item->id,
                        'quantity'           => 1,
                        'reason'             => $get('default_reason'),
                        'note'               => null,
                        '_original_quantity' => 0,
                    ]),

                    // Ô tìm nhanh theo tên — lọc bằng JS thuần, không qua Livewire (gõ tới đâu
                    // ẩn/hiện thẻ ngay tới đó). Chỉ hiện khi ĐÃ có thẻ.
                    Placeholder::make('warehouse_stockout_search')
                        ->hiddenLabel()
                        ->content(WarehouseCardStyle::searchBox('fi-warehouse-stockout-repeater'))
                        ->visible(fn (Get $get) => filled($get('items'))),

                    Repeater::make('items')
                        ->relationship()
                        ->hiddenLabel()
                        // Xem giải thích đầy đủ ở WarehouseStockInForm — buộc Livewire vẽ lại TOÀN BỘ
                        // Repeater mỗi khi "items" đổi (thay vì morph từng phần, vốn bỏ sót cập nhật
                        // khi mutation đến từ ô quét mã vạch quét dồn dập).
                        ->key(fn (Get $get) => 'stockout-items-' . md5(json_encode($get('items') ?? [])))
                        ->extraAttributes(['class' => 'fi-warehouse-stockout-repeater'])
                        // Dạng LƯỚI thẻ như phiếu kiểm kê — mỗi thẻ xếp DỌC 1 cột nội bộ thay vì 1
                        // hàng ngang dài.
                        ->grid(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 4])
                        ->schema([
                            Hidden::make('warehouse_item_id')
                                ->required(),

                            // Badge icon + tên nhóm vật tư — "Icon Badge Card" (mẫu đã chọn qua ảnh
                            // chụp gửi trước đó). Dùng class dark: có sẵn (không phải hex cứng) nên
                            // tự đổi đúng theo bật/tắt dark mode của panel.
                            Placeholder::make('item_meta_display')
                                ->hiddenLabel()
                                ->content(fn (Get $get) => WarehouseCardStyle::itemMetaBadge(
                                    WarehouseItem::find($get('warehouse_item_id'))
                                )),

                            // "Số lượng" trước, "Lý do" sau — cùng 1 hàng. items-center để "Lý do"
                            // canh GIỮA theo chiều dọc so với khối ô vuông "Số lượng" (ô vuông có
                            // thêm dòng "Tồn khả dụng" bên dưới nên cao hơn hẳn 1 Select bình
                            // thường — không canh giữa sẽ bị lệch lên trên như ảnh chụp thực tế).
                            // Xem giải thích 'default' => ... ở WarehouseItemForm: Grid::make(N)
                            // dạng số nguyên KHÔNG tự có cột mobile (chỉ gán "lg"), phải khai báo
                            // tường minh để 2 ô luôn nằm NGANG kể cả trên mobile.
                            Grid::make(['default' => 3, 'lg' => 3])
                                ->extraAttributes(['class' => 'items-center'])
                                ->schema([
                                    // Số lượng — Ô VUÔNG cùng phong cách "Đếm được" ở phiếu kiểm kê.
                                    TextInput::make('quantity')
                                        ->label('Số lượng')
                                        ->numeric()
                                        ->minValue(0.01)
                                        ->required()
                                        ->live(onBlur: true)
                                        ->extraAttributes(WarehouseCardStyle::neutralBox())
                                        ->extraInputAttributes(WarehouseCardStyle::inputStyle())
                                        // "Tồn khả dụng" = tồn hiện tại + số lượng của chính dòng này
                                        // trước khi sửa (vì số đó đã bị trừ khỏi tồn kho rồi, sửa lại
                                        // phải cộng trả về mới so sánh đúng).
                                        ->helperText(function (Get $get) {
                                            $itemId = $get('warehouse_item_id');
                                            if (! $itemId) {
                                                return null;
                                            }

                                            $available = (float) (WarehouseItem::find($itemId)?->quantity ?? 0) + (float) $get('_original_quantity');

                                            return 'Tồn khả dụng: ' . Number::format($available, maxPrecision: 2);
                                        })
                                        ->rules([
                                            fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get) {
                                                $itemId = $get('warehouse_item_id');
                                                if (! $itemId) {
                                                    return;
                                                }

                                                $available = (float) (WarehouseItem::find($itemId)?->quantity ?? 0) + (float) $get('_original_quantity');

                                                if ((float) $value > $available) {
                                                    $fail("Số lượng xuất vượt quá tồn khả dụng ({$available}).");
                                                }
                                            },
                                        ])
                                        ->columnSpan(1),

                                    // "Lý do xuất" thuộc về TỪNG DÒNG (không phải cả phiếu) — trong
                                    // cùng 1 lần xuất (vd 1 lượt dọn phòng), các vật tư có thể tiêu
                                    // hao vì lý do khác nhau: cái thì dùng bình thường
                                    // (housekeeping), cái thì hư hỏng/thất thoát — gộp chung 1 lý do
                                    // cho cả phiếu sẽ sai bản chất.
                                    Select::make('reason')
                                        ->label('Lý do')
                                        ->options(WarehouseStockOut::REASONS)
                                        ->required()
                                        ->columnSpan(2),
                                ]),

                            Hidden::make('_original_quantity')
                                ->default(0)
                                ->dehydrated(false)
                                ->afterStateHydrated(function (Set $set, Get $get) {
                                    $set('_original_quantity', $get('quantity') ?? 0);
                                }),

                            TextInput::make('note')
                                ->label('Ghi chú')
                                ->placeholder('Ghi chú (nếu có)')
                                ->maxLength(255),
                        ])
                        ->columns(1)
                        ->minItems(1)
                        // Không có dòng trống mồi — Filament\Repeater mặc định TỰ THÊM 1 dòng trống
                        // (Repeater::setUp() gọi defaultItems(1) sẵn), phải ép về 0.
                        ->defaultItems(0)
                        ->itemLabel(fn (array $state) => filled($state['warehouse_item_id'] ?? null)
                            ? WarehouseItem::find($state['warehouse_item_id'])?->name
                            : 'Vật tư mới')
                        ->reorderable(false)
                        // Dùng THẲNG nút "+ Thêm vật tư" có sẵn của Repeater — xem giải thích đầy đủ
                        // ở WarehouseStockInForm (cùng lý do: bản tự vẽ dropdown/thẻ "+" riêng liên
                        // tục lệch vị trí/che khuất do tính toán neo popup không chuẩn). Modal popup
                        // giữa màn hình, chọn nhiều vật tư 1 lúc qua Select multiple có nhóm category.
                        ->addActionLabel('Thêm vật tư')
                        ->addAction(fn (Action $action) => $action
                            ->icon('heroicon-o-plus')
                            ->size('xl')
                            // Nút "to như thẻ" — xem giải thích đầy đủ ở WarehouseStockInForm.
                            ->extraAttributes([
                                'class' => 'w-full sm:w-auto !h-16 !px-10 !rounded-xl !border-2 !border-dashed',
                            ])
                            ->modalHeading('Thêm vật tư')
                            ->modalWidth('6xl')
                            ->modalSubmitActionLabel('Thêm')
                            // Menu "danh sách lớn" — mỗi nhóm (category) 1 cột CheckboxList, y hệt
                            // layout trước đây, field Filament THẬT trong modal THẬT — xem
                            // WarehouseItemOptions::pickerFormSchema().
                            ->form(fn (Repeater $component) => WarehouseItemOptions::pickerFormSchema($component))
                            ->action(function (array $data, Repeater $component): void {
                                $items = $component->getState() ?? [];

                                // KHÔNG dùng Get $get ở đây — Get/Set bên trong ->action() của
                                // Repeater::addAction() resolve theo schema RIÊNG của modal picker,
                                // KHÔNG thấy được field 'default_reason' ở form NGOÀI (đã xác nhận
                                // thực tế: bấm "Thêm" không báo lỗi gì nhưng KHÔNG thêm được dòng
                                // nào — $get() âm thầm trả về giá trị sai/rỗng). Đọc thẳng
                                // $component->getLivewire()->data, CÙNG kỹ thuật đã dùng ở
                                // WarehouseItemOptions::resolveOuterFormScope() cho đúng
                                // partner_id/branch_id của form ngoài.
                                $defaultReason = $component->getLivewire()->data['default_reason'] ?? null;

                                foreach (WarehouseItemOptions::pickerSelectedIds($data) as $warehouseItemId) {
                                    $items[(string) Str::uuid()] = [
                                        'warehouse_item_id'  => $warehouseItemId,
                                        // Cùng nguồn "default_reason" với đường quét mã vạch — chọn
                                        // nhiều vật tư 1 lúc qua modal này cũng khỏi phải chọn tay
                                        // lại lý do cho từng dòng nếu đã chọn sẵn ở trên.
                                        'reason'             => $defaultReason,
                                        'quantity'           => null,
                                        'note'               => null,
                                        '_original_quantity' => 0,
                                    ];
                                }

                                $component->state($items);
                                $component->callAfterStateUpdated();
                            })),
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
    // suy ngầm từ chi nhánh đã/đang chọn ở branchInput() (default khi có sẵn 1 chi nhánh active,
    // hoặc gán lại qua afterStateUpdated() ngay khi super_admin chọn 1 chi nhánh bất kỳ). Nhân viên
    // đối tác tạo phiếu thì partner_id tự động lấy theo tài khoản đang đăng nhập
    // (BelongsToPartner::creating()) nếu field này chưa có giá trị.
    private static function partnerHidden(): Hidden
    {
        return Hidden::make('partner_id')
            ->default(fn () => self::singleActiveBranch()?->partner_id)
            ->dehydrated();
    }

    // super_admin: liệt kê THẲNG danh sách chi nhánh để chọn — không còn hỏi Đối tác trước nữa.
    // Nếu header đã thu hẹp (1 hoặc nhiều chi nhánh cụ thể), chỉ liệt kê đúng các chi nhánh đó; nếu
    // header đang "Chọn tất cả" thì liệt kê toàn bộ chi nhánh của mọi đối tác (searchable). Chọn
    // xong thì tự gán partner_id ngầm theo chi nhánh vừa chọn (afterStateUpdated + partnerHidden()).
    // Nhân viên đối tác tạo phiếu thì branch_id tự động lấy theo tài khoản đang đăng nhập
    // (users.branch_id, qua BelongsToBranch::creating()). Field tự ẩn khi phạm vi active co về
    // đúng 1 chi nhánh.
    private static function branchInput(): Select
    {
        return Select::make('branch_id')
            ->label('Chi nhánh')
            ->options(function () {
                $user = auth()->user();

                if ($user?->isSuperAdmin()) {
                    $narrowedIds = self::headerActiveBranchIds();

                    $query = Category::query()
                        ->where('category_type', 'product')
                        ->whereNull('parent_id');

                    if (! empty($narrowedIds)) {
                        $query->whereIn('id', $narrowedIds);
                    }

                    return $query->orderBy('name')->pluck('name', 'id')->all();
                }

                return Category::query()
                    ->whereIn('id', $user?->effectiveBranchIds() ?? [])
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all();
            })
            ->default(function () {
                $user = auth()->user();
                if ($user?->isSuperAdmin()) {
                    return self::singleActiveBranch()?->id;
                }
                $branchIds = $user?->effectiveBranchIds() ?? [];

                return count($branchIds) === 1 ? $branchIds[0] : null;
            })
            ->searchable()
            ->preload()
            ->required()
            ->live()
            ->afterStateUpdated(function ($state, Set $set) {
                if (! (auth()->user()?->isSuperAdmin() ?? false) || ! $state) {
                    return;
                }

                $set('partner_id', Category::find($state)?->partner_id);
            })
            ->visible(function () {
                $user = auth()->user();
                if ($user?->isSuperAdmin()) {
                    return ! self::singleActiveBranch();
                }

                return count($user?->effectiveBranchIds() ?? []) > 1;
            })
            ->helperText('Bắt buộc chọn — nếu không, phiếu sẽ không hiện với bất kỳ tài khoản đối tác nào.');
    }
}
