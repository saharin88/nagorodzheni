<?php

use App\Contracts\UkrainianTransliterator;
use App\Services\Resolution55Transliterator;

beforeEach(function () {
    $this->transliterator = app(UkrainianTransliterator::class);
});

it('resolves the постанова № 55 implementation', function () {
    expect($this->transliterator)->toBeInstanceOf(Resolution55Transliterator::class)
        ->and(app(UkrainianTransliterator::class))->toBe($this->transliterator);
});

it('transliterates the letters of the resolution', function (string $cyrillic, string $latin) {
    expect($this->transliterator->transliterate($cyrillic))->toBe($latin);
})->with([
    'а' => ['абвгде', 'abvhde'],
    'г and ґ' => ['Ганна Ґудзь', 'hanna gudz'],
    'ж, х, ц, ч, ш, щ' => ['Жах цін', 'zhakh tsin'],
    'shch' => ['Щербак', 'shcherbak'],
    'soft sign dropped' => ['Ковальський', 'kovalskyi'],
]);

it('starts a word with the initial form of the iotated letters', function (string $cyrillic, string $latin) {
    expect($this->transliterator->transliterate($cyrillic))->toBe($latin);
})->with([
    'є' => ['Євген', 'yevhen'],
    'ї' => ['Їжак', 'yizhak'],
    'й' => ['Йосип', 'yosyp'],
    'ю' => ['Юрій', 'yurii'],
    'я' => ['Яків', 'yakiv'],
    'after a hyphen' => ['Іван-Юрій', 'ivan-yurii'],
]);

it('uses the medial form of the iotated letters inside a word', function (string $cyrillic, string $latin) {
    expect($this->transliterator->transliterate($cyrillic))->toBe($latin);
})->with([
    'є' => ['Сергієвич', 'serhiievych'],
    'ї' => ['Ільїн', 'ilin'],
    'й' => ['Андрій', 'andrii'],
    'ю' => ['Андрію', 'andriiu'],
    'я' => ['Ілля', 'illia'],
    'end of a word' => ['Хмельницький', 'khmelnytskyi'],
]);

it('transliterates the зг sequence as one unit', function (string $cyrillic, string $latin) {
    expect($this->transliterator->transliterate($cyrillic))->toBe($latin);
})->with([
    'at the start of a word' => ['Згорани', 'zghorany'],
    'inside a word' => ['Розгін', 'rozghin'],
    'not across a word boundary' => ['Козак Ганна', 'kozak hanna'],
]);

it('drops the apostrophe of every style', function (string $cyrillic) {
    expect($this->transliterator->transliterate($cyrillic))->toBe('viacheslav');
})->with([
    'straight' => ["В'ячеслав"],
    'curly' => ['В’ячеслав'],
    'modifier letter' => ['Вʼячеслав'],
]);

it('keeps digits and latin letters', function () {
    expect($this->transliterator->transliterate('Іван 2-й'))
        ->toBe('ivan 2-y');
});

it('spells the names the way the resolution does', function (string $cyrillic, string $latin) {
    expect($this->transliterator->transliterate($cyrillic))->toBe($latin);
})->with([
    'Герой України' => ['Герой України', 'heroi ukrainy'],
    'Кумов Ігор Миколайович' => ['Кумов Ігор Миколайович', 'kumov ihor mykolaiovych'],
    'Сергієнко' => ['Сергієнко', 'serhiienko'],
    'Заїка' => ['Заїка', 'zaika'],
    'Миколаївка' => ['Миколаївка', 'mykolaivka'],
    'Пєтухов' => ['Пєтухов', 'pietukhov'],
]);
