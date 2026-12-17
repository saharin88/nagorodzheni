<?php

use App\Contracts\DecreeAmendmentParser;
use App\Contracts\DecreeAwardeeParser;
use App\Contracts\DecreeHtmlFetcher;
use App\Contracts\DecreeMetaParser;
use App\Exceptions\DecreeParseException;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Serve the given decree page through the fetcher contract, so that the parser
 * tests never touch the network or the disk cache of CachedPresidentDecreeFetcher.
 */
function fakeDecreeHtml(string $html): void
{
    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchHtml')->andReturn($html);

    app()->instance(DecreeHtmlFetcher::class, $fetcher);
}

/**
 * Replace every match of the pattern in the given decree fixture.
 */
function decreeFixtureWithout(string $fileName, string $pattern, string $replacement): string
{
    $html = preg_replace($pattern, $replacement, decreeFixture($fileName));

    expect($html)->not->toBeNull();

    return $html;
}

/**
 * Serve a decree about the prizes of the President for young scientists as a state prize decree.
 *
 * Those decrees are not about state awards, so the parser rejects them, while the body of
 * their pages carries the prize structures the parser has to read, so the prize tests use
 * them under the description of a state prize.
 */
function statePrizeFixture(string $fileName, string $youngScientistsDescription): string
{
    return str_replace(
        $youngScientistsDescription,
        'Про присудження Державної премії України в галузі науки і техніки',
        decreeFixture($fileName),
    );
}

it('parses the decree number and date from the decree page', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixture('875_2026.html'));

    $parser = app(DecreeMetaParser::class);

    expect($parser->getDecreeNumber($url))->toBe('875/2026')
        ->and($parser->getDecreeDate($url))->toBeInstanceOf(CarbonImmutable::class)
        ->and($parser->getDecreeDate($url)->toDateString())->toBe('2026-09-04');
});

it('parses the meta of the decree whose rank is separated by a hyphen', function () {
    $url = decreeUrl('3712021-39725');

    fakeDecreeHtml(decreeFixture('371_2021.html'));

    $parser = app(DecreeMetaParser::class);

    expect($parser->getDecreeNumber($url))->toBe('371/2021')
        ->and($parser->getDecreeDate($url)->toDateString())->toBe('2021-08-18');
});

it('parses the decree whose description leaves the quotes unescaped', function () {
    $url = decreeUrl('10842026-62301');

    fakeDecreeHtml(decreeFixture('1084_2026.html'));

    $metaParser = app(DecreeMetaParser::class);

    expect($metaParser->getDecreeNumber($url))->toBe('1084/2026')
        ->and($metaParser->getDecreeDate($url)->toDateString())->toBe('2026-11-02')
        ->and($metaParser->isHeroDecree($url))->toBeFalse();

    expect(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([[
        'full_name' => 'Бекмана Марка',
        'rank' => 'Спеціального старшого радника Першої леді Сполучених Штатів Америки',
        'award' => 'відзнака Президента України «Золоте серце»',
        'is_posthumous' => false,
    ]]);
});

it('tells the decree that confers the Hero of Ukraine title from the other award decrees', function () {
    $fixtures = [
        decreeUrl('2642022-42217') => '264_2022.html',
        decreeUrl('2942022-42389') => '294_2022.html',
        decreeUrl('5662022-45967') => '566_2022.html',
        decreeUrl('6782026-61056') => '678_2026.html',
        decreeUrl('7762026-61121') => '776_2026.html',
        decreeUrl('3712021-39725') => '371_2021.html',
        decreeUrl('8752026-61465') => '875_2026.html',
    ];

    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchHtml')
        ->andReturnUsing(fn (string $url): string => decreeFixture($fixtures[$url]));

    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    $parser = app(DecreeMetaParser::class);

    expect($parser->isHeroDecree(decreeUrl('2642022-42217')))->toBeTrue()
        ->and($parser->isHeroDecree(decreeUrl('2942022-42389')))->toBeTrue()
        ->and($parser->isHeroDecree(decreeUrl('5662022-45967')))->toBeTrue()
        ->and($parser->isHeroDecree(decreeUrl('6782026-61056')))->toBeTrue()
        ->and($parser->isHeroDecree(decreeUrl('7762026-61121')))->toBeTrue()
        ->and($parser->isHeroDecree(decreeUrl('3712021-39725')))->toBeFalse()
        ->and($parser->isHeroDecree(decreeUrl('8752026-61465')))->toBeFalse();
});

it('does not read the decree about aid to the heroes as a hero decree', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(str_replace(
        'Про відзначення державними нагородами України',
        'Про одноразову адресну допомогу особам, яким присвоєно звання Герой України за здійснення визначного геройського вчинку',
        decreeFixture('875_2026.html')
    ));

    expect(app(DecreeMetaParser::class)->isHeroDecree($url))->toBeFalse();
});

it('reads the hero decree whose description mistypes the conferral word', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(str_replace(
        'Про відзначення державними нагородами України',
        'Про присвосння Ю.Ілляшенку звання Герой України',
        decreeFixture('875_2026.html')
    ));

    expect(app(DecreeMetaParser::class)->isHeroDecree($url))->toBeTrue();
});

it('falls back to the page title when the decree heading is missing', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout('875_2026.html', '/<h1 itemprop="name">.*?<\/h1>/su', ''));

    expect(app(DecreeMetaParser::class)->getDecreeNumber($url))->toBe('875/2026');
});

it('recognises an award decree when only its short description mentions the awards', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout(
        '875_2026.html',
        '/<meta (?:name="(?:description|twitter:description)"|property="og:description")[^>]*>/u',
        ''
    ));

    expect(app(DecreeMetaParser::class)->getDecreeNumber($url))->toBe('875/2026');
});

