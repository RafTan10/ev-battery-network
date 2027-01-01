<?php
// Shared order display for customers (#9), operators (#20) and counter
// receipts (#17): tracking steps, lines with warranty end dates (#29),
// delivery fee, total and the dummy payment status.

const ORDER_STATUS_LABELS = [
    'pending' => 'Waiting for the shop', 'accepted' => 'Accepted', 'ready' => 'Ready for pickup',
    'collected' => 'Collected', 'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered',
    'completed' => 'Sold at the counter', 'cancelled' => 'Cancelled',
];

function orderStatusLabel(string $status): string
{
    return ORDER_STATUS_LABELS[$status] ?? $status;
}

function orderStatusClass(string $status): string
{
    if ($status === 'cancelled') return 'off';
    if (in_array($status, ['collected', 'delivered', 'completed'], true)) return 'done';
    return $status === 'pending' ? 'none' : 'on';
}

function renderOrderSteps(array $order): void
{
    if ($order['sales_channel'] !== 'online') return;
    $steps = $order['fulfillment_type'] === 'pickup'
        ? ['pending' => 'Placed', 'accepted' => 'Accepted', 'ready' => 'Ready', 'collected' => 'Collected']
        : ['pending' => 'Placed', 'accepted' => 'Accepted', 'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered'];
    if ($order['order_status'] === 'cancelled') {
        echo '<p class="order-cancelled">This order was cancelled. No battery was sold and the payment is marked failed.</p>';
        return;
    }
    $reached = array_search($order['order_status'], array_keys($steps), true);
    echo '<ol class="order-steps" aria-label="Order progress">';
    $i = 0;
    foreach ($steps as $label) {
        $state = $i < $reached ? 'done' : ($i === $reached ? 'current' : 'todo');
        echo '<li class="' . $state . '"' . ($state === 'current' ? ' aria-current="step"' : '') . '>' . h($label) . '</li>';
        $i++;
    }
    echo '</ol>';
}

function renderOrderItems(array $order, array $items): void
{ ?>
    <div class="table-scroll">
        <table class="data-table stacked">
            <thead><tr><th scope="col">Battery</th><th scope="col" class="num">Units</th><th scope="col" class="num">Unit price</th>
                <th scope="col" class="num">Line total</th><th scope="col">Warranty</th></tr></thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <th scope="row" data-label="Battery"><span><?= h($item['model_number']) ?> <small>(<?= h($item['brand_name']) ?>)</small></span></th>
                        <td class="num" data-label="Units"><?= (int) $item['quantity'] ?></td>
                        <td class="num" data-label="Unit price"><?= h(bdt($item['unit_price'])) ?></td>
                        <td class="num" data-label="Line total"><?= h(bdt($item['line_total'])) ?></td>
                        <td data-label="Warranty">
                            <?= $item['warranty_end_date']
                                ? 'Until ' . h(date('j M Y', strtotime($item['warranty_end_date'])))
                                : (int) $item['warranty_months_applied'] . ' months from sale' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <dl class="order-totals">
        <?php if ($order['fulfillment_type'] === 'delivery'): ?>
            <dt>Delivery fee</dt><dd><?= h(bdt($order['delivery_fee_charged'])) ?></dd>
        <?php endif; ?>
        <dt>Total</dt><dd><strong><?= h(bdt($order['total_amount'])) ?></strong></dd>
        <dt>Payment</dt>
        <dd><?= h(PAYMENT_METHODS[$order['payment_method']] ?? (string) $order['payment_method']) ?> ·
            <?= $order['payment_status'] === 'settled' ? 'Paid' : ($order['payment_status'] === 'failed' ? 'Not charged (cancelled)' : 'Due at handover') ?></dd>
    </dl>
<?php }
