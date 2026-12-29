<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Resources\WarehouseKitResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Warehouse\App\Filament\Resources\WarehouseKitResource;

class CreateWarehouseKit extends CreateRecord
{
    use SyncsKitScopes;

    protected static string $resource = WarehouseKitResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['partner_id'])) {
            $data['partner_id'] = $this->partnerFromScopes() ?? auth()->user()?->partner_id;
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->syncScopes($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
