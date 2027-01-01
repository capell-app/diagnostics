<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Visits;

use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\Visits\VisitSettings;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Removes the visits that are older than they are kept, in small portions so that no table is held for long.
 *
 * @method static int run(bool $onePortion = false)
 */
final class PrunePageVisitsAction
{
    use AsFake;
    use AsObject;

    private const int PORTION = 1000;

    public function handle(bool $onePortion = false): int
    {
        $before = now()->subDays(VisitSettings::retentionDays())->toDateString();
        $removed = 0;

        do {
            $ids = PageVisit::query()->where('day', '<', $before)->limit(self::PORTION)->pluck('id');
            PageVisit::query()->whereKey($ids->all())->delete();
            $removed += $ids->count();
        } while (! $onePortion && $ids->count() === self::PORTION);

        return $removed;
    }
}
