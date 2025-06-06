<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Sql;

class RemoveResult
{
    public function __construct(public readonly int $removedRows)
    {
    }
}
