<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Visits;

use Capell\Admin\Support\SiteScope;
use Capell\Diagnostics\Data\Visits\SpeedData;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\Visits\VisitSettings;
use Capell\Diagnostics\Support\Visits\WeightedVisits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * How long visitors wait on the sites the signed-in person may see.
 *
 * @method static SpeedData run(int $days = 7, ?int $siteId = null)
 */
final class BuildSiteSpeedSummaryAction
{
    use AsFake;
    use AsObject;

    /** With fewer recorded visits than this a figure would be a guess. */
    public const int ENOUGH_VISITS = 20;

    private const int ENOUGH_VISITS_A_DAY = 5;

    private const float MOST_VISITORS = 0.75;

    public function handle(int $days = 7, ?int $siteId = null): SpeedData
    {
        $all = new WeightedVisits;
        $byDay = [];
        $recorded = [];

        // One row for each different time, so a busy site does not send every visit to PHP.
        $this->answered($days, $siteId)
            ->selectRaw('day, milliseconds, sum(weight) as visits, count(*) as recorded')
            ->groupBy('day', 'milliseconds')
            ->toBase()
            ->cursor()
            ->each(function (object $row) use ($all, &$byDay, &$recorded): void {
                $day = substr((string) $row->day, 0, 10);
                $byDay[$day] ??= new WeightedVisits;
                $byDay[$day]->add((int) $row->milliseconds, (int) $row->visits);
                $recorded[$day] = ($recorded[$day] ?? 0) + (int) $row->recorded;
                $all->add((int) $row->milliseconds, (int) $row->visits);
            });

        $trend = [];

        for ($ago = $days - 1; $ago >= 0; $ago--) {
            $day = CarbonImmutable::now()->subDays($ago)->toDateString();
            $trend[$day] = ($recorded[$day] ?? 0) >= self::ENOUGH_VISITS_A_DAY ? $byDay[$day]->within(self::MOST_VISITORS) : null;
        }

        return new SpeedData(
            milliseconds: array_sum($recorded) >= self::ENOUGH_VISITS ? $all->within(self::MOST_VISITORS) : null,
            slowPages: $this->slowPages($days, $siteId),
            days: $trend,
            recorded: array_sum($recorded),
        );
    }

    private function slowPages(int $days, ?int $siteId): int
    {
        $slow = $this->answered($days, $siteId)
            ->where('milliseconds', '>=', VisitSettings::slowMilliseconds())
            ->select('address')
            ->groupBy('address')
            ->havingRaw('sum(weight) >= ?', [BuildSpeedAndErrorsAction::MORE_THAN_ONCE])
            ->toBase();

        return $slow->newQuery()->fromSub($slow, 'slow')->count();
    }

    /** @return Builder<PageVisit> visits that got the page they asked for */
    private function answered(int $days, ?int $siteId): Builder
    {
        return SiteScope::applyForCurrentActor(PageVisit::query())
            ->where('day', '>=', PageVisit::firstDay($days))
            ->when($siteId !== null, fn (Builder $query): Builder => $query->where('site_id', $siteId))
            ->where('status', '<', 400);
    }
}
