<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\CommandPalette;

use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static string run(string $output, ?int $limit = null)
 */
final class RedactCommandPaletteOutputAction
{
    use AsFake;
    use AsObject;

    public const int OUTPUT_LIMIT = 4000;

    private const string REDACTION = '[redacted]';

    /**
     * @var list<string>
     */
    private const array SECRET_KEY_PARTS = [
        'secret',
        'token',
        'password',
        'passwd',
        'pwd',
        'credential',
        'private_key',
        'api_key',
        'access_key',
        'client_secret',
        'webhook_secret',
        'signing_secret',
    ];

    /**
     * Redacts the whole output first and only then truncates it, so a secret that straddles the
     * limit is never cut into a fragment the patterns no longer recognise.
     */
    public function handle(string $output, ?int $limit = null): string
    {
        $redacted = $this->redactBearerTokens($output);
        $redacted = $this->redactCredentialUrls($redacted);

        $redacted = collect(preg_split('/\r\n|\n|\r/', $redacted) ?: [])
            ->map(fn (string $line): string => $this->redactSecretLine($line))
            ->implode(PHP_EOL);

        return $limit === null ? $redacted : Str::limit($redacted, $limit, '');
    }

    private function redactBearerTokens(string $output): string
    {
        return (string) preg_replace(
            '/\bBearer\s+[A-Za-z0-9._~+\/=-]{8,}\b/',
            'Bearer ' . self::REDACTION,
            $output,
        );
    }

    private function redactCredentialUrls(string $output): string
    {
        return (string) preg_replace(
            '/\b([a-z][a-z0-9+.-]*:\/\/)([^:\s\/@]+):([^@\s\/]+)@/i',
            '$1$2:' . self::REDACTION . '@',
            $output,
        );
    }

    private function redactSecretLine(string $line): string
    {
        foreach (self::SECRET_KEY_PARTS as $secretKeyPart) {
            if (! str_contains(mb_strtolower($line), $secretKeyPart)) {
                continue;
            }

            $line = (string) preg_replace(
                '/^(\s*[A-Za-z0-9_.-]*(?:secret|token|password|passwd|pwd|credential|private_key|api_key|access_key|client_secret|webhook_secret|signing_secret)[A-Za-z0-9_.-]*\s*[:=]\s*)(.*)$/i',
                '$1' . self::REDACTION,
                $line,
            );
            $line = (string) preg_replace(
                '/([\'"]?(?:secret|token|password|passwd|pwd|credential|private_key|api_key|access_key|client_secret|webhook_secret|signing_secret)[A-Za-z0-9_.-]*[\'"]?\s*=>\s*)([^,\]}]+)/i',
                '$1' . self::REDACTION,
                $line,
            );
        }

        return $line;
    }
}
