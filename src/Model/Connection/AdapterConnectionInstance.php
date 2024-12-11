<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

interface AdapterConnectionInstance
{
    public function getId(): string;

    public function getName(): string;
}
