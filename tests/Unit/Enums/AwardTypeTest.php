<?php

use App\Enums\AwardType;
use App\Models\Award;
use Tests\TestCase;

uses(TestCase::class);

it('labels every state award type in Ukrainian', function () {
    expect(AwardType::HeroOfUkraine->getLabel())->toBe('Звання Герой України')
        ->and(AwardType::Order->getLabel())->toBe('Орден')
        ->and(AwardType::Medal->getLabel())->toBe('Медаль')
        ->and(AwardType::NamedFirearm->getLabel())->toBe('Відзнака «Іменна вогнепальна зброя»')
        ->and(AwardType::HonoraryTitle->getLabel())->toBe('Почесне звання України')
        ->and(AwardType::StatePrize->getLabel())->toBe('Державна премія України')
        ->and(AwardType::PresidentialDistinction->getLabel())->toBe('Президентська відзнака');
});

it('determines the award type from the award name', function (string $name, AwardType $type) {
    expect(Award::typeFromName($name))->toBe($type);
})->with([
    'hero of Ukraine' => [Award::HERO_OF_UKRAINE_NAME, AwardType::HeroOfUkraine],
    'order' => ['орденом «За мужність» ІІІ ступеня', AwardType::Order],
    'medal' => ['медаллю «За врятоване життя»', AwardType::Medal],
    'named firearm' => ['відзнакою «Іменна вогнепальна зброя»', AwardType::NamedFirearm],
    'honorary title' => [Award::HONORARY_TITLE_NAME, AwardType::HonoraryTitle],
    'split honorary title' => ['Заслужений лікар України', AwardType::HonoraryTitle],
    'mother heroine' => ['Мати-героїня', AwardType::HonoraryTitle],
    'state prize' => [Award::STATE_PRIZE_NAME, AwardType::StatePrize],
    'national prize' => ['Національна премія України імені Тараса Шевченка', AwardType::StatePrize],
    'presidential distinction' => ['відзнакою Президента України «Золоте серце»', AwardType::PresidentialDistinction],
]);

it('returns null for an unrecognised award name', function () {
    expect(Award::typeFromName('Невідома нагорода'))->toBeNull();
});
