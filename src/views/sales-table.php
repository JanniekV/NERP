<?php
/**
 * A table of sales.
 *
 * @var array $sales         from list_sales()
 * @var bool  $showCivilian  show the civilian column
 */
?>
<div class="sl-table-wrap">
    <table class="sl-table">
        <thead>
            <tr>
                <th>Time</th>
                <?php if ($showCivilian): ?><th>Civilian</th><?php endif; ?>
                <th>Items</th>
                <th class="sl-col-num">Total</th>
                <th>Sold by</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($sales === []): ?>
                <tr><td colspan="<?= $showCivilian ? 5 : 4 ?>" class="sl-muted">No sales yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($sales as $sale): ?>
                <tr>
                    <td class="sl-small"><?= time_tag($sale['created_at']) ?></td>
                    <?php if ($showCivilian): ?>
                        <td><a href="<?= e(url('civilian.php?id=' . (int) $sale['civilian_id'])) ?>"><?= e($sale['civilian_name']) ?></a></td>
                    <?php endif; ?>
                    <td><?= e(implode(', ', array_map(fn (array $i): string => $i['quantity'] . '× ' . $i['name'], $sale['items']))) ?></td>
                    <td class="sl-col-num"><?= e(money($sale['total'])) ?></td>
                    <td class="sl-small"><?= e($sale['seller_name']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
