<?php

namespace App\Services;

use App\Contracts\UkrainianTransliterator as UkrainianTransliteratorContract;

/**
 * Transliteration of Ukrainian into Latin script per постанова Кабінету Міністрів
 * України «Про впорядкування транслітерації українського алфавіту латиницею»
 * № 55 від 27.01.2010.
 *
 * The resolution is the official way the state writes a Ukrainian name in Latin
 * script, so the slugs follow it instead of a letter-by-letter mapping. Three of its
 * rules cannot be expressed as a per-character table:
 *
 *  - the iotated letters (є, ї, й, ю, я) open a word with "y" and continue it with "i",
 *    so "Юрій" is "Yurii" while "Андрію" is "Andriiu";
 *  - the sequence "зг" is transliterated as one unit, so "Згорани" is "Zghorany" and
 *    not "Zhorany";
 *  - the soft sign and the apostrophe are not transliterated at all.
 *
 * The rules live in one place, so every caller transliterates the same value identically.
 */
final class Resolution55Transliterator implements UkrainianTransliteratorContract
{
    /**
     * Letters whose transliteration does not depend on the position in the word.
     *
     * The soft sign is dropped instead of replaced, so its value is an empty string.
     *
     * @var array<string, string>
     */
    private const array LETTERS = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'h', 'ґ' => 'g', 'д' => 'd',
        'е' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'y', 'і' => 'i', 'к' => 'k',
        'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
        'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts',
        'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ь' => '',
    ];

    /**
     * Letters that open a word, where the resolution starts them with "y".
     *
     * @var array<string, string>
     */
    private const array INITIAL_LETTERS = [
        'є' => 'ye', 'ї' => 'yi', 'й' => 'y', 'ю' => 'yu', 'я' => 'ya',
    ];

    /**
     * The same letters inside a word, where the resolution writes "i" instead of "y".
     *
     * @var array<string, string>
     */
    private const array MEDIAL_LETTERS = [
        'є' => 'ie', 'ї' => 'i', 'й' => 'i', 'ю' => 'iu', 'я' => 'ia',
    ];

    /**
     * The apostrophe is not transliterated in any of the styles a name uses.
     *
     * @var list<string>
     */
    private const array APOSTROPHES = ["'", '’', 'ʼ', '`', '‘', '´'];

    public function transliterate(string $value): string
    {
        $characters = preg_split('//u', mb_strtolower($value, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $result = '';
        $isAtWordStart = true;
        $count = count($characters);

        for ($index = 0; $index < $count; $index++) {
            $character = $characters[$index];

            if (in_array($character, self::APOSTROPHES, true)) {
                continue;
            }

            // "Зг" is transliterated as one unit, so that the "г" is not lost and the
            // result reads "zgh" rather than "zh".
            if ($character === 'з' && ($characters[$index + 1] ?? null) === 'г') {
                $result .= 'zgh';
                $index++;
                $isAtWordStart = false;

                continue;
            }

            $initialLetter = self::INITIAL_LETTERS[$character] ?? null;

            if ($initialLetter !== null) {
                $result .= $isAtWordStart ? $initialLetter : self::MEDIAL_LETTERS[$character];
                $isAtWordStart = false;

                continue;
            }

            if (isset(self::LETTERS[$character])) {
                $result .= self::LETTERS[$character];
                $isAtWordStart = false;

                continue;
            }

            // Everything else — a space, a hyphen, a digit or a Latin letter — is kept,
            // and only a letter or a digit keeps the word going.
            $result .= $character;
            $isAtWordStart = preg_match('/^[\p{L}\p{N}]$/u', $character) !== 1;
        }

        return $result;
    }
}
