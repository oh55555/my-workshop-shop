<?php
declare(strict_types=1);

require_once __DIR__ . '/../part2/WorkshopOrderTestCase.php';

final class CouponRulesTest extends WorkshopOrderTestCase
{
    private function rows(array $lines): array
    {
        return array_map(fn(array $l) => ['unit' => $l[0], 'quantity' => $l[1], 'tax_class' => $l[2]], $lines);
    }

    public function testAlcoholIsExcludedAndFractionsAreDropped(): void
    {
        $rows = $this->rows([[1080, 2, '食品'], [2592, 1, '食品'], [2200, 3, 'お酒']]);
        self::assertSame(475, couponDiscount($rows, 'SANUKI10'));
    }

    public function testEmptyCodeGivesNoDiscount(): void
    {
        self::assertSame(0, couponDiscount($this->rows([[1080, 1, '食品']]), ''));
    }

    public function testCodeIsNormalized(): void
    {
        self::assertSame('SANUKI10', normalizeCouponCode('  sanuki10 '));
    }

    public function testUnknownCodeIsRejected(): void
    {
        $this->expectException(DomainException::class);
        couponDiscount($this->rows([[1080, 1, '食品']]), 'SANUKI20');
    }

    public function testValidThroughLastDayInJapan(): void
    {
        $rows = $this->rows([[1080, 1, '食品']]);
        $lastMoment = new DateTimeImmutable('2027-03-31 23:59:59', new DateTimeZone('Asia/Tokyo'));
        self::assertSame(108, couponDiscount($rows, 'SANUKI10', $lastMoment));
        // UTCでは3月31日でも、日本時間で4月1日なら期限切れ。
        $this->expectException(DomainException::class);
        couponDiscount($rows, 'SANUKI10', new DateTimeImmutable('2027-03-31 15:00:00', new DateTimeZone('UTC')));
    }

    public function testInvalidCodeLeavesOrdersAndStockUnchanged(): void
    {
        $orders = (int) query('SELECT COUNT(*) FROM orders')->fetchColumn();
        $cart = [1 => 2];
        try {
            createOrder(1, $cart, bin2hex(random_bytes(16)), cartSignature(cartRows($cart)), '見本のお届け先', '', '', false, 'WRONG');
            self::fail('正しくないクーポンで注文できてしまった');
        } catch (DomainException) {
        }
        self::assertSame($orders, (int) query('SELECT COUNT(*) FROM orders')->fetchColumn());
        self::assertSame(50, (int) query('SELECT stock FROM products WHERE id=1')->fetchColumn());
    }

    public function testOrderWithoutCouponHasNoDiscount(): void
    {
        $order = $this->placeOrder([9 => 1, 1 => 1]);
        self::assertSame(0, (int) $order['discount']);
        self::assertSame(0, (int) $order['shipping']);
        self::assertSame(5480, orderConfirmation(1, $order)['total']);
    }
}