it('asks the fetcher only once per decree while the meta is parsed', function () {
    $url = decreeUrl('8752026-61465');

    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchHtml')->once()->with($url)->andReturn(decreeFixture('875_2026.html'));

    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    $parser = app(DecreeMetaParser::class);

    expect($parser->getDecreeNumber($url))->toBe('875/2026')
        ->and($parser->getDecreeNumber($url))->toBe('875/2026')
        ->and($parser->getDecreeDate($url)->toDateString())->toBe('2026-09-04');
});

it('asks the fetcher only once per decree while the awardees are parsed', function () {
    $url = decreeUrl('8752026-61465');

    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchHtml')->once()->with($url)->andReturn(decreeFixture('875_2026.html'));

    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    $parser = app(DecreeAwardeeParser::class);

    expect($parser->getAwardees($url))->toHaveCount(174)
        ->and($parser->getAwardees($url))->toHaveCount(174);
});

it('hands the decree url to the fetcher exactly as it was given', function () {
    $url = 'https://www.president.gov.ua/documents/8752026-61465?fbclid=abc';

    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchHtml')->once()->with($url)->andReturn(decreeFixture('875_2026.html'));

    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    expect(app(DecreeMetaParser::class)->getDecreeNumber($url))->toBe('875/2026');
});

it('parses every awardee mentioned in the decree', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixture('875_2026.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(174)
        ->and($awardees[0])->toBe([
            'full_name' => 'Вовченка Олександра Євгеновича',
            'rank' => 'молодшого лейтенанта',
            'award' => 'відзнака Президента України «Хрест бойових заслуг»',
            'is_posthumous' => false,
        ])
        ->and($awardees[173])->toBe([
            'full_name' => 'Ясніковського Олега Михайловича',
            'rank' => 'старшого лейтенанта медичної служби',
            'award' => 'медаль «За врятоване життя»',
            'is_posthumous' => false,
        ])
        ->and(collect($awardees)->where('is_posthumous', true))->toHaveCount(107)
        ->and(collect($awardees)->pluck('award')->unique())->toHaveCount(11);
});

it('parses the decree that writes the award name in two paragraphs', function () {
    $url = decreeUrl('6012025-56237');

    fakeDecreeHtml(decreeFixture('601_2025.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(9)
        ->and($awardees[0])->toBe([
            'full_name' => 'Вакарчука Святослава Івановича',
            'rank' => 'співака, музиканта, лідера гурту "Океан Ельзи"',
            'award' => 'відзнака Президента України «Національна легенда України»',
            'is_posthumous' => false,
        ])
        ->and($awardees[4])->toBe([
            'full_name' => 'Лифаря Сергія Михайловича',
            'rank' => 'артиста балету, балетмейстера',
            'award' => 'відзнака Президента України «Національна легенда України»',
            'is_posthumous' => true,
        ])
        ->and(collect($awardees)->pluck('award')->unique()->values()->all())->toBe([
            'відзнака Президента України «Національна легенда України»',
        ]);
});

it('marks the awardees that were honoured posthumously', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixture('875_2026.html'));

    $awardees = collect(app(DecreeAwardeeParser::class)->getAwardees($url));

    expect($awardees->firstWhere('full_name', 'Сидора Юрія Васильовича'))->toBe([
        'full_name' => 'Сидора Юрія Васильовича',
        'rank' => 'капітана',
        'award' => 'орден Богдана Хмельницького ІІ ступеня',
        'is_posthumous' => true,
    ]);
});

it('parses the awardees when the rank is separated by a hyphen instead of a dash', function () {
    $url = decreeUrl('3712021-39725');

    fakeDecreeHtml(decreeFixture('371_2021.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(22)
        ->and($awardees[0])->toBe([
            'full_name' => 'Бродовського Богдана Віталійовича',
            'rank' => 'майора',
            'award' => 'орден Богдана Хмельницького ІІІ ступеня',
            'is_posthumous' => true,
        ])
        ->and($awardees[1])->toBe([
            'full_name' => 'Письменного Юрія Васильовича',
            'rank' => 'капітана медичної служби',
            'award' => 'орден Богдана Хмельницького ІІІ ступеня',
            'is_posthumous' => true,
        ])
        ->and($awardees[21])->toBe([
            'full_name' => 'Шапаренка Артура Юрійовича',
            'rank' => 'солдата',
            'award' => 'медаль «Захиснику Вітчизни»',
            'is_posthumous' => false,
        ])
        ->and(collect($awardees)->where('is_posthumous', true))->toHaveCount(7)
        ->and(collect($awardees)->pluck('award')->unique()->values()->all())->toBe([
            'орден Богдана Хмельницького ІІІ ступеня',
            'орден «За мужність» ІІІ ступеня',
            'медаль «За військову службу Україні»',
            'медаль «Захиснику Вітчизни»',
        ]);
});

it('normalizes the award names of a decree that writes them in another quote style', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout('875_2026.html', '/[“”]/u', '"'));

    $awardNames = collect(app(DecreeAwardeeParser::class)->getAwardees($url))->pluck('award')->unique();

    expect($awardNames)->toHaveCount(11)
        ->and($awardNames->filter(fn (string $award): bool => preg_match('/["“”]/u', $award) === 1))->toBeEmpty()
        ->and($awardNames)->toContain('відзнака Президента України «Хрест бойових заслуг»')
        ->and($awardNames)->toContain('медаль «За врятоване життя»');
});

