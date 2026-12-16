<?php

declare(strict_types=1);

namespace Phattarachai\MailLogLaravel\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * The connection Mail Log's tables live on: `mail-log.connection`, else the app's default.
 */
final class MailLogDatabase
{
    public static function connectionName(): ?string
    {
        $name = config('mail-log.connection');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public static function connection(): ConnectionInterface
    {
        return DB::connection(self::connectionName());
    }
}
