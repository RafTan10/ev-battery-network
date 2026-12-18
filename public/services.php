<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/services.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/services.php');
    try {
        $action = postValue('action');
        if (!in_array($action, ['add', 'rate', 'availability'], true)) {
            throw new InvalidArgumentException('Choose an action.');
        }
        $serviceId = positiveId(postValue('service_type_id'));
        if ($serviceId === null) {
            throw new InvalidArgumentException('Choose a service from the catalog.');
        }
        $rate = postValue('service_rate') === '' ? null : moneyValue(postValue('service_rate'));
        if (postValue('service_rate') !== '' && $rate === null) {
            throw new InvalidArgumentException('Enter a rate from 0.00 to 9999999999.99 with at most two decimals.');
        }
        $available = in_array(postValue('is_available'), ['0', '1'], true) ? (int) postValue('is_available') : null;
        changeOffer($operatorId, $action, $serviceId, $rate, $available);
        flash('success', 'Service saved.');
        redirectTo('/services.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Service change failed with code ' . $exception->getCode());
        $error = 'The service could not be saved. Please try again.';
    }
}

try {
    $shop = operatorShop($operatorId);
    $services = serviceCatalogForShop((int) $shop['shop_id']);
    $swapRate = currentSwapRate(sqlTime(dhakaNow()));
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Services could not be loaded. Please try again.');
}

$pageTitle = 'Services and rates';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Services and rates</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · Customers see these on your public shop page.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if ($shop['verification_status'] !== 'verified'): ?>
        <?= pendingShopPanel() ?>
    <?php else: ?>
        <section class="panel" aria-labelledby="catalog-title">
            <h2 id="catalog-title">Service catalog</h2>
            <p>Rates are in BDT. Charging is priced per hour. Marking a service unavailable keeps its price for later.</p>
            <?php foreach ($services as $service):
                $id = (int) $service['service_type_id'];
                $isSwap = $id === SERVICE_SWAP;
                $offered = $service['is_available'] !== null;
                $titleId = 'service-' . $id; ?>
                <div class="service-row">
                    <div>
                        <h3 id="<?= $titleId ?>"><?= h($service['service_name']) ?>
                            <?php if (!$offered): ?><span class="status none">Not offered</span>
                            <?php elseif ($service['is_available']): ?><span class="status on">Available</span>
                            <?php else: ?><span class="status off">Temporarily unavailable</span><?php endif; ?>
                        </h3>
                        <p>
                            <?php if ($isSwap): ?>
                                Network swap fee: <?= $swapRate ? h(bdt($swapRate['flat_fee'])) . ' per swap (set by the network)' : 'rate unavailable' ?>
                            <?php elseif ($offered): ?>
                                Your rate: <?= h(bdt($service['service_rate'])) ?><?= $id === SERVICE_CHARGING ? ' per hour' : '' ?>
                            <?php else: ?>
                                Add a rate to offer this service.
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="service-forms">
                        <?php if (!$offered): ?>
                            <form method="post" aria-labelledby="<?= $titleId ?>">
                                <?= csrfField() ?><?= formOnceField() ?>
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="service_type_id" value="<?= $id ?>">
                                <?php if (!$isSwap): ?>
                                    <label>Rate<?= $id === SERVICE_CHARGING ? ' per hour' : '' ?><input name="service_rate" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" placeholder="0.00" required></label>
                                <?php endif; ?>
                                <button class="primary small" type="submit">Offer service</button>
                            </form>
                        <?php else: ?>
                            <?php if (!$isSwap): ?>
                                <form method="post" aria-labelledby="<?= $titleId ?>">
                                    <?= csrfField() ?><?= formOnceField() ?>
                                    <input type="hidden" name="action" value="rate">
                                    <input type="hidden" name="service_type_id" value="<?= $id ?>">
                                    <label>Rate<?= $id === SERVICE_CHARGING ? ' per hour' : '' ?><input name="service_rate" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" value="<?= h($service['service_rate']) ?>" required></label>
                                    <button class="secondary small" type="submit">Update rate</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" aria-labelledby="<?= $titleId ?>">
                                <?= csrfField() ?><?= formOnceField() ?>
                                <input type="hidden" name="action" value="availability">
                                <input type="hidden" name="service_type_id" value="<?= $id ?>">
                                <input type="hidden" name="is_available" value="<?= $service['is_available'] ? 0 : 1 ?>">
                                <button class="secondary small" type="submit"><?= $service['is_available'] ? 'Mark unavailable' : 'Mark available' ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
        <p class="muted">Preview: <a href="/shop.php?id=<?= (int) $shop['shop_id'] ?>">your public shop page</a></p>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
