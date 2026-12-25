<?php

namespace App\Filament\User\Resources\Awards\Schemas;

use App\Models\Award;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Read-only presentation of a single award.
 *
 * Both the admin and the public panel show the same award details, so the
 * schema lives outside of the panel-specific resource directories.
 */
class AwardInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'md' => 3])
                    ->hidden(fn (Award $record): bool => blank($record->image_path)
                        && blank($record->description)
                        && blank($record->established_date)
                        && ! $record->hasLegislation()
                    )
                    ->components([
                        ImageEntry::make('image_path')
                            ->hiddenLabel()
                            ->disk('public')
                            ->alignCenter()
                            ->imageHeight('15rem')
                            ->hidden(fn ($state) => blank($state))
                            ->placeholder(__('No image')),
                        Group::make([
                            TextEntry::make('description')
                                ->hiddenLabel()
                                ->formatStateUsing(fn (string $state): string => nl2br(e($state)))
                                ->html()
                                ->hidden(fn ($state) => blank($state)),
                            TextEntry::make('established_date')
                                ->hiddenLabel()
                                ->prefix(__('Award established date').': ')
                                ->date('j F Y року')
                                ->hidden(fn ($state) => blank($state)),
                        ])
                            ->extraAttributes([
                                'class' => 'h-full flex items-center',
                            ])
                            ->columns(1)
                            ->columnSpan(['default' => 1, 'md' => fn (Award $record) => blank($record->image_path) ? 3 : 2]),
                        Section::make(fn (Award $record): string => $record->isHeroOfUkraine() || $record->isOrder()
                            ? __('Statute')
                            : __('Regulations'))
                            ->contained(false)
                            ->extraAttributes(['class' => 'right-aligned-section'])
                            ->icon(Heroicon::OutlinedDocumentText)
                            ->columnSpanFull()
                            ->collapsed()
                            ->visible(fn (Award $record): bool => $record->hasLegislation())
                            ->components([
                                ViewEntry::make('legislation')
                                    ->hiddenLabel()
                                    ->view('filament.infolists.entries.award-legislation'),
                            ]),
                    ]),
            ]);
    }
}
