<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'в очереди',
            self::Delivered => 'доставлен',
            self::Failed => 'ошибка',
        };
    }
}
