<?php

namespace App\Jobs;

use App\Contracts\WikipediaProfileGenerator;
use App\Exceptions\ProfileGenerationException;
use App\Exceptions\ProfileIdentityMismatchException;
use App\Exceptions\WikipediaArticleFetchException;
use App\Models\Awardee;
use App\Models\Profile;
use App\Models\User;
use App\Services\WikipediaArticleFetcher;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generates the biographical profiles of the selected awardees from Wikipedia.
 *
 * Every awardee is resolved by the full name in the nominative case. A record that
 * already has a profile, or belongs to a person whose other award record has one,
 * reuses that profile instead of creating a duplicate.
 */
#[Tries(3)]
#[Timeout(1800)]
#[Backoff([5, 30, 120])]
class CreateProfilesFromWikipediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of names shown in the notification before the rest is shortened.
     */
    private const int NOTIFICATION_LIST_LIMIT = 5;

    /**
     * @param  array<int>  $awardeeIds
     * @param  array<int, string>  $articleTitles  explicit Wikipedia article titles keyed by the awardee identifier
     */
    public function __construct(
        public array $awardeeIds,
        public ?int $userId = null,
        public array $articleTitles = [],
    ) {}

    public function handle(WikipediaProfileGenerator $generator): void
    {
        if ($this->awardeeIds === []) {
            return;
        }

        $awardees = Awardee::query()
            ->whereIn('id', $this->awardeeIds)
            ->with(['award', 'decree', 'profile'])
            ->get();

        if ($awardees->isEmpty()) {
            return;
        }

        $created = [];
        $reused = [];
        $notFound = [];
        $mismatched = [];
        $failed = [];

        foreach ($awardees as $awardee) {
            $name = $this->nameOf($awardee);

            try {
                $existingProfile = $this->existingProfile($awardee);

                if ($existingProfile instanceof Profile) {
                    $this->linkProfile($awardee, $existingProfile);
                    $reused[] = $name;

                    continue;
                }

                if (blank($name)) {
                    $notFound[] = __('awardee #:id', ['id' => $awardee->getKey()]);

                    continue;
                }

                $articleTitle = $this->articleTitleOf($awardee, $name);

                if (blank($articleTitle)) {
                    $notFound[] = filled($name) ? $name : __('awardee #:id', ['id' => $awardee->getKey()]);

                    continue;
                }

                $draft = $generator->generateForAwardee($awardee, $articleTitle);

                DB::transaction(function () use ($awardee, $draft, $name): void {
                    $profile = Profile::query()->create([
                        'title' => filled($name) ? $name : $draft->articleTitle,
                        'bio' => $draft->bio,
                        'photo' => $draft->photoUrl,
                        'wikipedia_url' => $draft->wikipediaUrl,
                        'is_ai_generated' => true,
                    ]);

                    $awardee->profileLink()->updateOrCreate([], [
                        'profile_id' => $profile->getKey(),
                    ]);

                    $awardee->unsetRelation('profile');
                    $awardee->unsetRelation('profileLink');
                });

                $created[] = $name;
            } catch (WikipediaArticleFetchException $exception) {
                $notFound[] = filled($name) ? $name : __('awardee #:id', ['id' => $awardee->getKey()]);

                $this->log('warning', 'Profile generation: the Wikipedia article could not be loaded.', [
                    'awardee_id' => $awardee->getKey(),
                    'name' => $name,
                    'message' => $exception->getMessage(),
                ]);
            } catch (ProfileIdentityMismatchException $exception) {
                $mismatched[] = $this->describeMismatch($name, $exception->reason);

                $this->log('warning', 'Profile generation: the article does not describe the awardee.', [
                    'awardee_id' => $awardee->getKey(),
                    'name' => $name,
                    'reason' => $exception->reason,
                ]);
            } catch (ProfileGenerationException $exception) {
                $failed[] = filled($name) ? $name : __('awardee #:id', ['id' => $awardee->getKey()]);

                $this->log('warning', 'Profile generation: the biography could not be generated.', [
                    'awardee_id' => $awardee->getKey(),
                    'name' => $name,
                    'message' => $exception->getMessage(),
                ]);
            } catch (Throwable $exception) {
                $failed[] = filled($name) ? $name : __('awardee #:id', ['id' => $awardee->getKey()]);

                $this->log('error', 'Profile generation: an awardee record threw an exception.', [
                    'awardee_id' => $awardee->getKey(),
                    'name' => $name,
                    'exception' => $exception,
                ]);
            }
        }

        $this->log('info', 'Profile generation: job finished.', [
            'requested' => count($this->awardeeIds),
            'loaded' => $awardees->count(),
            'created' => count($created),
            'reused' => count($reused),
            'not_found' => count($notFound),
            'mismatched' => count($mismatched),
            'failed' => count($failed),
        ]);

        $this->notify($created, $reused, $notFound, $mismatched, $failed);
    }

    public function failed(Throwable $exception): void
    {
        $this->log('error', 'Profile generation job failed.', [
            'awardee_ids' => $this->awardeeIds,
            'exception' => $exception,
        ]);
    }

    /**
     * Get the profile the awardee should reuse, if any.
     *
     * A record that already holds a profile reuses it; otherwise the profile of
     * another award record of the same person (the same nominative name) is taken,
     * so a person awarded several times keeps a single profile.
     */
    private function existingProfile(Awardee $awardee): ?Profile
    {
        if ($awardee->profile instanceof Profile) {
            return $awardee->profile;
        }

        $name = $this->nameOf($awardee);

        if ($name === '') {
            return null;
        }

        $column = blank($awardee->full_name_nominative) ? 'full_name' : 'full_name_nominative';

        return Profile::query()
            ->whereHas('awardees', fn (Builder $query): Builder => $query->where('awardees.'.$column, $name))
            ->first();
    }

    private function linkProfile(Awardee $awardee, Profile $profile): void
    {
        if ((int) $awardee->profileLink?->profile_id === (int) $profile->getKey()) {
            return;
        }

        $awardee->profileLink()->updateOrCreate([], [
            'profile_id' => $profile->getKey(),
        ]);

        $awardee->unsetRelation('profile');
        $awardee->unsetRelation('profileLink');
    }

    private function nameOf(Awardee $awardee): string
    {
        return trim((string) ($awardee->full_name_nominative ?: $awardee->full_name));
    }

    /**
     * Get the Wikipedia article title the profile is generated from.
     *
     * An explicitly provided title wins over the name, because a disambiguated
     * article or a record spelled differently on Wikipedia cannot be found by the
     * full name in the nominative case alone.
     */
    private function articleTitleOf(Awardee $awardee, string $name): string
    {
        $title = $this->articleTitles[(int) $awardee->getKey()] ?? $name;

        return trim($title);
    }

    private function describeMismatch(string $name, string $reason): string
    {
        return filled($name) ? $name.' — '.$reason : $reason;
    }

    /**
     * @param  list<string>  $created
     * @param  list<string>  $reused
     * @param  list<string>  $notFound
     * @param  list<string>  $mismatched
     * @param  list<string>  $failed
     */
    private function notify(array $created, array $reused, array $notFound, array $mismatched, array $failed): void
    {
        $user = $this->userId !== null
            ? User::query()->find($this->userId)
            : null;

        if (! $user instanceof User) {
            return;
        }

        $body = implode(' ', array_filter([
            $this->countPart(__('Profiles created: :count', ['count' => count($created)]), $created),
            $this->countPart(__('Existing profiles reused: :count', ['count' => count($reused)]), $reused),
            $this->countPart(__('Wikipedia articles not found: :count', ['count' => count($notFound)]), $notFound),
            $this->countPart(__('Articles not confirmed for awardees: :count', ['count' => count($mismatched)]), $mismatched),
            $this->countPart(__('Profile generation errors: :count', ['count' => count($failed)]), $failed),
        ]));

        $notification = Notification::make()
            ->title(__('Profiles from Wikipedia'))
            ->body($body);

        if ($notFound !== [] || $mismatched !== [] || $failed !== []) {
            $notification->warning();
        } else {
            $notification->success();
        }

        $notification->sendToDatabase($user);
    }

    /**
     * @param  list<string>  $names
     */
    private function countPart(string $title, array $names): string
    {
        if ($names === []) {
            return $title.'.';
        }

        $shown = array_slice($names, 0, self::NOTIFICATION_LIST_LIMIT);
        $rest = count($names) - count($shown);

        $list = implode('; ', $shown);

        if ($rest > 0) {
            $list .= ' '.__('and :count more', ['count' => $rest]);
        }

        return $title.' ('.$list.').';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(string $level, string $message, array $context = []): void
    {
        try {
            Log::channel(WikipediaArticleFetcher::LOG_CHANNEL)->log($level, $message, $context);
        } catch (Throwable) {
            // A missing or unwritable log must not interrupt the job.
        }
    }
}
