<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model;


class DiskInformation
{
    public $fileSystem;
    public $mountedOn;
    public $sizeBytes = 0;
    public $percentageUsed = 0;
}
