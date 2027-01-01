<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Manifest;

use Capell\Core\Contracts\Extensions\ExtensionContribution;

final class SpeedAndErrorsPageContribution implements ExtensionContribution
{
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }
}
