<?php

namespace Tests\Unit;

use App\Finance\LedgerService;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_betraege_in_rappen(): void
    {
        $this->assertSame(123450, Money::cents("1'234.50"));
        $this->assertSame(123450, Money::cents('1234,50'));
        $this->assertSame(-7820, Money::cents('-78.20'));
        $this->assertSame(350244, Money::cents(3502.44));
        $this->assertNull(Money::cents(''));
        $this->assertSame(186000, Money::scaled(0.186, 1_000_000));
        $this->assertSame(0.186, Money::unscale(186000, 1_000_000));
        $this->assertSame("1'234.50", Money::format(123450));
    }

    public function test_aufteilung_ohne_rundungsverlust(): void
    {
        $parts = LedgerService::distribute(100001, ['a' => 1, 'b' => 1]);
        $this->assertSame(['a' => 50001, 'b' => 50000], $parts);
        $parts = LedgerService::distribute(1000, ['a' => 1, 'b' => 1, 'c' => 1]);
        $this->assertSame(1000, array_sum($parts));
        $this->assertSame(['a' => 600, 'b' => 400], LedgerService::distribute(1000, ['a' => 60, 'b' => 40]));
    }
}
