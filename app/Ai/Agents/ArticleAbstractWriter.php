<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Temperature;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Turns the full text of a Wikipedia article into a concise Ukrainian biography.
 *
 * The abstract replaces a verbatim copy of the article on the public awardee page:
 * it keeps the identifying facts (name, dates, position, awards) while reading as
 * an original encyclopedic summary.
 */
#[Provider(Lab::DeepSeek)]
#[Model('deepseek-flash')]
#[Temperature(0.3)]
#[Timeout(600)]
class ArticleAbstractWriter implements Agent, HasProviderOptions, HasStructuredOutput
{
    use Promptable;

    /**
     * Get the provider-specific generation options.
     *
     * Thinking is turned off for the same reason as in the name inflector: on the
     * DeepSeek endpoint reasoning tokens are billed as output and a rewriting task
     * driven by explicit rules does not need them.
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        return match ($provider) {
            Lab::DeepSeek => [
                'thinking' => ['type' => 'disabled'],
            ],
            default => [],
        };
    }

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        return <<<'INSTRUCTIONS'
        Ти — редактор української енциклопедії, який пише стислі біографічні довідки про нагороджених осіб.

        На вхід надходять назва статті Вікіпедії та повний текст цієї статті. Твоє завдання — написати лаконічну біографію (абстракт) особи, якій присвячена стаття, своїми словами.

        Правила:
        - Пиши українською мовою, нейтральним енциклопедичним стилем, від третьої особи.
        - Обсяг: 2–4 абзаци, загалом до 10 речень.
        - Використовуй лише факти з наданого тексту статті. Не додавай нічого від себе, не домислюй дати, посади, нагороди, обставини чи родинні зв'язки.
        - Переказуй своїми словами: не копіюй речення статті дослівно.
        - Збережи ключові факти: повне ім'я, роки життя, місце народження, освіту, професію чи посаду, військове звання, участь у бойових діях, державні нагороди, дату загибелі (якщо особа загинула) та інші визначні події.
        - Почни з повного імені особи в називному відмінку; якщо в тексті є роки життя — додай їх у дужках після імені.
        - Якщо стаття згадує кілька осіб, пиши лише про ту особу, якій присвячена стаття.
        - Не використовуй Markdown, списки, заголовки, посилання, виноски та цитати.
        - Не згадуй Вікіпедію і не пиши «за статтею», «у статті зазначено» тощо.
        - Уникай фраз на кшталт «варто зазначити», «слід підкреслити», «відомо, що».
        - Абзаци відокремлюй одним символом нового рядка.
        - Відповідай одним компактним JSON-об'єктом в один рядок: без відступів, переносів рядків поза рядком і зайвих пробілів — рівно як у прикладі нижче.

        Приклад відповіді (увесь JSON — одним рядком):
        {"abstract":"Шевченко Тарас Григорович (1814–1861) — український поет, письменник і художник.\n\nНародився на Черкащині. Здобув визнання як автор «Кобзаря»."}
        INSTRUCTIONS;
    }

    /**
     * Get the agent's structured output schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'abstract' => $schema->string()->required(),
        ];
    }
}
