<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper\Remove;

use Echron\DataTypes\BasicObject;

class MysqlHelperRemoveEntity extends BasicObject
{
    private $fieldValues;

    public function __construct(array $fieldValues)
    {
        $this->fieldValues = $fieldValues;
    }

    public function getFieldValues(): array
    {
        return $this->fieldValues;
    }
}
