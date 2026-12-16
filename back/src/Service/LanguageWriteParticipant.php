<?php

declare(strict_types=1);

namespace SymSvel\Module\Languages\Service;

use Doctrine\DBAL\Connection;

/**
 * Synchronous runtime visibility-write boundary. A consuming module may
 * surround the metadata mutation with its own lock and transaction.
 * Exactly one participant is supported; invoke the callback once or refuse.
 * Setup-only initial primary configuration is not a runtime visibility edit.
 */
interface LanguageWriteParticipant
{
    /** @param callable():array{iso_code:string,active:bool,pre_open:bool} $write
     * @return array{iso_code:string,active:bool,pre_open:bool}
     */
    public function write(Connection $connection,callable $write): array;
}
