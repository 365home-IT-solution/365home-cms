<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Resources;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Modules\Warehouse\App\Filament\Resources\WarehouseKitResource\Pages;
use Modules\Warehouse\App\Filament\Support\WarehouseKitOptions;
use Modules\Warehouse\App\Models\WarehouseKit;

// Bộ vật tư = cấu hình đơn ↔ kho: bộ cơ bản (mọi đơn), bộ theo điều kiện (từ N khung giờ), dịch vụ tính phí (khách gọi
// thêm, trừ × số lượng). Trừ kho khi đơn thanh toán đủ / khách nhận phòng — xem Modules\Warehouse\App\Services\OrderStockService.
class WarehouseKitResource extends Resource
{
    protected static ?string $model = WarehouseKit::class;

    protected static ?int $navigationSort = 8;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-gift';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Quản lý';
    }

    public static function getNavigationLabel(): string
    {
        return 'Bộ vật tư';
    }

    public static function getModelLabel(): string
    {
        return 'Bộ vật tư';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Bộ vật tư';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Thông tin bộ vật tư')->columns(2)->schema([
                TextInput::make('name')
                    ->label('Tên bộ')
                    ->placeholder('VD: Bộ vật tư tiêu chuẩn 252 & 254')
                    ->required()
                    ->maxLength(255),

                Select::make('type')
                    ->label('Loại')
                    ->options(WarehouseKit::TYPES)
                    ->default(WarehouseKit::TYPE_FREE)
                    ->required()
                    ->native(false)
                    ->live(),

                TextInput::make('min_hourly_slots')
                    ->label('Số khung THEO GIỜ tối thiểu của đơn')
                    ->numeric()
                    ->minValue(1)
                    ->default(WarehouseKit::DEFAULT_MIN_HOURLY_SLOTS)
                    ->helperText('Chỉ đếm khung theo giờ — khung qua đêm / theo ngày không tính. Gia hạn sau khi thanh toán không cấp thêm.')
                    ->visible(fn (Get $get) => $get('type') === WarehouseKit::TYPE_CONDITIONAL)
                    ->required(fn (Get $get) => $get('type') === WarehouseKit::TYPE_CONDITIONAL),

                Select::make('additional_service_id')
                    ->label('Dịch vụ tính phí')
                    ->options(fn () => WarehouseKitOptions::services())
                    ->searchable()
                    ->helperText('Khách gọi dịch vụ này bao nhiêu (lúc đặt hoặc khi đang ở) thì trừ vật tư bên dưới × bấy nhiêu.')
                    ->visible(fn (Get $get) => $get('type') === WarehouseKit::TYPE_SERVICE)
                    ->required(fn (Get $get) => $get('type') === WarehouseKit::TYPE_SERVICE)
                    ->dehydrateStateUsing(fn ($state, Get $get) => $get('type') === WarehouseKit::TYPE_SERVICE ? $state : null),

                Toggle::make('is_active')
                    ->label('Đang áp dụng')
                    ->default(true)
                    ->inline(false),
            ]),

            Section::make('Áp dụng cho')
                ->description('Chọn chi nhánh và/hoặc phòng. Phòng có bộ riêng cùng loại thì dùng bộ của phòng thay cho bộ của chi nhánh.')
                ->columns(2)
                ->schema([
                    Select::make('scope_branch_ids')
                        ->label('Chi nhánh')
                        ->multiple()
                        ->options(fn () => WarehouseKitOptions::branches())
                        ->searchable()
                        ->preload()
                        ->dehydrated(false)
                        ->required(fn (Get $get) => empty($get('scope_product_ids')))
                        ->validationMessages(['required' => 'Chọn ít nhất 1 chi nhánh hoặc 1 phòng.']),

                    Select::make('scope_product_ids')
                        ->label('Phòng')
                        ->multiple()
                        ->options(fn () => WarehouseKitOptions::rooms())
                        ->searchable()
                        ->dehydrated(false),
                ]),

            Section::make(fn (Get $get) => $get('type') === WarehouseKit::TYPE_SERVICE ? 'Vật tư trừ cho MỖI lần khách gọi dịch vụ' : 'Vật tư trong bộ (mỗi đơn)')
                ->description('Chọn vật tư theo SKU — đơn ở chi nhánh nào thì trừ đúng vật tư cùng SKU của chi nhánh đó, hoặc vật tư được dùng chung cho chi nhánh đó. Vật tư chưa có SKU sẽ không hiện ở đây.')
                ->schema([
                    Repeater::make('items')
                        ->relationship()
                        ->hiddenLabel()
                        ->schema([
                            Select::make('sku')
                                ->label('Vật tư (SKU)')
                                ->options(fn () => WarehouseKitOptions::skus())
                                ->searchable()
                                ->required()
                                ->columnSpan(3),
                            TextInput::make('quantity')
                                ->label('Số lượng')
                                ->numeric()
                                ->minValue(0.01)
                                ->default(1)
                                ->required()
                                ->columnSpan(1),
                        ])
                        ->columns(4)
                        ->defaultItems(1)
                        ->addActionLabel('Thêm vật tư')
                        ->reorderable(false),
                ]),

            Textarea::make('note')
                ->label('Ghi chú')
                ->rows(2)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Tên bộ')->searchable()->sortable(),
                TextColumn::make('type')
                    ->label('Loại')
                    ->badge()
                    ->formatStateUsing(fn (string $state, WarehouseKit $record) => $record->typeLabel())
                    ->color(fn (string $state) => match ($state) {
                        WarehouseKit::TYPE_CONDITIONAL => 'warning',
                        WarehouseKit::TYPE_SERVICE     => 'info',
                        default                        => 'success',
                    }),
                TextColumn::make('scope_summary')
                    ->label('Áp dụng cho')
                    ->state(function (WarehouseKit $record) {
                        $record->loadMissing(['scopes.branch', 'scopes.room']);

                        return $record->scopes
                            ->map(fn ($scope) => $scope->room?->name ? 'Phòng ' . $scope->room->name : ($scope->branch?->name ?? null))
                            ->filter()
                            ->implode(', ');
                    })
                    ->wrap(),
                TextColumn::make('items_summary')
                    ->label('Vật tư / đơn')
                    ->state(fn (WarehouseKit $record) => $record->items
                        ->map(fn ($item) => rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') . ' × ' . $item->sku)
                        ->implode(', '))
                    ->wrap(),
                ToggleColumn::make('is_active')->label('Áp dụng'),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with(['items', 'service']))
            ->defaultSort('type')
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('type')->label('Loại')->options(WarehouseKit::TYPES),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListWarehouseKit::route('/'),
            'create' => Pages\CreateWarehouseKit::route('/create'),
            'edit'   => Pages\EditWarehouseKit::route('/{record}/edit'),
        ];
    }
}
