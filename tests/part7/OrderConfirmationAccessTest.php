<?php
declare(strict_types=1);

require_once __DIR__ . '/../part2/WorkshopOrderTestCase.php';
require_once __DIR__ . '/../../src/order-detail.php';

// 注文確認ページ（/order.php）の、持ち主の判定と配送メモの表示。
final class OrderConfirmationAccessTest extends WorkshopOrderTestCase
{
    private const A = ['id' => 1, 'email' => 'member-a@example.test', 'name' => '会員A'];
    private const B = ['id' => 2, 'email' => 'member-b@example.test', 'name' => '会員B'];
    private const C = ['id' => 3, 'email' => 'member-c@example.test', 'name' => '会員C'];
    private const OTHER = ['id' => 4, 'email' => 'member-4@example.test', 'name' => '会員4'];

    protected function setUp(): void
    {
        parent::setUp();
        // 新しい注文の番号を見本注文（1〜4003）と重ならないようにする。
        db()->exec('ALTER TABLE orders AUTO_INCREMENT = 9001');
    }

    /** /order.php と同じ順に、明細の取得から表示用のメモまでを求める。 */
    private function open(array $member, int $orderId): ?array
    {
        $order = loadOrderDetail($member, $orderId);
        $confirmation = $order === null ? null : orderConfirmation((int) $member['id'], $order);
        if ($confirmation === null) {
            return null;
        }
        return $confirmation + ['note_html' => orderNoteHtml($confirmation['delivery_note'])];
    }

    private function placeOrderWithNote(int $member, string $note): int
    {
        $cart = [1 => 1];
        return createOrder($member, $cart, bin2hex(random_bytes(16)), cartSignature(cartRows($cart)), '架空のお届け先', '', $note);
    }

    public function testSampleOrderOpensOnlyForItsOwner(): void
    {
        self::assertSame(1, $this->open(self::A, 1)['order']['member_id']);
        self::assertSame(1, $this->open(self::A, 1001)['order']['member_id']);
        self::assertSame(2, $this->open(self::B, 2)['order']['member_id']);
        self::assertNull($this->open(self::A, 2), '会員Bの見本注文');
        self::assertNull($this->open(self::A, 1002), '会員Bの見本注文');
        self::assertNull($this->open(self::A, 3), '会員Cの見本注文');
        self::assertNull($this->open(self::OTHER, 1), '見本会員以外');
    }

    public function testSampleOrderStoredInDatabaseOpensOnlyForItsOwner(): void
    {
        query(
            "INSERT INTO orders (id,member_id,checkout_key,payment_reference,ordered_at,address,note,subtotal,shipping) VALUES (2,2,?,?,NOW(),'香川県高松市見本町1-2-3','',1296,880)",
            [str_repeat('a', 32), str_repeat('b', 29)],
        );
        self::assertNull($this->open(self::A, 2));
        self::assertSame(2, (int) $this->open(self::B, 2)['order']['member_id']);
    }

    public function testNewOrderOpensOnlyForItsOwner(): void
    {
        $id = $this->placeOrderWithNote(1, 'ふつうのメモ');
        self::assertSame($id, (int) $this->open(self::A, $id)['order']['id']);
        self::assertNull($this->open(self::B, $id));
        self::assertNull($this->open(self::OTHER, $id));
    }

    public function testConfirmationIsRefusedForAnotherMember(): void
    {
        $order = workshopOrderArchive()['orders'][2];
        self::assertNull(orderConfirmation(1, $order));
        self::assertNotNull(orderConfirmation(2, $order));
    }

    public function testSampleNoteTagsAreShownAsText(): void
    {
        self::assertSame('&lt;b&gt;不在時は宅配ボックスへ&lt;/b&gt;', $this->open(self::B, 2)['note_html']);
        self::assertSame('受け取りは&lt;b&gt;午前中&lt;/b&gt;を希望します', $this->open(self::C, 3)['note_html']);
        self::assertSame('&lt;b&gt;割れ物注意&lt;/b&gt;でお願いします', $this->open(self::A, 1001)['note_html']);
    }

    public function testSampleNoteFilledFromArchiveIsShownAsText(): void
    {
        // 以前の初期データのようにDBのメモが空でも、見本のメモを文字として表示する。
        query(
            "INSERT INTO orders (id,member_id,checkout_key,payment_reference,ordered_at,address,note,subtotal,shipping) VALUES (2,2,?,?,NOW(),'香川県高松市見本町1-2-3','',1296,880)",
            [str_repeat('c', 32), str_repeat('d', 29)],
        );
        self::assertSame('&lt;b&gt;不在時は宅配ボックスへ&lt;/b&gt;', $this->open(self::B, 2)['note_html']);
    }

    public function testNewOrderNoteIsShownExactlyAsTyped(): void
    {
        $note = '<b>テスト</b> &amp; A&B "引用" \'x\'';
        $id = $this->placeOrderWithNote(1, $note);
        $html = $this->open(self::A, $id)['note_html'];
        self::assertSame('&lt;b&gt;テスト&lt;/b&gt; &amp;amp; A&amp;B &quot;引用&quot; &#039;x&#039;', $html);
        self::assertSame($note, html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'ブラウザに表示される文字');
    }
}
