<?php

namespace App\Filament\Admin\Resources\Awardees\Actions;

use App\Contracts\WikipediaProfileGenerator;
use App\Exceptions\ProfileGenerationException;
use App\Exceptions\ProfileIdentityMismatchException;
use App\Exceptions\WikipediaArticleFetchException;
use App\Models\Awardee;
use App\Models\Profile;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * Creates a biographical profile of the awardee from a Wikipedia article.
 *
 * The action is shared by the awardees table and the awardee page. The article
 * title is prefilled with the full name in the nominative case and may be corrected
 * before the article is loaded and the biography is generated.
 */
final class CreateProfileFromWikipediaAction
{
    /**
     * @param  (Closure(Awardee, Profile): void)|null  $afterCreated  called with the awardee and the created profile
     */
    public static function make(?Closure $afterCreated = null): Action
    {
        return Action::make('createProfileFromWikipedia')
            ->label(__('Create profile from Wikipedia'))
            ->icon(Heroicon::OutlinedSparkles)
            ->modalHeading(__('Create profile from Wikipedia'))
            ->modalWidth(Width::Medium)
            ->modalDescription(__('The article is searched by the awardee full name in the nominative case. You can correct the title before generating.'))
            ->modalSubmitActionLabel(__('Create profile'))
            ->visible(fn (Awardee $record): bool => $record->profile === null)
            ->fillForm(fn (Awardee $record): array => [
                'wiki_title' => $record->full_name_nominative ?: $record->full_name,
            ])
            ->schema([
                TextInput::make('wiki_title')
                    ->label(__('Wikipedia article title'))
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (Awardee $record, array $data, Action $action) use ($afterCreated): void {
                $articleTitle = trim((string) ($data['wiki_title'] ?? ''));
                $generator = app(WikipediaProfileGenerator::class);

                try {
                    $draft = $generator->generateForAwardee($record, $articleTitle);
                } catch (WikipediaArticleFetchException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(__('Wikipedia article not found'))
                        ->body($exception->getMessage())
                        ->send();

                    $action->halt();

                    return;
                } catch (ProfileIdentityMismatchException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(__('The article does not describe this awardee'))
                        ->body($exception->reason)
                        ->send();

                    $action->halt();

                    return;
                } catch (ProfileGenerationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(__('Unable to create the profile'))
                        ->body($exception->getMessage())
                        ->send();

                    $action->halt();

                    return;
                }

                $name = trim((string) ($record->full_name_nominative ?: $record->full_name));
                $title = $name !== '' ? $name : $draft->articleTitle;

                $profile = DB::transaction(function () use ($record, $draft, $title): Profile {
                    $profile = Profile::query()->create([
                        'title' => $title,
                        'bio' => $draft->bio,
                        'photo' => $draft->photoUrl,
                        'wikipedia_url' => $draft->wikipediaUrl,
                        'is_published' => true,
                        'is_ai_generated' => true,
                    ]);

                    $record->profileLink()->updateOrCreate([], [
                        'profile_id' => $profile->getKey(),
                    ]);

                    return $profile;
                });

                $record->unsetRelation('profile');
                $record->unsetRelation('profileLink');

                Notification::make()
                    ->success()
                    ->title(__('Profile created'))
                    ->body(__('The profile ":title" was created and linked to the awardee.', ['title' => $title]))
                    ->send();

                if ($afterCreated !== null) {
                    $afterCreated($record, $profile);
                }
            });
    }
}
