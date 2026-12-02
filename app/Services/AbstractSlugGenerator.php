<?php

namespace App\Services;

use App\Contracts\SlugGenerator as SlugGeneratorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Shared slug policy for the Eloquent models that keep a slug column.
 *
 * The policy — the transliteration, the fallback, the length limit and the way a taken
 * slug is made unique — is implemented once here. An entity supplies only the parts that
 * actually differ, which keeps a new slug column a few lines of configuration instead of
 * a copy of this algorithm.
 *
 * @implements SlugGeneratorContract<Model>
 */
abstract class AbstractSlugGenerator implements SlugGeneratorContract
{
    /**
     * The transliteration is fixed: the slugs are stored, so the result for the same
     * source value must not change between releases or locales.
     */
    private const string LANGUAGE = 'uk';

    /**
     * The slug column holds 255 characters; the reserve keeps room for a numeric suffix.
     */
    private const int DEFAULT_MAX_LENGTH = 200;

    /**
     * The model whose records must keep the slug unique.
     *
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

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
     */
    protected function maxLength(): int
    {
        return self::DEFAULT_MAX_LENGTH;
    }

    public function slugify(string $source): string
    {
        $slug = rtrim(Str::substr(Str::slug($source, '-', self::LANGUAGE), 0, $this->maxLength()), '-');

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

        if (! $takenSlugs->contains($base)) {
            return $base;
        }

        $suffix = 2;

        while ($takenSlugs->contains("{$base}-{$suffix}")) {
            $suffix++;
        }

        return "{$base}-{$suffix}";
    }
}
