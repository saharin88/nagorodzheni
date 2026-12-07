<?php

namespace App\Mcp\Prompts;

use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('check_awardee')]
#[Title('Check whether a person is among the awardees')]
#[Description('Ask whether a person is among the people awarded with Ukrainian state awards. Pass a surname or a full name: a surname alone is a complete request, and the answer names every namesake found.')]
class CheckAwardeePrompt extends Prompt
{
    /**
     * The maximum length of the name argument, in characters.
     */
    private const MAX_NAME_LENGTH = 200;

    /**
     * The maximum number of award records read before the surname is treated as too common.
     */
    private const MAX_RECORDS = 200;

    /**
     * The number of records requested in one search call.
     */
    private const PAGE_SIZE = 50;

    /**
     * Get the arguments of the prompt.
     *
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'name',
                description: 'A surname or a full name in Ukrainian, in any grammatical case. A surname alone is enough: «Петренко» or «Петренко Василь Іванович».',
                required: true,
            ),
        ];
    }

    /**
     * Handle the prompt request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.self::MAX_NAME_LENGTH],
        ], [
            'name.required' => 'Передайте прізвище або ПІБ нагородженого в аргументі name.',
            'name.max' => 'Прізвище або ПІБ не може бути довшим за '.self::MAX_NAME_LENGTH.' символів.',
        ]);

        $name = $this->normalizeName((string) $validated['name']);

        // The quotes and the extra whitespace are stripped before the length is
        // checked, so an argument such as «""» cannot pass as a two-letter name.
        if (mb_strlen($name, 'UTF-8') < 2) {
            throw ValidationException::withMessages([
                'name' => 'Прізвище або ПІБ має містити щонайменше два символи.',
            ]);
        }

        return Response::text($this->template($name));
    }

    /**
     * Build the prompt text for the given name.
     */
    private function template(string $name): string
    {
        return str_replace(
            ['{name}', '{page_size}', '{max_records}'],
            [$name, (string) self::PAGE_SIZE, (string) self::MAX_RECORDS],
            <<<'PROMPT'
Answer the question whether «{name}» is among the people awarded with Ukrainian state awards.

The argument is a surname or a full name in Ukrainian, in any grammatical case, as the user typed it. A surname alone is a complete request: search first and do not ask for the first name or the patronymic before you have an answer. Never add, guess, transliterate or re-inflect the missing parts of the name.

How to search:
1. Call search_awardees with query «{name}» and limit {page_size}.
2. Each returned row is one award, not one person, and total counts awards, so count the people yourself.
3. While last_page is greater than the page already received, request the next page with the same arguments, until every page is read or {max_records} records have been collected. When total is greater than {max_records}, the surname is too common to list: stop paging, report the total, the people already found and ask for a first name, a patronymic or an award to narrow the search.
4. Keep only the rows whose surname really matches the query. A name that merely contains the query inside another word («Петренкова» for «Петренко») is a different surname: report such near matches separately and never count them as the requested person.

Answer in Ukrainian, with the direct answer first and the table after it:
- total is 0: no record matches this spelling. Say that the registry has no award record for the name as it is written and suggest checking the spelling or searching by the surname only. Do not state that the person was never awarded, because other spellings are outside this search.
- The request is a full name and total is greater than 0: answer «Так» with the number of awards, name the awards and the decree numbers, and mark posthumous awards.
- The request is a surname only: never confirm the identity of one person. Group the rows by person (full_name_nominative when it is present, otherwise full_name) and answer «Так, прізвище є в реєстрі: N осіб, M нагороджень», then list every person with the awards and the decree numbers. Add that the first name and the patronymic are needed to confirm a specific person, especially when the surname has several namesakes.

Use the table of the tool response as it is (rank, name as written in the decree, award with the posthumous marker, decree number, decree date) and follow the presentation rules of the server instructions. Never add a rank, an award, a decree or a person that the tool did not return.
PROMPT,
        );
    }

    /**
     * Trim the name and collapse the whitespace and the wrapping quotes around it.
     */
    private function normalizeName(string $name): string
    {
        $name = trim($name, " \t\n\r\0\x0B«»\"'“”„");

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }
}
