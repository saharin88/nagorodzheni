<?php

namespace App\Filament\Admin\Resources\Awardees\Pages;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Concerns\RecoversFromStaleCursor;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListAwardees extends ListRecords
{
    use RecoversFromStaleCursor;

    protected static string $resource = AwardeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('Add awardee'))
                ->successNotification(
                    Notification::make()
                        ->success()
                        ->title(__('Awardee added'))
                ),
        ];
    }
}
