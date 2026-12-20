<?php
declare(strict_types=1);

function unitPrice(int $base, string $taxClass): int
{
    return intdiv($base * ($taxClass === '食品' ? 108 : 110), 100);
}

function shippingFee(int $subtotal): int
{
    return $subtotal >= 5000 ? 0 : 880;
}

// のし付きギフト包装：1注文につき1回。中身にかかわらず税率10%（税抜300円→税込330円）。
function giftWrapFee(bool $wrap): int
{
    return $wrap ? intdiv(300 * 110, 100) : 0;
}

// 年末クーポン：1注文に1枚。お酒を除いた商品の税込合計の10%（1円未満切り捨て）。2027年3月31日（日本時間）まで。
const COUPON_SANUKI10 = 'SANUKI10';
const COUPON_SANUKI10_LAST_DAY = '2027-03-31';

function normalizeCouponCode(string $input): string
{
    return strtoupper(trim($input));
}

// $rows は cartRows() の形（unit, quantity, tax_class）。コードが空なら値引きなし。
function couponDiscount(array $rows, string $code, ?DateTimeImmutable $now = null): int
{
    if ($code === '') {
        return 0;
    }
    if ($code !== COUPON_SANUKI10) {
        throw new DomainException('クーポンコードが正しくありません。');
    }
    $today = ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('Y-m-d');
    if ($today > COUPON_SANUKI10_LAST_DAY) {
        throw new DomainException('クーポン' . COUPON_SANUKI10 . 'の有効期限（2027年3月31日）が過ぎています。');
    }
    $eligible = 0;
    foreach ($rows as $row) {
        if ($row['tax_class'] !== 'お酒') {
            $eligible += $row['unit'] * $row['quantity'];
        }
    }
    return intdiv($eligible * 10, 100);
}

// クール便：冷蔵の商品が1点でもあれば1注文につき1回。税率10%（税抜300円→税込330円）。通常の送料が無料でもかかる。
function hasChilledItem(array $rows): bool
{
    foreach ($rows as $row) {
        if ((int) $row['chilled'] === 1) {
            return true;
        }
    }
    return false;
}

function coolDeliveryFee(array $rows): int
{
    return hasChilledItem($rows) ? intdiv(300 * 110, 100) : 0;
}
