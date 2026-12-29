<?php

declare(strict_types=1);

namespace Modules\Warehouse\App\Filament\Resources\WarehouseKitResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Warehouse\App\Filament\Resources\WarehouseKitResource;

class EditWarehouseKit extends EditRecord
{
    use SyncsKitScopes;

    protected static string $resource = WarehouseKitResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $scopes = $this->record->scopes()->get();
        $data['scope_branch_ids'] = $scopes->whereNotNull('branch_id')->pluck('branch_id')->map(fn ($id) => (int) $id)->values()->all();
        $data['scope_product_ids'] = $scopes->whereNotNull('product_id')->pluck('product_id')->map(fn ($id) => (string) $id)->values()->all();

        return $data;
    }

    protected function afterSave(): void
    {
        $this->syncScopes($this->record);

        if (empty($this->record->partner_id) && ($partnerId = $this->partnerFromScopes())) {
            $this->record->update(['partner_id' => $partnerId]);
        }
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
