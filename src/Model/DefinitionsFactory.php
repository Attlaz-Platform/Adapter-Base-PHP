<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model;

use Attlaz\Project\App\Config;

interface DefinitionsFactory
{
    public function getDefinitions(Config $config = null): array;
}
