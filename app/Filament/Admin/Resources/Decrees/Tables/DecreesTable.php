<?php

namespace App\Filament\Admin\Resources\Decrees\Tables;

use App\Exceptions\AwardeeNameInflectionException;
use App\Exceptions\DecreeParseException;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Admin\Resources\Decrees\DecreeResource;
use App\Filament\AwardTypeFilter;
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
use Illuminate\Support\Str;
use InvalidArgumentException;

class DecreesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->searchPlaceholder(__('Decree number'))
            ->defaultSort('date', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                // The select has to be built before `withExists()`: `select()` replaces the
                // column list, so calling it afterwards would drop the `has_*` subselects.
                ->select('decrees.*')
                ->selectRaw(match (DB::connection()->getDriverName()) {
                    'pgsql' => 'CAST(decrees.date AS DATE) as date_only',
                    default => 'DATE(decrees.date) as date_only',
                })
                // @phpstan-ignore argument.type (the expression is composed per driver, while Larastan insists on a literal string)
                ->selectRaw(Decree::numberOrdinalExpression('decrees.number').' as number_ordinal')
                ->withExists([
                    'amendmentReferences as has_amendments',
                    'amendmentReferences as has_pending_amendments' => fn (Builder $query
                    ): Builder => $query->whereNull('applied_at'),
                    'amendmentReferences as has_applied_amendments' => fn (Builder $query
                    ): Builder => $query->whereNotNull('applied_at'),
                ]))
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->alignCenter()
                    ->sortable()
                    ->copyable()
                    ->toggleable(),
                TextColumn::make('number')
                    ->label(__('Decree number'))
                    ->alignCenter()
                    ->searchable()
                    ->icon(fn (Decree $record): ?Heroicon => match (true) {
                        $record->is_hero => Heroicon::Star,
                        $record->is_amendment => Heroicon::OutlinedPencilSquare,
                        default => null,
                    })
                    ->iconColor('warning')
                    ->iconPosition(IconPosition::After)
                    ->tooltip(fn (Decree $record): array|string|null => match (true) {
                        $record->is_hero => __('Decree about conferring the Hero of Ukraine title'),
                        $record->is_amendment => __('Decree that amends other decrees'),
                        default => null,
                    })
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('number',
                        $search)),
                TextColumn::make('date')
                    ->label(__('Decree date'))
                    ->alignCenter()
                    ->date()
                    // The cursor pagination turns every order into a where clause on the same
                    // column, so the order has to reference the `date_only` and `number_ordinal`
                    // aliases that the query selects. The decrees signed on the same day are
                    // ordered by their number, and the identifier keeps the order unique, which
                    // the cursor requires to not repeat or skip a record between the pages.
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

                        /** @var Builder<Decree> $query */
                        return $query
                            ->orderBy('date_only', $direction)
                            ->orderBy('number_ordinal', $direction)
                            ->orderBy('id', $direction);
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
                    ->suffix(fn (Decree $record): string => $record->is_amendment
                        ? ''
                        : ($record->posthumous_awardees_count > 0
                            ? ' '.($record->posthumous_awardees_count < $record->awardees_count
                                ? __('(:count posthumous)', ['count' => $record->posthumous_awardees_count])
                                : __('(posthumous)'))
                            : ''))
                    ->formatStateUsing(fn (
                        $state,
                        Decree $record
                    ): string => $record->is_amendment ? '—' : (string) $state)
                    ->placeholder('')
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
                    ->multiple()
                    ->options(fn (): array => Decree::query()
                        ->whereNotNull('date')
                        // @phpstan-ignore argument.type (the expression is composed per driver, while Larastan insists on a literal string)
                        ->selectRaw(Decree::dateYearExpression().' as year')
                        ->distinct()
                        ->orderByDesc('year')
                        ->pluck('year', 'year')
                        ->toArray()
                    )
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        fn (Builder $query, array $years): Builder => $query->where(
                            function (Builder $query) use ($years): void {
                                foreach ($years as $year) {
                                    $query->orWhereBetween('date', [
                                        "{$year}-01-01 00:00:00",
                                        "{$year}-12-31 23:59:59",
                                    ]);
                                }
                            }
                        )
                    ))
                    ->native(false),
                AwardTypeFilter::make('awardees.award'),
                TernaryFilter::make('is_hero')
                    ->label(__('Hero of Ukraine title'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),
                TernaryFilter::make('is_amendment')
                    ->label(__('Decrees with amendments'))
                    ->placeholder(__('All decrees'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('president')
                        ->label(__('Decree on the President of Ukraine website'))
                        ->url(fn ($record) => Str::sanitizeUrl($record->url), shouldOpenInNewTab: true)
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
                    Action::make('edit')
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->url(fn (Decree $record): string => DecreeResource::getUrl('edit', ['record' => $record])),
                    Action::make('importAwardees')
                        ->label(__('Import awardees and awards'))
                        ->visible(fn (Decree $record
                        ): bool => ! $record->is_amendment && ! $record->has_applied_amendments)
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
                    Action::make('amendments')
                        ->label(__('Amendments'))
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->visible(fn (Decree $record): bool => $record->is_amendment)
                        ->modalHeading(fn (Decree $record): string => __('Amendments of the decree #:number',
                            ['number' => $record->number]))
                        ->modalContent(fn (Decree $record) => view('filament.tables.columns.decree-amendments',
                            ['decree' => $record]))
                        ->modalWidth(Width::Medium)
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel(__('Close')),
                    Action::make('toggleAmendmentsApplied')
                        ->label(fn (Decree $record): string => $record->has_pending_amendments
                            ? __('Mark the amendments as applied')
                            : __('Cancel the amendments applied mark'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color(fn (Decree $record): string => $record->has_pending_amendments ? 'warning' : 'gray')
                        ->requiresConfirmation()
                        ->visible(fn (Decree $record): bool => (bool) $record->has_amendments)
                        ->action(function (Decree $record): void {
                            $isPending = $record->amendmentReferences()->whereNull('applied_at')->exists();

                            $record->amendmentReferences()->update(['applied_at' => $isPending ? now() : null]);

                            Notification::make()
                                ->success()
                                ->title($isPending
                                    ? __('Amendments applied')
                                    : __('Amendments applied mark cancelled'))
                                ->send();
                        }),
                    DeleteAction::make(),
                ])
                    ->dropdownWidth(fn (Decree $record): ?Width => $record->has_amendments ? Width::Small : null),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        // The per-record check skips the decrees that still have
                        // awardees: the awardees table restricts the foreign key, so
                        // deleting one would fail the request.
                        ->authorizeIndividualRecords(),
                ]),
            ]);
    }
}
