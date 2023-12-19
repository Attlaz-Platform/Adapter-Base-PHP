<?php
declare(strict_types=1);

namespace App\Helper;

use Attlaz\Adapter\Base\RemoteService\SqlRemoteService;
use Laminas\Db\Exception\ErrorException;
use PHPUnit\Framework\TestCase;

class SqlTest extends TestCase
{
    public function testBasicQuery()
    {


        $sql = new SqlRemoteService('vijgeblad_preinstalled_magento', 'app', '9pupXMek9UYHlQho6mwp41oMBb2xensI', '127.0.0.1', 3306);

        $logger = new \Monolog\Logger('test');
        $sql->setLogger($logger);

        $sql->useSSHTunnel(__DIR__ . \DIRECTORY_SEPARATOR . 'laptop.ppk', 'app', 'vijgeblad.hypernode.io', 22);

        $result = $sql->query('SELECT * FROM core_config_data');

        $this->assertEquals(1420, \count($result));

    }

    public function testInvalidAuthentication()
    {
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessageMatches("/Access denied");

        $sql = new SqlRemoteService('vijgeblad_preinstalled_magento', 'app', 'invalidpassword', '127.0.0.1', 3306);

        $logger = new \Monolog\Logger('test');
        $sql->setLogger($logger);

        $sql->useSSHTunnel(__DIR__ . \DIRECTORY_SEPARATOR . 'laptop.ppk', 'app', 'vijgeblad.hypernode.io');

        $result = $sql->query('SELECT * FROM core_config_data');

        $this->assertEquals(1420, \count($result));

    }

}
