<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Enums;

use Filament\Support\Contracts\HasLabel;

enum QueueOperationStatus: string implements HasLabel
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Running = 'running';
    case Pending = 'pending';
    case Processing = 'processing';
    case Delayed = 'delayed';

    public function getLabel(): string
    {
        return __('capell-diagnostics::package.queue_operations_status_' . $this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Succeeded => 'success',
            self::Failed => 'danger',
            self::Running, self::Processing => 'warning',
            self::Delayed => 'gray',
            self::Pending => 'primary',
        };
    }
}
