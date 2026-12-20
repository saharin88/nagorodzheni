<?php

namespace App\Filament\Admin\Resources\Profiles\Pages;

use App\Filament\Admin\Resources\Profiles\Pages\Concerns\GeneratesProfileFromWikipedia;
use App\Filament\Admin\Resources\Profiles\ProfileResource;
use App\Filament\Admin\Resources\Profiles\Schemas\ProfileForm;
use App\Models\Profile;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProfile extends EditRecord
{
    use GeneratesProfileFromWikipedia;

    protected static string $resource = ProfileResource::class;

    public function getTitle(): string
    {
        return __('Edit profile');
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->generateFromWikipediaAction(),
            DeleteAction::make(),
        ];
    }

    protected function wikipediaArticleTitleSuggestion(): string
    {
        return $this->record instanceof Profile ? $this->record->title : '';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! $this->record instanceof Profile) {
            return $data;
        }

        return [...$data, ...ProfileForm::photoFormState($this->record)];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->record instanceof Profile ? $this->record : null;

        return ProfileForm::mergePhoto($data, $this->data ?? [], $record);
    }
}
