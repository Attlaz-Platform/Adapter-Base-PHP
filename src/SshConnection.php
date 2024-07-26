<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Error\AdapterConnectionException;
use Attlaz\Adapter\Base\RemoteService\SSH2RemoteService;
use phpseclib3\Exception\UnableToConnectException;

class SshConnection extends SSH2RemoteService implements AdapterConnectionInstance
{
    public const PORT_DEFAULT = 22;
    public const TIMEOUT_DEFAULT = 10;

    public function __construct(
        private readonly string $id,
        private readonly string $name,
        string                  $host,
        int                     $port = self::PORT_DEFAULT,
        int                     $timeout = self::TIMEOUT_DEFAULT
    )
    {
        parent::__construct($host, $port, $timeout);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function connect(): bool
    {
        try {
            return parent::connect();
        } catch (UnableToConnectException $ex) {

            $x = '[Connection ' . $this->name . ' (id: ' . $this->id . ')] ';
            if (str_contains($ex->getMessage(), 'Error ' . 110)) {
                throw new AdapterConnectionException($x . 'Unable to connect: timeout', $this->id, 0, $ex);
            }
            if (str_contains($ex->getMessage(), 'Error ' . 111)) {
                throw new AdapterConnectionException($x . 'Unable to connect: connection refused', $this->id, 0, $ex);
            }
            throw new AdapterConnectionException($x . 'Unable to connect: ' . $ex->getMessage(), $this->id, 0, $ex);
        } catch (\Throwable $ex) {
            $x = '[Connection ' . $this->name . ' (id: ' . $this->id . ')] ';
//            echo 'Unable to connect (class ' . get_class($ex) . '): ' . $ex->getMessage();
//            echo $ex->getTraceAsString();
            throw new AdapterConnectionException($x . 'Unable to connect: ' . $ex->getMessage(), $this->id, 0, $ex);
        }

    }
}
