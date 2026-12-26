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
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;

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
                ViewEntry::make('profile')
                    ->hiddenLabel()
                    ->columnSpanFull()
                    ->visible(fn (Awardee $record): bool => $record->profile !== null
                        && $record->profile->is_published
                        && (filled($record->profile->bio)
                            || filled($record->profile->photo)
                            || filled($record->profile->wikipedia_url)))
                    ->state(fn (Awardee $record): array => [
                        'title' => $record->profile?->title,
                        'bio' => $record->profile?->bio,
                        'photo_url' => $record->profile?->photoUrl(),
                        'wikipedia_url' => $record->profile?->wikipedia_url,
                        'is_ai_generated' => $record->profile !== null
                            ? $record->profile->is_ai_generated
                            : false,
                    ])
                    ->view('filament.infolists.entries.profile'),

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
                            ->url(fn (Awardee $record): string => AwardResource::getUrl('view', ['record' => $record->award]))
                            ->color('primary')
                            ->icon(Heroicon::OutlinedTrophy)
                            ->suffix(fn (Awardee $record): string => trim(
                                ($record->is_posthumous ? ' '.__('(posthumous)') : '')
                                .($record->is_deprived ? ' '.__('(deprived)') : '')
                            ))
                            ->helperText(function (Awardee $record): ?HtmlString {
                                if ($record->award->successor_id === null) {
                                    return null;
                                }

                                return new HtmlString(__('Equated to: :name', [
                                    'name' => '<a href="'.AwardResource::getUrl('view', ['record' => $record->award->successor]).'" class="font-medium text-primary-700">'.e($record->award->successor->name).'</a>',
                                ]));
                            })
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
                            ->state(fn (Awardee $record): string => Uri::of($record->decree->url)->host())
                            ->url(fn (Awardee $record): ?string => Str::sanitizeUrl($record->decree->url), shouldOpenInNewTab: true)
                            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                            ->color('primary')
                            ->tooltip(fn (Awardee $record): string => $record->decree->url),
                    ]),
            ]);
    }
}
