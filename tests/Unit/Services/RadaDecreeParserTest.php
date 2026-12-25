<?php

use App\Contracts\DecreeAwardeeParser;
use App\Contracts\DecreeHtmlFetcher;
use App\Contracts\DecreeMetaParser;
use Tests\TestCase;

uses(TestCase::class);

function fakeRadaDecreeHtml(string $html): void
{
    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchHtml')->andReturn($html);

    app()->instance(DecreeHtmlFetcher::class, $fetcher);
}

it('parses the Rada decree number, date and Hero flag', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1317/98';

    fakeRadaDecreeHtml(decreeFixture('rada_1317_98.html'));

    $parser = app(DecreeMetaParser::class);

    expect($parser->getDecreeNumber($url))->toBe('1317/98')
        ->and($parser->getDecreeDate($url)->toDateString())->toBe('1998-11-26')
        ->and($parser->isHeroDecree($url))->toBeTrue();
});

it('parses the awardee of the 1998 Hero of Ukraine decree', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1317/98';

    fakeRadaDecreeHtml(decreeFixture('rada_1317_98.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(1)
        ->and($awardees[0]['full_name'])->toBe('Патона Бориса Євгеновича')
        ->and($awardees[0]['rank'])->toContain('президента Національної академії наук України')
        ->and($awardees[0]['award'])->toBe('відзнака Президента України «Герой України»')
        ->and($awardees[0]['is_posthumous'])->toBeFalse();
});

it('parses the old columnar list of honorary titles', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1192/95';

    fakeRadaDecreeHtml(decreeFixture('rada_1192_95.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(35)
        ->and($awardees[0]['full_name'])->toBe('Антощенку Володимиру Петровичу')
        ->and($awardees[0]['rank'])->toStartWith('начальникові будівельно-монтажного управління')
        ->and($awardees[0]['award'])->toBe('почесне звання «Заслужений будівельник України» (до 16.03.2000)')
        ->and(collect($awardees)->groupBy('award')->map->count()->all())->toBe([
            'почесне звання «Заслужений будівельник України» (до 16.03.2000)' => 30,
            'почесне звання «Заслужений працівник промисловості України» (до 16.03.2000)' => 2,
            'почесне звання «Заслужений машинобудівник України» (до 16.03.2000)' => 1,
            'почесне звання «Заслужений працівник транспорту України» (до 16.03.2000)' => 2,
        ]);
});

it('reads the honorary title heading split across the lines of the old columnar list', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/732/98';

    fakeRadaDecreeHtml(decreeFixture('rada_732_98.html'));

    $awardees = collect(app(DecreeAwardeeParser::class)->getAwardees($url));

    $smyvina = $awardees->firstWhere('full_name', 'Смивіну Едуарду Юхимовичу');
    $yepishyna = $awardees->firstWhere('full_name', 'Єпішиній Марії Християнівні');

    expect($awardees)->toHaveCount(7)
        ->and($smyvina['rank'])->toBe('старшому кранівникові')
        ->and($smyvina['award'])->toBe('почесне звання «Заслужений працівник транспорту України» (до 16.03.2000)')
        ->and($yepishyna['rank'])->toBe('завідувачу дитячого дошкільного закладу')
        ->and($yepishyna['award'])->toBe('почесне звання «Заслужений працівник народної освіти України» (до 16.03.2000)');
});

it('keeps the rank continuation that names Kyiv from cutting the columnar list short', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/328/98';

    fakeRadaDecreeHtml(<<<'HTML'
        <html>
        <head>
            <title>Про присвоєння почесних звань | № 328/98 від 21.04.1998</title>
            <meta property="og:description" content="Указ Президента України № 328/98 від 21.04.1998" />
        </head>
        <body>
            <a href="https://zakon.rada.gov.ua/go/328/98">Указ</a>
            <div id="article">
                <pre><div>Присвоїти почесні звання:</div></pre>
                <pre><div>           "ЗАСЛУЖЕНИЙ ПРАЦІВНИК СФЕРИ ПОСЛУГ УКРАЇНИ"</div></pre>
                <pre><div>     РУДЕНКУ               - голові правління акціонерного
        Ігорю Іллічу                 товариства "Готель "Театральний",
                                     м. Київ
                   "ЗАСЛУЖЕНИЙ ЮРИСТ УКРАЇНИ"
             ЛАЗАРЕНКУ             - президентові Донецької обласної
        Сергію Жоржийовичу           асоціації юристів
         Президент України                                      Л.КУЧМА
         м. Київ, 21 квітня 1998 року
                  N 328/98</div></pre>
            </div>
        </body>
        </html>
        HTML);

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(2)
        ->and($awardees[0]['full_name'])->toBe('Руденку Ігорю Іллічу')
        ->and($awardees[0]['rank'])->toBe('голові правління акціонерного товариства "Готель "Театральний", м. Київ')
        ->and($awardees[0]['award'])->toBe('почесне звання «Заслужений працівник сфери послуг України» (до 16.03.2000)')
        ->and($awardees[1]['full_name'])->toBe('Лазаренку Сергію Жоржийовичу')
        ->and($awardees[1]['rank'])->toBe('президентові Донецької обласної асоціації юристів')
        ->and($awardees[1]['award'])->toBe('почесне звання «Заслужений юрист України» (до 16.03.2000)');
});

