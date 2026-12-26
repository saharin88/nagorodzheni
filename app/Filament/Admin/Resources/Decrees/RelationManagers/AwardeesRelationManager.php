<?php

namespace App\Filament\Admin\Resources\Decrees\RelationManagers;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Concerns\GroupsAwardeesByAward;
use App\Filament\Concerns\MarksAwardeesWithProfiles;
use App\Filament\User\Resources\Awards\AwardResource as UserAwardResource;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class AwardeesRelationManager extends RelationManager
{
    use GroupsAwardeesByAward;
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
            ->defaultGroup(self::awardGroup(
                awardResource: UserAwardResource::class,
                panel: 'user',
                shouldOpenInNewTab: true,
            ))
            ->paginated([5, 10, 25, 50, 100, 500, 1000])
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
                    ->alignJustify()
                    ->wrap()
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('full_name')
                    ->label(__('Awardee full name'))
                    ->weight(FontWeight::Bold)
                    ->formatStateUsing(fn (Awardee $record): HtmlString => new HtmlString(
                        e($record->full_name)
                        .($record->is_posthumous
                            ? ' <span class="font-normal text-gray-500 dark:text-gray-400">'.e(__('(posthumous)')).'</span>'
                            : '')
                        .($record->is_deprived
                            ? ' <span class="font-normal text-gray-500 dark:text-gray-400">'.e(__('(deprived)')).'</span>'
                            : '')
                    ))
                    ->searchable()
                    ->alignStart()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('award')
                    ->label(__('Award'))
                    ->options($awardOptions)
                    ->multiple()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        function (Builder $query, mixed $values): Builder {
                            /** @var Builder<Awardee> $query */
                            $values = is_array($values) ? $values : [$values];
                            $values = array_values(array_map(static fn ($value): int => (int) $value, $values));

                            return $query->ofAwards($values);
                        },
                    ))
                    ->native(false),
                TernaryFilter::make('is_posthumous')
                    ->label(__('Posthumous'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false)
                    ->visible($hasPosthumousAwardees),
                TernaryFilter::make('is_deprived')
                    ->label(__('Deprived'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),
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
