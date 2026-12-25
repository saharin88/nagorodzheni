<?php

namespace App\Filament\Admin\Resources\Awards\Pages;

use App\Filament\Admin\Resources\Awards\AwardResource;
use App\Filament\Admin\Resources\Awards\Pages\Concerns\PlacesAwardAfterSelectedAward;
use Filament\Resources\Pages\CreateRecord;

class CreateAward extends CreateRecord
{
    use PlacesAwardAfterSelectedAward;

    protected static string $resource = AwardResource::class;

    public function getTitle(): string
    {
        return __('Add award');
    }

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->capturePlaceAfterAnchor($data);
    }

    protected function afterCreate(): void
    {
        $this->placeAwardAfterSelectedAnchor();
    }
}
