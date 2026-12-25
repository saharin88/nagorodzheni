<?php

namespace App\Filament\Concerns;

use Filament\Tables\Contracts\HasTable;

trait ReadsSingleSelectedTableFilter
{
    protected static function getSingleSelectedFilterId(HasTable $livewire, string $filterName): ?int
    {
        $state = $livewire->getTableFilterState($filterName);

        if (! is_array($state) || ! is_array($state['values'] ?? null)) {
            return null;
        }

        $values = array_values(array_filter(
            $state['values'],
            static fn (mixed $value): bool => $value !== null && $value !== '',
        ));

        if (count($values) !== 1) {
            return null;
        }

        $id = filter_var($values[0], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $id === false ? null : $id;
    }
}
