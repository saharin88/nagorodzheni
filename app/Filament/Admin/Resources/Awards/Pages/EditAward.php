<?php

namespace App\Filament\Admin\Resources\Awards\Pages;

use App\Contracts\AwardSorter;
use App\Filament\Admin\Resources\Awards\AwardResource;
use App\Filament\Admin\Resources\Awards\Pages\Concerns\PlacesAwardAfterSelectedAward;
use App\Models\Award;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAward extends EditRecord
{
    use PlacesAwardAfterSelectedAward;

    protected static string $resource = AwardResource::class;

    public function getTitle(): string
    {
        return __('Edit award information');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! $this->record instanceof Award) {
            return $data;
        }

        $data['place_after_id'] = app(AwardSorter::class)->precedingAward($this->record)?->getKey();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->capturePlaceAfterAnchor($data);
    }

    protected function afterSave(): void
    {
        $this->placeAwardAfterSelectedAnchor();
    }
}
