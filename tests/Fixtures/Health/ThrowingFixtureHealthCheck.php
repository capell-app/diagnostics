<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Tests\Fixtures\Health;

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Illuminate\Support\Collection;
use Override;
use RuntimeException;

final class ThrowingFixtureHealthCheck implements ChecksExtensionHealth
{
    #[Override]
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }

    /**
     * @return Collection<int, mixed>
     */
    public static function runDiagnostics(): Collection
    {
        throw new RuntimeException('check exploded at /private/capell/credentials.php with token=test-private-token');
    }
}
