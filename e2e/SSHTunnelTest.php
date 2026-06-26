<?php
declare(strict_types=1);

namespace App\Helper;

use Attlaz\Adapter\Base\Helper\PortHelper;
use Attlaz\Adapter\Base\Model\Ssh\SSHTunnelConnection;
use Attlaz\Adapter\Base\RemoteService\Helper\SSHTunnel;
use PHPUnit\Framework\TestCase;

class SSHTunnelTest extends TestCase
{
    public function testConnectToSqlThroughSSHTunnel()
    {

        $tunnel = new SSHTunnel(__DIR__ . \DIRECTORY_SEPARATOR . 'laptop.ppk', 'app', 'vijgeblad.hypernode.io');

        $portAvailableAtStart = PortHelper::isPortAvailable('127.0.0.1', 3000);
        $this->assertTrue($portAvailableAtStart);

        $connection = new SSHTunnelConnection();
        $connection->localPort = 3000;
        $connection->localHost = '127.0.0.1';
        $connection->remoteHost = 'vijgeblad.hypernode.io';
        $connection->remotePort = 22;

        $tunnel->open($connection, true);

        $portAvailableAfterOpening = PortHelper::isPortAvailable('127.0.0.1', 3000);
        $this->assertFalse($portAvailableAfterOpening);

        $tunnel->close();
        $portAvailableAfterClosing = PortHelper::isPortAvailable('127.0.0.1', 3000);
        $this->assertTrue($portAvailableAfterClosing);


    }


}
