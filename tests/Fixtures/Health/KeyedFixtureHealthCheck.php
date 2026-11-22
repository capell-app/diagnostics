<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Tests\Fixtures\Health;

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Illuminate\Support\Collection;
use Override;

final class KeyedFixtureHealthCheck implements ChecksExtensionHealth
{
    #[Override]
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }

    /**
     * @return Collection<int, bool>
     */
    public static function runDiagnostics(?string $key = null): Collection
    {
        return collect([$key === 'fixture.keyed']);
    }
}
