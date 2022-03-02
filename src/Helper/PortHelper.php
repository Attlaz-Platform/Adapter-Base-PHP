<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Helper;

class PortHelper
{
    public static function isPortAvailable(string $ip, int $port): bool
    {
        $fp = @fsockopen($ip, $port, $errno, $errstr, 0.1);
        if (!$fp) {
            return true;
        } else {
            fclose($fp);
            return false;
        }
    }

    public static function getAvailableLocalPort(): int
    {
        $port = rand(3307, 3400);
        while (!self::isPortAvailable('127.0.0.1', $port)) {
            $port = rand(3307, 3400);
        }
        return $port;
    }
}
