<?php
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
require __DIR__ . '/../src/orders.php';
$member = requireMember();
$post = isPost();
$key = input($_POST, 'key');
if ($post && $key !== '') {
    $existing = query('SELECT id FROM orders WHERE checkout_key=? AND member_id=?', [
        $key,
        $member['id'],
    ])->fetchColumn();
    if ($existing) {
        redirect('/order.php?id=' . $existing);
    }
}
$cart = $_SESSION['cart'] ?? [];
if (!$cart) {
    redirect('/cart.php');
}
$rows = cartRows($cart);
$subtotal = 0;
foreach ($rows as $row) {
    $subtotal += $row['unit'] * $row['quantity'];
}
$address = input($_POST, 'address');
$date = input($_POST, 'delivery_date');
$note = input($_POST, 'note');
$giftWrap = input($_POST, 'gift_wrap') === '1';
$coupon = normalizeCouponCode(input($_POST, 'coupon'));
$error = '';
try {
    $discount = couponDiscount($rows, $coupon);
} catch (DomainException $e) {
    $error = $e->getMessage();
    $discount = 0;
}
$shipping = shippingFee($subtotal - $discount);
$wrapFee = giftWrapFee(true);
$coolFee = coolDeliveryFee($rows);
$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
// 「クーポンを適用」は金額を表示し直すだけで、注文は確定しない。
if ($post && $error === '' && input($_POST, 'action') !== 'coupon') {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (empty($_SESSION['checkout']) || !hash_equals($_SESSION['checkout']['key'], $key)) {
        $error = 'カートの内容を確認して、もう一度注文してください。';
    } elseif ($address === '' || mb_strlen($address) > 200 || mb_strlen($note) > 500) {
        $error = 'お届け先は200文字以内、配送メモは500文字以内で入力してください。';
    } elseif ($date !== '' && (!$parsed || $parsed->format('Y-m-d') !== $date || $date < $tomorrow)) {
        $error = 'お届け希望日は明日以降の日付を選んでください。';
    } else {
        try {
            $id = createOrder(
                (int) $member['id'],
                $cart,
                $key,
                $_SESSION['checkout']['quote'],
                $address,
                $date,
                $note,
                $giftWrap,
                $coupon,
            );
            unset($_SESSION['cart'], $_SESSION['checkout']);
            redirect('/order.php?id=' . $id);
        } catch (DomainException $e) {
            $error = $e->getMessage();
        }
    }
}
$_SESSION['checkout'] = ['key' => bin2hex(random_bytes(16)), 'quote' => cartSignature($rows)];
pageStart('注文手続き');
?>
<a class="back" href="/cart.php">← カート</a>
<h1>注文手続き</h1>
<div class="columns">
    <form method="post" class="panel form"><?= csrfField() ?>
        <input type="hidden" name="key" value="<?= h($_SESSION['checkout']['key']) ?>">
        <?php if ($error): ?>
        <p role="alert" class="error"><?= h($error) ?></p>
        <?php endif; ?>
        <label>お届け先（架空の住所）
            <input name="address" maxlength="200" value="<?= h($address) ?>" required>
        </label>
        <label>お届け希望日（任意）
            <input name="delivery_date" type="date" min="<?= $tomorrow ?>" value="<?= h($date) ?>">
        </label>
        <label>配送メモ（任意）<textarea name="note" maxlength="500"><?= h($note) ?></textarea>
        </label>
        <label class="check"><input type="checkbox" name="gift_wrap" value="1"<?= $giftWrap ? ' checked' : '' ?>>
            お歳暮用ののし付きギフト包装にする（1注文につき税込<?= number_format($wrapFee) ?>円）
        </label>
        <label>クーポンコード（任意・1注文に1枚）
            <input name="coupon" maxlength="20" value="<?= h($coupon) ?>" autocomplete="off">
        </label>
        <button name="action" value="coupon" class="secondary" formnovalidate>クーポンを適用</button>
        <p>決済方法は研修用ダミー決済です。</p>
        <button name="action" value="order">注文を確定する</button>
    </form>
    <section class="summary">
        <h2>注文内容</h2><?php foreach ($rows as $row): ?><p><?= h($row['name']) ?> × <?= $row['quantity'] ?>
            <b><?= yen($row['unit'] * $row['quantity']) ?></b></p>
        <?php endforeach; $payable = $subtotal - $discount + $shipping + $coolFee; ?>
        <?php if ($discount > 0): ?>
        <p>クーポン値引き（<?= h(COUPON_SANUKI10) ?>） <b>−<?= yen($discount) ?></b></p>
        <?php endif; ?>
        <p>送料 <b><?= yen($shipping) ?></b></p>
        <?php if ($coolFee > 0): ?>
        <p>クール便（冷蔵商品を含むため） <b><?= yen($coolFee) ?></b></p>
        <?php endif; ?>
        <?php if ($giftWrap): ?>
        <p>ギフト包装（のし付き） <b><?= yen($wrapFee) ?></b></p>
        <p>お支払い合計 <strong><?= yen($payable + $wrapFee) ?></strong></p>
        <?php else: ?>
        <p>お支払い合計 <strong><?= yen($payable) ?></strong></p>
        <p>ギフト包装を選ぶと <b><?= yen($payable + $wrapFee) ?></b></p>
        <?php endif; ?>
    </section>
</div>
<?php pageEnd(); ?>
