<?php
declare(strict_types=1);

function orderConfirmation(int $viewerId, array $order): ?array
{
    // 注文の持ち主以外には明細を返さない。
    if ($viewerId < 1 || (int) ($order['member_id'] ?? 0) !== $viewerId) {
        return null;
    }

    return [
        'order' => $order,
        'total' => $order['subtotal'] - ($order['discount'] ?? 0) + $order['shipping'] + ($order['gift_fee'] ?? 0) + ($order['cool_fee'] ?? 0),
        'delivery_note' => $order['note'],
    ];
}