it('throws an exception when the decree is not about state awards', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(str_replace(
        'Про відзначення державними нагородами України',
        'Про призначення голови районного суду',
        decreeFixture('875_2026.html')
    ));

    expect(fn () => app(DecreeMetaParser::class)->getDecreeNumber($url))
        ->toThrow(DecreeParseException::class, 'Указ не стосується державних нагород');
});

it('throws an exception when the fetched page is empty', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml('');

    expect(fn () => app(DecreeMetaParser::class)->getDecreeNumber($url))
        ->toThrow(DecreeParseException::class, 'Указ не стосується державних нагород');
});

it('throws an exception when the decree number cannot be parsed', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout('875_2026.html', '/№\s*[0-9]+\/[0-9]{4}/u', 'без номера'));

    expect(fn () => app(DecreeMetaParser::class)->getDecreeNumber($url))
        ->toThrow(DecreeParseException::class, 'Не вдалося розібрати номер указу');
});

it('throws an exception when the decree date is missing in the article body', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout(
        '875_2026.html',
        '/\b\d{1,2}\s+[а-яіїєґ]+\s+\d{4}\s+року\b/ui',
        'дата відсутня'
    ));

    expect(fn () => app(DecreeMetaParser::class)->getDecreeNumber($url))
        ->toThrow(DecreeParseException::class, 'Не вдалося розібрати дату указу');
});

it('throws an exception when the decree date has an unknown month', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(str_replace('вересня 2026 року', 'місяця 2026 року', decreeFixture('875_2026.html')));

    expect(fn () => app(DecreeMetaParser::class)->getDecreeNumber($url))
        ->toThrow(DecreeParseException::class, 'Невідомий український місяць');
});

it('throws an exception when the article body of the decree is missing', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(str_replace('itemprop="articleBody"', '', decreeFixture('875_2026.html')));

    expect(fn () => app(DecreeAwardeeParser::class)->getAwardees($url))
        ->toThrow(DecreeParseException::class, 'Не вдалося розібрати нагороджених');
});

it('parses the hero decree that lists its awardees under the award heading', function () {
    $url = decreeUrl('2642022-42217');

    fakeDecreeHtml(decreeFixture('264_2022.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(5)
        ->and($awardees[0])->toBe([
            'full_name' => 'Григор’єву Олександру Олександровичу',
            'rank' => 'полковнику',
            'award' => 'звання Герой України',
            'is_posthumous' => true,
        ])
        ->and($awardees[4])->toBe([
            'full_name' => 'Цюрику Миколі Володимировичу',
            'rank' => 'солдату',
            'award' => 'звання Герой України',
            'is_posthumous' => true,
        ]);
});

it('parses the hero decree that keeps the award and its awardee in one paragraph', function () {
    $url = decreeUrl('6782026-61056');

    fakeDecreeHtml(decreeFixture('678_2026.html'));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([
        [
            'full_name' => 'Грабовському Дмитру Михайловичу',
            'rank' => 'старшому сержанту',
            'award' => 'звання Герой України',
            'is_posthumous' => false,
        ],
    ]);
});

it('marks the hero posthumously when the decree writes the marker after the rank', function () {
    $url = decreeUrl('7762026-61121');

    fakeDecreeHtml(decreeFixture('776_2026.html'));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([
        [
            'full_name' => 'Третяку Сергію Ігоровичу',
            'rank' => 'солдату',
            'award' => 'звання Герой України',
            'is_posthumous' => true,
        ],
    ]);
});

it('collapses every name of the Hero of Ukraine title into one award', function () {
    $fixtures = [
        '2642022-42217' => '264_2022.html',
        '2942022-42389' => '294_2022.html',
        '5662022-45967' => '566_2022.html',
        '6782026-61056' => '678_2026.html',
        '7762026-61121' => '776_2026.html',
    ];

    foreach ($fixtures as $path => $fileName) {
        fakeDecreeHtml(decreeFixture($fileName));

        $awardNames = collect(app(DecreeAwardeeParser::class)->getAwardees(decreeUrl($path)))
            ->pluck('award')
            ->unique();

        expect($awardNames->all())->toBe(['звання Герой України']);
    }
});

it('collapses the hero title written in the genitive case as well', function () {
    $url = decreeUrl('6782026-61056');

    fakeDecreeHtml(decreeFixtureWithout(
        '678_2026.html',
        '/Присвоїти звання Герой України/u',
        'Присвоїти звання Героя України',
    ));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url)[0]['award'])->toBe('звання Герой України');
});

it('parses the hero decree whose award names no order', function () {
    $url = decreeUrl('5662022-45967');

    fakeDecreeHtml(decreeFixture('566_2022.html'));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([
        [
            'full_name' => 'Мельнику Ярославу Ігоровичу',
            'rank' => 'майору',
            'award' => 'звання Герой України',
            'is_posthumous' => false,
        ],
        [
            'full_name' => 'Юрковському Олександру Олександровичу',
            'rank' => 'майору',
            'award' => 'звання Герой України',
            'is_posthumous' => false,
        ],
    ]);
});

it('parses the awardee whose rank is glued to the name by a hyphen', function () {
    $url = decreeUrl('2642022-42217');

    fakeDecreeHtml(decreeFixtureWithout(
        '264_2022.html',
        '/ГРИГОР’ЄВУ Олександру Олександровичу – полковнику/u',
        'ГРИГОР’ЄВУ Олександру Олександровичу-полковнику',
    ));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url)[0])->toBe([
        'full_name' => 'Григор’єву Олександру Олександровичу',
        'rank' => 'полковнику',
        'award' => 'звання Герой України',
        'is_posthumous' => true,
    ]);
});

