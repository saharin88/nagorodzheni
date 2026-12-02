<?php

namespace App\Filament\User\Resources\Awards\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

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
                            ->columnSpan(['default' => 1, 'md' => fn (Get $get) => blank($get('image_path')) ? 3 : 2]),
                    ]),
            ]);
    }
}
