<?php
declare(strict_types=1);
/**
 * Created by IntelliJ IDEA.
 * User: stijn
 * Date: 16 Apr 18
 * Time: 00:23
 */

namespace Attlaz\Adapter\Base\RemoteService;

use phpseclib\Net\SSH2;

class SSH2RemoteService
{

    private $client;

    public function __construct(string $host, int $port = 22, int $timeout = 10)
    {
        $this->client = new SSH2($host, $port, $timeout);
    }

    public function authenticate(string $username, string $password)
    {
        $success = $this->client->login($username, $password);
        if (!$success) {
            throw new \Exception('Unable to authenticate');
        }
    }

    public function execute(string $command)
    {
        $output = '';
        $result = $this->client->exec($command, function ($x) use (&$output) {
            $output .= $x;
        });
        if (!$result) {
            throw new \Exception('Unable to execute command');
        }

        return $output;
    }
}