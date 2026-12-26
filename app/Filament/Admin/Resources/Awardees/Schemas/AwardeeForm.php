<?php

namespace App\Filament\Admin\Resources\Awardees\Schemas;

use App\Filament\Admin\Resources\Profiles\ProfileResource;
use App\Models\Awardee;
use App\Models\Profile;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;

class AwardeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(1)
                    ->components([
                        TextInput::make('full_name')
                            ->afterLabel(fn (?Awardee $record) => $record
                                ? Text::make((string) $record->id)
                                    ->copyable()
                                    ->color('primary')
                                : null
                            )
                            ->label(__('Awardee full name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('full_name_nominative')
                            ->label(__('Awardee full name (nominative case)'))
                            ->maxLength(255),
                        Textarea::make('rank')
                            ->label(__('Rank'))
                            ->required()
                            // The column holds a free-form phrase (position, title and
                            // organisation), so the rank is a textarea. The cap matches the
                            // 500-character column instead of keeping a hidden 255 limit.
                            ->maxLength(500)
                            ->rows(2),
                        Select::make('decree_id')
                            ->label(__('Decree'))
                            ->relationship('decree', 'number')
                            ->searchable()
                            ->preload()
                            ->disabled(fn (string $context) => $context === 'edit')
                            ->helperText(function (?Awardee $record, string $context): ?HtmlString {
                                if ($context !== 'edit') {
                                    return null;
                                }

                                $url = Str::sanitizeUrl($record?->decree->url ?? '');

                                if (blank($url)) {
                                    return null;
                                }

                                return new HtmlString(sprintf(
                                    '<a href="%s" target="_blank" rel="noopener noreferrer" class="underline">%s</a>',
                                    e($url),
                                    e(Uri::of($url)->host()),
                                ));
                            })
                            ->required(),
                        Select::make('award_id')
                            ->label(__('Award'))
                            ->relationship('award', 'name', fn ($query) => $query->orderBy('sort'))
                            ->searchable()
                            ->preload()
                            ->required(),
                        Toggle::make('is_posthumous')
                            ->label(__('Is posthumous'))
                            ->inline()
                            ->default(0),
                        Toggle::make('is_deprived')
                            ->label(__('Is deprived'))
                            ->inline()
                            ->default(0),
                        Select::make('profile_id')
                            ->label(__('Profile'))
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => Profile::query()
                                ->searchByTitle($search)
                                ->orderBy('title')
                                ->limit(50)
                                ->pluck('title', 'id')
                                ->all())
                            ->getOptionLabelUsing(fn (mixed $value): ?string => filled($value)
                                ? Profile::query()->whereKey($value)->value('title')
                                : null)
                            ->afterStateHydrated(function (Select $component, ?Awardee $record): void {
                                $component->state($record?->profile?->getKey());
                            })
                            ->saveRelationshipsUsing(function (?Awardee $record, mixed $state): void {
                                if (! $record instanceof Awardee || ! $record->exists) {
                                    return;
                                }

                                $profileId = filled($state) ? (int) $state : null;

                                if ($profileId === null || ! Profile::query()->whereKey($profileId)->exists()) {
                                    $record->profileLink()->delete();
                                } else {
                                    $record->profileLink()->updateOrCreate([], [
                                        'profile_id' => $profileId,
                                    ]);
                                }

                                $record->unsetRelation('profile');
                                $record->unsetRelation('profileLink');
                            })
                            ->dehydrated(false)
                            ->suffixAction(
                                Action::make('editProfile')
                                    ->label(__('filament-actions::edit.single.label'))
                                    ->icon(Heroicon::OutlinedPencilSquare)
                                    ->tooltip(__('filament-actions::edit.single.label'))
                                    ->visible(fn (mixed $state): bool => filled($state)
                                        && Profile::query()->whereKey($state)->exists())
                                    ->url(fn (mixed $state): ?string => filled($state)
                                        ? ProfileResource::getUrl('edit', [
                                            'record' => (int) $state,
                                        ])
                                        : null),
                            )
                            ->helperText(__('Link an existing profile or create it from Wikipedia with the table action.')),
                    ]),
            ])
            ->columns(1);
    }
}
