<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/orders.php';

$error = '';
$draft = ['payment_method' => 'cash', 'customer_phone' => '', 'qty' => []];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/counter-sale.php');
    $draft = ['payment_method' => postValue('payment_method'), 'customer_phone' => postValue('customer_phone'),
              'qty' => is_array($_POST['qty'] ?? null) ? $_POST['qty'] : []];
    try {
        $lines = orderLinesInput();
        $method = postValue('payment_method');
        if (!array_key_exists($method, PAYMENT_METHODS)) {
            throw new InvalidArgumentException('Choose cash, bKash or Nagad.');
        }
        $customerId = null;
        if (trim(postValue('customer_phone')) !== '') {
            $phone = normalizePhone(postValue('customer_phone'));
            $customerId = $phone ? customerByPhone($phone) : null;
            if ($customerId === null) {
                throw new InvalidArgumentException('No customer account uses that phone number. Leave it blank for a walk-in sale.');
            }
        }
        $orderId = recordCounterSale($operatorId, $lines, $method, $customerId, dhakaNow());
        flash('success', "Sale #$orderId recorded and stock updated.");
        redirectTo('/shop-orders.php?id=' . $orderId);
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Counter sale failed with code ' . $exception->getCode());
        $error = 'The sale could not be recorded. Please try again.';
    }
}

try {
    $shop = operatorShop($operatorId);
    $verified = $shop['verification_status'] === 'verified';
    $stock = $verified ? sellableStock((int) $shop['shop_id']) : [];
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Stock could not be loaded. Please try again.');
}

$pageTitle = 'Counter sale';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css', '/assets/css/orders.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Walk-in battery sale</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · The sale completes at once: stock goes down and the payment is recorded as paid (dummy).</p>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$verified): ?>
        <?= pendingShopPanel() ?>
    <?php elseif (!$stock): ?>
        <p class="panel">No batteries are in stock. <a href="/inventory.php">Update your inventory</a> first.</p>
    <?php else: ?>
        <form method="post" class="panel">
            <?= csrfField() ?><?= formOnceField() ?>
            <div class="table-scroll">
                <table class="data-table stacked">
                    <thead><tr><th scope="col">Battery</th><th scope="col" class="num">Price</th><th scope="col" class="num">In stock</th><th scope="col">Units sold</th></tr></thead>
                    <tbody>
                        <?php foreach ($stock as $item): $id = (int) $item['battery_model_id']; ?>
                            <tr>
                                <th scope="row" data-label="Battery"><span><?= h($item['model_number']) ?> <small>(<?= h($item['brand_name'] ?? 'Local') ?>, <?= (int) $item['warranty_months'] ?>-month warranty)</small></span></th>
                                <td class="num" data-label="Price"><?= h(bdt($item['list_price'])) ?></td>
                                <td class="num" data-label="In stock"><?= (int) $item['quantity_on_hand'] ?></td>
                                <td data-label="Units sold"><label><span class="visually-hidden">Units of <?= h($item['model_number']) ?></span><input class="qty" type="number" name="qty[<?= $id ?>]" min="0" max="<?= min(99, (int) $item['quantity_on_hand']) ?>" value="<?= h((string) ($draft['qty'][$id] ?? '0')) ?>"></label></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="field-row">
                <label>Payment
                    <select name="payment_method">
                        <?php foreach (PAYMENT_METHODS as $value => $label): ?><option value="<?= h($value) ?>" <?= $draft['payment_method'] === $value ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>Customer phone (optional)<input name="customer_phone" type="tel" placeholder="01XXXXXXXXX" value="<?= h($draft['customer_phone']) ?>"></label>
                <div class="button-row"><button class="primary" type="submit">Record sale</button></div>
            </div>
            <p>A phone number that matches a customer account adds this sale to that customer's history. Leave it blank for a walk-in.</p>
        </form>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
