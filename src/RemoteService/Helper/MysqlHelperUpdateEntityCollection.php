<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Echron\DataTypes\BasicCollection;

class MysqlHelperUpdateEntityCollection extends BasicCollection
{
    private string $table;

    public function __construct(string $table)
    {
        parent::__construct();
        $this->table = $table;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function addEntity(MysqlHelperUpdateEntity $entity)
    {
        return $this->addToCollection($entity);
    }

    public function current(): MysqlHelperUpdateEntity
    {
        return parent::current();
    }
}
