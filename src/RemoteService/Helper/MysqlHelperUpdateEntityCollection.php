<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Echron\DataTypes\BasicCollection;

class MysqlHelperUpdateEntityCollection extends BasicCollection
{

    public function __construct(private readonly string $table)
    {
        parent::__construct();
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function addEntity(MysqlHelperUpdateEntity $entity): int
    {
        return $this->addToCollection($entity);
    }

    function jsonSerialize(): array
    {
        $data = [
            'table' => $this->table,
            'entries' => [],
        ];
        /** @var MysqlHelperUpdateEntity $entity */
        foreach ($this->getIterator() as $entity) {
            $data['entries'][] = get_object_vars($entity);
        }
        return $data;
    }

}