it('parses the awardee whose surname is hyphenated', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout(
        '875_2026.html',
        '/СИДОРА Юрія Васильовича \(посмертно\) — капітана/u',
        'КОСТЕНКО-СИДОРЕНКА Юрія Васильовича (посмертно) — капітана',
    ));

    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Костенко-Сидоренка Юрія Васильовича'))->toBe([
        'full_name' => 'Костенко-Сидоренка Юрія Васильовича',
        'rank' => 'капітана',
        'award' => 'орден Богдана Хмельницького ІІ ступеня',
        'is_posthumous' => true,
    ]);
});

it('recognises the award headings that the page does not write in bold', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout(
        '875_2026.html',
        '/<p><strong>(Нагородити|Присвоїти)(.*?)<\/strong><\/p>/su',
        '<p>${1}${2}</p>',
    ));

    $awardNames = collect(app(DecreeAwardeeParser::class)->getAwardees($url))->pluck('award')->unique();

    expect($awardNames)->toHaveCount(11)
        ->and($awardNames)->toContain('орден Данила Галицького');
});

it('recognises the award heading that the page splits into several bold runs', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout(
        '875_2026.html',
        '/<strong>Нагородити орденом Данила Галицького<\/strong>/u',
        '<strong>Нагородити орденом </strong><strong>Данила Галицького</strong>',
    ));

    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->pluck('award')->unique())
        ->toContain('орден Данила Галицького');
});

it('does not read the honorary title of a decree as an awardee', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout(
        '875_2026.html',
        '/<p><strong>Президент України В\.ЗЕЛЕНСЬКИЙ<\/strong><\/p>/u',
        '<p><strong>Присвоїти почесне звання «ЗАСЛУЖЕНИЙ ЛІКАР УКРАЇНИ»</strong></p>'
            .'<p>ГАЙНУ Олександру Петровичу — полковнику</p>'
            .'<p><strong>Президент України В.ЗЕЛЕНСЬКИЙ</strong></p>',
    ));

    $awardees = collect(app(DecreeAwardeeParser::class)->getAwardees($url));

    expect($awardees)->toHaveCount(175)
        ->and($awardees->pluck('award')->unique())
        ->toContain('почесне звання «Заслужений лікар України»');
});

it('parses the meta of the decree that confers honorary titles', function () {
    $url = decreeUrl('10742026-62253');

    fakeDecreeHtml(decreeFixture('1074_2026.html'));

    $parser = app(DecreeMetaParser::class);

    expect($parser->getDecreeNumber($url))->toBe('1074/2026')
        ->and($parser->getDecreeDate($url)->toDateString())->toBe('2026-10-29')
        ->and($parser->isHeroDecree($url))->toBeFalse();
});

it('parses the decree that confers honorary titles', function () {
    $url = decreeUrl('10742026-62253');

    fakeDecreeHtml(decreeFixture('1074_2026.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(16)
        ->and($awardees[0])->toBe([
            'full_name' => 'Лунченку Євгену Миколайовичу',
            'rank' => 'акторові',
            'award' => 'почесне звання «Народний артист України»',
            'is_posthumous' => false,
        ])
        ->and($awardees[15])->toBe([
            'full_name' => 'Ратушному Олександру Васильовичу',
            'rank' => 'художникові-бутафору, начальникові відділу',
            'award' => 'почесне звання «Заслужений працівник культури України»',
            'is_posthumous' => false,
        ]);
});

it('records every honorary title of the decree under its own award', function () {
    $url = decreeUrl('10742026-62253');

    fakeDecreeHtml(decreeFixture('1074_2026.html'));

    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->pluck('award')->unique()->values()->all())
        ->toBe([
            'почесне звання «Народний артист України»',
            'почесне звання «Заслужений артист України»',
            'почесне звання «Заслужений діяч мистецтв України»',
            'почесне звання «Заслужений працівник культури України»',
        ]);
});

it('reads the honorary titles the same way when the group heading is singular', function () {
    $url = decreeUrl('10742026-62253');

    fakeDecreeHtml(decreeFixtureWithout(
        '1074_2026.html',
        '/Присвоїти почесні звання:/u',
        'Присвоїти почесне звання:',
    ));

    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->pluck('award')->unique()->first())
        ->toBe('почесне звання «Народний артист України»');
});

it('reads the honorary title of a state awards decree written in typographic quotes', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout(
        '875_2026.html',
        '/<p><strong>Президент України В\.ЗЕЛЕНСЬКИЙ<\/strong><\/p>/u',
        '<p><strong>Присвоїти почесне звання</strong></p>'
            .'<p style="text-align:center"><u>”ЗАСЛУЖЕНИЙ ЖУРНАЛІСТ УКРАЇНИ”</u></p>'
            .'<p>ГАЙНУ Олександру Петровичу — полковнику</p>'
            .'<p><strong>Президент України В.ЗЕЛЕНСЬКИЙ</strong></p>',
    ));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(175)
        ->and($awardees[174])->toBe([
            'full_name' => 'Гайну Олександру Петровичу',
            'rank' => 'полковнику',
            'award' => 'почесне звання «Заслужений журналіст України»',
            'is_posthumous' => false,
        ]);
});

it('parses the meta of the decree that names the award it confers', function () {
    $url = decreeUrl('10792026-62297');

    fakeDecreeHtml(decreeFixture('1079_2026.html'));

    $parser = app(DecreeMetaParser::class);

    expect($parser->getDecreeNumber($url))->toBe('1079/2026')
        ->and($parser->getDecreeDate($url)->toDateString())->toBe('2026-11-02')
        ->and($parser->isHeroDecree($url))->toBeFalse();
});

it('parses the decree that awards one person by name', function () {
    $url = decreeUrl('10792026-62297');

    fakeDecreeHtml(decreeFixture('1079_2026.html'));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([
        [
            'full_name' => 'Трамп Меланію',
            'rank' => 'Першу леді Сполучених Штатів Америки',
            'award' => 'орден княгині Ольги І ступеня',
            'is_posthumous' => false,
        ],
    ]);
});

