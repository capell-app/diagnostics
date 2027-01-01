<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support\Visits;

/**
 * Times with the number of visits each stands for. Slow visits are always kept and the others one in ten, so counting
 * rows would make every site look slow.
 */
final class WeightedVisits
{
    /** @var array<int, int> visits by milliseconds */
    private array $visits = [];

    public function add(int $milliseconds, int $weight): void
    {
        $this->visits[$milliseconds] = ($this->visits[$milliseconds] ?? 0) + $weight;
    }

    /** The time this share of the visits stayed within, or null without any visit. */
    public function within(float $share): ?int
    {
        $wanted = array_sum($this->visits) * $share;
        $counted = 0;
        ksort($this->visits);

        foreach ($this->visits as $milliseconds => $weight) {
            $counted += $weight;

            if ($counted >= $wanted) {
                return $milliseconds;
            }
        }

        return null;
    }
}
