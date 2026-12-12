<?php

namespace App\Services;

use App\Contracts\SlugGenerator as SlugGeneratorContract;
use App\Contracts\UkrainianTransliterator;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared slug policy for the Eloquent models that keep a slug column.
 *
 * The policy — the transliteration, the fallback, the length limit and the way a taken
 * slug is made unique — is implemented once here. An entity supplies only the parts that
 * actually differ, which keeps a new slug column a few lines of configuration instead of
 * a copy of this algorithm.
 *
 * Every slug is transliterated with the same transliterator, so a name and an award
 * name written under the same resolution never disagree about how a letter is spelled.
 *
 * @implements SlugGeneratorContract<Model>
 */
abstract class AbstractSlugGenerator implements SlugGeneratorContract
{
    /**
     * The slug column holds 255 characters; the reserve keeps room for a numeric suffix.
     */
    private const int DEFAULT_MAX_LENGTH = 200;

    /**
     * How many changes a rebuild reports, so that a long list does not flood the output.
     */
    private const int RESYNC_SAMPLE_LIMIT = 10;

    /**
     * The prefix of the value a rebuilt record holds while its new slug is written.
     *
     * No slug starts with it: Str::slug() turns the underscores into separators, so a
     * transliterated value can never produce this shape.
     */
    private const string RESYNC_PLACEHOLDER = '__slug-resync-';

    /**
     * The transliteration is fixed: the slugs are stored, so the result for the same
     * source value must not change between releases or locales.
     */
    public function __construct(
        private readonly UkrainianTransliterator $transliterator,
    ) {}

    /**
     * The model whose records must keep the slug unique.
     *
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

    /**
     * The column that holds the value the slug is built from.
     */
    abstract public function sourceColumn(): string;

    /**
     * The column that stores the slug.
     */
    protected function column(): string
    {
        return 'slug';
    }

    /**
     * The slug for a source value without transliterable characters.
     */
    protected function fallback(): string
    {
        return self::DEFAULT_FALLBACK;
    }

    /**
     * The longest slug, so that a numeric suffix still fits the column.
     *
     * The limit is applied to the transliterated value: the Latin spelling is longer
     * than the Cyrillic original for most letters.
     */
    protected function maxLength(): int
    {
        return self::DEFAULT_MAX_LENGTH;
    }

    public function slugify(string $source): string
    {
        // The transliteration leaves digits, Latin letters and punctuation in place, and
        // Str::slug() then reduces the result to the characters a URL segment may hold.
        $slug = Str::slug($this->transliterator->transliterate($source), '-');
        $slug = rtrim(Str::substr($slug, 0, $this->maxLength()), '-');

        return $slug === '' ? $this->fallback() : $slug;
    }

    public function uniqueSlug(string $source, ?Model $ignore = null): string
    {
        $base = $this->slugify($source);
        $ignoreKey = $ignore?->getKey();

        // Every value that could collide starts with the base slug, so a single query
        // returns all the candidates instead of one query per suffix. A dash is not a
        // LIKE wildcard, and the slug holds no other special character.
        $takenSlugs = $this->modelClass()::query()
            ->when($ignoreKey !== null, fn (Builder $query): Builder => $query->whereKeyNot($ignoreKey))
            ->where($this->column(), 'like', $base.'%')
            ->pluck($this->column());

        return $this->withSuffix($base, static fn (string $candidate): bool => $takenSlugs->contains($candidate));
    }

    public function resync(bool $dryRun = false, int $chunkSize = 500): array
    {
        $model = new ($this->modelClass())();
        $connection = DB::connection($model->getConnectionName());
        $table = $model->getTable();
        $keyName = $model->getKeyName();

        /** @var array<string, true> $taken */
        $taken = [];

        /** @var array<int|string, string> $targets */
        $targets = [];

        /** @var list<array{id: int|string, from: string, to: string}> $samples */
        $samples = [];

        $checked = 0;

        // The records are walked in the order of their keys, so a rebuild of the same
        // table always hands the base slug to the same record and the suffixes to the
        // next ones. All the targets are computed before the first write, because a new
        // slug may still be held by a record that has not been visited yet.
        $connection->table($table)
            ->select([$keyName, $this->column(), $this->sourceColumn()])
            ->chunkById($chunkSize, function (Collection $records) use (&$taken, &$targets, &$samples, &$checked, $keyName): void {
                foreach ($records as $record) {
                    $checked++;

                    $slug = $this->withSuffix(
                        $this->slugify((string) $record->{$this->sourceColumn()}),
                        static fn (string $candidate): bool => isset($taken[$candidate]),
                    );

                    $taken[$slug] = true;
                    $current = (string) $record->{$this->column()};

                    if ($current === $slug) {
                        continue;
                    }

                    $id = $record->{$keyName};
                    $targets[$id] = $slug;

                    if (count($samples) < self::RESYNC_SAMPLE_LIMIT) {
                        $samples[] = ['id' => $id, 'from' => $current, 'to' => $slug];
                    }
                }
            }, $keyName);

        $updated = count($targets);

        if ($updated === 0 || $dryRun) {
            return ['checked' => $checked, 'updated' => $updated, 'samples' => $samples];
        }

        $connection->transaction(function () use ($connection, $targets, $table, $keyName): void {
            // The values are parked first: a rebuilt slug may be held by another record
            // until that record is updated, and the column is unique.
            foreach ($targets as $id => $slug) {
                $connection->table($table)
                    ->where($keyName, $id)
                    ->update([$this->column() => self::RESYNC_PLACEHOLDER.$id]);
            }

            foreach ($targets as $id => $slug) {
                $connection->table($table)
                    ->where($keyName, $id)
                    ->update([$this->column() => $slug]);
            }
        });

        return ['checked' => $checked, 'updated' => $updated, 'samples' => $samples];
    }

    /**
     * Build the first free slug of the base: the base itself, then "-2", "-3" and so on.
     *
     * @param  Closure(string): bool  $isTaken
     */
    private function withSuffix(string $base, Closure $isTaken): string
    {
        if (! $isTaken($base)) {
            return $base;
        }

        $suffix = 2;

        while ($isTaken("{$base}-{$suffix}")) {
            $suffix++;
        }

        return "{$base}-{$suffix}";
    }
}