it('parses the decree that awards a list of people by name', function () {
    $url = decreeUrl('9982026-61905');

    fakeDecreeHtml(decreeFixture('998_2026.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(19)
        ->and($awardees[0])->toBe([
            'full_name' => 'Аніна Руслана Юрійовича',
            'rank' => 'учасника бойових дій',
            'award' => 'орден «За мужність» ІІІ ступеня',
            'is_posthumous' => true,
        ])
        ->and($awardees[18])->toBe([
            'full_name' => 'Шикоряка Семена Михайловича',
            'rank' => 'учасника бойових дій',
            'award' => 'орден «За мужність» ІІІ ступеня',
            'is_posthumous' => true,
        ]);
});

it('parses the awardee whose given name comes before the surname', function () {
    $url = decreeUrl('10792026-62297');

    fakeDecreeHtml(decreeFixtureWithout(
        '1079_2026.html',
        '/Нагородити орденом княгині Ольги І ступеня ТРАМП Меланію — Першу леді Сполучених Штатів Америки\./u',
        'Нагородити орденом Європи Урсулу фон дер ЛЯЄН — Президента Європейської Комісії.',
    ));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([
        [
            'full_name' => 'Урсулу Фон Дер Ляєн',
            'rank' => 'Президента Європейської Комісії',
            'award' => 'орден Європи',
            'is_posthumous' => false,
        ],
    ]);
});

it('reads a decree that amends an awarding decree as an amendment', function () {
    $url = decreeUrl('10792026-62297');

    fakeDecreeHtml(str_replace(
        'Про нагородження М.Трамп орденом княгині Ольги',
        'Про внесення змін до Указу Президента України про нагородження М.Трамп',
        decreeFixture('1079_2026.html')
    ));

    expect(app(DecreeMetaParser::class)->isAmendmentDecree($url))->toBeTrue()
        ->and(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([]);
});

it('parses the meta of the decree that approves a state prize', function () {
    $url = decreeUrl('11382026-62541');

    fakeDecreeHtml(statePrizeFixture('1138_2026.html', 'Про присудження премій Президента України для молодих вчених 2026 року'));

    $parser = app(DecreeMetaParser::class);

    expect($parser->getDecreeNumber($url))->toBe('1138/2026')
        ->and($parser->getDecreeDate($url)->toDateString())->toBe('2026-11-23')
        ->and($parser->isHeroDecree($url))->toBeFalse();
});

it('does not read the decree about the prizes of the President for young scientists as a state prize', function () {
    $url = decreeUrl('11382026-62541');

    fakeDecreeHtml(decreeFixture('1138_2026.html'));

    expect(fn () => app(DecreeMetaParser::class)->getDecreeNumber($url))
        ->toThrow(DecreeParseException::class, 'Указ не стосується державних нагород');

    expect(fn () => app(DecreeAwardeeParser::class)->getAwardees($url))
        ->toThrow(DecreeParseException::class, 'Указ не стосується державних нагород');
});

it('does not read the works the prizes were awarded for as awardees', function () {
    $url = decreeUrl('11382026-62541');

    fakeDecreeHtml(statePrizeFixture('1138_2026.html', 'Про присудження премій Президента України для молодих вчених 2026 року'));

    $awardees = collect(app(DecreeAwardeeParser::class)->getAwardees($url));

    expect($awardees->filter(fn (array $awardee): bool => str_contains($awardee['rank'], 'за роботу')))->toBeEmpty()
        ->and($awardees->filter(fn (array $awardee): bool => str_starts_with($awardee['full_name'], 'За ')))->toBeEmpty();
});

it('keeps the words the page splits with a line break apart', function () {
    $url = decreeUrl('11382026-62541');

    fakeDecreeHtml(statePrizeFixture('1138_2026.html', 'Про присудження премій Президента України для молодих вчених 2026 року'));

    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Неманежину Євгену Олександровичу'))->toBe([
        'full_name' => 'Неманежину Євгену Олександровичу',
        'rank' => 'докторові філософії, провідному науковому співробітнику Акціонерного товариства "Запорізьке машинобудівне конструкторське бюро "Прогрес" імені академіка О.Г.Івченка',
        'award' => 'Державна премія України в галузі науки і техніки',
        'is_posthumous' => false,
    ]);
});

it('parses the prize decree whose body the page writes as plain blocks', function () {
    $url = decreeUrl('8632025-57213');

    fakeDecreeHtml(statePrizeFixture('863_2025.html', 'Про присудження премій Президента України для молодих вчених 2025 року'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(50)
        ->and($awardees[0])->toBe([
            'full_name' => 'Журавлю Денису Віталійовичу',
            'rank' => 'докторові філософії, молодшому науковому співробітникові Інституту теоретичної фізики ім. М.М.Боголюбова Національної академії наук України',
            'award' => 'Державна премія України в галузі науки і техніки',
            'is_posthumous' => false,
        ]);
});

it('parses the decree that approves a prize for a collective', function () {
    $url = decreeUrl('9352026-61677');

    fakeDecreeHtml(decreeFixture('935_2026.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(5)
        ->and($awardees[0])->toBe([
            'full_name' => 'Журбі Ользі Миколаївні',
            'rank' => 'режисерці',
            'award' => 'Державна премія України імені Олександра Довженка',
            'is_posthumous' => false,
        ])
        ->and($awardees[4])->toBe([
            'full_name' => 'Татарченку Ярославу Володимировичу',
            'rank' => 'композитору',
            'award' => 'Державна премія України імені Олександра Довженка',
            'is_posthumous' => false,
        ]);
});

it('parses the decree that writes the rank of its laureates after their names', function () {
    $url = decreeUrl('2202026-58769');

    fakeDecreeHtml(decreeFixture('220_2026.html'));

    $awardees = collect(app(DecreeAwardeeParser::class)->getAwardees($url));

    expect($awardees)->toHaveCount(17)
        ->and($awardees->first())->toBe([
            'full_name' => 'Авраменко Олесі Олександрівні',
            'rank' => 'мистецтвознавиці',
            'award' => 'Національна премія України імені Тараса Шевченка',
            'is_posthumous' => false,
        ]);
});

it('gives the rank written after several names to every one of them', function () {
    $url = decreeUrl('2202026-58769');

    fakeDecreeHtml(decreeFixture('220_2026.html'));

    $awardees = collect(app(DecreeAwardeeParser::class)->getAwardees($url));

    expect($awardees->firstWhere('full_name', 'Лісовій Катерині Олександрівні')['rank'])->toBe('кураторам виставки')
        ->and($awardees->firstWhere('full_name', 'Подольцевій Дар’ї Олександрівні')['rank'])->toBe('дизайнерці виставки')
        ->and($awardees->firstWhere('full_name', 'Острікову Павлу Владиславовичу')['rank'])->toBe('режисерові, автору сценарію');
});

it('marks the laureate of a state prize posthumously', function () {
    $url = decreeUrl('11362026-62537');

    fakeDecreeHtml(decreeFixture('1136_2026.html'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(61)
        ->and(collect($awardees)->firstWhere('full_name', 'Бабенко Лідії Павлівні'))->toBe([
            'full_name' => 'Бабенко Лідії Павлівні',
            'rank' => 'кандидатові біологічних наук',
            'award' => 'Національна премія України імені Бориса Патона',
            'is_posthumous' => true,
        ]);
});

it('parses the prize decree that glues the title to the year and the dash to the word', function () {
    $url = decreeUrl('6042024-52105');

    fakeDecreeHtml(decreeFixture('604_2024.html'));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([
        [
            'full_name' => 'Балаяну Роману Гургеновичу',
            'rank' => 'кінорежисеру та сценаристу',
            'award' => 'Державна премія України імені Олександра Довженка',
            'is_posthumous' => false,
        ],
    ]);
});

it('records every state prize of the decree under its own award', function () {
    $fixtures = [
        decreeUrl('11362026-62537') => ['1136_2026.html', 'Національна премія України імені Бориса Патона'],
        decreeUrl('9352026-61677') => ['935_2026.html', 'Державна премія України імені Олександра Довженка'],
        decreeUrl('2202026-58769') => ['220_2026.html', 'Національна премія України імені Тараса Шевченка'],
        decreeUrl('6042024-52105') => ['604_2024.html', 'Державна премія України імені Олександра Довженка'],
    ];
    foreach ($fixtures as $url => [$fileName, $award]) {
        fakeDecreeHtml(decreeFixture($fileName));
        app()->forgetInstance(DecreeAwardeeParser::class);
        expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->pluck('award')->unique()->values()->all())
            ->toBe([$award]);
    }
});

it('does not read the decree that confers a scholarship as a prize decree', function () {
    $url = decreeUrl('11382026-62541');

    fakeDecreeHtml(str_replace(
        'Про присудження премій Президента України для молодих вчених 2026 року',
        'Про присудження довічної стипендії видатним діячам науки',
        decreeFixture('1138_2026.html'),
    ));

    expect(fn () => app(DecreeMetaParser::class)->getDecreeNumber($url))
        ->toThrow(DecreeParseException::class, 'Указ не стосується державних нагород');
});

it('reads a decree that amends a prize decree as an amendment', function () {
    $url = decreeUrl('11382026-62541');

    fakeDecreeHtml(str_replace(
        'Про присудження премій Президента України для молодих вчених 2026 року',
        'Про внесення змін до Указу Президента України про присудження премій для молодих вчених',
        decreeFixture('1138_2026.html'),
    ));

    expect(app(DecreeMetaParser::class)->isAmendmentDecree($url))->toBeTrue()
        ->and(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([]);
});

it('reads the rank the decree separates with a plain hyphen', function () {
    $url = decreeUrl('5952020-35405');

    fakeDecreeHtml(statePrizeFixture('595_2020.html', 'Про присудження премій Президента України для молодих вчених 2020 року'));

    $awardees = app(DecreeAwardeeParser::class)->getAwardees($url);

    expect($awardees)->toHaveCount(86)
        ->and($awardees[0])->toBe([
            'full_name' => 'Кухару Івану Степановичу',
            'rank' => 'кандидатові технічних наук, молодшому науковому співробітникові Фізико-механічного інституту імені Г.В.Карпенка НАН України',
            'award' => 'Державна премія України в галузі науки і техніки',
            'is_posthumous' => false,
        ])
        ->and($awardees[2])->toBe([
            'full_name' => 'Лаврисю Сергію Мирославовичу',
            'rank' => 'молодшому науковому співробітникові Фізико-механічного інституту імені Г.В.Карпенка НАН України',
            'award' => 'Державна премія України в галузі науки і техніки',
            'is_posthumous' => false,
        ]);
});

it('keeps the dash out of the rank whatever character the decree typed it with', function () {
    $url = decreeUrl('5952020-35405');

    $dashes = [
        "\u{002D}", "\u{2010}", "\u{2011}", "\u{2012}",
        "\u{2013}", "\u{2014}", "\u{2015}", "\u{2212}",
    ];

    $ranks = [];

    foreach ($dashes as $dash) {
        fakeDecreeHtml(str_replace(
            'КУХАРУ Івану Степановичу - ',
            'КУХАРУ Івану Степановичу '.$dash.' ',
            statePrizeFixture('595_2020.html', 'Про присудження премій Президента України для молодих вчених 2020 року'),
        ));

        $ranks[] = app(DecreeAwardeeParser::class)->getAwardees($url)[0]['rank'];
    }

    expect(array_unique($ranks))->toBe([
        'кандидатові технічних наук, молодшому науковому співробітникові Фізико-механічного інституту імені Г.В.Карпенка НАН України',
    ]);
});

it('does not read the abbreviated academy of the rank as a laureate', function () {
    $url = decreeUrl('5952020-35405');

    fakeDecreeHtml(statePrizeFixture('595_2020.html', 'Про присудження премій Президента України для молодих вчених 2020 року'));

    $awardees = collect(app(DecreeAwardeeParser::class)->getAwardees($url));

    expect($awardees->where('rank', ''))->toBeEmpty()
        ->and($awardees->filter(fn (array $awardee): bool => str_starts_with($awardee['full_name'], 'Нан')))->toBeEmpty()
        ->and($awardees->every(fn (array $awardee): bool => $awardee['rank'] !== ''))->toBeTrue();
});

it('keeps a hyphenated given name whole', function () {
    $url = decreeUrl('11382026-62541');

    fakeDecreeHtml(statePrizeFixture('1138_2026.html', 'Про присудження премій Президента України для молодих вчених 2026 року'));

    $awardees = collect(app(DecreeAwardeeParser::class)->getAwardees($url));

    expect($awardees->firstWhere('full_name', 'Даниляк Марії-Олені Михайлівні'))->toBe([
        'full_name' => 'Даниляк Марії-Олені Михайлівні',
        'rank' => 'кандидатові хімічних наук, старшому науковому співробітнику Фізико-механічного інституту ім. Г.В.Карпенка Національної академії наук України',
        'award' => 'Державна премія України в галузі науки і техніки',
        'is_posthumous' => false,
    ]);
});

it('reads the rank of an awardee behind a typographic hyphen as well', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixtureWithout(
        '875_2026.html',
        '/ВОВЧЕНКА Олександра Євгеновича\s*[—–]\s*/u',
        "ВОВЧЕНКА Олександра Євгеновича\u{2010}",
    ));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url)[0])->toBe([
        'full_name' => 'Вовченка Олександра Євгеновича',
        'rank' => 'молодшого лейтенанта',
        'award' => 'відзнака Президента України «Хрест бойових заслуг»',
        'is_posthumous' => false,
    ]);
});

it('reads the decree that amends other decrees as an amendment', function () {
    $url = decreeUrl('2882026-59033');

    fakeDecreeHtml(decreeFixture('288_2026.html'));

    $parser = app(DecreeMetaParser::class);

    expect($parser->getDecreeNumber($url))->toBe('288/2026')
        ->and($parser->getDecreeDate($url)->toDateString())->toBe('2026-03-30')
        ->and($parser->isAmendmentDecree($url))->toBeTrue()
        ->and($parser->isHeroDecree($url))->toBeFalse();
});

it('reads the targets the amending decree changes', function () {
    $url = decreeUrl('2882026-59033');

    fakeDecreeHtml(decreeFixture('288_2026.html'));

    $targets = app(DecreeAmendmentParser::class)->getAmendedDecrees($url);

    expect($targets)->toHaveCount(101)
        ->and(array_sum(array_column($targets, 'positions_count')))->toBe(140)
        ->and($targets[0])->toBe(['number' => '651/2014', 'date' => '2014-08-14', 'positions_count' => 1])
        ->and(collect($targets)->firstWhere('number', '37/2016'))->toBe([
            'number' => '37/2016',
            'date' => '2016-02-04',
            'positions_count' => 1,
        ]);
});

it('never takes the citation of the procedures or the decree itself for a target', function () {
    $url = decreeUrl('2882026-59033');

    fakeDecreeHtml(decreeFixture('288_2026.html'));

    $numbers = array_column(app(DecreeAmendmentParser::class)->getAmendedDecrees($url), 'number');

    expect($numbers)->not->toContain('138/2003')
        ->and($numbers)->not->toContain('288/2026');
});

it('awards nobody by the decree that only amends other decrees', function () {
    $url = decreeUrl('2882026-59033');

    fakeDecreeHtml(decreeFixture('288_2026.html'));

    expect(app(DecreeAwardeeParser::class)->getAwardees($url))->toBe([]);
});

it('reads no targets of an awarding decree', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(decreeFixture('875_2026.html'));

    expect(app(DecreeAmendmentParser::class)->getAmendedDecrees($url))->toBe([]);
});

it('rejects an amending decree that names no target at all', function () {
    $url = decreeUrl('2882026-59033');

    fakeDecreeHtml(decreeFixtureWithout('288_2026.html', '/в Указі Президента України від/u', 'у документі від'));

    expect(fn () => app(DecreeAmendmentParser::class)->getAmendedDecrees($url))
        ->toThrow(DecreeParseException::class);
});
it('reads a date the site mistyped with a Cyrillic digit lookalike', function () {
    $url = decreeUrl('8752026-61465');
    fakeDecreeHtml(str_replace(
        '4 вересня 2026 року',
        'З вересня 2026 року',
        decreeFixture('875_2026.html'),
    ));
    expect(app(DecreeMetaParser::class)->getDecreeDate($url)->toDateString())->toBe('2026-09-03');
});
it('reads a date the site glued to the signature of the President', function () {
    $url = decreeUrl('8752026-61465');
    $html = str_replace(
        '<div style="margin-bottom:50px;">4 вересня 2026 року</div>',
        '<div style="margin-bottom:50px;"></div>',
        decreeFixture('875_2026.html'),
    );
    fakeDecreeHtml(str_replace(
        '<strong>Президент України В.ЗЕЛЕНСЬКИЙ</strong></p>',
        '<strong>Президент України В.ЗЕЛЕНСЬКИЙ4 вересня 2026 року</strong></p>',
        $html,
    ));
    expect(app(DecreeMetaParser::class)->getDecreeDate($url)->toDateString())->toBe('2026-09-04');
});
it('splits the awardee on the first dash when the rank contains a dash of its own', function () {
    $url = decreeUrl('8752026-61465');
    fakeDecreeHtml(str_replace(
        '<p>БОГАЧУКА Максима Олеговича — підполковника</p>',
        '<p>БОГАЧУКА Максима Олеговича - підполковника – командира бригади</p>',
        decreeFixture('875_2026.html'),
    ));
    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Богачука Максима Олеговича'))->toBe([
        'full_name' => 'Богачука Максима Олеговича',
        'rank' => 'підполковника – командира бригади',
        'award' => 'орден Богдана Хмельницького І ступеня',
        'is_posthumous' => false,
    ]);
});
it('reads every awardee of a paragraph separated with a line break', function () {
    $url = decreeUrl('8752026-61465');
    fakeDecreeHtml(str_replace(
        "<p>ВОВЧЕНКА Олександра Євгеновича — молодшого лейтенанта</p>\n\n<p>САМЧУКА Ігоря Сергійовича — старшого лейтенанта</p>",
        '<p>ВОВЧЕНКА Олександра Євгеновича — молодшого лейтенанта<br />САМЧУКА Ігоря Сергійовича — старшого лейтенанта</p>',
        decreeFixture('875_2026.html'),
    ));
    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Самчука Ігоря Сергійовича'))->toBe([
        'full_name' => 'Самчука Ігоря Сергійовича',
        'rank' => 'старшого лейтенанта',
        'award' => 'відзнака Президента України «Хрест бойових заслуг»',
        'is_posthumous' => false,
    ]);
});
it('keeps the continuation of an awardee line broken with a line break in the rank', function () {
    $url = decreeUrl('8752026-61465');
    fakeDecreeHtml(str_replace(
        '<p>БОГАЧУКА Максима Олеговича — підполковника</p>',
        '<p>БОГАЧУКА Максима Олеговича — підполковника<br />командира бригади</p>',
        decreeFixture('875_2026.html'),
    ));
    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Богачука Максима Олеговича')['rank'])
        ->toBe('підполковника командира бригади');
});

