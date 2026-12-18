<?php

use App\Services\ApostropheNormalizer;
use Tests\TestCase;

uses(TestCase::class);

it('replaces every apostrophe style with the straight apostrophe', function (string $value, string $expected) {
    expect(app(ApostropheNormalizer::class)->normalize($value))->toBe($expected);
})->with([
    'straight apostrophe' => ["'", "'"],
    'right single quotation mark' => ["\u{2019}", "'"],
    'left single quotation mark' => ["\u{2018}", "'"],
    'modifier letter apostrophe' => ["\u{02BC}", "'"],
    'modifier letter prime' => ["\u{02B9}", "'"],
    'modifier letter turned comma' => ["\u{02BB}", "'"],
    'modifier letter reversed comma' => ["\u{02BD}", "'"],
    'prime' => ["\u{2032}", "'"],
    'single high-reversed-9 quotation mark' => ["\u{201B}", "'"],
    'grave accent' => ["\u{0060}", "'"],
    'acute accent' => ["\u{00B4}", "'"],
    'fullwidth apostrophe' => ["\u{FF07}", "'"],
]);

it('replaces every apostrophe of a name and a rank without touching the rest of the text', function () {
    $name = "ЛУК\u{2019}ЯНЕНКА Олександра \u{02BC}Володимировича\u{00B4}";
    $rank = "директора ТОВ \u{2018}Слов\u{02B9}янські \u{0060}двори\u{FF07}\u{00BB}";

    $normalizer = app(ApostropheNormalizer::class);

    expect($normalizer->normalize($name))->toBe("ЛУК'ЯНЕНКА Олександра 'Володимировича'")
        ->and($normalizer->normalize($rank))->toBe("директора ТОВ 'Слов'янські 'двори'»");
});
