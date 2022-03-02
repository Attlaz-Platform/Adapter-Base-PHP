<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper\Remove;

use Echron\DataTypes\BasicCollection;

class MysqlHelperRemoveEntityCollection extends BasicCollection
{
    private string $table;
    private array $fields;

    public function __construct(string $table, array $fields)
    {
        parent::__construct();
        $this->table = $table;
        $this->fields = $fields;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function getFields(): array
    {
        return $this->fields;
    }

    public function addEntity(MysqlHelperRemoveEntity $entity)
    {
        return $this->addToCollection($entity);
    }

    public function current(): MysqlHelperRemoveEntity
    {
        return parent::current();
    }
}
