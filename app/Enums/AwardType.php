<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The kinds of state awards the Law of Ukraine "On State Awards of Ukraine" defines.
 *
 * The values are stable identifiers stored in the database, while the labels carry
 * the wording of the law shown to the user.
 */
enum AwardType: string implements HasLabel
{
    case HeroOfUkraine = 'hero_of_ukraine';
    case Order = 'order';
    case Medal = 'medal';
    case NamedFirearm = 'named_firearm';
    case HonoraryTitle = 'honorary_title';
    case StatePrize = 'state_prize';
    case PresidentialDistinction = 'presidential_distinction';

    public function getLabel(): string
    {
        return match ($this) {
            self::HeroOfUkraine => __('Hero of Ukraine'),
            self::Order => __('Order'),
            self::Medal => __('Medal'),
            self::NamedFirearm => __('Named firearm'),
            self::HonoraryTitle => __('Honorary title'),
            self::StatePrize => __('State prize'),
            self::PresidentialDistinction => __('Presidential distinction'),
        };
    }
}