it('keeps the posthumous marker written after the award out of the award name', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(str_replace(
        '<p><strong>Нагородити орденом Данила Галицького</strong></p>

<p>ШУЛЯКА Олександра Олександровича — підполковника</p>',
        '<p><strong>Нагородити орденом Свободи (посмертно) НЄМЦОВА Бориса Юхимовича — політика</strong></p>',
        decreeFixture('875_2026.html'),
    ));

    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Нємцова Бориса Юхимовича'))
        ->toBe([
            'full_name' => 'Нємцова Бориса Юхимовича',
            'rank' => 'політика',
            'award' => 'орден Свободи',
            'is_posthumous' => true,
        ]);
});

it('keeps a multi-word award title whole when the award shares the paragraph with its awardee', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(str_replace(
        '<p><strong>Нагородити орденом Данила Галицького</strong></p>

<p>ШУЛЯКА Олександра Олександровича — підполковника</p>',
        '<p><strong>Нагородити орденом Героїв Небесної Сотні БІЛЬЧУКА Тараса Миколайовича - громадського активіста</strong></p>',
        decreeFixture('875_2026.html'),
    ));

    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Більчука Тараса Миколайовича'))
        ->toBe([
            'full_name' => 'Більчука Тараса Миколайовича',
            'rank' => 'громадського активіста',
            'award' => 'орден Героїв Небесної Сотні',
            'is_posthumous' => false,
        ]);
});

