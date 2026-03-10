<?php
declare(strict_types=1);

namespace Tests\RemoteService\Helper;

use Attlaz\Adapter\Base\RemoteService\Helper\SqlRemoteServiceHelper;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

class SqlRemoteServiceHelperQuoteValueTest extends TestCase
{
    private SqlRemoteServiceHelper $helper;

    protected function setUp(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('quote')
            ->willReturnCallback(function (string $value): string {
                // Simulate MySQL quoting: wraps in single quotes, escapes internal quotes
                return "'" . \str_replace("'", "''", $value) . "'";
            });

        $this->helper = new SqlRemoteServiceHelper($connection);
    }

    public function testNullReturnsNULL(): void
    {
        $this->assertSame('NULL', $this->helper->quoteValue(null));
    }

    public function testBoolTrueReturns1(): void
    {
        $this->assertSame('1', $this->helper->quoteValue(true));
    }

    public function testBoolFalseReturns0(): void
    {
        $this->assertSame('0', $this->helper->quoteValue(false));
    }

    public function testIntegerIsUnquoted(): void
    {
        $this->assertSame('42', $this->helper->quoteValue(42));
        $this->assertSame('0', $this->helper->quoteValue(0));
        $this->assertSame('-1', $this->helper->quoteValue(-1));
    }

    public function testFloatIsUnquoted(): void
    {
        $this->assertSame('3.14', $this->helper->quoteValue(3.14));
        $this->assertSame('0', $this->helper->quoteValue(0.0));
        $this->assertSame('-99.5', $this->helper->quoteValue(-99.5));
    }

    public function testRegularStringIsQuoted(): void
    {
        $this->assertSame("'hello'", $this->helper->quoteValue('hello'));
    }

    public function testEmptyStringIsQuoted(): void
    {
        $this->assertSame("''", $this->helper->quoteValue(''));
    }

    public function testStringWithQuotesIsEscaped(): void
    {
        $this->assertSame("'it''s a test'", $this->helper->quoteValue("it's a test"));
    }

    /**
     * Strings that look like scientific notation (e.g. EAN/SKU codes)
     * must be quoted as strings, not treated as numbers.
     */
    public function testScientificNotationStringIsQuoted(): void
    {
        $this->assertSame("'193E514'", $this->helper->quoteValue('193E514'));
    }

    public function testHexLikeStringIsQuoted(): void
    {
        $this->assertSame("'0x1A3F'", $this->helper->quoteValue('0x1A3F'));
    }

    public function testNumericStringIsQuoted(): void
    {
        // A string "42" should be quoted as a string, not returned as unquoted 42
        $this->assertSame("'42'", $this->helper->quoteValue('42'));
    }

    public function testNumericStringWithDecimalIsQuoted(): void
    {
        $this->assertSame("'3.14'", $this->helper->quoteValue('3.14'));
    }

    public function testNegativeNumericStringIsQuoted(): void
    {
        $this->assertSame("'-100'", $this->helper->quoteValue('-100'));
    }

    public function testLeadingZeroStringIsQuoted(): void
    {
        // Barcodes, zip codes, etc.
        $this->assertSame("'00123'", $this->helper->quoteValue('00123'));
    }

    public function testScientificNotationVariantsAreQuoted(): void
    {
        $this->assertSame("'1E10'", $this->helper->quoteValue('1E10'));
        $this->assertSame("'2e5'", $this->helper->quoteValue('2e5'));
        $this->assertSame("'0E0'", $this->helper->quoteValue('0E0'));
        $this->assertSame("'123e456'", $this->helper->quoteValue('123e456'));
    }
}
