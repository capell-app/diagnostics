<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Visits;

use Capell\Core\Contracts\Health\ServerSettingsReader;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Support\Diagnostics\Checks\QueueWorkerCheck;
use Capell\Diagnostics\Data\Visits\ServerFactsData;
use Capell\HtmlCache\Support\Warm\StoredPagesRebuild;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Asks Core's own checks and PHP. Reads only; Capell never changes the server.
 *
 * @method static ServerFactsData run()
 */
final class ReadServerFactsAction
{
    use AsFake;
    use AsObject;

    public function handle(): ServerFactsData
    {
        $path = config('capell.health.disk.path');
        $path = is_string($path) && $path !== '' ? $path : storage_path();

        $queue = rescue(static fn (): array => resolve(QueueWorkerCheck::class)->check()->evidence, [], false);
        $waiting = $queue['waiting_jobs'] ?? [];

        return new ServerFactsData(
            opcache: $this->opcache(),
            freeDiskBytes: $this->bytes(@disk_free_space($path)),
            totalDiskBytes: $this->bytes(@disk_total_space($path)),
            queueWorkerStopped: match ($queue['state'] ?? null) {
                QueueWorkerCheck::STATE_STOPPED => true,
                QueueWorkerCheck::STATE_HEALTHY, QueueWorkerCheck::STATE_SHORT_OF_MEMORY, QueueWorkerCheck::STATE_SYNC => false,
                default => null,
            },
            waitingJobs: is_array($waiting) ? array_sum(array_filter($waiting, is_int(...))) : 0,
            rebuildStopped: SiteDomain::query()->enabled()->pluck('id')->contains(static fn (mixed $id): bool => is_int($id) && StoredPagesRebuild::hasStopped($id)),
        );
    }

    /** Off only when PHP itself says so. A server may keep its state to itself while OPcache runs. */
    private function opcache(): ?bool
    {
        if (resolve(ServerSettingsReader::class)->read()->opcacheEnabled) {
            return true;
        }

        $isOff = ! extension_loaded('Zend OPcache') || filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL) === false;

        return $isOff ? false : null;
    }

    private function bytes(float|false $bytes): ?float
    {
        return $bytes === false ? null : $bytes;
    }
}
