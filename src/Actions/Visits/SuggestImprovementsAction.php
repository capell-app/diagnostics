<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Visits;

use Capell\Admin\Support\SiteScope;
use Capell\Core\Support\Health\DiskCapacityHealthCheck;
use Capell\Diagnostics\Data\Visits\ImprovementData;
use Capell\Diagnostics\Data\Visits\ImprovementsData;
use Capell\Diagnostics\Data\Visits\ServerFactsData;
use Capell\Diagnostics\Enums\Improvement;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\Visits\SpeedText;
use Capell\Diagnostics\Support\Visits\VisitSettings;
use Capell\Diagnostics\Support\Visits\WeightedVisits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * At most five things that would help, each with what was seen. What cannot be seen is named as not known.
 *
 * @method static ImprovementsData run(?ServerFactsData $server = null)
 */
final class SuggestImprovementsAction
{
    use AsFake;
    use AsObject;

    private const int SHOWN = 5;

    private const int DAYS = 7;

    /** Below this a cache in files or the database is quick enough. */
    private const int BUSY_VISITS_A_DAY = 5000;

    private const int ENOUGH_VISITS = 5;

    private const int MANY_FIRST_BUILDS = 10;

    private const float NEARLY_FULL = 0.05;

    /** A large disk with this much room is not nearly full, whatever share it is. */
    private const int ROOM_ENOUGH = 20 * 1024 ** 3;

    public function handle(?ServerFactsData $server = null): ImprovementsData
    {
        $server ??= ReadServerFactsAction::run();

        return new ImprovementsData(
            improvements: array_slice(array_values(array_filter([
                $this->disk($server),
                $this->debugMode(),
                $server->queueWorkerStopped === true ? new ImprovementData(Improvement::Queue, ['waiting' => $this->waiting($server->waitingJobs)]) : null,
                $this->storedPages(),
                $server->opcache === false ? new ImprovementData(Improvement::Opcache, ['time' => $this->usualBuildTime()]) : null,
                $this->firstBuilds($server),
                $this->cache(),
            ])), 0, self::SHOWN),
            unknown: array_values(array_filter([
                $server->freeDiskBytes === null ? (string) __('capell-diagnostics::improvements.unknown_disk') : null,
                $server->queueWorkerStopped === null ? (string) __('capell-diagnostics::improvements.unknown_queue') : null,
                $server->opcache === null ? (string) __('capell-diagnostics::improvements.unknown_opcache') : null,
            ])),
        );
    }

    private function disk(ServerFactsData $server): ?ImprovementData
    {
        if ($server->freeDiskBytes === null) {
            return null;
        }

        $configured = config('capell.health.disk.minimum_free_bytes', 1024 ** 3);
        $isShort = $server->freeDiskBytes < (is_numeric($configured) ? (int) $configured : 1024 ** 3);
        $isNearlyFull = $server->totalDiskBytes !== null
            && $server->freeDiskBytes < $server->totalDiskBytes * self::NEARLY_FULL
            && $server->freeDiskBytes < self::ROOM_ENOUGH;

        return $isShort || $isNearlyFull
            ? new ImprovementData(Improvement::Disk, ['free' => DiskCapacityHealthCheck::humanBytes((int) $server->freeDiskBytes)])
            : null;
    }

    /** Capell counts only jobs that wait in the database, so none counted is left unsaid. */
    private function waiting(int $jobs): string
    {
        return $jobs === 0 ? '' : ' ' . trans_choice('capell-diagnostics::improvements.queue.waiting', $jobs);
    }

    /** On a developer's own machine debug mode is what it should be. */
    private function debugMode(): ?ImprovementData
    {
        return config('app.debug') === true && ! app()->environment('local')
            ? new ImprovementData(Improvement::Debug, ['errors' => $this->number($this->visits()->where('status', '>=', 500)->count())])
            : null;
    }

    private function storedPages(): ?ImprovementData
    {
        return config('capell-html-cache.enabled', true) === true
            ? null
            : new ImprovementData(Improvement::StoredPages, ['time' => $this->usualBuildTime()]);
    }

    private function firstBuilds(ServerFactsData $server): ?ImprovementData
    {
        $isWarmed = config('capell-html-cache.deploy_warm.enabled', true) === true && ! $server->rebuildStopped;

        if ($isWarmed || config('capell-html-cache.enabled', true) !== true) {
            return null;
        }

        $builds = $this->visits()
            ->where('status', '<', 400)
            ->where('is_stored', false)
            ->where('milliseconds', '>=', VisitSettings::slowMilliseconds())
            ->sum('weight');

        return $builds >= self::MANY_FIRST_BUILDS
            ? new ImprovementData(Improvement::FirstBuilds, ['builds' => $this->number((int) $builds), 'time' => SpeedText::duration(VisitSettings::slowMilliseconds())])
            : null;
    }

    private function cache(): ?ImprovementData
    {
        $store = config('cache.default');
        $driver = is_string($store) ? config('cache.stores.' . $store . '.driver') : null;

        if (! in_array($driver, ['file', 'database'], true)) {
            return null;
        }

        // Counted over the days with visits, so a site that went live yesterday counts as busy as it is.
        $days = max(1, $this->visits()->distinct()->count('day'));
        $visits = intdiv((int) $this->visits()->sum('weight'), $days);

        return $visits >= self::BUSY_VISITS_A_DAY
            ? new ImprovementData(Improvement::Cache, [
                'visits' => $this->number($visits),
                'place' => __('capell-diagnostics::improvements.cache.place_' . $driver),
            ])
            : null;
    }

    /** Half of the pages that were built took this long or less. With a handful of visits that would be a guess. */
    private function usualBuildTime(): string
    {
        $times = new WeightedVisits;
        $recorded = 0;

        $this->visits()
            ->where('status', '<', 400)
            ->where('is_stored', false)
            ->selectRaw('milliseconds, sum(weight) as visits, count(*) as recorded')
            ->groupBy('milliseconds')
            ->toBase()
            ->cursor()
            ->each(static function (object $row) use ($times, &$recorded): void {
                $times->add((int) $row->milliseconds, (int) $row->visits);
                $recorded += (int) $row->recorded;
            });

        $usual = $recorded >= self::ENOUGH_VISITS ? $times->within(0.5) : null;

        return $usual === null ? __('capell-diagnostics::improvements.not_known') : SpeedText::duration($usual);
    }

    private function number(int $number): string
    {
        return (string) Number::format($number, locale: app()->getLocale());
    }

    /** @return Builder<PageVisit> */
    private function visits(): Builder
    {
        return SiteScope::applyForCurrentActor(PageVisit::query())->where('day', '>=', PageVisit::firstDay(self::DAYS));
    }
}
