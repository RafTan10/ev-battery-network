<?php
// Date range picker shared by #22 shop reports and #26 platform reports.
// Expects $range from reportRange() and $reportPage (the page's own path).
?>
<form method="get" action="<?= h($reportPage) ?>" class="panel report-range" aria-label="Report period">
    <div class="report-presets">
        <?php foreach (REPORT_PRESETS as $key => $name): ?>
            <a href="<?= h($reportPage) ?>?range=<?= h($key) ?>" class="<?= $range['preset'] === (string) $key ? 'primary' : 'secondary' ?>"
               <?= $range['preset'] === (string) $key ? 'aria-current="page"' : '' ?>><?= h($name) ?></a>
        <?php endforeach; ?>
    </div>
    <label>From<input type="date" name="from" value="<?= h($range['from']) ?>" required></label>
    <label>To<input type="date" name="to" value="<?= h($range['to']) ?>" required></label>
    <button class="<?= $range['preset'] === 'custom' ? 'primary' : 'secondary' ?>" type="submit">Show range</button>
</form>
<?php if ($range['error']): ?><p class="error" role="alert"><?= h($range['error']) ?> Showing the last 30 days instead.</p><?php endif; ?>
