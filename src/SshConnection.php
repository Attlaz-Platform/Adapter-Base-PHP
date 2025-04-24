<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use App\Model\CheckConnectionStatusResult;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\Capability\Capability;
use Attlaz\Adapter\Base\Model\Connection\Capability\Contract\StorageInfoCapability;
use Attlaz\Adapter\Base\Model\Connection\Capability\Contract\SystemHealthCapability;
use Attlaz\Adapter\Base\Model\Connection\ConnectionStatusInfo;
use Attlaz\Adapter\Base\Model\Error\AdapterConnectionException;
use Attlaz\Adapter\Base\RemoteService\SSH2RemoteService;
use phpseclib3\Exception\UnableToConnectException;

class SshConnection extends SSH2RemoteService implements AdapterConnectionInstance, StorageInfoCapability, SystemHealthCapability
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

    public function hasCapability(Capability $capability): bool
    {
        foreach ($this->getCapabilities() as $cap) {
            if ($cap->equals($capability)) {
                return true;
            }
        }
        return false;
    }

    public function getCapabilities(): array
    {
        return [Capability::STORAGE_METRICS(), Capability::SYSTEM_HEALTH()];
    }

    public function getStorageInfo(): array
    {
        $disksInformation = $this->getAllDisksInformation();

        $total = 0;
        $used = 0;
        $free = 0;

        $filesystems = [];
        foreach ($disksInformation as $diskInformation) {
            $total += $diskInformation->sizeBytes;
            $used += $diskInformation->usedBytes;

            $filesystems[] = [
                'name' => $diskInformation->fileSystem,
                'mount_point' => $diskInformation->mountedOn,
                'total' => $diskInformation->sizeBytes,
                'used' => $diskInformation->usedBytes,
                'free' => $diskInformation->sizeBytes - $diskInformation->usedBytes,
                'usage_percentage' => $diskInformation->percentageUsed,
            ];
        }
        return [
            'total' => $total,
            'used' => $used,
            'free' => $total - $used,
            'filesystems' => $filesystems,
//                [
//                'name' => 'a',
//                'mountpoint' => '/',
//                'total' => 0,
//                'used' => 0,
//                'free' => 0,
//                'usagePercentage' => 0,
//            ],
            'updated_at' => new \DateTime('now'),
        ];
    }

    public function getSystemHealth(): array
    {


        $rawUptimeData = $this->execute('uptime');
        $rawUptimeData = str_replace([' up ', 'load average:'], [', ', ''], $rawUptimeData);
        $x = explode(', ', $rawUptimeData);


        $arrData = explode(',', $rawUptimeData);


        $serverTime = $arrData[0];
        // TODO: parse this to seconds
        $uptimeSeconds = trim($arrData[1]) . ' ' . trim($arrData[2]);
        $usersOnline = trim($arrData[3]);

        $loadAverage1Min = trim($arrData[4]);
        $loadAverage5Min = trim($arrData[5]);
        $loadAverage15Min = trim($arrData[6]);


        /**
         * lscpu
         */
        return [
            'cpu' => [
                'total_cores' => 0,
                'physical_cores' => 0,
            ],
            'load' => [
                '1min' => $loadAverage1Min,
                '5min' => $loadAverage5Min,
                '15min' => $loadAverage15Min,
            ],
            'memory' => [
                'total' => 0,
                'used' => 0,
                'free' => 0,
                'swap' => [
                    'total' => 0,
                    'used' => 0,
                    'free' => 0,
                    'usage_percentage' => 12.5,
                ],
            ],
            'uptime' => $uptimeSeconds,
            'updated_at' => new \DateTime('now'),
        ];
    }

    public function getInfo(): ConnectionStatusInfo
    {
        $result = new ConnectionStatusInfo();
        $result->info[] = ['key' => 'path', 'label' => 'Current path (PWD)', 'value' => $this->execute('pwd')];
        $result->info[] = ['key' => 'hostname', 'label' => 'Hostname', 'value' => $this->execute('hostname')];

        $arrDiskInformation = [];
        $diskInformation = $this->getAllDisksInformation();
        foreach ($diskInformation as $information) {
            $arrDiskInformation[] = $information->mountedOn . '(' . $information->percentageUsed . ' % used)';
        }
        $result->info[] = ['key' => 'disk_info', 'label' => 'Disk information', 'value' => implode(', ', $arrDiskInformation)];
        $result->connected = true;
        $result->capabilities = $this->getCapabilities();
        $result->version = '1.14.1';
        return $result;
    }
}
