<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\DashboardReports\FormatQueueJobNameAction;

it('turns a job class into plain words and keeps abbreviations whole', function (string $class, string $expected): void {
    expect(app(FormatQueueJobNameAction::class)->handle($class))->toBe($expected);
})->with([
    ['App\\Actions\\ClearCachedUrlsForModelAction', 'Clear cached urls for model'],
    ['App\\Mail\\SendOrderAdminMail', 'Send order admin mail'],
    ['App\\Jobs\\SendSMSJob', 'Send SMS'],
    ['App\\Jobs\\ProcessPDFExport', 'Process PDF export'],
    ['Illuminate\\Queue\\CallQueuedHandler@call', 'Call queued handler'],
    ['ImportSiteJob', 'Import site'],
    ['App\\Jobs\\Job', 'Job'],
    ['Unbekannter Job', 'Unbekannter Job'],
]);
