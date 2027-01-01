<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data\Visits;

use Capell\Diagnostics\Enums\Improvement;
use Spatie\LaravelData\Data;

final class ImprovementData extends Data
{
    /** @param array<string, string|int> $figures what was seen, for the reason */
    public function __construct(
        public readonly Improvement $improvement,
        public readonly array $figures = [],
    ) {}

    public function reason(): string
    {
        return __('capell-diagnostics::improvements.' . $this->improvement->value . '.reason', $this->figures);
    }

    /** @return list<string> */
    public function steps(): array
    {
        $steps = __('capell-diagnostics::improvements.' . $this->improvement->value . '.steps');

        return is_array($steps) ? array_values(array_filter($steps, is_string(...))) : [];
    }
}
