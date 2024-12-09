<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

class AdapterRegistrar
{
    private const ADAPTER_KEY_ID = 'id';
    private const ADAPTER_KEY_PATH = 'path';
    private const ADAPTER_KEY_NAME = 'name';
    private const ADAPTER_KEY_FACTORY = 'factory';
    private const ADAPTER_KEY_DEFINITIONS = 'definitions';

    /** @var array{path:string;name:string; factory:string; definitions:string} */
    private static array $adapters = [];

    private static array $adapterTypes = [
        '2cy9NvGK9kBZ6i5B4WjXggu0ZWu' => 'akeneo',
        '2cy9O7njJc3DgkWwltGAC2zJYhU' => 'connectwise',
        '2cy9OfqR6slCp2eGQFE5cvmqZKP' => 'http',
        '2cy9OIkOWe3jPULFgNTz6qDa0Rj' => 'dbfact',
        '2cy9OoiEc2coF5qqU2DlG8Nt8cc' => 'magento1',
        '2cy9OyDen9pOR2EjMjTA0gfeXVn' => 'magento2',
        '2cy9PdLzCKXQX7HU2StCH7lXp2P' => 'sql',
        '2cy9Pgv5lNy9CuROSvEuyPfQWdb' => 'softtouch',
        '2cy9PmP2r5FUecbAWMvdWx3ju3v' => 'ssh',
        '2cy9PPyqHgbhvGfxKrCAuYws0tp' => 'sftp',
        '2cy9PTfJZXwHJcrV3xZ00QQhQPr' => 'sendcloud',
    ];

    public static function register(string $adapterId, string $path, string $factoryClassName, string|null $definitionFile = null): void
    {
        $formattedAdapterId = self::formatAdapterId($adapterId);
        if (isset(self::$adapters[$formattedAdapterId])) {
            throw new \LogicException($adapterId . '\' from \'' . $path . '\' '
                . 'has been already defined in \'' . self::$adapters[$formattedAdapterId] . '\'.'
            );
        }

        self::$adapters[$formattedAdapterId] = [
            self::ADAPTER_KEY_ID => $formattedAdapterId,
            self::ADAPTER_KEY_PATH => str_replace('\\', '/', $path),
            // TODO: can we get the adapter name from the class name?
            self::ADAPTER_KEY_NAME => $factoryClassName,
            // TODO: validate that factory implements "AdapterConnectionFactory"
            self::ADAPTER_KEY_FACTORY => $factoryClassName,
            self::ADAPTER_KEY_DEFINITIONS => $definitionFile,
        ];
    }

    public static function getFactoryClassName(string $adapterId): string|null
    {
        $adapterId = self::formatAdapterId($adapterId);
        if (isset(self::$adapters[$adapterId])) {
            return self::$adapters[$adapterId][self::ADAPTER_KEY_FACTORY];
        }
        return null;
    }


    public static function getDefinitionsClassName(string $adapterId): string|null
    {
        $adapterId = self::formatAdapterId($adapterId);
        if (isset(self::$adapters[$adapterId])) {
            return self::$adapters[$adapterId][self::ADAPTER_KEY_DEFINITIONS];
        }
        return null;
    }

    public static function getAdapterIds(): array
    {
        return \array_keys(self::$adapters);
    }

    public static function getRegisteredAdapterInformation(): array
    {
        return array_map(static function ($adapter) {
            return $adapter[self::ADAPTER_KEY_NAME] . ' <' . $adapter[self::ADAPTER_KEY_ID] . '>';
        }, self::$adapters);
    }

    public static function getAdapterIdByKey(string $adapterKey): string|null
    {
        $adapterKey = strtolower($adapterKey);
        foreach (self::$adapterTypes as $adapterId => $key) {
            if ($adapterKey === strtolower($key)) {
                return $adapterId;
            }
        }
        return null;
    }

    private static function formatAdapterId(string $adapterId): string
    {
        if (strlen($adapterId) !== 27) {
            // This is deprecated
            $foundAdapterId = self::getAdapterIdByKey($adapterId);
            if ($foundAdapterId === null) {
                throw new \Exception('No adapter with key `' . $adapterId . '` found');
            }
            return $foundAdapterId;
        }
        return $adapterId;
    }
}
