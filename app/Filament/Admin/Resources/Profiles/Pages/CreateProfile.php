<?php

namespace App\Filament\Admin\Resources\Profiles\Pages;

use App\Filament\Admin\Resources\Profiles\Pages\Concerns\GeneratesProfileFromWikipedia;
use App\Filament\Admin\Resources\Profiles\ProfileResource;
use App\Filament\Admin\Resources\Profiles\Schemas\ProfileForm;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateProfile extends CreateRecord
{
    use GeneratesProfileFromWikipedia;

    protected static string $resource = ProfileResource::class;

    protected static bool $canCreateAnother = false;

    public bool $closeAfterSaving = false;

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

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            Action::make('saveAndClose')
                ->label(__('Save and close'))
                ->action('createAndClose'),
            $this->getCancelFormAction(),
        ];
    }

    public function createAndClose(): void
    {
        $this->closeAfterSaving = true;

        $this->create();
    }

    protected function getRedirectUrl(): string
    {
        if ($this->closeAfterSaving) {
            $indexUrl = static::getResource()::getUrl('index');

            if (filled($this->previousUrl) && str_starts_with($this->previousUrl, $indexUrl)) {
                return $this->previousUrl;
            }

            return $indexUrl;
        }

        return parent::getRedirectUrl();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ProfileForm::mergePhoto($data, $this->data ?? []);
    }
}
