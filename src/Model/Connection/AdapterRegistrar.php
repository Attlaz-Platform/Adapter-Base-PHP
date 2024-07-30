<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

class AdapterRegistrar
{
    private const ADAPTER_KEY_PATH = 'path';
    private const ADAPTER_KEY_FACTORY = 'factory';
    private const ADAPTER_KEY_DEFINITIONS = 'definitions';

    private static array $adapters = [];
    private static array $adapterTypes = [
        '2cy9NsfGGQgrzH0VMEm5JHxpqWS' => 'algolia',
        '2cy9NvGK9kBZ6i5B4WjXggu0ZWu' => 'akeneo',
        '2cy9NwVw6mZfeJeDPC0MoRbvXAw' => 'amazon',
        '2cy9O06jx1KQzV6WW0XWSQ5FPve' => 'aws',
        '2cy9O0INTfNsxhJQnnaE1Ab3PFP' => 'asana',
        '2cy9O4QrpxTHyZYe0X8jTtH5uTZ' => 'amazons3',
        '2cy9O590ra8RNKFfUyQjbBolIu5' => 'bob',
        '2cy9O6hOAhjej1g9X5Z4cXVhBUM' => 'bigcommerce',
        '2cy9O7njJc3DgkWwltGAC2zJYhU' => 'connectwise',
        '2cy9O8PPUbjQjdEfciSfpdmR7Vy' => 'csv',
        '2cy9O9jM6aYLFAQ53kVIoDR8znN' => 'bol',
        '2cy9OA7XE79bVGIS5umHpE9fmqz' => 'codabox',
        '2cy9ObSjIk6yTc70cqXqnj5dTrP' => 'googleanalytics',
        '2cy9OERW8cQ5ncUfL6eavAIlsy0' => 'channable',
        '2cy9OfqR6slCp2eGQFE5cvmqZKP' => 'http',
        '2cy9OGalzmhf1x5umVkDYi7YY62' => 'filemakerpro',
        '2cy9OgMjiIamqOpi2rkT1dgChvS' => 'hue',
        '2cy9OGwpzqpAqOmQWZxXi1dZghC' => 'dropbox',
        '2cy9OIkOWe3jPULFgNTz6qDa0Rj' => 'dbfact',
        '2cy9OIkxrevgG58UeKEk6Z18OCs' => 'facebook',
        '2cy9OiQA9V3vXGsbcVGVrOWlbk9' => 'imap',
        '2cy9OiVtuFYAERWMIemvrt85a7p' => 'ifttt',
        '2cy9Oj3uVac9ttgQbRoP5ozdgnL' => 'hubspot',
        '2cy9OLCNbfwHiemW01mkXlQUzEL' => 'excel',
        '2cy9OmGLixQBUzZ8jyvy1TpJcgf' => 'linkedin',
        '2cy9ONDv1rlpDVu66Za9bmjyF8P' => 'fileupload',
        '2cy9OO6NploFqK2Te3qjJEaA3jR' => 'google-merchant-center',
        '2cy9OoiEc2coF5qqU2DlG8Nt8cc' => 'magento1',
        '2cy9OoVBgh7nzJ6uw1VeMVAskdq' => 'lightspeed',
        '2cy9OpEYpBM7BtLNcUAkxt3K6u2' => 'instagram',
        '2cy9OPxCZ6lQ2PXlbFhkKVoZaSz' => 'globis',
        '2cy9OR58wr2e85HyGohHzRTNxpi' => 'gmail',
        '2cy9OruOsuO1r95Err8D03jEcxi' => 'jira',
        '2cy9OSLaxGwWmJGpa5oqjujp1Eb' => 'googleadwords',
        '2cy9OuHUPx4WHcPHKFbNoOVKxwH' => 'monday',
        '2cy9OvDr10y4eHrpqJYZ3ju6jgf' => 'microsoftazure',
        '2cy9OWjKgzn3oGQKeWqPLkNt8qz' => 'googledrive',
        '2cy9OX0oWy1sMCn51cCzVZfL41c' => 'googlecloudstorage',
        '2cy9OXEMaZIct0ktJK5EY9YgnXW' => 'googlebigquery',
        '2cy9OyDen9pOR2EjMjTA0gfeXVn' => 'magento2',
        '2cy9OyY36RJ2yXJCDXhi1sOit71' => 'marketo',
        '2cy9OZA2DzWlxDaczR4l0uki4Jr' => 'googlesheets',
        '2cy9OzkOSCVtSPc5stsCEVvfXlR' => 'mongodb',
        '2cy9P1owasymg7SMkoxhzr8Uzb5' => 'openai',
        '2cy9P2kN6TXV7oWgP6z95MDjNUE' => 'opencart',
        '2cy9P4AdkBODJqSzSVlfaBpOCW7' => 'odoo',
        '2cy9P6vDkHcxbUJB1T5su1NwFvE' => 'multisafepay',
        '2cy9P7hWHikbGL1VtSRAtAyCIO8' => 'notion',
        '2cy9PAXmUUFEHGcZJ5DWcD6B2kx' => 'prestashop',
        '2cy9PB2XnnWDKI16M42xHynnlXq' => 'pimcore',
        '2cy9PcphXkuqmqaFvvHJA9MXTQ4' => 'shopify',
        '2cy9PD2FeAOZ2BHXNhfuTuoIWv1' => 'oscommerce',
        '2cy9PdLzCKXQX7HU2StCH7lXp2P' => 'sql',
        '2cy9PDZxd42o0feW8WXEWcBFYhW' => 'pipedrive',
        '2cy9PFIa9M0dHFP1qtEt8kOmwOs' => 'quickbooks',
        '2cy9PgsMHbITmJ8AVqmgPtQ2JPl' => 'squarespace',
        '2cy9Pgv5lNy9CuROSvEuyPfQWdb' => 'softtouch',
        '2cy9Phnmgf7prvA3I8Dnm9XW1ID' => 'spotify',
        '2cy9PjFqEEXVUCSxavJ8JmmQqK4' => 'spryker',
        '2cy9PJyCrpbIr8Jy92Vb0AVyolv' => 'sap',
        '2cy9PK8uBjKtn4bEUTGGeurIkCT' => 'rest-api',
        '2cy9PKDucafLFMuFdyMoHuzJ4d5' => 'revolut',
        '2cy9PKqxddmnJo1UmKfzfhRSgGD' => 'sage100',
        '2cy9PlD5O9o2JstErXYcEwgMPQX' => 'stripe',
        '2cy9PLo5rHZmS72N7hgoULBPTQf' => 'salesforce',
        '2cy9PmfipEUL9mYNyrsFDdQDnXv' => 'tempo',
        '2cy9PmP2r5FUecbAWMvdWx3ju3v' => 'ssh',
        '2cy9PolW67B0osaGmov48jKa6eJ' => 'tableau',
        '2cy9PoN5QoLaBDRIpr0KfflEt0k' => 'sylius',
        '2cy9PPFy8WRcLCItm6qXv098CJE' => 'sendgrid',
        '2cy9PPqEZNYgSNzPdQLMNu10enY' => 'shipstation',
        '2cy9PPyqHgbhvGfxKrCAuYws0tp' => 'sftp',
        '2cy9PRGHzJ0KC6Y1PYVySzxh8Pi' => 'sapbusinessone',
        '2cy9PTfJZXwHJcrV3xZ00QQhQPr' => 'sendcloud',
        '2cy9Pv94e9BDmpapPFsEgEeIyy3' => 'toggl',
        '2cy9PvVE79gzkfCAnrBVuE0yfoB' => 'webhook',
        '2cy9Pw0uoV6KysCnMifeVgaWOdR' => 'wix',
        '2cy9PXDHEq73bRX4xquzpTzNkUg' => 'slack',
        '2cy9PxFiSbYwYaQ92BNPKaDWxQu' => 'wasp',
        '2cy9PybiXLOpiWHwXGPoFBQ2Aaa' => 'twitter',
        '2cy9PYseAdsApM5rkhsVFAhLu7c' => 'smtp',
        '2cy9PYUNyFgdgPwHCpnvi3fyiSf' => 'shopplus',
        '2cy9PZz3B29DW2yBTGMteAhs861' => 'shopware',
        '2cy9Q1gDaPl6Sqdg9ZWc9E3CkPo' => 'xcart',
        '2cy9Q1NF27mWJgSBtAIwgGpDBDt' => 'wrike',
        '2cy9Q39twutK2cSkyYnZvHJLYgS' => 'zendesk',
        '2cy9Q3Ft4FaMJRRzrIu5fv5L8nS' => 'woocommerce',
        '2cy9Q7HqY9tmsDAL8EG4ndeQeSy' => 'xero',
        '2cy9QAvfpVivpY5RMljodBgCnym' => 'zoho',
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
            self::ADAPTER_KEY_PATH => str_replace('\\', '/', $path),
            self::ADAPTER_KEY_FACTORY => $factoryClassName,
            self::ADAPTER_KEY_DEFINITIONS => $definitionFile,
        ];
    }

    private static function formatAdapterId(string $adapterId): string
    {
        return \strtolower($adapterId);
    }

    public static function getFactoryClassName(string $adapterId): string|null
    {
        $adapterCode = self::getAdapterCodeById($adapterId);
        if ($adapterCode === null) {
            $adapterCode = $adapterId;
        }
        if (isset(self::$adapters[$adapterCode])) {
            return self::$adapters[$adapterCode][self::ADAPTER_KEY_FACTORY];
        }
        return null;
    }

    public static function getAdapterCodeById(string $adapterId): string|null
    {
        return self::$adapterTypes[$adapterId] ?? null;
    }

    public static function getDefinitionsClassName(string $adapterId): string|null
    {
        $adapterCode = self::getAdapterCodeById($adapterId);
        if ($adapterCode === null) {
            $adapterCode = $adapterId;
        }
        if (isset(self::$adapters[$adapterCode])) {
            return self::$adapters[$adapterCode][self::ADAPTER_KEY_DEFINITIONS];
        }
        return null;
    }

    public static function getAdapterIds(): array
    {
        return \array_keys(self::$adapters);
    }

}
