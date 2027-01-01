<?php
require_once __DIR__ . '/../app/auth.php';
$customerId = requireLogin('customer');
require_once __DIR__ . '/../app/queries/orders.php';

$shopId = positiveId($_GET['shop'] ?? null);
if ($shopId === null) {
    http_response_code(400);
    exit('Open a shop page and choose Order batteries.');
}

$error = '';
$draft = ['fulfillment_type' => 'pickup', 'delivery_address' => '', 'payment_method' => 'cash', 'qty' => []];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/order.php?shop=' . $shopId);
    $draft = ['fulfillment_type' => postValue('fulfillment_type'), 'delivery_address' => postValue('delivery_address'),
              'payment_method' => postValue('payment_method'), 'qty' => is_array($_POST['qty'] ?? null) ? $_POST['qty'] : []];
    try {
        $lines = orderLinesInput();
        $fulfillment = postValue('fulfillment_type');
        if (!in_array($fulfillment, ['pickup', 'delivery'], true)) {
            throw new InvalidArgumentException('Choose store pickup or home delivery.');
        }
        $address = null;
        if ($fulfillment === 'delivery') {
            $address = trim(preg_replace('/\s+/u', ' ', postValue('delivery_address')));
            if ($address === '' || mb_strlen($address, 'UTF-8') > 255) {
                throw new InvalidArgumentException('Enter a delivery address of up to 255 characters.');
            }
        }
        $method = postValue('payment_method');
        if (!array_key_exists($method, PAYMENT_METHODS)) {
            throw new InvalidArgumentException('Choose cash, bKash or Nagad.');
        }
        $orderId = placeOnlineOrder($customerId, $shopId, $lines, $fulfillment, $address, $method, dhakaNow());
        flash('success', "Order #$orderId placed. The shop will accept it soon.");
        redirectTo('/orders.php?id=' . $orderId);
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Order failed with code ' . $exception->getCode());
        $error = 'The order could not be placed. Please try again.';
    }
}

try {
    $shopStmt = db()->prepare("SELECT shop_name, area FROM shop WHERE shop_id = ? AND verification_status = 'verified'");
    $shopStmt->bind_param('i', $shopId);
    $shopStmt->execute();
    $shop = $shopStmt->get_result()->fetch_assoc();
    $stock = $shop ? sellableStock($shopId) : [];
    $fee = $shop ? deliveryRate($shopId) : null;
} catch (Throwable $exception) {
    http_response_code(503);
    exit('The shop could not be loaded. Please try again.');
}
if (!$shop) {
    http_response_code(404);
    exit('This shop is not taking orders.');
}

$pageTitle = 'Order from ' . $shop['shop_name'];
$activePage = 'dashboard';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css', '/assets/css/orders.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/shop.php?id=<?= $shopId ?>">← Back to <?= h($shop['shop_name']) ?></a>
    <h1>Order batteries</h1>
    <p class="muted"><?= h($shop['shop_name']) ?>, <?= h($shop['area']) ?> · Prices are the catalog list prices. Payment is a dummy for this project.</p>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$stock): ?>
        <p class="panel">This shop has no batteries in stock right now.</p>
    <?php else: ?>
        <form method="post" class="panel">
            <?= csrfField() ?><?= formOnceField() ?>
            <h2>1. Choose batteries</h2>
            <div class="table-scroll">
                <table class="data-table stacked">
                    <thead><tr><th scope="col">Battery</th><th scope="col">Specification</th><th scope="col" class="num">Price</th><th scope="col" class="num">In stock</th><th scope="col">Units</th></tr></thead>
                    <tbody>
                        <?php foreach ($stock as $item): $id = (int) $item['battery_model_id']; ?>
                            <tr>
                                <th scope="row" data-label="Battery"><span><?= h($item['model_number']) ?> <span class="status <?= $item['origin_label'] === 'Official' ? 'done' : 'none' ?>"><?= h($item['origin_label']) ?></span></span></th>
                                <td data-label="Specification"><?= (float) $item['voltage_v'] ?> V · <?= (float) $item['capacity_ah'] ?> Ah · <?= h($item['chemistry']) ?> · <?= (int) $item['warranty_months'] ?>-month warranty</td>
                                <td class="num" data-label="Price"><?= h(bdt($item['list_price'])) ?></td>
                                <td class="num" data-label="In stock"><?= (int) $item['quantity_on_hand'] ?></td>
                                <td data-label="Units"><label><span class="visually-hidden">Units of <?= h($item['model_number']) ?></span><input class="qty" type="number" name="qty[<?= $id ?>]" min="0" max="<?= min(99, (int) $item['quantity_on_hand']) ?>" value="<?= h((string) ($draft['qty'][$id] ?? '0')) ?>"></label></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <h2>2. Pickup or delivery</h2>
            <fieldset class="choice-row">
                <legend class="visually-hidden">Pickup or delivery</legend>
                <label><input type="radio" name="fulfillment_type" value="pickup" <?= $draft['fulfillment_type'] !== 'delivery' ? 'checked' : '' ?>> Store pickup (free)</label>
                <?php if ($fee !== null): ?>
                    <label><input type="radio" name="fulfillment_type" value="delivery" <?= $draft['fulfillment_type'] === 'delivery' ? 'checked' : '' ?>> Home delivery (<?= h(bdt($fee)) ?>)</label>
                <?php else: ?>
                    <span class="muted">Home delivery is not available from this shop right now.</span>
                <?php endif; ?>
            </fieldset>
            <?php if ($fee !== null): ?>
                <label class="wide">Delivery address (for home delivery)<textarea name="delivery_address" maxlength="255"><?= h($draft['delivery_address']) ?></textarea></label>
            <?php endif; ?>

            <h2>3. Payment</h2>
            <fieldset class="choice-row">
                <legend class="visually-hidden">Payment method</legend>
                <?php foreach (PAYMENT_METHODS as $value => $label): ?>
                    <label><input type="radio" name="payment_method" value="<?= h($value) ?>" <?= $draft['payment_method'] === $value ? 'checked' : '' ?>> <?= h($label) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <p>You pay when you collect the battery or when it is delivered. bKash and Nagad are simulated; no money moves.</p>
            <div class="button-row"><button class="primary" type="submit">Place order</button></div>
        </form>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
