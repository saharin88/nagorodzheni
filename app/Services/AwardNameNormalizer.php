<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Brings the wording of an award name to the canonical form the registry stores.
 *
 * The decrees name an order, a medal or a badge in the instrumental case, the site
 * mistypes Latin lookalikes for Cyrillic letters and writes the Roman numerals of the
 * degrees in Latin, while the registry keeps every award in the nominative case, with
 * the Cyrillic numerals and the guillemets around the quoted part of the title.
 *
 * The import matches an award by the comparison key, so the same award written in any
 * of these ways still resolves to the record the registry already holds.
 */
final class AwardNameNormalizer
{
    /**
     * The Latin letters the site writes in place of the Cyrillic lookalikes.
     *
     * Only a word that already carries a Cyrillic letter is rewritten, so a genuine
     * Latin word or a Roman numeral is left for the numeral normalizer.
     *
     * @var array<string, string>
     */
    private const array LATIN_LOOKALIKES = [
        'A' => 'А', 'B' => 'В', 'C' => 'С', 'E' => 'Е', 'H' => 'Н', 'I' => 'І',
        'K' => 'К', 'M' => 'М', 'O' => 'О', 'P' => 'Р', 'T' => 'Т', 'X' => 'Х',
        'Y' => 'У',
        'a' => 'а', 'c' => 'с', 'e' => 'е', 'i' => 'і', 'k' => 'к', 'm' => 'м',
        'o' => 'о', 'p' => 'р', 't' => 'т', 'x' => 'х', 'y' => 'у',
    ];

    /**
     * The instrumental words the decrees open or continue an award with.
     *
     * The longer phrase goes first, so "ювілейною медаллю" is not turned into
     * "ювілейною медаль" before the medal itself is brought to the nominative case.
     *
     * @var array<string, string>
     */
    private const array INSTRUMENTAL_WORDS = [
        'ювілейною медаллю' => 'ювілейна медаль',
        'орденом' => 'орден',
        'ордена' => 'орден',
        'медаллю' => 'медаль',
        'медалью' => 'медаль',
        'відзнакою' => 'відзнака',
        'хрестом' => 'Хрест',
        'званням' => 'звання',
    ];

    /**
     * The Cyrillic letters the site mistypes in place of the Roman numerals of a degree.
     *
     * The letters "П" and "Ш" look like two and three "І" letters, while "У" looks
     * like "V", as in "орденом княгині Ольги ІП ступеня".
     *
     * @var array<string, string>
     */
    private const array NUMERAL_LOOKALIKES = [
        'П' => 'ІІ',
        'Ш' => 'ІІІ',
        'У' => 'V',
    ];

    /**
     * The degrees a state award is conferred with, as the registry spells them.
     *
     * @var list<string>
     */
    private const array DEGREES = ['І', 'ІІ', 'ІІІ', 'ІV', 'V', 'VІ', 'VІІ', 'VІІІ', 'ІX', 'X'];

    /**
     * The award names the decrees write in a shorter or a mistyped form.
     *
     * The keys are the normalized names the decrees give and the values are the names
     * the registry stores, so a decree that names an award in any of these forms still
     * resolves to the record the registry already holds.
     *
     * @var array<string, string>
     */
    private const array AWARD_ALIASES = [
        'медаль за працю і звитягу' => 'відзнака Президента України – медаль «За працю і звитягу»',
        'медаль за працю та звитягу' => 'відзнака Президента України – медаль «За працю і звитягу»',
        'медаль за військову службу україни' => 'медаль «За військову службу Україні»',
        'медаль за військову службу украіні' => 'медаль «За військову службу Україні»',
        'відзнака президента україни іменна вогнепальна зброя' => 'відзнака «Іменна вогнепальна зброя»',
        'медаль а військову службу україні' => 'медаль «За військову службу Україні»',
    ];

