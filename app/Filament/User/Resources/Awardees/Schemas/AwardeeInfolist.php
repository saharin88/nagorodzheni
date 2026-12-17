<?php

namespace App\Filament\User\Resources\Awardees\Schemas;

use App\Filament\User\Resources\Awards\AwardResource;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Models\Awardee;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/**
 * Read-only presentation of a single award record of a person.
 *
 * The record is one award conferred by one decree, so the schema answers who was
 * awarded, with what, under which decree and whether the award was posthumous.
 */
class AwardeeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Excerpt from the decree'))
                    ->columnSpanFull()
                    ->inlineLabel()
                    ->components([
                        TextEntry::make('rank')
                            ->label(__('Rank'))
                            ->icon(Heroicon::OutlinedIdentification)
                            ->hidden(fn ($state): bool => blank($state))
                            ->weight(FontWeight::Medium),

                        TextEntry::make('full_name')
                            ->label(__('Awardee full name'))
                            ->icon(Heroicon::OutlinedUser)
                            ->weight(FontWeight::Medium),

                        TextEntry::make('award.name')
                            ->label(__('Award'))
                            ->placeholder('—')
                            ->url(fn (Awardee $record): string => AwardResource::getUrl('view', ['record' => $record->award]))
                            ->color('primary')
                            ->icon(Heroicon::OutlinedTrophy)
                            ->suffix(fn (Awardee $record): string => $record->is_posthumous ? ' '.__('(posthumous)') : '')
                            ->weight(FontWeight::Medium),

                        TextEntry::make('decree.number')
                            ->label(__('Decree number'))
                            ->url(fn (Awardee $record): string => DecreeResource::getUrl('view', ['record' => $record->decree]))
                            ->color('primary')
                            ->icon(Heroicon::OutlinedDocumentText)
                            ->weight(FontWeight::Medium),

                        TextEntry::make('decree.date')
                            ->label(__('Decree date'))
                            ->date('d.m.Y')
                            ->icon(Heroicon::OutlinedCalendar)
                            ->weight(FontWeight::Medium),

                        TextEntry::make('decree.url')
                            ->label(__('Decree URL'))
                            ->state(__('president.gov.ua'))
                            ->url(fn (Awardee $record): ?string => Str::sanitizeUrl($record->decree->url), shouldOpenInNewTab: true)
                            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                            ->color('primary')
                            ->tooltip(fn (Awardee $record): string => $record->decree->url),
                    ]),

                //                Section::make(__('Biography from Wikipedia'))
                //                    ->columnSpanFull()
                //                    ->visible(fn (Awardee $record): bool => filled($record->wikipediaProfile?->extract))
                //                    ->components([
                //                        ViewEntry::make('wikipediaProfile')
                //                            ->hiddenLabel()
                //                            ->state(fn (Awardee $record): array => [
                //                                'title' => $record->wikipediaProfile?->wiki_title,
                //                                'extract' => $record->wikipediaProfile?->extract,
                //                                'thumbnail_url' => $record->wikipediaProfile?->thumbnail_url,
                //                                'page_url' => $record->wikipediaProfile?->page_url,
                //                            ])
                //                            ->view('filament.infolists.entries.wikipedia-profile'),
                //                    ]),
            ]);
    }
}
