<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data;

use BackedEnum;
use Capell\Admin\Support\Permissions\CapellAbility;
use Capell\Diagnostics\Enums\CommandPaletteDanger;
use Capell\Diagnostics\Enums\CommandPaletteType;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelData\Data;

final class CommandPaletteCommandData extends Data
{
    /**
     * @param  array<int, CommandPaletteParameterData>  $parameters
     * @param  array<int, string>  $keywords
     */
    public function __construct(
        public string $id,
        public string $label,
        public CommandPaletteType $type,
        public ?string $description = null,
        public null|string|BackedEnum $icon = null,
        public ?string $url = null,
        public ?string $command = null,
        public ?string $ability = null,
        public ?string $viewAbility = null,
        public CommandPaletteDanger $danger = CommandPaletteDanger::Safe,
        public bool $requiresConfirmation = false,
        public array $parameters = [],
        public array $keywords = [],
        public ?string $group = null,
        public int $sort = 50,
        public bool $runInBackground = false,
    ) {}

    /** A command may name an ability its package defined, or a permission. A permission is asked of Capell's own roles. */
    public function mayBeRunBy(Authenticatable $user): bool
    {
        return $this->ability === null || (Gate::has($this->ability)
            ? Gate::forUser($user)->allows($this->ability)
            : CapellAbility::allowsFor($user, $this->ability));
    }
}
