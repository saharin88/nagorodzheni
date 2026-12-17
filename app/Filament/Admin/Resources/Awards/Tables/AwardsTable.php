<?php

namespace App\Filament\Admin\Resources\Awards\Tables;

use App\Contracts\AwardMerger;
use App\Enums\AwardType;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Admin\Resources\Awards\AwardResource;
use App\Models\Award;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AwardsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultPaginationPageOption(50)
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                ViewColumn::make('image_path')
                    ->label('')
                    ->view('filament.tables.columns.award-image')
                    ->extraAttributes(['class' => 'flex w-full justify-center'])
                    ->extraCellAttributes(['class' => 'text-center'])
                    ->toggleable()
                    ->disabledClick(),
                TextColumn::make('id')
                    ->label('ID')
                    ->alignCenter()
                    ->sortable()
                    ->copyable()
                    ->toggleable(),
                TextColumn::make('name')
                    ->label(__('Award name'))
                    ->formatStateUsing(fn (string $state): string => Str::ucfirst($state))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('Award type'))
                    ->badge()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $cases = [];

                        foreach (AwardType::cases() as $index => $type) {
                            $cases[] = "WHEN '{$type->value}' THEN {$index}";
                        }

                        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

                        // @phpstan-ignore argument.type (the CASE expression is composed from the enum cases, while Larastan insists on a literal string)
                        return $query->orderByRaw(sprintf(
                            'CASE %s %s ELSE %d END %s',
                            $query->qualifyColumn('type'),
                            implode(' ', $cases),
                            count(AwardType::cases()),
                            $direction,
                        ));
                    })
                    ->toggleable(),
                TextColumn::make('established_date')
                    ->label(__('Award established date'))
                    ->date('d.m.Y')
                    ->alignCenter()
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('awardees_count')
                    ->label(__('Awardees'))
                    ->counts([
                        'awardees',
                        'awardees as posthumous_awardees_count' => fn (Builder $query
                        ): Builder => $query->where('is_posthumous', true),
                    ])
                    ->url(fn ($state, Award $record): ?string => $state > 0 ? AwardeeResource::getFilteredIndexUrl([
                        'award' => [$record->getKey()],
                    ]) : null)
                    ->suffix(fn (Award $record): string => $record->posthumous_awardees_count > 0
                        ? ' '.__('(:count posthumous)', ['count' => $record->posthumous_awardees_count])
                        : '')
                    ->color('primary')
                    ->alignCenter()
                    ->formatStateUsing(fn (int $state) => $state > 0 ? $state : '—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Award type'))
                    ->multiple()
                    ->options(AwardType::class)
                    ->native(false),
            ])
            ->recordActions([
                Action::make('edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (Award $record): string => AwardResource::getUrl('edit', ['record' => $record])),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('mergeAwards')
                        ->label(__('Merge awards'))
                        ->icon(Heroicon::OutlinedArrowsPointingIn)
                        ->requiresConfirmation()
                        ->modalHeading(__('Merge awards'))
                        ->modalDescription(__('The awardees of the selected awards are linked to the award with the most awardees. The other selected awards are deleted.'))
                        ->modalSubmitActionLabel(__('Merge'))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, AwardMerger $awardMerger): void {
                            try {
                                $primaryAward = $awardMerger->merge($records);
                            } catch (InvalidArgumentException $exception) {
                                Notification::make()
                                    ->danger()
                                    ->title(__('Unable to merge awards'))
                                    ->body($exception->getMessage())
                                    ->send();

                                return;
                            }

                            Notification::make()
                                ->success()
                                ->title(__('Awards merged'))
                                ->body(__('The awardees are linked to ":award" now. Deleted awards: :count', [
                                    'award' => $primaryAward->name,
                                    'count' => $records->count() - 1,
                                ]))
                                ->send();
                        }),
                    DeleteBulkAction::make()
                        // The per-record check hides the protected awards from the
                        // bulk delete: the awardees table restricts the foreign key,
                        // so a selected award with awardees would fail the request.
                        ->authorizeIndividualRecords(),
                ]),
            ]);
    }
}
