<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Pages;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Payment\Entities\Order;
use Modules\Product\App\Models\Product;
use Modules\Warehouse\App\Filament\Support\WarehouseKitOptions;
use Modules\Warehouse\App\Services\OrderStockService;

// Kiểm phòng / thu hồi vật tư theo đơn (web — app dùng API /api/admin/warehouse/order-stocks, cùng OrderStockService).
// Chọn kho (chi nhánh dùng chung vật tư gom thành 1 kho, xem WarehouseKitOptions::stockGroups()) → đơn đã trả phòng /
// đơn huỷ hoặc hoàn tiền sau khi khách đã nhận phòng (chờ kiểm tra) → nhập + THU HỒI (khách chưa dùng, cộng lại kho qua
// phiếu hoàn trả gắn dòng xuất) và − CẤP THÊM (khách dùng thêm, bất kỳ vật tư nào của kho, trừ kho qua phiếu xuất).
// Người thao tác + thời gian lưu trên phiếu hoàn trả / phiếu xuất (created_by, employee_id, returned_at/issued_at).
class OrderStockReclaim extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $view = 'warehouse::filament.pages.order-stock-reclaim';

    protected static ?int $navigationSort = 4;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-arrow-path-rounded-square';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Quản lý';
    }

    public static function getNavigationLabel(): string
    {
        return 'Thu hồi vật tư';
    }

    public function getTitle(): string
    {
        return 'Thu hồi vật tư theo đơn';
    }

    public function table(Table $table): Table
    {
        $stockOuts = (new \Modules\Warehouse\App\Models\WarehouseStockOut())->getTable();

        return $table
            ->query(
                Order::query()
                    ->whereExists(fn ($q) => $q->select(DB::raw(1))
                        ->from($stockOuts)
                        ->whereColumn($stockOuts . '.order_id', (new Order())->getTable() . '.id')
                        ->where($stockOuts . '.source', OrderStockService::SOURCE_ORDER))
            )
            ->columns([
                TextColumn::make('room_name')
                    ->label('Phòng')
                    ->state(function (Order $record) {
                        $roomId = $record->items->firstWhere('extra_fee', 0)?->product_id;

                        return $roomId ? Product::withoutGlobalScopes()->whereKey($roomId)->value('name') : '—';
                    })
                    ->weight('bold'),
                TextColumn::make('order_code')->label('Mã đơn')->searchable()->copyable(),
                TextColumn::make('buyer_name')->label('Người đặt')->searchable(),
                TextColumn::make('buyer_phone')->label('Số điện thoại')->searchable(),
                TextColumn::make('checkout_at')
                    ->label('Trả phòng')
                    ->state(fn (Order $record) => $record->checked_out_at ?? $record->items->max('checkout_date'))
                    ->dateTime('H:i d/m/Y'),
                TextColumn::make('order_status')
                    ->label('Khách')
                    ->state(fn (Order $record) => app(OrderStockService::class)->guestState($record))
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'checked_in'  => 'Đã nhận phòng',
                        'staying'     => 'Đang ở',
                        'checked_out' => 'Đã trả phòng',
                        default       => 'Chờ nhận phòng',
                    })
                    ->badge()
                    ->color(fn (string $state) => $state === 'waiting' ? 'gray' : 'info'),
                TextColumn::make('status')
                    ->label('Đơn')
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'refunded'          => 'Đã hoàn tiền',
                        'failed', 'cancelled_payment' => 'Đã huỷ',
                        'paid'              => 'Đã thanh toán',
                        'deposit'           => 'Đã cọc',
                        default             => 'Chưa thanh toán',
                    })
                    ->badge()
                    ->color(fn (?string $state) => in_array($state, ['refunded', 'failed', 'cancelled_payment'], true) ? 'danger' : 'gray'),
                TextColumn::make('stock_check_status')
                    ->label('Vật tư')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        OrderStockService::CHECK_PENDING => 'Chờ kiểm tra',
                        OrderStockService::CHECK_DONE    => 'Đã xử lý',
                        default                          => 'Cần thu hồi',
                    })
                    ->color(fn (?string $state) => match ($state) {
                        OrderStockService::CHECK_PENDING => 'danger',
                        OrderStockService::CHECK_DONE    => 'success',
                        default                          => 'warning',
                    })
                    ->default('—'),
            ])
            ->filters([
                SelectFilter::make('stock_branch')
                    ->label('Kho')
                    ->options(fn () => WarehouseKitOptions::stockGroups())
                    ->query(function (Builder $query, array $data) use ($stockOuts) {
                        if (empty($data['value'])) {
                            return $query;
                        }

                        return $query->whereExists(fn ($q) => $q->select(DB::raw(1))
                            ->from($stockOuts)
                            ->whereColumn($stockOuts . '.order_id', (new Order())->getTable() . '.id')
                            ->whereIn($stockOuts . '.branch_id', array_map('intval', explode(',', (string) $data['value']))));
                    }),
                SelectFilter::make('need')
                    ->label('Hiển thị')
                    ->options([
                        'todo' => 'Cần xử lý (đã trả phòng / hoàn tiền chờ kiểm tra)',
                        'done' => 'Đã xử lý',
                        'all'  => 'Tất cả',
                    ])
                    ->default('todo')
                    // Dùng chung với API app — xem OrderStockService::applyNeedFilter().
                    ->query(fn (Builder $query, array $data) => OrderStockService::applyNeedFilter($query, $data['value'] ?? 'todo')),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Action::make('reclaim')
                    ->label('Thu hồi')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('primary')
                    ->visible(fn (Order $record) => $record->stock_check_status !== OrderStockService::CHECK_DONE)
                    ->modalHeading(fn (Order $record) => 'Thu hồi vật tư — đơn #' . $record->order_code)
                    ->modalDescription('+ Thu hồi: vật tư khách chưa dùng, còn nguyên (cộng lại kho). − Cấp thêm: khách dùng thêm (trừ kho) — cùng vật tư ở bảng trên, hoặc vật tư khác ở mục "Vật tư khác".')
                    ->modalWidth('3xl')
                    ->fillForm(fn (Order $record) => [
                        'lines' => app(OrderStockService::class)->returnableLines($record)
                            ->map(fn (array $line) => [
                                'stock_out_item_id' => $line['stock_out_item_id'],
                                'warehouse_item_id' => $line['warehouse_item_id'],
                                'name'              => $line['name'] . ($line['unit'] ? ' (' . $line['unit'] . ')' : ''),
                                'issued'            => $line['issued'],
                                'returned'          => $line['returned'],
                                'returnable'        => $line['returnable'],
                                'return_qty'        => 0,
                                'extra_qty'         => 0,
                            ])
                            ->values()
                            ->all(),
                    ])
                    ->form([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->columns(5)
                            ->schema([
                                Hidden::make('stock_out_item_id'),
                                Hidden::make('returnable'),
                                Placeholder::make('name_label')
                                    ->label('Vật tư')
                                    ->content(fn ($get) => $get('name'))
                                    ->columnSpan(2),
                                Placeholder::make('issued_label')
                                    ->label('Đã cấp / đã thu')
                                    ->content(fn ($get) => self::qty($get('issued')) . ' / ' . self::qty($get('returned'))),
                                TextInput::make('return_qty')
                                    ->label('Thu hồi (+)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(fn ($get) => (float) $get('returnable'))
                                    ->default(0),
                                TextInput::make('extra_qty')
                                    ->label('Cấp thêm (−)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0),
                                Hidden::make('warehouse_item_id'),
                                Hidden::make('name'),
                                Hidden::make('issued'),
                                Hidden::make('returned'),
                            ]),
                        Repeater::make('extras')
                            ->label('Vật tư khác khách dùng thêm (−)')
                            ->columns(4)
                            ->defaultItems(0)
                            ->addActionLabel('Thêm vật tư')
                            ->reorderable(false)
                            ->schema([
                                Select::make('warehouse_item_id')
                                    ->label('Vật tư')
                                    ->options(fn (Order $record) => app(OrderStockService::class)->availableItems($record)
                                        ->mapWithKeys(fn (array $item) => [$item['id'] => trim(($item['sku'] ? $item['sku'] . ' — ' : '') . $item['name'] . ($item['unit'] ? ' (' . $item['unit'] . ')' : ''))])
                                        ->all())
                                    ->searchable()
                                    ->required()
                                    ->columnSpan(3),
                                TextInput::make('quantity')
                                    ->label('Số lượng')
                                    ->numeric()
                                    ->minValue(0.01)
                                    ->default(1)
                                    ->required(),
                            ]),
                        Textarea::make('note')->label('Ghi chú')->rows(2),
                    ])
                    ->action(function (Order $record, array $data) {
                        $returns = [];
                        $extras = [];
                        foreach ($data['lines'] ?? [] as $line) {
                            $id = (int) ($line['stock_out_item_id'] ?? 0);
                            $itemId = (int) ($line['warehouse_item_id'] ?? 0);
                            if ($id > 0) {
                                $returns[$id] = ($returns[$id] ?? 0) + (float) ($line['return_qty'] ?? 0);
                            }
                            if ($itemId > 0 && (float) ($line['extra_qty'] ?? 0) > 0) {
                                $extras[$itemId] = ($extras[$itemId] ?? 0) + (float) $line['extra_qty'];
                            }
                        }
                        foreach ($data['extras'] ?? [] as $extra) {
                            $itemId = (int) ($extra['warehouse_item_id'] ?? 0);
                            if ($itemId > 0 && (float) ($extra['quantity'] ?? 0) > 0) {
                                $extras[$itemId] = ($extras[$itemId] ?? 0) + (float) $extra['quantity'];
                            }
                        }

                        try {
                            app(OrderStockService::class)->reclaim($record, $returns, $extras, $data['note'] ?? null);
                            Notification::make()->title('Đã lưu thu hồi vật tư')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Không lưu được')->body($e->getMessage())->danger()->send();
                        }
                    }),

                Action::make('full')
                    ->label('Đầy đủ vật tư')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (Order $record) => $record->stock_check_status === OrderStockService::CHECK_PENDING)
                    ->requiresConfirmation()
                    ->modalDescription('Phòng còn đầy đủ vật tư — cộng lại TOÀN BỘ vật tư đã cấp của đơn vào kho.')
                    ->action(function (Order $record) {
                        app(OrderStockService::class)->returnAll($record);
                        Notification::make()->title('Đã cộng lại toàn bộ vật tư vào kho')->success()->send();
                    }),

                Action::make('nothing')
                    ->label('Không thu hồi')
                    ->icon('heroicon-o-minus-circle')
                    ->color('gray')
                    ->visible(fn (Order $record) => $record->stock_check_status !== OrderStockService::CHECK_DONE)
                    ->requiresConfirmation()
                    ->modalDescription('Đã kiểm tra phòng, khách dùng hết — không có vật tư thu hồi, không cấp thêm.')
                    ->action(function (Order $record) {
                        app(OrderStockService::class)->markChecked($record);
                        Notification::make()->title('Đã đánh dấu đã kiểm tra')->success()->send();
                    }),
            ]);
    }

    private static function qty($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
    }
}