    /**
     * Bring an award name to the canonical form stored in the registry.
     */
    public function normalize(string $name): string
    {
        $name = str_replace(["\u{200B}", "\u{00A0}"], ['', ' '], $name);
        $name = Str::squish($name);
        $name = (string) preg_replace('/\s*\(посмертно\)\s*$/u', '', $name);
        $name = $this->normalizeQuotes($name);
        $name = $this->normalizeLookalikes($name);
        $name = (string) preg_replace('/\bстепени\b/ui', 'ступеня', $name);
        $name = $this->normalizeDegreeNumerals($name);
        $name = (string) preg_replace('/\s+[—–−-]\s+/u', ' – ', $name);
        $name = $this->toNominative($name);
        $name = $this->repairTitle($name);
        $name = self::AWARD_ALIASES[$this->aliasKey($name)] ?? $name;

        return trim(Str::squish($name), " \t\n\r\0\x0B:;,.<>");
    }

    /**
     * Build the canonical name of an honorary title award.
     *
     * The honorary titles the decrees conferred before the Law of Ukraine "On State
     * Awards of Ukraine" took effect are separate awards rather than the titles the
     * law lists, so their names carry the date the law was adopted.
     */
    public function honoraryTitle(string $title, bool $isBeforeStateAwardsLaw = false): string
    {
        $title = trim(Str::squish($title), " \t\n\r\0\x0B:;,.");
        $suffix = $isBeforeStateAwardsLaw ? ' (до 16.03.2000)' : '';

        return 'почесне звання «'.$title.'»'.$suffix;
    }

    /**
     * Build the key two spellings of the same award share.
     *
     * The key ignores the case, the quotation marks, the apostrophe style and the
     * difference between the Latin and Cyrillic forms of the Roman numerals, so an
     * award already stored in any of those spellings is still found.
     */
    public function comparisonKey(string $name): string
    {
        return strtr($this->aliasKey($this->normalize($name)), ['і' => 'i']);
    }

    /**
     * Build the lowercase form of a normalized name the aliases and the comparison key
     * are looked up by.
     */
    private function aliasKey(string $normalized): string
    {
        $key = mb_strtolower($normalized, 'UTF-8');
        $key = str_replace(
            ['’', 'ʼ', '`', '‘', '"', '“', '”', '„', '‟', "'", "\u{00AB}", "\u{00BB}"],
            '',
            $key,
        );
        $key = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $key);

