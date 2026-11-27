<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('view_stock');

$products = products_with_stock();
$alerts = stock_alerts($products);
$critical = count(array_filter($alerts, fn ($p) => stock_status((int) $p['stock'], (int) $p['min_stock']) === 'critical'));

view('header', ['pageTitle' => 'Stock', 'user' => $user]);
?>
<div class="sl-page-head">
    <h1>Stock</h1>
    <div class="sl-row">
        <?php if (can('stocktake', $user)): ?>
            <?php $running = running_stocktake(); ?>
            <?php if ($running === null): ?>
                <form method="post" action="<?= e(url('stocktake.php')) ?>"
                      onsubmit="return confirm('Start a stocktake? Let your colleagues know first, so nobody changes the stock while you count.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="start">
                    <button class="sl-btn" type="submit">Start stocktake</button>
                </form>
            <?php elseif ((int) $running['started_by'] === (int) $user['id']): ?>
                <a class="sl-btn" href="<?= e(url('stocktake.php')) ?>">Continue your stocktake</a>
            <?php else: ?>
                <a class="sl-btn" href="<?= e(url('stocktake.php')) ?>">Stocktake in progress</a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (can('view_stocktake_history', $user)): ?>
            <a class="sl-btn sl-btn--ghost" href="<?= e(url('stocktake-history.php')) ?>">Stocktake history</a>
        <?php endif; ?>
        <?php if (can('log_stock_movement', $user)): ?>
            <a class="sl-btn sl-btn--primary" href="<?= e(url('stock-movement.php')) ?>">Log a stock movement</a>
        <?php endif; ?>
    </div>
</div>

<?php if (can('stocktake', $user) && ($running ?? null) !== null && (int) $running['started_by'] !== (int) $user['id']): ?>
    <div class="sl-alert sl-flash" role="status">
        <div><p class="sl-alert__title">A stocktake by <?= e($running['started_by_name']) ?> is in progress</p>
        <p class="sl-alert__body">Started <?= time_tag($running['started_at']) ?>. Please do not change the stock until it is done.</p></div>
    </div>
<?php endif; ?>

<?php if ($alerts !== []): ?>
    <div class="sl-alert <?= $critical > 0 ? 'sl-alert--danger' : 'sl-alert--warning' ?> sl-flash" role="status">
        <div>
            <p class="sl-alert__title">
                <?= count($alerts) ?> product<?= count($alerts) === 1 ? '' : 's' ?> below minimum<?= $critical > 0 ? ', ' . $critical . ' critical' : '' ?>
            </p>
            <p class="sl-alert__body">
                <?= e(implode(', ', array_map(fn ($p) => $p['name'] . ' (' . $p['stock'] . '/' . $p['min_stock'] . ')', $alerts))) ?>
            </p>
        </div>
    </div>
<?php endif; ?>

<div class="sl-stack">
    <?php foreach (group_by_category($products) as $category => $items): ?>
        <details class="sl-category" open>
            <summary class="sl-category__summary">
                <span><?= e($category) ?></span>
                <span class="sl-muted sl-small"><?= count($items) ?> products</span>
            </summary>
            <div class="sl-table-wrap">
                <table class="sl-table sl-table--fixed">
                    <colgroup>
                        <col>
                        <col style="width: 130px">
                        <col style="width: 130px">
                        <col style="width: 130px">
                        <col style="width: 180px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="sl-col-num">In stock</th>
                            <th class="sl-col-num">Minimum</th>
                            <th class="sl-col-num">Maximum</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $p): ?>
                            <tr>
                                <td><?= e($p['name']) ?></td>
                                <td class="sl-col-num"><?= (int) $p['stock'] ?></td>
                                <td class="sl-col-num"><?= (int) $p['min_stock'] ?: '<span class="sl-muted">—</span>' ?></td>
                                <td class="sl-col-num"><?= $p['max_stock'] === null ? '<span class="sl-muted">—</span>' : (int) $p['max_stock'] ?></td>
                                <td><?= stock_status_badge((int) $p['stock'], (int) $p['min_stock'], $p['max_stock'] === null ? null : (int) $p['max_stock']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endforeach; ?>
</div>
<?php view('footer'); ?>
