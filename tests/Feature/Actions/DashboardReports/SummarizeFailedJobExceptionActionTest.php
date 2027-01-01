<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\DashboardReports\SummarizeFailedJobExceptionAction;

it('summarizes a failed job exception without stack trace or payload details', function (): void {
    $summary = SummarizeFailedJobExceptionAction::run(
        "RuntimeException: Could not process webhook {\"token\":\"secret\"} in /var/www/html/app/Jobs/ProcessWebhook.php:42\n"
        . "#0 /var/www/html/vendor/laravel/framework/src/Illuminate/Queue/CallQueuedHandler.php(59): App\\Jobs\\ProcessWebhook->handle()\n"
        . '#1 {main}',
    );

    expect($summary)->toBe('RuntimeException: Could not process webhook')
        ->and($summary)->not->toContain('/var/www/html')
        ->and($summary)->not->toContain('token')
        ->and($summary)->not->toContain('#0');
});

it('uses a safe fallback when no exception was stored', function (): void {
    expect(SummarizeFailedJobExceptionAction::run(null))->toBe('Unknown exception');
});

it('hides passwords and keys in the words of an error', function (string $message, string $secret): void {
    expect(SummarizeFailedJobExceptionAction::run('RuntimeException: ' . $message . " in /var/www/app/Job.php:42\n#0 {main}"))
        ->toStartWith('RuntimeException: ')
        ->not->toContain($secret);
})->with([
    'an address' => ['Could not reach https://shop:hunter2@api.example.test/orders', 'hunter2'],
    'a query' => ['GET https://api.example.test/orders?api_key=abc123 gave 401', 'abc123'],
    'a token' => ['Refused: token=abc123', 'abc123'],
    'a key by its form' => ['Invalid API key provided: ' . 'sk_' . 'test_' . str_repeat('c3', 12), str_repeat('c3', 12)],
]);
