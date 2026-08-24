<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data\Dashboard;

use Capell\Diagnostics\Enums\HealthOutcomeStatus;
use Spatie\LaravelData\Data;

/**
 * A single scoped outcome contributing to the dashboard site-health summary,
 * projected from a setup check, a content check, or a registered extension
 * health check into one common shape.
 */
final class SiteHealthOutcomeData extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly HealthOutcomeStatus $status,
        public readonly ?string $reason = null,
        public readonly ?string $actionUrl = null,
        public readonly ?string $actionLabel = null,
    ) {}
}
