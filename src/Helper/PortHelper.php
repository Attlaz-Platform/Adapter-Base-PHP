<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Helper;

class PortHelper
{
    public static function isPortAvailable(string $ip, int $port): bool
    {
        $fp = @fsockopen($ip, $port, $errno, $errstr, 0);
        if (!$fp) {
            return true;
        } else {
            $closed = fclose($fp);
            if (!$closed) {
                echo 'UNABLE TO CLOSE PORT ' . $port . '!!!' . \PHP_EOL;
                return true;
            }
            return false;
        }
    }

    public static function getAvailableLocalPort(): int
    {
        $port = random_int(1024, 65353);
        while (!self::isPortAvailable('127.0.0.1', $port)) {
            $port = random_int(1024, 65353);
        }
        return $port;
    }
}
