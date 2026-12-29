<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Resources\WarehouseKitResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Warehouse\App\Filament\Resources\WarehouseKitResource;

class ListWarehouseKit extends ListRecords
{
    protected static string $resource = WarehouseKitResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tạo bộ vật tư')];
    }
}
