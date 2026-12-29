<?php
namespace App\Tests;
use App\Service\DemoPremiumCalculator;
use PHPUnit\Framework\TestCase;
final class DemoPremiumCalculatorTest extends TestCase
{
    public function testIntegerSatangCalculation(): void
    {
        self::assertSame(1363000,(new DemoPremiumCalculator())->estimate('motor','horizon'));
        self::assertSame(1450000,(new DemoPremiumCalculator())->estimate('motor','lumina'));
    }
    public function testInvalidSelectionRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new DemoPremiumCalculator())->estimate('unknown','horizon');
    }
}
