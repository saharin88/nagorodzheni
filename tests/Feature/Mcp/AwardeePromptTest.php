<?php

use App\Mcp\Prompts\CheckAwardeePrompt;
use App\Mcp\Servers\AwardeeServer;

it('registers the awardee check prompt', function () {
    AwardeeServer::prompts()->assertRegistered([CheckAwardeePrompt::class]);
});

it('builds the check instructions for a surname alone', function () {
    AwardeeServer::prompt(CheckAwardeePrompt::class, ['name' => 'Петренко'])
        ->assertOk()
        ->assertSee([
            'whether «Петренко» is among the people awarded',
            'A surname alone is a complete request',
            'Call search_awardees with query «Петренко» and limit 50',
            'answer «Так, прізвище є в реєстрі: N осіб, M нагороджень»',
            'the first name and the patronymic are needed to confirm a specific person',
        ])
        ->assertDontSee(['{name}', '{page_size}', '{max_records}']);
});

it('strips the wrapping quotes and collapses the whitespace of the name', function () {
    AwardeeServer::prompt(CheckAwardeePrompt::class, ['name' => '  «Петренко   Василь»  '])
        ->assertOk()
        ->assertSee('«Петренко Василь» is among')
        ->assertDontSee('Петренко   Василь');
});

it('requires the name argument', function () {
    AwardeeServer::prompt(CheckAwardeePrompt::class)
        ->assertErrorCode(-32602);
});

it('rejects a name that is empty once the quotes are stripped', function () {
    AwardeeServer::prompt(CheckAwardeePrompt::class, ['name' => '«»'])
        ->assertErrorCode(-32602);
});

it('rejects a name longer than the limit', function () {
    AwardeeServer::prompt(CheckAwardeePrompt::class, ['name' => str_repeat('А', 201)])
        ->assertErrorCode(-32602);
});
