<?php
declare(strict_types=1);

use Attlaz\Adapter\Base\Model\Connection\AdapterRegistrar;
use Attlaz\Adapter\Base\SqlFactory;
use Attlaz\Adapter\Base\SshFactory;

AdapterRegistrar::register('Ssh', __DIR__ . DIRECTORY_SEPARATOR . 'src', SshFactory::class);
AdapterRegistrar::register('Sql', __DIR__ . DIRECTORY_SEPARATOR . 'src', SqlFactory::class);
