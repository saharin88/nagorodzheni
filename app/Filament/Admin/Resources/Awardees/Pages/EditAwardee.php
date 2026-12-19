<?php

namespace App\Filament\Admin\Resources\Awardees\Pages;

use App\Filament\Admin\Resources\Awardees\Actions\CreateProfileFromWikipediaAction;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Models\Awardee;
use App\Models\Profile;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property Awardee $record
 */
class EditAwardee extends EditRecord
{
    protected static string $resource = AwardeeResource::class;

    public function getTitle(): string
    {
        return __('Edit awardee information');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateProfileFromWikipediaAction::make(
                afterCreated: function (Awardee $awardee, Profile $profile): void {
                    // The form shows the profile link in its own select, so the state
                    // is synced to the created profile and saving does not unlink it.
                    $this->data['profile_id'] = $profile->getKey();
                },
            )
                ->record($this->record),
            DeleteAction::make(),
        ];
    }
}
