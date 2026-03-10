<?php
declare(strict_types=1);

namespace App\Helper;

use Attlaz\Adapter\Base\RemoteService\SqlRemoteService;
use Attlaz\AttlazMonolog\Model\Exception\ContextualException;
use PHPUnit\Framework\TestCase;

class SqlTest extends TestCase
{
    private function getEnvOrSkip(string $key): string
    {
        $value = \getenv($key);
        if ($value === false || $value === '') {
            $this->markTestSkipped('Environment variable ' . $key . ' is not set');
        }
        return $value;
    }

    private function createSqlService(): SqlRemoteService
    {
        $database = $this->getEnvOrSkip('SQL_TEST_DATABASE');
        $username = $this->getEnvOrSkip('SQL_TEST_USERNAME');
        $password = $this->getEnvOrSkip('SQL_TEST_PASSWORD');
        $host = $this->getEnvOrSkip('SQL_TEST_HOST');
        $port = (int) ($this->getEnvOrSkip('SQL_TEST_PORT'));

        return new SqlRemoteService($database, $username, $password, $host, $port);
    }

    private function configureSshTunnel(SqlRemoteService $sql): void
    {
        $sshKeyFile = $this->getEnvOrSkip('SQL_TEST_SSH_KEY_FILE');
        $sshUser = $this->getEnvOrSkip('SQL_TEST_SSH_USER');
        $sshHost = $this->getEnvOrSkip('SQL_TEST_SSH_HOST');
        $sshPort = (int) (\getenv('SQL_TEST_SSH_PORT') ?: '22');

        $sql->useSSHTunnel($sshKeyFile, $sshUser, $sshHost, $sshPort);
    }

    public function testBasicQuery()
    {
        $sql = $this->createSqlService();

        $logger = new \Monolog\Logger('test');
        $sql->setLogger($logger);

        $this->configureSshTunnel($sql);

        $result = $sql->query('SELECT * FROM core_config_data');

        $this->assertGreaterThan(0, \count($result));
    }

    public function testInvalidAuthentication()
    {
        $this->expectException(ContextualException::class);

        $database = $this->getEnvOrSkip('SQL_TEST_DATABASE');
        $host = $this->getEnvOrSkip('SQL_TEST_HOST');
        $port = (int) ($this->getEnvOrSkip('SQL_TEST_PORT'));

        $sql = new SqlRemoteService($database, 'invalid_user', 'invalidpassword', $host, $port);

        $logger = new \Monolog\Logger('test');
        $sql->setLogger($logger);

        $this->configureSshTunnel($sql);

        $result = $sql->query('SELECT * FROM core_config_data');
    }

    public function testInvalidValue(): void
    {
        $this->expectException(ContextualException::class);

        $sql = $this->createSqlService();

        $logger = new \Monolog\Logger('test');
        $sql->setLogger($logger);

        $this->configureSshTunnel($sql);

        $sql->query('');
    }
}
