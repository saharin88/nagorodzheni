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
     * The column that holds the value the slug is built from.
     */
    public function sourceColumn(): string;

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
     * "heroi-ukrainy", "heroi-ukrainy-2", "heroi-ukrainy-3" and so on.
     *
     * @param  TModel|null  $ignore  the record that keeps its own slug, usually the one being updated
     * @return string the URL segment, never empty and unique within the records of the model
     */
    public function uniqueSlug(string $source, ?Model $ignore = null): string;

    /**
     * Rebuild the stored slug of every record of the model from the source column.
     *
     * The rebuild runs the same policy as uniqueSlug(), so the result does not depend
     * on the slugs the column holds now: the records are walked in the order of their
     * keys, the oldest keeps the base slug and the next ones get the numeric suffixes.
     * A stored slug that already matches its rebuilt value is left untouched, and no
     * timestamps are touched, so a rebuild is a data correction and not an update of
     * the records.
     *
     * A dry run walks the records and reports the changes without writing them.
     *
     * @return array{checked: int, updated: int, samples: list<array{id: int|string, from: string, to: string}>}
     *                                                                                                           "updated" counts the records whose slug differs, and "samples" holds the
     *                                                                                                           first few of those changes for the report
     */
    public function resync(bool $dryRun = false, int $chunkSize = 500): array;
}
