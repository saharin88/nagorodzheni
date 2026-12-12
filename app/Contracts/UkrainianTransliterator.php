<?php

namespace App\Contracts;

use App\Services\Dstu9112Transliterator;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

/**
 * Transliteration of Ukrainian into Latin script.
 *
 * The standard is fixed once and shared: a slug, a file name or any other value
 * that has to leave the Cyrillic script transliterates the same way everywhere.
 */
#[Bind(Dstu9112Transliterator::class)]
#[Singleton]
interface UkrainianTransliterator
{
    /**
     * Transliterate the given value into Latin script.
     *
     * The input may be in any case: the result is lowercased. Punctuation, digits
     * and Latin letters are kept as they are, so a caller can build a URL segment
     * from the result without losing the parts it needs.
     */
    public function transliterate(string $value): string;
}
