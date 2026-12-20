<?php
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
require __DIR__ . '/../src/orders.php';
$_SESSION['cart'] ??= [];
$error = '';
if (isPost()) {
    $id = integer(input($_POST, 'id')) ?? 0;
    $item = product($id);
    $action = input($_POST, 'action');
    $quantity = integer(input($_POST, 'quantity'), 0);
    if ($action === 'remove') {
        unset($_SESSION['cart'][$id]);
    } elseif (
        !$item ||
        $quantity === null ||
        $quantity < 1 ||
        !in_array($action, ['add', 'set'], true)
    ) {
        $error = '商品と数量を確認してください。';
    } else {
        $new = $action === 'add' ? ($_SESSION['cart'][$id] ?? 0) + $quantity : $quantity;
        if ($new > MAX_QUANTITY_PER_PRODUCT) {
            $error = '同じ商品は1回のご注文につき' . MAX_QUANTITY_PER_PRODUCT . '個までです。';
        } elseif ($new > $item['stock']) {
            $error = '在庫を超える数量は指定できません。';
        } else {
            $_SESSION['cart'][$id] = $new;
        }
    }
    if ($error === '') {
        unset($_SESSION['checkout']);
        redirect('/cart.php');
    }
}
$rows = cartRows($_SESSION['cart']);
pageStart('カート');
?>
<h1>カート</h1><?php if ($error): ?>
<p class="error" role="alert"><?= h($error) ?></p>
<?php endif; ?>
<?php if (!$rows): ?><p>カートは空です。</p>
<a href="/">商品を探す</a>
<?php else: $subtotal = 0; foreach ($rows as $row):
    $unit = $row['unit'];
    $subtotal += $unit * $row['quantity']; ?>
<article class="cartrow">
    <div class="photo thumb <?= h($row['photo']) ?>"></div>
    <div>
        <a href="/product.php?id=<?= $row['id'] ?>"><?= h($row['name']) ?></a>
        <p><?= yen($unit) ?> / 点</p>
    </div>
    <form class="inline" method="post"><?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $row['id'] ?>">
        <label>数量
            <input type="number" name="quantity" min="1" max="<?= min($row['stock'], MAX_QUANTITY_PER_PRODUCT) ?>" value="<?= $row['quantity'] ?>" required>
        </label>
        <button name="action" value="set" class="secondary">更新</button>
        <button name="action" value="remove" class="link" formnovalidate>削除</button>
    </form>
</article>
<?php endforeach; $shipping = shippingFee($subtotal); $coolFee = coolDeliveryFee($rows);
    // 送料無料の基準額（src/pricing.php の shippingFee() と同じ値にすること）
    $freeShippingThreshold = 5000; ?>
<section class="summary">
    <p>商品合計 <b><?= yen($subtotal) ?></b></p>
    <p>送料 <b><?= yen($shipping) ?></b></p>
    <?php if ($shipping > 0 && $subtotal < $freeShippingThreshold): ?>
    <p>あと<b><?= number_format($freeShippingThreshold - $subtotal) ?>円</b>で送料無料</p>
    <?php endif; ?>
    <?php if ($coolFee > 0): ?>
    <p>クール便（冷蔵商品を含むため） <b><?= yen($coolFee) ?></b></p>
    <?php endif; ?>
    <p>お支払い合計 <strong><?= yen($subtotal + $shipping + $coolFee) ?></strong></p>
    <p>お歳暮用ののし付きギフト包装（1注文につき<?= yen(giftWrapFee(true)) ?>）は注文手続きで選べます。</p>
    <p>クーポン（<?= h(COUPON_SANUKI10) ?>、2027年3月31日まで）は注文手続きで入力できます。お酒は値引きの対象外です。</p>
    <a class="button" href="/checkout.php">注文手続きへ</a>
</section>
<?php endif; pageEnd(); ?>
