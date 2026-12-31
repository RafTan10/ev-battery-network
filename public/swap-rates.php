<?php
require_once __DIR__ . '/../app/auth.php';
requireLogin('admin');
require_once __DIR__ . '/../app/operator-tools.php';
require_once __DIR__ . '/../app/queries/swap-rates.php';

// Blank means now. Otherwise read the datetime-local value as Dhaka time.
function startTime(string $value, DateTimeImmutable $now): string
{
    $value = trim($value);
    if ($value === '') {
        return sqlTime($now);
    }
    $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Asia/Dhaka'));
    if (!$time || $time->format('Y-m-d\TH:i') !== $value) {
        throw new InvalidArgumentException('Enter a valid start time, or leave it blank to start now.');
    }
    return sqlTime($time);
}

$error = '';
$draft = ['flat_fee' => '', 'effective_from' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/swap-rates.php');
    $draft = ['flat_fee' => postValue('flat_fee'), 'effective_from' => postValue('effective_from')];
    try {
        $fee = moneyValue(postValue('flat_fee'));
        if ($fee === null) {
            throw new InvalidArgumentException('Enter a fee from 0.00 to 9999999999.99 with at most two decimals.');
        }
        $now = dhakaNow();
        $startsAt = startTime(postValue('effective_from'), $now);
        addSwapRate($startsAt, $fee, sqlTime($now));
        flash('success', 'Swap fee ' . bdt($fee) . ' starts ' . showTime($startsAt) . '.');
        redirectTo('/swap-rates.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Swap rate failed with code ' . $exception->getCode());
        $error = 'The swap fee could not be saved. Please try again.';
    }
}

try {
    $now = sqlTime(dhakaNow());
    $history = swapRateHistory();
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Swap fees could not be loaded. Please try again.');
}
// The first row not in the future is the fee in force; history is newest first.
$current = null;
foreach ($history as $row) {
    if ($row['effective_from'] <= $now) { $current = $row['effective_from']; break; }
}

$pageTitle = 'Swap charge';
$activePage = 'admin';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Battery swap charge</h1>
    <p class="muted">One flat fee for every shop. Each change is kept, so past swaps keep the fee they were charged.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <section class="panel" aria-labelledby="new-title">
        <h2 id="new-title">Set a new fee</h2>
        <form method="post" class="field-row">
            <?= csrfField() ?><?= formOnceField() ?>
            <label>Fee per swap (BDT)<input name="flat_fee" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" value="<?= h($draft['flat_fee']) ?>" required></label>
            <label>Starts (blank = now, Dhaka time)<input type="datetime-local" name="effective_from" min="<?= h(substr(str_replace(' ', 'T', $now), 0, 16)) ?>" value="<?= h($draft['effective_from']) ?>"></label>
            <div class="button-row"><button class="primary" type="submit">Save fee</button></div>
        </form>
    </section>

    <section class="panel" aria-labelledby="history-title">
        <h2 id="history-title">Fee history</h2>
        <?php if (!$history): ?>
            <p>No swap fee has been set. Shops cannot record swaps until one starts.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table stacked">
                    <thead><tr><th scope="col">Starts</th><th scope="col">Status</th><th scope="col" class="num">Fee</th><th scope="col" class="num">Swaps charged</th></tr></thead>
                    <tbody>
                        <?php foreach ($history as $row): ?>
                            <tr>
                                <td data-label="Starts"><?= h(showTime($row['effective_from'])) ?></td>
                                <td data-label="Status">
                                    <?php if ($row['effective_from'] > $now): ?><span class="status none">Scheduled</span>
                                    <?php elseif ($row['effective_from'] === $current): ?><span class="status on">In force</span>
                                    <?php else: ?><span class="status done">Past</span><?php endif; ?>
                                </td>
                                <td class="num" data-label="Fee"><?= h(bdt($row['flat_fee'])) ?></td>
                                <td class="num" data-label="Swaps charged"><?= (int) $row['swaps_used'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
