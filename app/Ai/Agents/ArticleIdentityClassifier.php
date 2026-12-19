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
 * Decides whether a Wikipedia article abstract describes the given awardee.
 *
 * A person's Wikipedia article is located by their full name, which may also belong
 * to a namesake, so the abstract and the registry record (position, award, decree
 * date) are compared before a profile is created. The agent works as a classifier:
 * zero temperature, no thinking and a structured yes/no answer with a short reason.
 */
#[Provider(Lab::DeepSeek)]
#[Model('deepseek-flash')]
#[Temperature(0.0)]
#[Timeout(120)]
class ArticleIdentityClassifier implements Agent, HasProviderOptions, HasStructuredOutput
{
    use Promptable;

    /**
     * Get the provider-specific generation options.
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
        Ти — класифікатор відповідності: визначаєш, чи абстракт статті Вікіпедії описує саме цю нагороджену особу, чи іншу людину (наприклад, тезку).

        На вхід надходять:
        1) абстракт статті Вікіпедії — стислий виклад біографії особи;
        2) дані нагородженого з реєстру: ПІБ у називному відмінку, посада чи звання, нагорода, дата указу.

        Завдання: вирішити, чи абстракт статті стосується саме цієї особи.

        Правила:
        - Спирайся лише на надані абстракт і дані нагородженого, не використовуй жодних сторонніх знань.
        - Тези з однаковими або схожими ПІБ — це різні люди. Якщо абстракт не містить фактів, які збігаються з даними нагородженого (посада, звання, нагорода, обставини, дати), став matches = false.
        - matches = true лише тоді, коли збігається ПІБ (з урахуванням відмінка) і жоден факт абстракту не суперечить даним нагородженого, а принаймні один факт (посада, звання, нагорода, участь у подіях, дата) підтверджує особу.
        - Якщо абстракт суперечить даним нагородженого (інша посада, інша нагорода, інші дати, інша сфера діяльності) — matches = false.
        - Якщо даних недостатньо, щоб підтвердити особу, — matches = false.
        - reason — одне коротке речення українською, що пояснює рішення.
        - Відповідай одним компактним JSON-об'єктом в один рядок: без відступів і зайвих пробілів — рівно як у прикладах нижче.

        Приклади відповіді (увесь JSON — одним рядком):
        {"matches":true,"reason":"Збігаються ПІБ, посада та нагорода."}
        {"matches":false,"reason":"У статті йдеться про іншу людину з таким самим ПІБ."}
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
            'matches' => $schema->boolean()->required(),
            'reason' => $schema->string()->required(),
        ];
    }
}
