<?php
declare(strict_types=1);

use Attlaz\Adapter\Base\Model\Connection\AdapterRegistrar;
use Attlaz\Adapter\Base\SftpFactory;
use Attlaz\Adapter\Base\SqlFactory;
use Attlaz\Adapter\Base\SshFactory;

AdapterRegistrar::register(
    '2cy9PmP2r5FUecbAWMvdWx3ju3v',
    __DIR__ . DIRECTORY_SEPARATOR . 'src',
    SshFactory::class
);
AdapterRegistrar::register(
    '2cy9PPyqHgbhvGfxKrCAuYws0tp',
    __DIR__ . DIRECTORY_SEPARATOR . 'src',
    SftpFactory::class
);
AdapterRegistrar::register(
    '2cy9PdLzCKXQX7HU2StCH7lXp2P',
    __DIR__ . DIRECTORY_SEPARATOR . 'src',
    SqlFactory::class
);
