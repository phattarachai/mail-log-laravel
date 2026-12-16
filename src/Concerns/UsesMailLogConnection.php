<?php

declare(strict_types=1);

namespace Phattarachai\MailLogLaravel\Concerns;

use Phattarachai\MailLogLaravel\Support\MailLogDatabase;

/**
 * Keeps a Mail Log model on `mail-log.connection` whatever the default connection is when it is used.
 */
trait UsesMailLogConnection
{
    public function getConnectionName(): ?string
    {
        return MailLogDatabase::connectionName() ?? $this->connection;
    }
}
