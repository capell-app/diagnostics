<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Enums;

/**
 * The scoped headline shown on the dashboard site-health summary. Deliberately
 * coarser than {@see HealthOutcomeStatus}: it exists so the widget can lead
 * with one honest word instead of a single opaque "all good" claim while an
 * included check is failing, warning, unknown, or unavailable.
 */
enum SiteHealthHeadline: string
{
    /** At least one check is failing or could not be resolved at all. */
    case NeedsAttention = 'needs_attention';

    /** At least one check is a warning or an unimplemented stub. */
    case Review = 'review';

    /** Every included check passed. */
    case Healthy = 'healthy';

    public function label(): string
    {
        return match ($this) {
            self::NeedsAttention => (string) __('capell-diagnostics::package.dashboard_headline_needs_attention'),
            self::Review => (string) __('capell-diagnostics::package.dashboard_headline_review'),
            self::Healthy => (string) __('capell-diagnostics::package.dashboard_headline_healthy'),
        };
    }

    public function dotColorClass(): string
    {
        return match ($this) {
            self::NeedsAttention => 'bg-red-500',
            self::Review => 'bg-amber-500',
            self::Healthy => 'bg-green-500',
        };
    }

    public function badgeColorClass(): string
    {
        return match ($this) {
            self::NeedsAttention => 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
            self::Review => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
            self::Healthy => 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
        };
    }
}