it('parses the old order and medal decree', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1193/2008';

    fakeRadaDecreeHtml(decreeFixture('rada_1193_2008.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(14)
        ->and($awardees[0]['full_name'])->toBe('Новохатського Костянтина Євгеновича')
        ->and($awardees[0]['award'])->toBe('орден «За заслуги» ІІІ ступеня')
        ->and($awardees[array_key_last($awardees)]['award'])->toBe('почесне звання «Заслужений працівник культури України»');
});

it('parses the 1998 mixed award decree and keeps the historical order of Merit', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1421/98';

    fakeRadaDecreeHtml(decreeFixture('rada_1421_98.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(17)
        ->and($awardees[0]['full_name'])->toBe('Орленка Петра Федоровича')
        ->and($awardees[0]['award'])->toBe('відзнака Президента України – орден «За заслуги» ІІІ ступеня');
});

it('parses the 1992 state prize decree', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/637/92';

    fakeRadaDecreeHtml(decreeFixture('rada_637_92.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(16)
        ->and($awardees[0]['full_name'])->toBe('Набоку Юрію Михайловичу')
        ->and($awardees[0]['rank'])->toStartWith('головному архітекторові проектів')
        ->and($awardees[0]['award'])->toBe('Державна премія України по архітектурі');
});

it('parses the newer Hero of Ukraine decree', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/499/2025';

    fakeRadaDecreeHtml(decreeFixture('rada_499_2025.html'));

    expect(app(DecreeMetaParser::class)->getDecreeNumber($url))->toBe('499/2025')
        ->and(app(DecreeMetaParser::class)->isHeroDecree($url))->toBeTrue()
        ->and(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([
            [
                'full_name' => 'Яровому Олегу Вікторовичу',
                'rank' => 'солдату',
                'award' => 'звання Герой України',
                'is_posthumous' => true,
            ],
        ]);
});

it('parses the newer table of awardees', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1010/2025';

    fakeRadaDecreeHtml(decreeFixture('rada_1010_2025.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);
    $last = $awardees[array_key_last($awardees)];

    expect($awardees)->toHaveCount(300)
        ->and($awardees[0]['full_name'])->toBe('Білінчука-Портяка Ореста Васильовича')
        ->and($awardees[0]['rank'])->toBe('молодшого сержанта')
        ->and($awardees[0]['award'])->toBe('відзнака Президента України «Хрест бойових заслуг»')
        ->and($awardees[0]['is_posthumous'])->toBeTrue()
        ->and($last['full_name'])->toBe('Швеця Ігоря Олександровича')
        ->and($last['award'])->toBe('медаль «Захиснику Вітчизни»');
});
