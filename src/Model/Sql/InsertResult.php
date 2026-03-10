<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Sql;

class InsertResult
{
    public int $affectedRows;
    public int|string|null $lastInsertedId = null;
}
