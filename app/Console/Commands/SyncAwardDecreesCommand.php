<?php

namespace App\Console\Commands;

use App\Contracts\AwardDecreeSynchronizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('decrees:sync {--from= : The first day of the period to search the decrees for (Y-m-d)} {--to= : The last day of the period to search the decrees for (Y-m-d)}')]
#[Description('Import the decrees about state awards that the President has published recently')]
class SyncAwardDecreesCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AwardDecreeSynchronizer $synchronizer): int
    {
        try {
            $dateFrom = $this->parseDateOption('from', $this->option('from'));
            $dateTo = $this->parseDateOption('to', $this->option('to'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        if ($dateFrom === null && $dateTo !== null) {
            $this->error(__('The --from option is required when the --to option is given.'));

            return self::FAILURE;
        }
        if ($dateFrom !== null && $dateTo === null) {
            $dateTo = now()->toDateString();
        }
        if ($dateFrom !== null && $dateFrom > $dateTo) {
            $this->error(__('The period start date must not be later than its end date.'));

            return self::FAILURE;
        }
        $this->info(__('Looking for the new decrees about state awards...'));
        $result = $dateFrom === null
            ? $synchronizer->sync()
            : $synchronizer->sync($dateFrom, $dateTo);
        $this->info(__('New decrees added: :count', ['count' => $result['added']]));
        $this->info(__('Imported awardees: :count', ['count' => $result['awardees']]));
        $this->info(__('Linked amendments: :count', ['count' => $result['amendments']]));
        if ($result['skipped'] > 0) {
            $this->error(__('Decrees skipped because of errors: :total', ['total' => $result['skipped']]));
        }
        if ($result['failedSearches'] > 0) {
            $this->error(__('Failed decree searches: :count', ['count' => $result['failedSearches']]));
        }

        return self::SUCCESS;
    }

    /**
     * Read a date of the period the searches are limited to.
     *
     * @throws InvalidArgumentException when the value is not a date in the Y-m-d format
     */
    private function parseDateOption(string $name, mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        if (preg_match('/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})$/', $value, $parts) !== 1
            || ! checkdate((int) $parts['month'], (int) $parts['day'], (int) $parts['year'])
        ) {
            throw new InvalidArgumentException(__('The --:option option must be a date in the Y-m-d format: :value', [
                'option' => $name,
                'value' => $value,
            ]));
        }

        return $value;
    }
}
