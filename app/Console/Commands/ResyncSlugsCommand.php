<?php

namespace App\Console\Commands;

use App\Contracts\AwardeeSlugGenerator;
use App\Contracts\AwardSlugGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Rebuild the stored slugs after the transliteration rules change.
 *
 * The slugs are stored, so a corrected transliteration does not reach the records that
 * already exist: the observers only fill an empty column. This command walks the
 * records of every slugged model and rewrites the slugs that no longer match their
 * name. It is idempotent, so it can be run again after the next rule change.
 */
#[Signature('slugs:resync {--dry-run : Show the changes without writing them}')]
#[Description('Rebuild the award and awardee slugs from their names per постанова КМУ № 55')]
class ResyncSlugsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AwardSlugGenerator $awards, AwardeeSlugGenerator $awardees): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->comment(__('Dry run: nothing is written.'));
        }

        $this->report(__('Awards'), $awards, $dryRun);
        $this->report(__('Awardees'), $awardees, $dryRun);

        return self::SUCCESS;
    }

    /**
     * Rebuild the slugs of one entity and print what changed.
     */
    private function report(string $entity, AwardSlugGenerator|AwardeeSlugGenerator $generator, bool $dryRun): void
    {
        $result = $generator->resync($dryRun);

        $this->info($dryRun
            ? __(key: ':entity: checked :checked, to update :updated', replace: [
                'entity' => $entity,
                'checked' => $result['checked'],
                'updated' => $result['updated'],
            ])
            : __(key: ':entity: checked :checked, updated :updated', replace: [
                'entity' => $entity,
                'checked' => $result['checked'],
                'updated' => $result['updated'],
            ]));

        foreach ($result['samples'] as $sample) {
            $this->line("  {$sample['from']} -> {$sample['to']}");
        }
    }
}
