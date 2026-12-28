<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support;

use Capell\Core\Facades\CapellCore;
use Capell\Diagnostics\Providers\DiagnosticsServiceProvider;
use Closure;
use Croustibat\FilamentJobsMonitor\QueueMonitorProvider;
use Illuminate\Events\Dispatcher;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use ReflectionFunction;

/**
 * Laravel loads the jobs monitor, a library of this package, whenever the package is on disk. Its listeners then write
 * a row for every queued job, and fail the job where the table was never made. This lets them run only while
 * Diagnostics is on.
 */
final class QueueMonitorListeners
{
    public static function followExtensionState(Dispatcher $events): void
    {
        foreach ([JobProcessing::class, JobProcessed::class, JobFailed::class, JobExceptionOccurred::class] as $event) {
            $listeners = $events->getRawListeners()[$event] ?? [];
            $events->forget($event);

            foreach (is_array($listeners) ? $listeners : [] as $listener) {
                $events->listen($event, self::belongsToMonitor($listener) ? self::whileOn($listener) : $listener);
            }
        }
    }

    /** @phpstan-assert-if-true Closure $listener */
    private static function belongsToMonitor(mixed $listener): bool
    {
        return $listener instanceof Closure
            && new ReflectionFunction($listener)->getClosureScopeClass()?->getName() === QueueMonitorProvider::class;
    }

    private static function whileOn(Closure $listener): Closure
    {
        return static function (JobProcessing|JobProcessed|JobFailed|JobExceptionOccurred $event) use ($listener): void {
            if (CapellCore::isPackageEnabled(DiagnosticsServiceProvider::$packageName)) {
                $listener($event);
            }
        };
    }
}