        return trim(Str::squish($key));
    }

    /**
     * Wrap the quoted part of an award name in the guillemets the registry uses.
     */
    private function normalizeQuotes(string $name): string
    {
        $isOpening = true;

        return (string) preg_replace_callback(
            '/[«»“”„‟"″]/u',
            function () use (&$isOpening): string {
                $quote = $isOpening ? '«' : '»';
                $isOpening = ! $isOpening;

                return $quote;
            },
            $name,
        );
    }

    /**
     * Fix the Latin lookalikes and bring the Roman numerals to the Cyrillic form.
     */
    private function normalizeLookalikes(string $name): string
    {
        return (string) preg_replace_callback(
            '/\S+/u',
            function (array $matches): string {
                $token = $matches[0];
                if (
                    preg_match('/^[IVXivxІ]+$/u', $token) === 1
                    && preg_match('/[IVXiІvx]/u', $token) === 1
                ) {
                    return $this->normalizeRomanNumeral($token);
                }
                if (preg_match('/\p{Cyrillic}/u', $token) !== 1) {
                    return $token;
                }

                return strtr($token, self::LATIN_LOOKALIKES);
            },
            $name,
        );
    }

    /**
     * Spell a Roman numeral with the Cyrillic letter the registry uses for "I".
     */
    private function normalizeRomanNumeral(string $token): string
    {
        $token = mb_strtoupper($token);

        return strtr($token, ['I' => 'І']);
    }

    /**
     * Bring the Roman numerals of a degree to the form the registry stores.
     *
     * The site types the Cyrillic letters that look like the numerals, as in
     * "орденом княгині Ольги ІП ступеня" or "орденом князя Ярослава Мудрого У
     * ступеня", and writes the Latin "I" in place of the Cyrillic one.
     */
    private function normalizeDegreeNumerals(string $name): string
    {
        return (string) preg_replace_callback(
            '/(?<![\p{L}\p{N}])(?<numeral>[IVXІіУШП]{1,4})\s+(?<degree>ступен(?:я|ів))(?!\p{L})/u',
            function (array $matches): string {
                $numeral = $this->restoreDegree($matches['numeral']);

                return $numeral === null ? $matches[0] : $numeral.' '.$matches['degree'];
            },
            $name,
        );
    }

    /**
     * Read the numeral of a degree as the registry spells it, or null when the text
     * is not a numeral at all.
     */
    private function restoreDegree(string $numeral): ?string
    {
        $numeral = mb_strtoupper($numeral, 'UTF-8');
        $numeral = strtr($numeral, ['I' => 'І'] + self::NUMERAL_LOOKALIKES);

        return in_array($numeral, self::DEGREES, true) ? $numeral : null;
    }

    /**
     * Fix the typos and the missing words of the award title the decrees contain.
     */
    private function repairTitle(string $name): string
    {
        // The old decrees confer the Hero of Ukraine as a presidential distinction, with
        // the order of the State or the Golden Star handed over along with it.
        $name = (string) preg_replace(
            '/^відзнака\s+Президента\s+України\s*[–—-]?\s*[«"]?Геро[яй]\s+України[»"]?(?:\s+з\s+.*)?$/iu',
            'відзнака Президента України «Герой України»',
            $name,
        );

        // The old decrees sometimes name the order of Merit or Courage without the word "орден".
        $name = (string) preg_replace(
            '/^відзнака\s+Президента\s+України\s*[–—-]?\s*«(?<title>За\s+заслуги|За\s+мужність)»\s+(?<degree>'.implode('|', self::DEGREES).')\s+ступеня$/iu',
            'відзнака Президента України – орден «$1» $2 ступеня',
            $name,
        );

        // The site glues the type word to the following word, as in "медальЗа військову службу".
        $name = (string) preg_replace('/^(орден|медаль|відзнака)(?=[А-ЯІЇЄҐ«])/u', '$1 ', $name);

        // The site glues the numeral to the preceding word, as in "орден За мужністьІІІ ступеня".
        $name = (string) preg_replace('/(?<=[\p{Ll}»])(?=(?:[IVXІ]{1,3})\s+ступеня)/u', ' ', $name);

        // The site types the Cyrillic letter at the start of "За", as in "3а заслуги".
        $name = (string) preg_replace('/(?<![\p{L}\p{N}])3а(?![\p{L}\p{N}])/u', 'За', $name);

        // An order the decree names without the word "орден", as in "«За мужність» ІІІ ступеня".
        $name = (string) preg_replace(
            '/^«(?<title>[^»]+)»\s+(?<degree>'.implode('|', self::DEGREES).')\s+ступеня$/u',
            'орден «$1» $2 ступеня',
            $name,
        );

        // The order of Prince Yaroslav the Wise is written without his title sometimes.
        $name = (string) preg_replace(
            '/^орден\s+(?!князя\s)Ярослава Мудрого(?!\p{L})/u',
            'орден князя Ярослава Мудрого',
            $name,
        );
        // The old decrees add the title "князя" to the order of Danylo Halytskyi.
        $name = (string) preg_replace(
            '/^орден\s+князя\s+Данила Галицького(?!\p{L})/u',
            'орден Данила Галицького',
            $name,
        );

        return $name;
    }

    /**
     * Bring the award type word from the instrumental case to the nominative case.
     */
    private function toNominative(string $name): string
    {
        foreach (self::INSTRUMENTAL_WORDS as $instrumental => $nominative) {
            $name = (string) preg_replace(
                '/(?<![\p{L}])'.preg_quote($instrumental, '/').'(?![\p{L}])/iu',
                $nominative,
                $name,
            );
        }

        return $name;
    }
}
