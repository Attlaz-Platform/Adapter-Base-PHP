<?php
declare(strict_types=1);

namespace App\Helper;

use Attlaz\Adapter\Base\Model\Error\AdapterConnectionException;
use Attlaz\Adapter\Base\SshConnection;
use Echron\Tools\StringHelper;
use PHPUnit\Framework\TestCase;

class SshConnectionTest extends TestCase
{
    public function testUnableToConnectBecauseOfNoCredentials()
    {
        $connectionId = StringHelper::generateRandom();
        $connectionName = StringHelper::generateRandom(4);

        $this->expectException(AdapterConnectionException::class);
        $this->expectExceptionMessage('[Connection ' . $connectionName . ' (id: ' . $connectionId . ')] Unable to connect: Unable to authenticate (no username defined)');

        $ssh = new SshConnection($connectionId, $connectionName, 'unknownhost.com');
        $ssh->connect();
    }

    public function testUnableToConnectBecauseOfUnknownHost()
    {
        $connectionId = StringHelper::generateRandom();
        $connectionName = StringHelper::generateRandom(4);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('[Connection ' . $connectionName . ' (id: ' . $connectionId . ')] Unable to connect: Unable to authenticate (unknown reason)');

        $ssh = new SshConnection($connectionId, $connectionName, 'unknownhost.com');
        $ssh->authenticate('username', 'password');
        $ssh->connect();
    }

    public function testUnableToConnectBecauseOfTimeout()
    {
        $connectionId = StringHelper::generateRandom();
        $connectionName = StringHelper::generateRandom(4);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('[Connection ' . $connectionName . ' (id: ' . $connectionId . ')] Unable to connect: timeout');

        $ssh = new SshConnection($connectionId, $connectionName, 'vijgeblad-web002.srv.vmw.stone-is.net', 22, 1);
        $ssh->authenticateWithKeyFile('vijgeblad', __DIR__ . \DIRECTORY_SEPARATOR . 'laptop.ppk');
        $ssh->connect();
    }

    public function testUnableToConnectBecauseOfRefusal()
    {
        $connectionId = StringHelper::generateRandom();
        $connectionName = StringHelper::generateRandom(4);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('[Connection ' . $connectionName . ' (id: ' . $connectionId . ')] Unable to connect: connection refused');

        $ssh = new SshConnection($connectionId, $connectionName, 'vijgeblad-web002.srv.vmw.stone-is.net', 22, 100);
        $ssh->authenticateWithKeyFile('vijgeblad', __DIR__ . \DIRECTORY_SEPARATOR . 'laptop.ppk');
        $ssh->connect();
    }


}
