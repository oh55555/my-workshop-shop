<?php
declare(strict_types=1);

require_once __DIR__ . '/../part2/WorkshopOrderTestCase.php';

// 決まり：1注文につき同じ商品は10個まで。別の商品にはそれぞれの上限を適用する。
// 在庫は注文確定時に減らす。在庫不足なら注文を受け付けず、在庫も変えない。
final class QuantityAndStockTest extends WorkshopOrderTestCase
{
    public function testTenOfTheSameProductIsAccepted(): void
    {
        $order = $this->placeOrder([1 => 10]);

        self::assertSame(10, $this->orderedQuantity((int) $order['id'], 1));
        self::assertSame(40, $this->stock(1), '乾麺の在庫 50 から 10 減る');
    }

    public function testElevenOfTheSameProductIsRejectedEvenWithEnoughStock(): void
    {
        $this->assertRejected([1 => 11]);

        self::assertSame(50, $this->stock(1), '在庫は変わらない');
    }

    public function testEachProductHasItsOwnLimit(): void
    {
        $order = $this->placeOrder([1 => 10, 2 => 10]);

        self::assertSame(10, $this->orderedQuantity((int) $order['id'], 1));
        self::assertSame(10, $this->orderedQuantity((int) $order['id'], 2));
        self::assertSame(40, $this->stock(1));
        self::assertSame(20, $this->stock(2));
    }

    public function testOneProductOverTheLimitRejectsTheWholeOrder(): void
    {
        $this->assertRejected([1 => 10, 2 => 11]);

        self::assertSame(50, $this->stock(1), '上限内の商品の在庫も変わらない');
        self::assertSame(30, $this->stock(2));
    }

    public function testOrderingExactlyTheRemainingStockIsAccepted(): void
    {
        $this->setStock(1, 3);

        $this->placeOrder([1 => 3]);

        self::assertSame(0, $this->stock(1));
    }

    public function testInsufficientStockIsRejectedAndStockIsUnchanged(): void
    {
        $this->setStock(1, 3);

        $this->assertRejected([1 => 4]);

        self::assertSame(3, $this->stock(1));
    }

    public function testInsufficientStockOfOneProductLeavesOtherStockUnchanged(): void
    {
        $this->setStock(2, 1);

        $this->assertRejected([1 => 5, 2 => 2]);

        self::assertSame(50, $this->stock(1), '在庫が足りる商品の在庫も変わらない');
        self::assertSame(1, $this->stock(2));
    }

    private function assertRejected(array $cart): void
    {
        try {
            $this->placeOrder($cart);
            self::fail('注文を受け付けてはいけない');
        } catch (DomainException) {
        }
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM orders')->fetchColumn(), '注文は作られない');
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM order_items')->fetchColumn(), '注文明細は作られない');
        self::assertSame([], glob($this->receipts . '/*') ?: [], '注文控えは残らない');
    }

    private function stock(int $productId): int
    {
        return (int) query('SELECT stock FROM products WHERE id=?', [$productId])->fetchColumn();
    }

    private function setStock(int $productId, int $stock): void
    {
        query('UPDATE products SET stock=? WHERE id=?', [$stock, $productId]);
    }

    private function orderedQuantity(int $orderId, int $productId): int
    {
        return (int) query('SELECT quantity FROM order_items WHERE order_id=? AND product_id=?', [
            $orderId,
            $productId,
        ])->fetchColumn();
    }
}
