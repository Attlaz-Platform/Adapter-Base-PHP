<?php
declare(strict_types=1);

namespace App\Helper;

use Attlaz\Adapter\Base\SshConnection;
use PHPUnit\Framework\TestCase;

class SshConnectionTest extends TestCase
{
    public function testUnableToConnectBecauseOfNoCredentials()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Unable to connect: Unable to authenticate (no username defined)');

        $ssh = new SshConnection('id', 'name', 'unknownhost.com');
        $ssh->connect();
    }

    public function testUnableToConnectBecauseOfUnknownHost()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Unable to connect: Unable to authenticate (unknown reason)');

        $ssh = new SshConnection('id', 'name', 'unknownhost.com');
        $ssh->authenticate('username', 'password');
        $ssh->connect();
    }

    public function testUnableToConnectBecauseOfTimeout()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Unable to connect: timeout');

        $ssh = new SshConnection('id', 'name', 'vijgeblad-web002.srv.vmw.stone-is.net', 22, 100);
        $ssh->authenticateWithKeyFile('vijgeblad', __DIR__ . \DIRECTORY_SEPARATOR . 'laptop.ppk');
        $ssh->connect();
    }


}
