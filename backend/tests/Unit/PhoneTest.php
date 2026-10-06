<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_normalizes_common_vietnamese_formats(): void
    {
        foreach (['0912345678', '0912 345 678', '0912.345.678', '+84 912-345-678', '84912345678', '(+84) 912 345 678'] as $input) {
            $this->assertSame('0912345678', Phone::normalize($input), $input);
        }
        $this->assertNull(Phone::normalize(''));
        $this->assertNull(Phone::normalize('abc'));
        $this->assertNull(Phone::normalize(null));
    }

    public function test_validity(): void
    {
        $this->assertTrue(Phone::isValid('0912345678'));   // mobile
        $this->assertTrue(Phone::isValid('02838123456'));  // HCMC landline
        $this->assertFalse(Phone::isValid('912345678'));   // missing leading 0
        $this->assertFalse(Phone::isValid('0912'));
        $this->assertFalse(Phone::isValid('091234567890'));
    }

    public function test_search_normalisation_handles_partial_international_numbers(): void
    {
        $this->assertSame('0987654', Phone::normalizeForSearch('+84 987 654'));
        $this->assertSame('0987654', Phone::normalizeForSearch('(+84) 987-654'));
        $this->assertSame('987654', Phone::normalizeForSearch('987 654'));
        $this->assertSame('0912345678', Phone::normalizeForSearch('84912345678'));
    }
}
