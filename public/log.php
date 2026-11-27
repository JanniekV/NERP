<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('view_log');

$filters = visible_log_filters($user);
$filter = (string) ($_GET['type'] ?? '');
if (!array_key_exists($filter, $filters)) {
    $filter = '';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$criteria = log_criteria($_GET);
$filtering = log_criteria_active($criteria);
$result = log_entries($user, $filter, $page, $criteria);

/** Link to the log that keeps the chosen filters. */
function log_page_url(string $filter, int $page, array $criteria): string
{
    $query = [
        'type'    => $filter,
        'doctor'  => $criteria['doctor'] ?: null,
        'product' => $criteria['product'] ?: null,
        'from'    => $criteria['from'],
        'to'      => $criteria['to'],
        'tz'      => ($criteria['from'] !== '' || $criteria['to'] !== '') ? $criteria['tz'] : null,
        'page'    => $page > 1 ? $page : null,
    ];
    return url('log.php?' . http_build_query(array_filter($query, fn ($v) => $v !== null && $v !== '')));
}

$productsByCategory = [];
foreach (log_products() as $p) {
    $productsByCategory[$p['category_name']][] = $p;
}

view('header', ['pageTitle' => 'Log', 'user' => $user]);
?>
<h1>Log</h1>

<nav class="sl-filter" aria-label="Filter the log">
    <?php foreach ($filters as $key => $label): ?>
        <a class="sl-filter__item<?= $key === $filter ? ' sl-filter__item--active' : '' ?>"
           href="<?= e(log_page_url($key, 1, $criteria)) ?>" <?= $key === $filter ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<?php
// Short summary of the active filters, shown on the folded bar.
$summary = [];
if ($criteria['doctor'] > 0) {
    foreach (log_doctors() as $d) {
        if ((int) $d['id'] === $criteria['doctor']) { $summary[] = $d['ingame_name']; }
    }
}
if ($criteria['product'] > 0) {
    foreach (log_products() as $p) {
        if ((int) $p['id'] === $criteria['product']) { $summary[] = $p['name']; }
    }
}
if ($criteria['from'] !== '' || $criteria['to'] !== '') {
    $fmt = fn (string $d) => $d === '' ? '…' : date('j M Y', strtotime($d));
    $summary[] = $criteria['from'] === $criteria['to'] ? $fmt($criteria['from']) : $fmt($criteria['from']) . ' – ' . $fmt($criteria['to']);
}
?>
<details class="sl-log-filter"<?= $filtering ? ' open' : '' ?>>
<summary class="sl-log-filter__summary">
    <span>Search &amp; filter</span>
    <?php if ($summary !== []): ?>
        <span class="sl-badge sl-badge--brand"><?= e(implode(' · ', $summary)) ?></span>
    <?php endif; ?>
</summary>
<form method="get" class="sl-log-search" data-log-filter aria-label="Search the log">
    <input type="hidden" name="type" value="<?= e($filter) ?>">
    <input type="hidden" name="tz" value="<?= e($criteria['tz']) ?>" data-tz>
    <div class="sl-field">
        <label class="sl-label" for="log-doctor">Doctor</label>
        <select class="sl-select" id="log-doctor" name="doctor">
            <option value="">Everyone</option>
            <?php foreach (log_doctors() as $d): ?>
                <option value="<?= (int) $d['id'] ?>" <?= (int) $d['id'] === $criteria['doctor'] ? 'selected' : '' ?>>
                    <?= e($d['ingame_name']) ?><?= $d['is_active'] ? '' : ' (inactive)' ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="sl-field">
        <label class="sl-label" for="log-product">Product</label>
        <select class="sl-select" id="log-product" name="product">
            <option value="">All products</option>
            <?php foreach ($productsByCategory as $category => $products): ?>
                <optgroup label="<?= e($category) ?>">
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $criteria['product'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="sl-field">
        <label class="sl-label" for="log-from">From</label>
        <input class="sl-input" type="date" id="log-from" name="from" value="<?= e($criteria['from']) ?>">
    </div>
    <div class="sl-field">
        <label class="sl-label" for="log-to">To</label>
        <input class="sl-input" type="date" id="log-to" name="to" value="<?= e($criteria['to']) ?>">
    </div>
    <div class="sl-log-search__actions">
        <button class="sl-btn sl-btn--primary" type="submit">Search</button>
        <?php if ($filtering): ?>
            <a class="sl-btn sl-btn--ghost" href="<?= e(url('log.php?' . http_build_query(array_filter(['type' => $filter])))) ?>">Clear</a>
        <?php endif; ?>
    </div>
    <div class="sl-log-search__quick">
        <span class="sl-small sl-muted">Quick:</span>
        <button class="sl-btn sl-btn--ghost sl-btn--sm" type="button" data-range="today">Today</button>
        <button class="sl-btn sl-btn--ghost sl-btn--sm" type="button" data-range="week">This week</button>
        <button class="sl-btn sl-btn--ghost sl-btn--sm" type="button" data-range="month">This month</button>
    </div>
    <?php if ($criteria['product'] > 0): ?>
        <p class="sl-hint sl-log-search__note">With a product chosen, only stock movements, sales, crafts and stocktakes with that product are shown.</p>
    <?php endif; ?>
</form>
</details>

<div class="sl-table-wrap">
    <table class="sl-table sl-log">
        <thead>
            <tr><th>Time</th><th>Type</th><th>What</th><th>By</th></tr>
        </thead>
        <tbody>
            <?php if ($result['entries'] === []): ?>
                <tr><td colspan="4" class="sl-muted"><?= $filtering ? 'Nothing matches these filters.' : 'Nothing in the log yet.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($result['entries'] as $entry): ?>
                <?php $info = describe_log_entry($entry); $items = $entry['detail']['items'] ?? []; ?>
                <tr>
                    <td class="sl-small sl-log__time"><?= time_tag($entry['created_at']) ?></td>
                    <td><span class="sl-badge sl-badge--<?= e($info['tone']) ?>"><?= e($info['type']) ?></span></td>
                    <td>
                        <?php if (count($items) > 1 || ($entry['kind'] === 'movement' && in_array($entry['detail']['code'], ['sale', 'craft', 'stocktake'], true) && $items !== [])): ?>
                            <details class="sl-log__details">
                                <summary><?= e($info['summary']) ?></summary>
                                <ul class="sl-log__items">
                                    <?php foreach ($items as $item): ?>
                                        <?php $q = (int) $item['quantity']; ?>
                                        <li>
                                            <span class="<?= $q > 0 ? 'sl-diff--plus' : 'sl-diff--minus' ?>"><?= ($q > 0 ? '+' : '−') . abs($q) ?></span>
                                            <?= e($item['name']) ?>
                                            <?php if ($item['unit_price'] !== null): ?>
                                                <span class="sl-muted">× <?= e(money($item['unit_price'])) ?></span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                        <?php else: ?>
                            <?= e($info['summary']) ?>
                        <?php endif; ?>
                    </td>
                    <td class="sl-small"><?= e($entry['actor']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($result['pages'] > 1): ?>
    <?php $page = $result['page']; $pages = $result['pages']; ?>
    <nav class="sl-pager" aria-label="Log pages">
        <?php if ($page > 1): ?>
            <a class="sl-pager__link" href="<?= e(log_page_url($filter, $page - 1, $criteria)) ?>" rel="prev">‹ Newer</a>
        <?php else: ?>
            <span class="sl-pager__link sl-pager__link--off" aria-hidden="true">‹ Newer</span>
        <?php endif; ?>

        <?php foreach (pager_pages($page, $pages) as $n): ?>
            <?php if ($n === null): ?>
                <span class="sl-pager__gap" aria-hidden="true">…</span>
            <?php elseif ($n === $page): ?>
                <span class="sl-pager__link sl-pager__link--current" aria-current="page"><?= $n ?></span>
            <?php else: ?>
                <a class="sl-pager__link" href="<?= e(log_page_url($filter, $n, $criteria)) ?>" aria-label="Page <?= $n ?>"><?= $n ?></a>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($page < $pages): ?>
            <a class="sl-pager__link" href="<?= e(log_page_url($filter, $page + 1, $criteria)) ?>" rel="next">Older ›</a>
        <?php else: ?>
            <span class="sl-pager__link sl-pager__link--off" aria-hidden="true">Older ›</span>
        <?php endif; ?>
    </nav>
<?php endif; ?>
<?php if ($result['total'] > 0): ?>
    <p class="sl-small sl-muted sl-pager__info">
        <?= ($result['page'] - 1) * LOG_PAGE_SIZE + 1 ?>–<?= min($result['page'] * LOG_PAGE_SIZE, $result['total']) ?> of <?= $result['total'] ?> entries
    </p>
<?php endif; ?>
<script src="<?= e(asset('js/log-filter.js')) ?>" defer></script>
<?php view('footer'); ?>
