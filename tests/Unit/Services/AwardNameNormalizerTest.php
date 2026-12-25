<?php

use App\Services\AwardNameNormalizer;
use Tests\TestCase;

uses(TestCase::class);
it('brings an award name to the nominative case with guillemets', function (string $raw, string $expected) {
    expect(app(AwardNameNormalizer::class)->normalize($raw))->toBe($expected);
})->with([
    'order' => ['орденом «За мужність» ІІІ ступеня', 'орден «За мужність» ІІІ ступеня'],
    'quoted order' => ['орденом “За мужність” І ступеня', 'орден «За мужність» І ступеня'],
    'order without quotes' => ['орденом За мужність ІІ ступеня', 'орден За мужність ІІ ступеня'],
    'medal' => ['медаллю «За врятоване життя»', 'медаль «За врятоване життя»'],
    'badge' => ['відзнакою Президента України «Хрест бойових заслуг»', 'відзнака Президента України «Хрест бойових заслуг»'],
    'anniversary medal' => ['відзнакою Президента України – ювілейною медаллю «20 років незалежності України»', 'відзнака Президента України – ювілейна медаль «20 років незалежності України»'],
    'latin numerals' => ['орденом Богдана Хмельницького III ступеня', 'орден Богдана Хмельницького ІІІ ступеня'],
    'lowercase numerals' => ['орденом князя Ярослава Мудрого iv ступеня', 'орден князя Ярослава Мудрого ІV ступеня'],
    'latin lookalikes' => ['відзнакою Президента України “Золоте cepцe”', 'відзнака Президента України «Золоте серце»'],
    'state prize' => ['Національна премія України імені Тараса Шевченка', 'Національна премія України імені Тараса Шевченка'],
    'hero of Ukraine' => ['звання Герой України', 'звання Герой України'],
    'cyrillic digit lookalike' => ['орденом 3а заслуги III ступеня', 'орден За заслуги ІІІ ступеня'],
    'degree lookalike У' => ['орденом князя Ярослава Мудрого У ступеня', 'орден князя Ярослава Мудрого V ступеня'],
    'degree lookalike ПІ' => ['орденом Богдана Хмельницького ПІ ступеня', 'орден Богдана Хмельницького ІІІ ступеня'],
    'degree lookalike Ш' => ['орденом За мужність Ш ступеня', 'орден За мужність ІІІ ступеня'],
    'degree lookalike ІП' => ['орденом княгині Ольги ІП ступеня', 'орден княгині Ольги ІІІ ступеня'],
    'order without its name' => ['«За мужність» ІІІ ступеня', 'орден «За мужність» ІІІ ступеня'],
    'order without the title of the prince' => ['орден Ярослава Мудрого ІV ступеня', 'орден князя Ярослава Мудрого ІV ступеня'],
    'medal of the President' => ['медаллю За працю і звитягу', 'відзнака Президента України – медаль «За працю і звитягу»'],
    'medal of the President mistyped' => ['медаллю За працю та звитягу', 'відзнака Президента України – медаль «За працю і звитягу»'],
    'named firearm' => ['відзнакою Президента України “Іменна вогнепальна зброя”', 'відзнака «Іменна вогнепальна зброя»'],
    'medal of service mistyped' => ['медаллю За військову службу Украіні', 'медаль «За військову службу Україні»'],
    'glued award type word' => ['медальЗа бездоганну службу ІІІ ступеня', 'медаль За бездоганну службу ІІІ ступеня'],
    'glued numeral' => ['орденом За мужністьІІІ ступеня', 'орден За мужність ІІІ ступеня'],
    'posthumous marker in award name' => ['орденом За мужність ІІІ ступеня (посмертно)', 'орден За мужність ІІІ ступеня'],
    'medal of service mistyped with а' => ['медалью а військову службу Україні', 'медаль «За військову службу Україні»'],
    'historical order of Bohdan Khmelnytsky' => ['відзнакою Президента України "Орден Богдана Хмельницького" III ступеня', 'відзнака Президента України «Орден Богдана Хмельницького» ІІІ ступеня'],
    'historical order of Prince Yaroslav the Wise' => ['відзнакою Президента України "Орден князя Ярослава Мудрого" V ступеня', 'відзнака Президента України «Орден князя Ярослава Мудрого» V ступеня'],
    'historical order of Merit' => ['відзнакою Президента України - орденом "За заслуги" III ступеня', 'відзнака Президента України – орден «За заслуги» ІІІ ступеня'],
    'historical order of Merit without the order word' => ['відзнакою Президента України "За заслуги" III ступеня', 'відзнака Президента України – орден «За заслуги» ІІІ ступеня'],
    'historical order of Courage' => ['відзнакою Президента України - орденом "За мужність" III ступеня', 'відзнака Президента України – орден «За мужність» ІІІ ступеня'],
    'historical Hero of Ukraine with the order of the State' => ['відзнакою Президента України "Герой України" з врученням ордена Держави', 'відзнака Президента України «Герой України»'],
    'historical Hero of Ukraine with the Golden Star' => ['відзнакою Президента України "Герой України" з врученням ордена "Золота Зірка"', 'відзнака Президента України «Герой України»'],
    'historical Hero of Ukraine with the order awarded' => ['відзнакою Президента України "Герой України" з удостоєнням ордена Держави', 'відзнака Президента України «Герой України»'],
]);
it('builds the canonical name of an honorary title award', function () {
    $normalizer = app(AwardNameNormalizer::class);

    expect($normalizer->honoraryTitle('Заслужений лікар України'))
        ->toBe('почесне звання «Заслужений лікар України»')
        ->and($normalizer->honoraryTitle('Заслужений працівник транспорту України', true))
        ->toBe('почесне звання «Заслужений працівник транспорту України» (до 16.03.2000)');
});
it('builds the same comparison key for every spelling of an award', function () {
    $normalizer = app(AwardNameNormalizer::class);
    $canonical = $normalizer->comparisonKey('орден «За мужність» ІІІ ступеня');
    expect($normalizer->comparisonKey('орденом “За мужність” III ступеня'))->toBe($canonical)
        ->and($normalizer->comparisonKey('орден За мужність ІІІ ступеня'))->toBe($canonical)
        ->and($normalizer->comparisonKey('ОРДЕН «ЗА МУЖНІСТЬ» ІІІ СТУПЕНЯ'))->toBe($canonical)
        ->and($normalizer->comparisonKey('орден «За заслуги» ІІІ ступеня'))->not->toBe($canonical);
});
it('builds the same comparison key for an honorary title regardless of the quote style', function () {
    $normalizer = app(AwardNameNormalizer::class);
    $canonical = $normalizer->comparisonKey('почесне звання «Заслужений лікар України»');
    expect($normalizer->comparisonKey('почесне звання Заслужений лікар України'))->toBe($canonical)
        ->and($normalizer->comparisonKey('ПОЧЕСНЕ ЗВАННЯ «ЗАСЛУЖЕНИЙ ЛІКАР УКРАЇНИ»'))->toBe($canonical);
});

