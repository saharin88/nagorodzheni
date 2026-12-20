<?php

namespace App\Filament\Admin\Resources\Profiles\Schemas;

use App\Contracts\AwardeeSearch as AwardeeSearchContract;
use App\Models\Awardee;
use App\Models\AwardeeProfile;
use App\Models\Profile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('profile_tabs')
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make(__('Main information'))
                            ->columns(12)
                            ->schema([
                                TextInput::make('title')
                                    ->label(__('Profile title'))
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpan(9),
                                Toggle::make('is_published')
                                    ->label(__('Published'))
                                    ->helperText(__('Published profiles are displayed in the user panel.'))
                                    ->default(false)
                                    ->inline()
                                    ->columnSpan(3),
                                Hidden::make('wikipedia_url'),
                                Textarea::make('bio')
                                    ->label(__('Biography'))
                                    ->rows(10)
                                    ->columnSpanFull()
                                    ->helperText(__('The biography is shown on the public awardee page. It can be generated from a Wikipedia article with the action in the top right corner.')),
                                Select::make('awardee_ids')
                                    ->label(__('Awardees'))
                                    ->multiple()
                                    ->native(false)
                                    ->searchable()
                                    ->columnSpanFull()
                                    ->getSearchResultsUsing(fn (string $search, ?Profile $record): array => self::awardeeSearchOptions($search, $record))
                                    ->getOptionLabelsUsing(fn (array $values): array => self::awardeeLabels($values))
                                    ->afterStateHydrated(function (Select $component, ?Profile $record): void {
                                        $component->state(
                                            $record?->awardees()
                                                ->pluck('awardees.id')
                                                ->map(fn (mixed $id): int => (int) $id)
                                                ->all() ?? []
                                        );
                                    })
                                    ->saveRelationshipsUsing(function (Profile $record, mixed $state): void {
                                        self::saveAwardees($record, self::normalizeIds($state));
                                    })
                                    ->dehydrated(false)
                                    ->helperText(__('One profile may be linked to several award records of the same person. An awardee can belong to only one profile.')),
                            ]),
                        Tab::make(__('Photo'))
                            ->columns(12)
                            ->schema([
                                ToggleButtons::make('photo_mode')
                                    ->label(__('Photo source'))
                                    ->options([
                                        'url' => __('Link'),
                                        'upload' => __('Upload'),
                                    ])
                                    ->default('url')
                                    ->required()
                                    ->inline()
                                    ->live()
                                    ->columnSpanFull(),
                                TextInput::make('photo_url')
                                    ->label(__('Photo URL'))
                                    ->url()
                                    ->live(onBlur: true)
                                    ->maxLength(2048)
                                    ->visible(fn (Get $get): bool => $get('photo_mode') !== 'upload')
                                    ->helperText(__('A link to an image on an external website. Use the upload field to store the image locally.'))
                                    ->columnSpan(8),
                                Image::make(
                                    fn (Get $get): string => self::validPhotoUrl($get('photo_url')) ?? '',
                                    fn (Get $get): string => trim((string) ($get('title') ?: __('Profile photo'))),
                                )
                                    ->imageHeight('160px')
                                    ->imageWidth('100%')
                                    ->extraAttributes([
                                        'onerror' => 'this.style.display="none"',
                                        'style' => 'object-fit: contain;',
                                    ])
                                    ->visible(fn (Get $get): bool => $get('photo_mode') !== 'upload'
                                        && self::validPhotoUrl($get('photo_url')) !== null)
                                    ->columnSpan(4),
                                FileUpload::make('photo_file')
                                    ->label(__('Profile photo'))
                                    ->disk('public')
                                    ->directory('profile-photos')
                                    ->visibility('public')
                                    ->acceptedFileTypes([
                                        'image/jpeg',
                                        'image/png',
                                        'image/webp',
                                    ])
                                    ->maxSize(1024)
                                    ->imagePreviewHeight('160')
                                    ->imageEditor()
                                    ->imageEditorAspectRatioOptions(['1:1'])
                                    ->automaticallyResizeImagesMode('cover')
                                    ->automaticallyResizeImagesToWidth('512')
                                    ->automaticallyResizeImagesToHeight('512')
                                    ->automaticallyUpscaleImagesWhenResizing(false)
                                    ->preventFilePathTampering(
                                        allowFilePathUsing: fn (string $file, ?Profile $record): bool => $record instanceof Profile && $record->photo === $file,
                                    )
                                    ->openable()
                                    ->visible(fn (Get $get): bool => $get('photo_mode') === 'upload')
                                    ->columnSpanFull(),
                            ]),
                    ])
                    ->columnSpanFull(),
            ])
            ->columns(1);
    }

    /**
     * Put the photo column into the form state of the edit page.
     *
     * The column holds either an external URL or a path on the public disk, so the
     * matching source mode is selected and the value goes into the corresponding field.
     *
     * @return array{photo_mode: string, photo_url: string|null, photo_file: string|null}
     */
    public static function photoFormState(Profile $record): array
    {
        $photo = trim((string) $record->photo);

        if ($photo === '') {
            return ['photo_mode' => 'url', 'photo_url' => null, 'photo_file' => null];
        }

        if ($record->hasExternalPhoto()) {
            return ['photo_mode' => 'url', 'photo_url' => $photo, 'photo_file' => null];
        }

        return ['photo_mode' => 'upload', 'photo_url' => null, 'photo_file' => $photo];
    }

    /**
     * Merge the two photo inputs into the single photo column of the profile.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $formState
     * @return array<string, mixed>
     */
    public static function mergePhoto(array $data, array $formState, ?Profile $record = null): array
    {
        $mode = $formState['photo_mode'] ?? 'url';

        if ($mode === 'upload') {
            $photo = self::normalizePath($formState['photo_file'] ?? null);

            if ($photo === null && $record?->hasExternalPhoto()) {
                $photo = $record->photo;
            }
        } else {
            $photo = self::normalizeValue($formState['photo_url'] ?? null);

            if ($photo === null && $record !== null && ! $record->hasExternalPhoto()) {
                $photo = $record->photo;
            }
        }

        $data['photo'] = $photo;

        unset($data['photo_mode'], $data['photo_file'], $data['photo_url']);

        return $data;
    }

    /**
     * @return array<int, string>
     */
    private static function awardeeSearchOptions(string $search, ?Profile $record): array
    {
        $awardees = app(AwardeeSearchContract::class)
            ->searchByName($search, perPage: 50)
            ->getCollection();

        if ($awardees->isEmpty()) {
            return [];
        }

        $ids = $awardees
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $linkedElsewhere = AwardeeProfile::query()
            ->whereIn('awardee_id', $ids)
            ->when($record !== null, fn (Builder $query): Builder => $query->where('profile_id', '!=', $record->getKey()))
            ->pluck('awardee_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $options = [];

        foreach ($awardees as $awardee) {
            if (in_array((int) $awardee->getKey(), $linkedElsewhere, true)) {
                continue;
            }

            $options[(int) $awardee->getKey()] = self::awardeeLabel($awardee);
        }

        return $options;
    }

    /**
     * @param  array<int|string, mixed>  $values
     * @return array<int, string>
     */
    private static function awardeeLabels(array $values): array
    {
        $ids = self::normalizeIds($values);

        if ($ids === []) {
            return [];
        }

        $awardees = Awardee::query()
            ->with(['award:id,name', 'decree:id,number'])
            ->whereKey($ids)
            ->get();

        $labels = [];

        foreach ($awardees as $awardee) {
            $labels[(int) $awardee->getKey()] = self::awardeeLabel($awardee);
        }

        return $labels;
    }

    private static function awardeeLabel(Awardee $awardee): string
    {
        $name = $awardee->full_name_nominative ?: $awardee->full_name;

        return $name.' — '.$awardee->award->name.', '.$awardee->decree->number;
    }

    /**
     * Write the selected awardees into the pivot of the profile.
     *
     * @param  list<int>  $awardeeIds
     */
    private static function saveAwardees(Profile $profile, array $awardeeIds): void
    {
        DB::transaction(function () use ($profile, $awardeeIds): void {
            AwardeeProfile::query()
                ->where('profile_id', $profile->getKey())
                ->when($awardeeIds !== [], fn (Builder $query): Builder => $query->whereNotIn('awardee_id', $awardeeIds))
                ->delete();

            if ($awardeeIds === []) {
                return;
            }

            $availableIds = Awardee::query()
                ->whereKey($awardeeIds)
                ->whereDoesntHave('profileLink', fn (Builder $query): Builder => $query->where('profile_id', '!=', $profile->getKey()))
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            if ($availableIds === []) {
                return;
            }

            $rows = array_map(fn (int $awardeeId): array => [
                'awardee_id' => $awardeeId,
                'profile_id' => (int) $profile->getKey(),
            ], $availableIds);

            AwardeeProfile::query()->upsert($rows, ['awardee_id'], ['profile_id']);
        });
    }

    /**
     * @return list<int>
     */
    private static function normalizeIds(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $ids = array_map(static function (mixed $value): int {
            if (is_int($value)) {
                return $value;
            }

            if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
                return (int) $value;
            }

            return 0;
        }, $values);

        return array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));
    }

    private static function normalizePath(mixed $state): ?string
    {
        if (is_array($state)) {
            $state = reset($state);
        }

        return self::normalizeValue($state);
    }

    private static function normalizeValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    private static function validPhotoUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return str_starts_with($value, 'https://') || str_starts_with($value, 'http://')
            ? $value
            : null;
    }
}
