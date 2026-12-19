<?php

namespace App\Filament\Admin\Resources\Profiles\Pages\Concerns;

use App\Contracts\WikipediaProfileGenerator;
use App\Exceptions\ProfileGenerationException;
use App\Exceptions\WikipediaArticleFetchException;
use App\Models\Awardee;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Throwable;

/**
 * Adds the "Generate from Wikipedia" header action to the profile create and edit pages.
 *
 * The action loads the article text, writes the abstract with the AI agent and puts
 * the result into the form fields without saving the record, so the administrator
 * can review the biography before it is stored.
 */
trait GeneratesProfileFromWikipedia
{
    protected function generateFromWikipediaAction(): Action
    {
        return Action::make('generateFromWikipedia')
            ->label(__('Generate from Wikipedia'))
            ->icon(Heroicon::OutlinedSparkles)
            ->modalHeading(__('Generate biography from Wikipedia'))
            ->modalDescription(__('Enter the title of the Wikipedia article. The generated biography is placed into the form fields and is not saved until you save the profile.'))
            ->modalSubmitActionLabel(__('Generate'))
            ->schema([
                TextInput::make('wiki_title')
                    ->label(__('Wikipedia article title'))
                    ->required()
                    ->maxLength(255),
            ])
            ->fillForm(fn (): array => [
                'wiki_title' => $this->wikipediaArticleTitleSuggestion(),
            ])
            ->action(function (array $data, Action $action): void {
                $articleTitle = trim((string) ($data['wiki_title'] ?? ''));

                try {
                    $generator = app(WikipediaProfileGenerator::class);
                    $draft = $generator->draft($articleTitle);
                } catch (WikipediaArticleFetchException|ProfileGenerationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(__('Unable to generate the biography'))
                        ->body($exception->getMessage())
                        ->send();

                    $action->halt();

                    return;
                }

                $this->data ??= [];
                $this->data['bio'] = $draft->bio;
                $this->data['wikipedia_url'] = $draft->wikipediaUrl;

                if (blank($this->data['title'] ?? null)) {
                    $this->data['title'] = $draft->articleTitle;
                }

                if (
                    blank($this->data['photo_url'] ?? null)
                    && blank($this->data['photo_file'] ?? null)
                    && filled($draft->photoUrl)
                ) {
                    $this->data['photo_mode'] = 'url';
                    $this->data['photo_url'] = $draft->photoUrl;
                }

                Notification::make()
                    ->success()
                    ->title(__('Biography generated'))
                    ->body(__('The biography from the article ":title" is inserted into the form. Review it and save the profile.', [
                        'title' => $draft->articleTitle,
                    ]))
                    ->send();

                $this->notifyAwardeeMismatches($generator, $draft->bio);
            });
    }

    /**
     * Get the title the Wikipedia title field is prefilled with.
     */
    protected function wikipediaArticleTitleSuggestion(): string
    {
        return '';
    }

    /**
     * Warn the administrator when the generated abstract looks like another person.
     */
    private function notifyAwardeeMismatches(WikipediaProfileGenerator $generator, string $abstract): void
    {
        $selectedIds = $this->data['awardee_ids'] ?? [];

        if (! is_array($selectedIds)) {
            return;
        }

        $ids = array_values(array_filter(array_map(
            static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0,
            $selectedIds,
        )));

        if ($ids === []) {
            return;
        }

        $awardees = Awardee::query()
            ->with(['award', 'decree'])
            ->whereKey($ids)
            ->get();

        $mismatched = [];

        foreach ($awardees as $awardee) {
            try {
                $reason = $generator->mismatchReason($awardee, $abstract);
            } catch (Throwable) {
                continue;
            }

            if ($reason !== null) {
                $mismatched[] = ($awardee->full_name_nominative ?: $awardee->full_name).' — '.$reason;
            }
        }

        if ($mismatched === []) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(__('Check the article and the awardee'))
            ->body(__('The article may describe another person: :details', [
                'details' => implode('; ', $mismatched),
            ]))
            ->send();
    }
}
