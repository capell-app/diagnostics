<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data;

use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;

final class CommandPaletteRunData extends Data
{
    public function __construct(
        public readonly int $id,
        public readonly string $label,
        public readonly string $status,
        public readonly ?string $ranBy,
        public readonly CarbonInterface $startedAt,
        public readonly ?string $answer,
    ) {}
}
