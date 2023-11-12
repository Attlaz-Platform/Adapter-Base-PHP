<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper\Remove;

use Echron\DataTypes\BasicCollection;

class MysqlHelperRemoveEntityCollection extends BasicCollection
{

    public function __construct(private readonly string $table, private readonly array $fields)
    {
        parent::__construct();

    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function getFields(): array
    {
        return $this->fields;
    }

    public function addEntity(MysqlHelperRemoveEntity $entity): int
    {
        return $this->addToCollection($entity);
    }

}
