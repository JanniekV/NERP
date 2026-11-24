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
    <?php if (can('log_stock_movement', $user)): ?>
        <a class="sl-btn sl-btn--primary" href="<?= e(url('stock-movement.php')) ?>">Log a stock movement</a>
    <?php endif; ?>
</div>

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
                <table class="sl-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="sl-col-num">In stock</th>
                            <th class="sl-col-num">Minimum</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $p): ?>
                            <tr>
                                <td><?= e($p['name']) ?></td>
                                <td class="sl-col-num"><?= (int) $p['stock'] ?></td>
                                <td class="sl-col-num"><?= (int) $p['min_stock'] ?: '<span class="sl-muted">—</span>' ?></td>
                                <td><?= stock_status_badge((int) $p['stock'], (int) $p['min_stock']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endforeach; ?>
</div>
<?php view('footer'); ?>
