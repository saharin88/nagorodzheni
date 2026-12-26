<?php

namespace App\Filament\User\Resources\Awardees\RelationManagers;

use App\Filament\Concerns\MarksAwardeesWithProfiles;
use App\Filament\Concerns\SortsAwardeesByDecreeDate;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awardees\Pages\ViewAwardee;
use App\Filament\User\Resources\Awards\AwardResource;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Models\Awardee;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lists the other award records that carry the same name.
 *
 * The relation compares the names by the form restored to the nominative case and by
 * the wording of the decree while that form is missing, so a Hero of Ukraine meets
 * the record of the same person in another decree.
 *
 * The manager is hidden when no other record carries the name, because the table
 * would only repeat the award of the page itself.
 */
class NamesakesRelationManager extends RelationManager
{
    use MarksAwardeesWithProfiles;
    use RestrictsFileUploadsToSchemaComponents;
    use SortsAwardeesByDecreeDate;

    protected static string $relationship = 'namesakes';

    /**
     * @param  Awardee&Model  $ownerRecord
     */
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Matches by Full Name');
    }

    public function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->paginated([5, 10, 20])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Cursor)
            // Every row carries the same full name, so searching it would narrow
            // nothing down and the toolbar keeps the heading alone.
            ->searchable(false)
            ->heading(null)
            ->recordTitleAttribute('full_name')
            // The records share the exact name the table would sort by, so the
            // identifier keeps the cursor deterministic. The column is qualified
            // because the decree date sort joins the decrees table into the query.
            ->defaultSort('awardees.id')
            ->recordUrl(fn (Awardee $record): string => AwardeeResource::getUrl('view', ['record' => $record]))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['award', 'decree', 'profile']))
            ->columns([
                TextColumn::make('rank')
                    ->label(__('Rank'))
                    ->alignCenter()
                    ->limit(length: 30)
                    ->tooltip(fn (?string $state): ?string => mb_strlen($state ?? '') > 30 ? $state : null)
                    ->toggleable()
                    ->placeholder('—'),
                // Every row carries the name of the page, shown so that the table
                // reads as the awards of that name instead of a list of ranks.
                self::markWithProfile(
                    TextColumn::make('full_name')
                        ->label(__('Awardee full name'))
                        ->toggleable(),
                ),
                TextColumn::make('award.name')
                    ->label(__('Award'))
                    ->placeholder('—')
                    ->url(fn (Awardee $record): string => AwardResource::getUrl('view', ['record' => $record->award]))
                    ->color('primary')
                    ->suffix(fn (Awardee $record): string => trim(
                        ($record->is_posthumous ? ' '.__('(posthumous)') : '')
                        .($record->is_deprived ? ' '.__('(deprived)') : '')
                    ))
                    ->toggleable(),
                TextColumn::make('decree.number')
                    ->label(__('Decree number'))
                    ->alignCenter()
                    ->url(fn (Awardee $record): string => DecreeResource::getUrl('view', ['record' => $record->decree]))
                    ->color('primary')
                    ->toggleable(),
                TextColumn::make('decree.date')
                    ->label(__('Decree date'))
                    ->alignCenter()
                    ->sortable(query: self::decreeDateSortQuery())
                    ->date()
                    ->toggleable(),
            ]);
    }

    /**
     * @param  Awardee&Model  $ownerRecord
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        if ($pageClass !== ViewAwardee::class) {
            return false;
        }

        return $ownerRecord->namesakes()->exists();
    }
}