it('keeps the historical award key distinct from the modern award key', function (string $historical, string $modern) {
    $normalizer = app(AwardNameNormalizer::class);

    expect($normalizer->comparisonKey($historical))->not->toBe($normalizer->comparisonKey($modern));
})->with([
    'order of Bohdan Khmelnytsky' => ['відзнака Президента України «Орден Богдана Хмельницького» ІІІ ступеня', 'орден Богдана Хмельницького ІІІ ступеня'],
    'order of Prince Yaroslav the Wise' => ['відзнака Президента України «Орден князя Ярослава Мудрого» V ступеня', 'орден князя Ярослава Мудрого V ступеня'],
    'order of Merit' => ['відзнака Президента України – орден «За заслуги» ІІІ ступеня', 'орден «За заслуги» ІІІ ступеня'],
    'order of Courage' => ['відзнака Президента України – орден «За мужність» ІІІ ступеня', 'орден «За мужність» ІІІ ступеня'],
    'Hero of Ukraine' => ['відзнака Президента України «Герой України»', 'звання Герой України'],
]);

it('resolves the decree wording to the award the registry stores', function (string $decree, string $stored) {
    $normalizer = app(AwardNameNormalizer::class);

    expect($normalizer->comparisonKey($decree))->toBe($normalizer->comparisonKey($stored));
})->with([
    'medal of the President' => ['медаллю За працю і звитягу', 'відзнака Президента України – медаль «За працю і звитягу»'],
    'order with a mistyped digit' => ['орденом 3а заслуги ІІІ ступеня', 'орден «За заслуги» ІІІ ступеня'],
    'order with a mistyped numeral' => ['орденом княгині Ольги ІП ступеня', 'орден княгині Ольги ІІІ ступеня'],
    'order without its name' => ['«За мужність» ІІІ ступеня', 'орден «За мужність» ІІІ ступеня'],
    'historical order of Merit' => ['відзнакою Президента України - орденом "За заслуги" III ступеня', 'відзнака Президента України – орден «За заслуги» III ступеня'],
    'historical order of Courage' => ['відзнакою Президента України - орденом "За мужність" III ступеня', 'відзнака Президента України – орден «За мужність» III ступеня'],
    'historical order of Bohdan Khmelnytsky' => ['відзнакою Президента України "Орден Богдана Хмельницького" III ступеня', 'відзнака Президента України «Орден Богдана Хмельницького» III ступеня'],
    'historical Hero of Ukraine' => ['відзнакою Президента України "Герой України" з врученням ордена Держави', 'відзнака Президента України «Герой України»'],
]);
