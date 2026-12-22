<?php

namespace App\Filament\Admin\Resources\Profiles\Tables;

use App\Models\Profile;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ProfilesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->persistInSession()
            ->paginated([5, 10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->defaultSort('title')
            ->columns([
                ImageColumn::make('photo')
                    ->label(__('Photo'))
                    ->getStateUsing(fn (Profile $record): ?string => $record->photoUrl())
                    ->square()
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('title')
                    ->label(__('Profile title'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('bio')
                    ->label(__('Biography'))
                    ->limit(100)
                    ->tooltip(fn (?string $state): ?string => filled($state) ? $state : null)
                    ->placeholder('—')
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('awardees_count')
                    ->label(__('Awardees'))
                    ->counts('awardees')
                    ->alignCenter()
                    ->placeholder('—')
                    ->toggleable(),
                ToggleColumn::make('is_published')
                    ->label(__('Published'))
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label(__('Updated at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_published')
                    ->label(__('Published'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),
                TernaryFilter::make('has_photo')
                    ->label(__('Image'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->trueLabel(__('With image'))
                    ->falseLabel(__('Without image'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query
                            ->whereRaw("TRIM(COALESCE(photo, '')) != ''"),
                        false: fn (Builder $query): Builder => $query
                            ->whereRaw("TRIM(COALESCE(photo, '')) = ''"),
                        blank: fn (Builder $query): Builder => $query,
                    )
                    ->native(false),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('wikipedia_url')
                        ->label(__('Wikipedia'))
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url(fn (Profile $record): ?string => filled($record->wikipedia_url) ? $record->wikipedia_url : null, shouldOpenInNewTab: true)
                        ->visible(fn (Profile $record): bool => filled($record->wikipedia_url)),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publishProfiles')
                        ->label(__('Publish'))
                        ->requiresConfirmation()
                        ->modalHeading(__('Publish profiles'))
                        ->modalDescription(__('Publish the selected profiles?'))
                        ->modalSubmitActionLabel(__('Publish'))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $records->each(fn (Profile $record) => $record->update(['is_published' => true]));

                            Notification::make()
                                ->success()
                                ->title(__('Profiles published'))
                                ->send();
                        }),
                    BulkAction::make('unpublishProfiles')
                        ->label(__('Unpublish'))
                        ->requiresConfirmation()
                        ->modalHeading(__('Unpublish profiles'))
                        ->modalDescription(__('Unpublish the selected profiles?'))
                        ->modalSubmitActionLabel(__('Unpublish'))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $records->each(fn (Profile $record) => $record->update(['is_published' => false]));

                            Notification::make()
                                ->success()
                                ->title(__('Profiles unpublished'))
                                ->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
