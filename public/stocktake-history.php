<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('view_stocktake_history');

const STATUS_BADGES = [
    'completed'   => '<span class="sl-badge sl-badge--success">Completed</span>',
    'cancelled'   => '<span class="sl-badge sl-badge--danger">Cancelled</span>',
    'in_progress' => '<span class="sl-badge sl-badge--warning">In progress</span>',
];

$id = (int) ($_GET['id'] ?? 0);
$stocktake = $id ? find_stocktake($id) : null;

view('header', ['pageTitle' => 'Stocktake history', 'user' => $user]);
?>
<?php if ($stocktake !== null): ?>
    <?php
    $items = stocktake_items($id);
    $differences = $stocktake['status'] === 'completed'
        ? stocktake_differences($items, array_column($items, 'counted_quantity', 'product_id'))
        : [];
    ?>
    <p class="sl-small"><a href="<?= e(url('stocktake-history.php')) ?>">← All stocktakes</a></p>
    <h1>Stocktake of <?= time_tag($stocktake['started_at']) ?></h1>

    <div class="sl-page-grid">
        <section aria-labelledby="diff-heading">
            <h2 class="sl-section-label" id="diff-heading">Differences</h2>
            <?php if ($stocktake['status'] !== 'completed'): ?>
                <p class="sl-muted">This stocktake was <?= $stocktake['status'] === 'cancelled' ? 'cancelled' : 'not completed yet' ?>, so nothing was changed in the stock.</p>
            <?php elseif ($differences === []): ?>
                <p class="sl-muted">Everything matched: no differences.</p>
            <?php else: ?>
                <div class="sl-table-wrap">
                    <table class="sl-table">
                        <thead><tr><th>Product</th><th class="sl-col-num">In database</th><th class="sl-col-num">Counted</th><th class="sl-col-num">Difference</th></tr></thead>
                        <tbody>
                            <?php foreach ($differences as $d): ?>
                                <tr>
                                    <td><?= e($d['name']) ?></td>
                                    <td class="sl-col-num"><?= (int) $d['quantity_at_start'] ?></td>
                                    <td class="sl-col-num"><?= (int) $d['counted'] ?></td>
                                    <td class="sl-col-num"><span class="<?= $d['difference'] > 0 ? 'sl-diff--plus' : 'sl-diff--minus' ?>"><?= $d['difference'] > 0 ? '+' . $d['difference'] : '−' . abs($d['difference']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <aside class="sl-card sl-stack">
            <div><?= STATUS_BADGES[$stocktake['status']] ?></div>
            <p class="sl-small">Started by <strong><?= e($stocktake['started_by_name']) ?></strong><br><?= time_tag($stocktake['started_at']) ?></p>
            <?php if ($stocktake['status'] === 'completed'): ?>
                <p class="sl-small">Completed<br><?= time_tag($stocktake['finished_at']) ?></p>
                <div>
                    <p class="sl-label">Comment</p>
                    <p><?= e($stocktake['comment']) ?></p>
                </div>
            <?php elseif ($stocktake['status'] === 'cancelled'): ?>
                <p class="sl-small">Cancelled by <strong><?= e($stocktake['cancelled_by_name']) ?></strong><br><?= time_tag($stocktake['cancelled_at']) ?></p>
            <?php endif; ?>
        </aside>
    </div>

<?php else: ?>
    <p class="sl-small"><a href="<?= e(url('stock.php')) ?>">← Stock</a></p>
    <h1>Stocktake history</h1>
    <div class="sl-table-wrap">
        <table class="sl-table">
            <thead>
                <tr><th>Started</th><th>By</th><th>Status</th><th class="sl-col-num">Differences</th><th>Comment</th></tr>
            </thead>
            <tbody>
                <?php $list = list_stocktakes(); ?>
                <?php if ($list === []): ?>
                    <tr><td colspan="5" class="sl-muted">No stocktakes yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($list as $st): ?>
                    <tr>
                        <td class="sl-small sl-log__time"><a href="<?= e(url('stocktake-history.php?id=' . (int) $st['id'])) ?>"><?= time_tag($st['started_at']) ?></a></td>
                        <td><?= e($st['started_by_name']) ?></td>
                        <td><?= STATUS_BADGES[$st['status']] ?></td>
                        <td class="sl-col-num"><?= $st['status'] === 'completed' ? (int) $st['differences'] : '<span class="sl-muted">—</span>' ?></td>
                        <td class="sl-small"><?= e($st['comment'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php view('footer'); ?>
