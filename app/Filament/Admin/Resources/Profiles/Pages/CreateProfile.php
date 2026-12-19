<?php

namespace App\Filament\Admin\Resources\Profiles\Pages;

use App\Filament\Admin\Resources\Profiles\Pages\Concerns\GeneratesProfileFromWikipedia;
use App\Filament\Admin\Resources\Profiles\ProfileResource;
use App\Filament\Admin\Resources\Profiles\Schemas\ProfileForm;
use Filament\Resources\Pages\CreateRecord;

class CreateProfile extends CreateRecord
{
    use GeneratesProfileFromWikipedia;

    protected static string $resource = ProfileResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return __('Add profile');
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->generateFromWikipediaAction(),
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ProfileForm::mergePhoto($data, $this->data ?? []);
    }
}
