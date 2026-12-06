<?php

namespace App\Filament\Admin\Resources\Decrees\Tables;

use App\Exceptions\AwardeeNameInflectionException;
use App\Exceptions\DecreeParseException;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Models\Decree;
use App\Services\DecreeAwardeeImporter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\IconSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class DecreesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->searchPlaceholder(__('Decree number'))
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('Decree number'))
                    ->alignCenter()
                    ->searchable()
                    ->icon(fn (Decree $record): ?Heroicon => $record->is_hero ? Heroicon::Star : null)
                    ->iconColor('warning')
                    ->iconPosition(IconPosition::After)
                    ->tooltip(fn (Decree $record): array|string|null => $record->is_hero
                        ? __('Decree about conferring the Hero of Ukraine title')
                        : null)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('number', $search)),
                TextColumn::make('date')
                    ->label(__('Decree date'))
                    ->alignCenter()
                    ->date()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

                        /** @var Builder<Decree> $query */
                        $query->orderBy("DATE(date) {$direction}")->orderByNumber($direction);

                        return $query;
                    }),
                TextColumn::make('awardees_count')
                    ->label(__('Awardees'))
                    ->counts([
                        'awardees',
                        'awardees as posthumous_awardees_count' => fn (Builder $query
                        ): Builder => $query->where('is_posthumous', true),
                    ])
                    ->url(fn ($state, Decree $record): ?string => $state > 0 ? AwardeeResource::getFilteredIndexUrl([
                        'decree' => [$record->getKey()],
                    ]) : null)
                    ->suffix(fn (Decree $record): string => $record->posthumous_awardees_count > 0
                        ? ' '.($record->posthumous_awardees_count < $record->awardees_count
                            ? __('(:count posthumous)', ['count' => $record->posthumous_awardees_count])
                            : __('(posthumous)'))
                        : '')
                    ->alignCenter()
                    ->color('primary')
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
                SelectFilter::make('decree_year')
                    ->label(__('Year'))
                    ->options(fn (): array => Decree::query()
                        ->whereNotNull('date')
                        ->selectRaw(match (DB::connection()->getDriverName()) {
                            'sqlite' => "strftime('%Y', date) as year",
                            'pgsql' => "to_char(date, 'YYYY') as year",
                            default => 'YEAR(date) as year',
                        })
                        ->distinct()
                        ->orderByDesc('year')
                        ->pluck('year', 'year')
                        ->toArray()
                    )
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'],
                        fn (Builder $query, $year): Builder => $query->whereBetween('date', [
                            "{$year}-01-01 00:00:00",
                            "{$year}-12-31 23:59:59",
                        ])
                    )),
                TernaryFilter::make('is_hero')
                    ->label(__('Hero of Ukraine title'))
                    ->placeholder(__('All decrees')),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('president')
                        ->label(__('Decree on the President of Ukraine website'))
                        ->url(fn ($record) => $record->url, shouldOpenInNewTab: true)
                        ->visible(fn ($record) => filled($record->url)),

                    Action::make('rada')
                        ->label(__('Decree on the Verkhovna Rada website'))
                        ->url(fn ($record) => $record->rada_url, shouldOpenInNewTab: true)
                        ->visible(fn ($record) => filled($record->rada_url)),
                ])
                    ->dropdownWidth(Width::TwoExtraSmall)
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->link()
                    ->iconSize(IconSize::Small)
                    ->label(__('Sources')),
                ActionGroup::make([
                    Action::make('importAwardees')
                        ->label(__('Import awardees and awards'))
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->requiresConfirmation()
                        ->modalHeading(__('Import awardees and awards'))
                        ->modalDescription(__('Import the awardees of this decree together with their awards?'))
                        ->modalSubmitActionLabel(__('Import'))
                        ->action(function (Decree $record, DecreeAwardeeImporter $decreeAwardeeImporter): void {
                            try {
                                $importedAwardeesCount = $decreeAwardeeImporter->import($record);
                            } catch (InvalidArgumentException|RequestException|DecreeParseException|AwardeeNameInflectionException $exception) {
                                Log::error('Failed to import decree awardees', [
                                    'decree' => $record->getKey(),
                                    'exception' => $exception,
                                ]);

                                Notification::make()
                                    ->danger()
                                    ->title(__('Unable to import awardees and awards'))
                                    ->body($exception->getMessage())
                                    ->send();

                                return;
                            }

                            Notification::make()
                                ->success()
                                ->title(__('Awardees imported'))
                                ->body(__('Imported awardees: :count', ['count' => $importedAwardeesCount]))
                                ->send();
                        }),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
