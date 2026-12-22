<?php

namespace App\Filament\User\Resources\Decrees\Schemas;

use App\Contracts\AwardeeSearch;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Models\Award;
use App\Models\Decree;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;

class DecreeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->components([
                        Grid::make(['default' => 1, 'sm' => 2, 'lg' => 3])
                            ->schema([
                                TextEntry::make('date')
                                    ->label(__('Decree date'))
                                    ->date('d.m.Y')
                                    ->icon(Heroicon::OutlinedCalendar)
                                    ->weight(FontWeight::Medium),

                                TextEntry::make('total_awardees')
                                    ->label(__('Total awarded'))
                                    ->state(fn (Decree $record): int => $record->awardees()->count())
                                    ->numeric(locale: app()->getLocale())
                                    ->suffix(function (int $state, Decree $record): string {
                                        $posthumous = $record->awardees()->where('is_posthumous', true)->count();

                                        if ($posthumous === 0) {
                                            return '';
                                        }

                                        // A decree whose awardees were all honoured posthumously does not need
                                        // the repeated number, so the brackets keep the word only.
                                        return ' '.($posthumous < $state
                                            ? __('(:count posthumous)', [
                                                'count' => Number::format($posthumous, locale: app()->getLocale()),
                                            ])
                                            : __('(posthumous)'));
                                    })
                                    ->icon(Heroicon::OutlinedUsers)
                                    ->weight(FontWeight::Medium)
                                    ->visible(fn (Decree $record): bool => $record->awardees()->exists()),

                                TextEntry::make('url')
                                    ->label(__('Decree URL'))
                                    ->state(fn (Decree $record): string => Uri::of($record->url)->host())
                                    ->url(fn (Decree $record): ?string => Str::sanitizeUrl($record->url), shouldOpenInNewTab: true)
                                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                                    ->color('primary')
                                    ->tooltip(fn (Decree $record): string => $record->url),
                            ]),

                        ViewEntry::make('award_breakdown')
                            ->label(__('Awarded'))
                            ->columnSpanFull()
                            ->state(fn (Decree $record, AwardeeSearch $awardees): array => self::awardBreakdown($record, $awardees))
                            ->view('filament.infolists.entries.decree-award-breakdown')
                            ->visible(fn (Decree $record): bool => $record->awardees()->exists()),

                        TextEntry::make('amendment_note')
                            ->hiddenLabel()
                            ->columnSpanFull()
                            // ->icon(Heroicon::OutlinedInformationCircle)
                            ->color('gray')
                            ->listWithLineBreaks()
                            ->visible(fn (Decree $record): bool => filled($record->amendment_note)),
                    ]),
            ]);
    }

    /**
     * @return array{rows: array<int, array{name: string, award_url: string, awardees_count: int, posthumous_awardees_count: int}>}
     */
    private static function awardBreakdown(Decree $record, AwardeeSearch $awardees): array
    {
        return [
            'rows' => $awardees->awardBreakdownByDecree($record)
                ->map(fn (Award $award): array => [
                    'name' => $award->name,
                    'award_url' => AwardeeResource::getFilteredIndexUrl([
                        'award' => [$award->getKey()],
                        'decree' => [$record->getKey()],
                    ]),
                    'awardees_count' => (int) $award->awardees_count,
                    'posthumous_awardees_count' => (int) $award->posthumous_awardees_count,
                ])
                ->values()
                ->all(),
        ];
    }
}
