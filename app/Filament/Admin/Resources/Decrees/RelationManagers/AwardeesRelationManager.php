<?php

namespace App\Filament\Admin\Resources\Decrees\RelationManagers;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Concerns\MarksAwardeesWithProfiles;
use App\Filament\User\Resources\Awards\AwardResource as UserAwardResource;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AwardeesRelationManager extends RelationManager
{
    use MarksAwardeesWithProfiles;

    protected static string $relationship = 'awardees';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Awardees');
    }

    public function table(Table $table): Table
    {
        $awardOptions = $this->awardOptions();
        $hasPosthumousAwardees = $this->hasPosthumousAwardees();

        return $table
            ->heading(null)
            ->defaultSort('full_name')
            ->recordUrl(fn (Awardee $record): string => AwardeeResource::getUrl(
                'edit',
                ['record' => $record],
            ))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'award',
                'profile',
            ]))
            ->columns([
                TextColumn::make('rank')
                    ->label(__('Rank'))
                    ->alignCenter()
                    ->limit(length: 30)
                    ->tooltip(fn (?string $state): ?string => mb_strlen($state ?? '') > 30 ? $state : null)
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->toggleable(),
                self::markWithProfile(
                    TextColumn::make('full_name')
                        ->label(__('Awardee full name'))
                        ->suffix(fn (Awardee $record): string => $record->is_posthumous ? ' '.__('(posthumous)') : '')
                        ->searchable()
                        ->sortable(),
                    showUnpublishedProfiles: true,
                ),
                TextColumn::make('full_name_nominative')
                    ->label(__('Awardee full name (nominative case)'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('award.name')
                    ->label(__('Award'))
                    ->url(fn (Awardee $record): string => UserAwardResource::getUrl(
                        'view',
                        ['record' => $record->award],
                        panel: 'user',
                    ), shouldOpenInNewTab: true)
                    ->color('primary')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('award')
                    ->label(__('Award'))
                    ->options($awardOptions)
                    ->multiple()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        function (Builder $query, mixed $values): Builder {
                            $values = is_array($values) ? $values : [$values];

                            return $query->whereIn(
                                'awardees.award_id',
                                Award::expandFilterAwardIds(array_values(array_map(static fn ($value): int => (int) $value, $values))),
                            );
                        },
                    ))
                    ->native(false),
                TernaryFilter::make('is_posthumous')
                    ->label(__('Posthumous'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false)
                    ->visible($hasPosthumousAwardees),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    /**
     * @return array<int, string>
     */
    private function awardOptions(): array
    {
        $effectiveAwardIds = Award::query()
            ->whereIn('id', Awardee::query()
                ->select('award_id')
                ->where('decree_id', $this->decree()->getKey()))
            ->selectRaw('DISTINCT COALESCE(successor_id, id) AS effective_award_id')
            ->pluck('effective_award_id')
            ->map(static fn (int|string $id): int => (int) $id)
            ->all();

        return Award::query()
            ->current()
            ->whereIn('awards.id', $effectiveAwardIds)
            ->orderBy('awards.sort')
            ->orderBy('awards.name')
            ->pluck('awards.name', 'awards.id')
            ->all();
    }

    private function hasPosthumousAwardees(): bool
    {
        return $this->decree()
            ->awardees()
            ->where('is_posthumous', true)
            ->exists();
    }

    private function decree(): Decree
    {
        /** @var Decree $decree */
        $decree = $this->getOwnerRecord();

        return $decree;
    }
}
