<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Enums;

/** What Capell can suggest for a faster, safer site. The most urgent stand first. */
enum Improvement: string
{
    case Disk = 'disk';
    case Debug = 'debug';
    case Queue = 'queue';
    case StoredPages = 'stored_pages';
    case Opcache = 'opcache';
    case FirstBuilds = 'first_builds';
    case Cache = 'cache';

    public function label(): string
    {
        return __('capell-diagnostics::improvements.' . $this->value . '.label');
    }

    public function gain(): string
    {
        return __('capell-diagnostics::improvements.' . $this->value . '.gain');
    }
}
