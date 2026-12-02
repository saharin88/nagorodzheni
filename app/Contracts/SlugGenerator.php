<?php

namespace App\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Builds the URL segment an Eloquent record is addressed by.
 *
 * Entities that get a slug column differ only in the model that must keep the value
 * unique, the column it lives in and the fallback for a source without transliterable
 * characters. That is why the contract is generic: the shared policy lives once in
 * AbstractSlugGenerator, and every entity supplies only its own configuration.
 *
 * @template TModel of Model
 */
interface SlugGenerator
{
    /**
     * The slug used when the source value has no transliterable characters at all.
     */
    public const string DEFAULT_FALLBACK = 'slug';

    /**
     * Build the URL segment for the given source value.
     *
     * The result is not checked against the stored records: the same source always
     * produces the same slug.
     *
     * @return string the URL segment, never empty
     */
    public function slugify(string $source): string;

    /**
     * Build the URL segment for the given source value that no other record uses yet.
     *
     * A numeric suffix is appended when the transliterated value is taken:
     * "heroy-ukrayiny", "heroy-ukrayiny-2", "heroy-ukrayiny-3" and so on.
     *
     * @param  TModel|null  $ignore  the record that keeps its own slug, usually the one being updated
     * @return string the URL segment, never empty and unique within the records of the model
     */
    public function uniqueSlug(string $source, ?Model $ignore = null): string;
}
