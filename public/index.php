<?php
require_once __DIR__ . '/../app/config.php';
$maps = is_file(__DIR__ . '/../config/local.php') ? projectConfig()['maps'] ?? [] : [];
require_once __DIR__ . '/../app/queries/shops.php';
try {
    $options = filterOptions();
} catch (Throwable $error) {
    $options = [];
}
$pageTitle = 'Shop map';
$activePage = 'map';
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="directory">
    <section class="sidebar" aria-labelledby="shops-title">
        <div class="sidebar-heading">
            <h1 id="shops-title">Nearby shops</h1>
            <p>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/>
                    <circle cx="12" cy="10" r="2.7"/>
                </svg>
                <span id="origin">Dhaka, Bangladesh</span>
                <button id="clear" hidden>Clear</button>
            </p>
            <div class="actions">
                <button id="locate">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3" fill="currentColor"/>
                        <path d="M12 1v3m0 16v3M1 12h3m16 0h3"/>
                    </svg>
                    Use my location
                </button>
                <button id="choose" aria-pressed="false">Pick on map</button>
            </div>
            <form id="coordinates" hidden>
                <label>Latitude<input name="lat" type="number" min="-90" max="90" step="any" required></label>
                <label>Longitude<input name="lng" type="number" min="-180" max="180" step="any" required></label>
                <button>Set</button>
            </form>
            <p id="notice" role="status"></p>
        </div>
        <form id="filters" role="search">
            <div class="search-line">
                <input name="q" type="search" maxlength="160" aria-label="Search by shop name" placeholder="Search by shop name">
                <button type="button" id="toggle-filters" aria-controls="choices" aria-expanded="false">Filters</button>
            </div>
            <div id="choices" hidden>
                <?php foreach (['area' => 'Area', 'service_id' => 'Service', 'shop_type' => 'Shop type', 'battery_model_id' => 'Battery in stock'] as $key => $label): ?>
                    <label><?= $label ?>
                        <select name="<?= $key ?>">
                            <option value="">Any</option>
                            <?php foreach ($options[$key] ?? [] as $option): ?>
                                <option value="<?= h($option['id']) ?>"><?= h($option['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endforeach; ?>
                <button type="reset">Reset search and filters</button>
            </div>
        </form>
        <div class="results">
            <div class="summary">
                <strong id="count" role="status">Loading shops…</strong>
                <span id="order"></span>
                <button id="retry" hidden>Retry</button>
            </div>
            <p id="empty" hidden>No shops match. Try another name or clear the filters.</p>
            <ul id="shop-list" aria-label="Verified shops"></ul>
        </div>
        <div class="key" aria-label="Shop types">
            <span><img src="/assets/images/official.svg" alt="">Official shop</span>
            <span><img src="/assets/images/local.svg" alt="">Local shop</span>
        </div>
    </section>

    <section class="map-panel" aria-label="Shop locations in Dhaka">
        <div id="map"
             data-key="<?= htmlspecialchars(trim($maps['browser_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
             data-map-id="<?= htmlspecialchars(trim($maps['map_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
        <div id="overview" hidden></div>
        <div id="map-status" role="status">Loading map…</div>
        <noscript>Enable JavaScript to load the shop directory.</noscript>
    </section>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
