<?php

namespace App\Services;

/**
 * Brings every apostrophe an awardee field may carry to the straight machine apostrophe.
 *
 * The decrees are typed by hand and the site, the parser and the editors spell the
 * apostrophe of a surname or a rank in several forms: the typographic quotation marks
 * ’ and ‘, the modifier letter ʼ, the grave and acute accents, the primes and the
 * fullwidth form. The registry stores one canonical form, so the import writes the
 * ASCII apostrophe (U+0027) that every search, transliteration and export expects.
 */
final class ApostropheNormalizer
{
    /**
     * The apostrophe-like characters replaced with the straight apostrophe.
     *
     * @var list<string>
     */
    private const array APOSTROPHES = [
        "\u{2019}", // ’ right single quotation mark
        "\u{2018}", // ‘ left single quotation mark
        "\u{02BC}", // ʼ modifier letter apostrophe
        "\u{02B9}", // ʹ modifier letter prime
        "\u{02BB}", // ʻ modifier letter turned comma
        "\u{02BD}", // ʽ modifier letter reversed comma
        "\u{2032}", // ′ prime
        "\u{201B}", // ‛ single high-reversed-9 quotation mark
        "\u{0060}", // ` grave accent
        "\u{00B4}", // ´ acute accent
        "\u{FF07}", // ＇ fullwidth apostrophe
    ];

    /**
     * Replace every apostrophe style with the straight machine apostrophe.
     */
    public function normalize(string $value): string
    {
        return str_replace(self::APOSTROPHES, "'", $value);
    }
}
