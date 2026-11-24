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
$result = log_entries($user, $filter, $page);

function log_page_url(string $filter, int $page): string
{
    return url('log.php?' . http_build_query(array_filter(['type' => $filter, 'page' => $page > 1 ? $page : null])));
}

view('header', ['pageTitle' => 'Log', 'user' => $user]);
?>
<h1>Log</h1>

<nav class="sl-filter" aria-label="Filter the log">
    <?php foreach ($filters as $key => $label): ?>
        <a class="sl-filter__item<?= $key === $filter ? ' sl-filter__item--active' : '' ?>"
           href="<?= e(log_page_url($key, 1)) ?>" <?= $key === $filter ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<div class="sl-table-wrap">
    <table class="sl-table sl-log">
        <thead>
            <tr><th>Time</th><th>Type</th><th>What</th><th>By</th></tr>
        </thead>
        <tbody>
            <?php if ($result['entries'] === []): ?>
                <tr><td colspan="4" class="sl-muted">Nothing in the log yet.</td></tr>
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

<?php if ($page > 1 || $result['has_more']): ?>
    <nav class="sl-pager" aria-label="Log pages">
        <?php if ($page > 1): ?>
            <a class="sl-btn sl-btn--sm" href="<?= e(log_page_url($filter, $page - 1)) ?>">Newer</a>
        <?php endif; ?>
        <span class="sl-muted sl-small">Page <?= $page ?></span>
        <?php if ($result['has_more']): ?>
            <a class="sl-btn sl-btn--sm" href="<?= e(log_page_url($filter, $page + 1)) ?>">Older</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
<?php view('footer'); ?>
