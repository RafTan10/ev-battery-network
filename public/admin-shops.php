<?php
require_once __DIR__ . '/../app/auth.php';
$adminId = requireLogin('admin');
require_once __DIR__ . '/../app/operator-tools.php';
require_once __DIR__ . '/../app/queries/admin-shops.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/admin-shops.php');
    try {
        if (postValue('action') !== 'approve') {
            throw new InvalidArgumentException('Choose an action.');
        }
        $shopId = positiveId(postValue('shop_id'));
        if ($shopId === null) {
            throw new InvalidArgumentException('That shop does not exist.');
        }
        $type = postValue('shop_type');
        if (!in_array($type, ['Official', 'Local'], true)) {
            throw new InvalidArgumentException('Choose Official or Local.');
        }
        // A local shop never has a brand, whatever the form sent.
        $brandId = $type === 'Official' ? positiveId(postValue('brand_id')) : null;
        if ($type === 'Official' && $brandId === null) {
            throw new InvalidArgumentException('Choose the brand this official shop represents.');
        }
        $name = approveShop($adminId, $shopId, $type, $brandId);
        flash('success', "$name is now a verified $type shop.");
        redirectTo('/admin-shops.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Shop approval failed with code ' . $exception->getCode());
        $error = 'The shop could not be approved. Please try again.';
    }
}

try {
    $pending = pendingShops();
    $verified = verifiedShops();
    $brands = allBrands();
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Shops could not be loaded. Please try again.');
}

$pageTitle = 'Verify shops';
$activePage = 'admin';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Verify shops</h1>
    <p class="muted">Approve new shops and link each official shop to its brand. Type and brand are fixed after approval.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <section class="panel" aria-labelledby="pending-title">
        <h2 id="pending-title">Waiting for approval (<?= count($pending) ?>)</h2>
        <?php if (!$pending): ?>
            <p>No shops are waiting.</p>
        <?php else: ?>
            <ul class="work-list">
                <?php foreach ($pending as $shop): $id = (int) $shop['shop_id']; ?>
                    <li class="work-item">
                        <div class="work-head"><strong><?= h($shop['shop_name']) ?></strong><span class="status none">Pending</span></div>
                        <p class="work-meta">Shop #<?= $id ?> · <?= h($shop['street_address']) ?>, <?= h($shop['area']) ?> · Operator phone <?= h($shop['phone_number']) ?></p>
                        <form method="post" class="field-row">
                            <?= csrfField() ?><?= formOnceField() ?>
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="shop_id" value="<?= $id ?>">
                            <label>Shop type
                                <select name="shop_type" required>
                                    <option value="">Choose</option>
                                    <option value="Local">Local (any brand)</option>
                                    <option value="Official">Official (one brand)</option>
                                </select>
                            </label>
                            <label>Brand (official shops only)
                                <select name="brand_id">
                                    <option value="">No brand</option>
                                    <?php foreach ($brands as $brand): ?>
                                        <option value="<?= (int) $brand['brand_id'] ?>"><?= h($brand['brand_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <div class="button-row"><button class="primary" type="submit">Approve shop</button></div>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="verified-title">
        <h2 id="verified-title">Verified shops (<?= count($verified) ?>)</h2>
        <div class="table-scroll">
            <table class="data-table">
                <thead><tr><th scope="col">Shop</th><th scope="col">Area</th><th scope="col">Type</th><th scope="col">Brand</th></tr></thead>
                <tbody>
                    <?php foreach ($verified as $shop): ?>
                        <tr>
                            <th scope="row"><a href="/shop.php?id=<?= (int) $shop['shop_id'] ?>"><?= h($shop['shop_name']) ?></a></th>
                            <td><?= h($shop['area']) ?></td>
                            <td><?= h($shop['shop_type']) ?></td>
                            <td><?= $shop['brand_name'] === null ? '—' : h($shop['brand_name']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