it('keeps an honorific written before the awardee out of the award name', function () {
    $url = decreeUrl('8752026-61465');

    fakeDecreeHtml(str_replace(
        '<p><strong>Нагородити орденом Данила Галицького</strong></p>

<p>ШУЛЯКА Олександра Олександровича — підполковника</p>',
        '<p><strong>Нагородити орденом князя Ярослава Мудрого І ступеня Його Високоповажність САРКОЗІ НІКОЛЯ – Президента Французької Республіки.</strong></p>',
        decreeFixture('875_2026.html'),
    ));

    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Саркозі Ніколя'))
        ->toBe([
            'full_name' => 'Саркозі Ніколя',
            'rank' => 'Президента Французької Республіки',
            'award' => 'орден князя Ярослава Мудрого І ступеня',
            'is_posthumous' => false,
        ]);
});
it('marks every awardee posthumous when the award heading carries the marker', function () {
    $url = decreeUrl('8752026-61465');
    fakeDecreeHtml(str_replace(
        '<strong>Нагородити орденом Данила Галицького</strong>',
        '<strong>Нагородити орденом За мужність ІІІ ступеня (посмертно)</strong>',
        decreeFixture('875_2026.html'),
    ));
    expect(collect(app(DecreeAwardeeParser::class)->getAwardees($url))->firstWhere('full_name', 'Шуляка Олександра Олександровича'))
        ->toBe([
            'full_name' => 'Шуляка Олександра Олександровича',
            'rank' => 'підполковника',
            'award' => 'орден За мужність ІІІ ступеня',
            'is_posthumous' => true,
        ]);
});
