<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Enums;

/**
 * The state a single dashboard health outcome (a setup check, a content
 * check, or a registered extension health check) can be in, ranked by how
 * urgently an operator should look at it.
 *
 * Non-healthy outcomes always render before healthy ones; {@see rank()}
 * defines the order between them.
 */
enum HealthOutcomeStatus: string
{
    /** An executed check reported a critical failure. */
    case Failing = 'failing';

    /** An executed check reported a non-critical failure, or a check is incomplete. */
    case Warning = 'warning';

    /** A declared check only satisfies its contract and asserts nothing. */
    case Unknown = 'unknown';

    /** A declared check could not be resolved or run at all. */
    case Unavailable = 'unavailable';

    /** The check passed. */
    case Healthy = 'healthy';

    public function isHealthy(): bool
    {
        return $this === self::Healthy;
    }

    /**
     * Lower numbers render first among non-healthy outcomes; Healthy always
     * sorts last.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Failing => 0,
            self::Warning => 1,
            self::Unknown => 2,
            self::Unavailable => 3,
            self::Healthy => 4,
        };
    }

    public function dotColorClass(): string
    {
        return match ($this) {
            self::Failing => 'bg-red-500',
            self::Warning => 'bg-amber-500',
            self::Unknown, self::Unavailable => 'bg-gray-400',
            self::Healthy => 'bg-green-500',
        };
    }
}
