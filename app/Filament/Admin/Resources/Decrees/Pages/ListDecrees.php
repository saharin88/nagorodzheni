<?php

namespace App\Filament\Admin\Resources\Decrees\Pages;

use App\Contracts\AwardDecreeSynchronizer;
use App\Contracts\DecreeAmendmentImporter as DecreeAmendmentImporterContract;
use App\Exceptions\AwardeeNameInflectionException;
use App\Exceptions\DecreeParseException;
use App\Filament\Admin\Resources\Decrees\DecreeResource;
use App\Models\Decree;
use App\Services\DecreeAwardeeImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ListDecrees extends ListRecords
{
    protected static string $resource = DecreeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncDecrees')
                ->label(__('Sync decrees'))
                ->requiresConfirmation()
                ->modalHeading(__('Sync decrees and awardees'))
                ->modalDescription(__('Run synchronization of decrees and awardees now?'))
                ->modalSubmitActionLabel(__('Sync'))
                ->action(function (AwardDecreeSynchronizer $synchronizer): void {
                    try {
                        $result = $synchronizer->sync();
                    } catch (DecreeParseException $exception) {
                        Log::error('Failed to run manual decree sync', [
                            'exception' => $exception,
                        ]);

                        Notification::make()
                            ->danger()
                            ->title(__('Unable to synchronize decrees'))
                            ->body($exception->getMessage())
                            ->send();

                        return;
                    }

                    $notification = Notification::make()
                        ->title(
                            $result['skipped'] > 0 || $result['failedSearches'] > 0
                                ? __('Synchronization completed with errors')
                                : __('Synchronization completed')
                        )
                        ->body(__('New decrees: :added, Imported awardees: :awardees, Linked amendments: :amendments, Skipped decrees: :skipped, Failed searches: :failedSearches', [
                            'added' => $result['added'],
                            'awardees' => $result['awardees'],
                            'amendments' => $result['amendments'],
                            'skipped' => $result['skipped'],
                            'failedSearches' => $result['failedSearches'],
                        ]));

                    if ($result['skipped'] > 0 || $result['failedSearches'] > 0) {
                        $notification->warning()->send();

                        return;
                    }

                    $notification->success()->send();
                }),
            CreateAction::make()
                ->label(__('Add decree'))
                ->modalHeading('')
                ->modalSubmitAction(false)
                ->createAnother(false)
                ->modalCancelAction(false)
                ->after(function (
                    array $arguments,
                    Decree $record,
                    DecreeAwardeeImporter $decreeAwardeeImporter,
                    DecreeAmendmentImporterContract $amendmentImporter,
                    CreateAction $action,
                ): void {
                    if ($record->is_amendment) {
                        $this->linkAmendments($record, $amendmentImporter, $action);

                        return;
                    }

                    if (! ($arguments['importAwardees'] ?? false)) {
                        return;
                    }

                    try {
                        $importedAwardeesCount = $decreeAwardeeImporter->import($record);

                        Notification::make()
                            ->success()
                            ->title(__('Awardees imported'))
                            ->body(__('Imported awardees: :count', ['count' => $importedAwardeesCount]))
                            ->send();
                    } catch (InvalidArgumentException|RequestException|DecreeParseException|AwardeeNameInflectionException $exception) {
                        Log::error('Failed to import decree awardees right after creation', [
                            'decree' => $record->getKey(),
                            'exception' => $exception,
                        ]);

                        Notification::make()
                            ->danger()
                            ->title(__('Unable to import awardees and awards'))
                            ->body($exception->getMessage())
                            ->send();

                        $action->halt(shouldRollBackDatabaseTransaction: true);
                    }
                })
                ->successNotification(
                    Notification::make()
                        ->success()
                        ->title(__('Decree added'))
                ),
        ];
    }

    /**
     * Link the decrees an amending decree changes.
     *
     * An amending decree awards nobody, so the button that imports the awardees links
     * the targets of the amendment instead, and the decree is removed again when the
     * links cannot be read.
     */
    private function linkAmendments(
        Decree $record,
        DecreeAmendmentImporterContract $amendmentImporter,
        CreateAction $action,
    ): void {
        try {
            $linkedAmendmentsCount = $amendmentImporter->import($record);
        } catch (InvalidArgumentException|RequestException|DecreeParseException $exception) {
            Log::error('Failed to link the amendments right after creation', [
                'decree' => $record->getKey(),
                'exception' => $exception,
            ]);

            Notification::make()
                ->danger()
                ->title(__('Unable to link the amendments'))
                ->body($exception->getMessage())
                ->send();

            $action->halt(shouldRollBackDatabaseTransaction: true);

            return;
        }

        Notification::make()
            ->success()
            ->title(__('Amendments linked'))
            ->body(__('Linked amendments: :count', ['count' => $linkedAmendmentsCount]))
            ->send();
    }
}
