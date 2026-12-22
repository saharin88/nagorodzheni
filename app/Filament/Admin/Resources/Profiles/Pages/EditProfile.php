<?php

namespace App\Filament\Admin\Resources\Profiles\Pages;

use App\Filament\Admin\Resources\Profiles\Pages\Concerns\GeneratesProfileFromWikipedia;
use App\Filament\Admin\Resources\Profiles\ProfileResource;
use App\Filament\Admin\Resources\Profiles\Schemas\ProfileForm;
use App\Models\Profile;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProfile extends EditRecord
{
    use GeneratesProfileFromWikipedia;

    protected static string $resource = ProfileResource::class;

    public bool $closeAfterSaving = false;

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

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
            Action::make('saveAndClose')
                ->label(__('Save and close'))
                ->action('saveAndClose'),
            $this->getCancelFormAction(),
        ];
    }

    public function saveAndClose(): void
    {
        $this->closeAfterSaving = true;

        $this->save();
    }

    protected function getRedirectUrl(): ?string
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
