<?php

namespace App\Filament\Admin\Resources\Awardees\Pages;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Models\Award;
use App\Models\Decree;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAwardee extends CreateRecord
{
    public const string DECREE_QUERY_PARAMETER = 'decree_id';

    public const string AWARD_QUERY_PARAMETER = 'award_id';

    protected static string $resource = AwardeeResource::class;

    public function getTitle(): string
    {
        return __('Add awardee');
    }

    protected static bool $canCreateAnother = false;

    protected function afterFill(): void
    {
        $prefill = array_filter([
            'decree_id' => $this->resolveQueryParameterId(Decree::class, self::DECREE_QUERY_PARAMETER),
            'award_id' => $this->resolveQueryParameterId(Award::class, self::AWARD_QUERY_PARAMETER),
        ], static fn (?int $id): bool => $id !== null);

        if ($prefill === []) {
            return;
        }

        $this->form->fill([
            ...$this->data,
            ...$prefill,
        ]);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function resolveQueryParameterId(string $model, string $parameter): ?int
    {
        $value = request()->query($parameter);

        if (! is_scalar($value)) {
            return null;
        }

        $id = filter_var((string) $value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($id === false) {
            return null;
        }

        return $model::query()->whereKey($id)->exists() ? $id : null;
    }
}
