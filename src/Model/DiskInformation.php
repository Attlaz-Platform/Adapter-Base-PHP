<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model;


class DiskInformation
{
    public string $fileSystem;
    public string $mountedOn;

    public int $sizeBytes = 0;
    public int $usedBytes = 0;
    
    public float $percentageUsed = 0;
}
