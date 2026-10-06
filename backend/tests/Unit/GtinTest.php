<?php

namespace Tests\Unit;

use App\Support\Gtin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GtinTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function codes(): array
    {
        return [
            'EAN-13 (VN)' => ['8934588012112', true],
            'EAN-13' => ['4006381333931', true],
            'UPC-A' => ['036000291452', true],
            'EAN-8' => ['96385074', true],
            'GTIN-14' => ['00012345678905', true],
            'EAN-13 wrong check digit' => ['8934588012113', false],
            'UPC-A wrong check digit' => ['036000291453', false],
            'not a GTIN length' => ['12345', false],
            'letters' => ['ABC12345', false],
        ];
    }

    #[DataProvider('codes')]
    public function test_check_digit(string $code, bool $valid): void
    {
        $this->assertSame($valid, Gtin::isValid($code));
    }

    public function test_only_digit_codes_of_gtin_length_look_like_gtin(): void
    {
        $this->assertTrue(Gtin::looksLikeGtin('96385074'));
        $this->assertFalse(Gtin::looksLikeGtin('1234567'));
        $this->assertFalse(Gtin::looksLikeGtin('INT-0001'));
    }
}
