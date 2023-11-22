<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper\Remove;

use Echron\DataTypes\BasicObject;

class MysqlHelperRemoveEntity extends BasicObject
{

    public function __construct(private readonly array $fieldValues)
    {
    }

    public function getFieldValues(): array
    {
        return $this->fieldValues;
    }
}
