<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support\Visits;

use Capell\Core\Octane\Resettable;
use Capell\Diagnostics\Actions\Visits\RecordPageVisitAction;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Events\Terminating;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Lottery;
use Override;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Times the visits to public pages. Before the answer goes out it only reads the clock and draws the lot; everything
 * that needs the database or the cache waits until the visitor has the page.
 */
final class VisitMeter implements Resettable
{
    /** @var array{Request, Response, int, bool}|null */
    private ?array $visit = null;

    public function listen(Dispatcher $events): void
    {
        $events->listen(RequestHandled::class, function (RequestHandled $event): void {
            $this->measure($event->request, $event->response);
        });
        $events->listen(Terminating::class, function (): void {
            $this->finish();
        });
    }

    #[Override]
    public function flushOctaneState(): void
    {
        $this->visit = null;
    }

    /** A request may answer another one inside it; the outer one is ready last, and it is the one somebody waited for. */
    private function measure(Request $request, Response $response): void
    {
        $this->visit = null;

        try {
            $started = $request->server('REQUEST_TIME_FLOAT');

            if (! is_numeric($started) || ! $request->isMethod('GET') || ! VisitSettings::enabled()) {
                return;
            }

            $milliseconds = max(0, (int) round((microtime(true) - (float) $started) * 1000));
            $alwaysKept = $response->isServerError() || $milliseconds >= VisitSettings::slowMilliseconds();

            if ($alwaysKept || Lottery::odds(1, VisitSettings::sampleRate())->choose() === true) {
                $this->visit = [$request, $response, $milliseconds, $alwaysKept];
            }
        } catch (Throwable) {
            // Measuring is never worth a broken page.
        }
    }

    private function finish(): void
    {
        $visit = $this->visit;
        $this->visit = null;

        if ($visit === null) {
            return;
        }

        try {
            resolve(RecordPageVisitAction::class)->handle(...$visit);
        } catch (Throwable) {
            // The visitor has the page. A site without this table yet, or without its database, must not
            // log an error for each visit as well.
        }
    }
}
