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
