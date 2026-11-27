<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();

$products = products_with_stock();
$alerts = stock_alerts($products);
$critical = array_values(array_filter($alerts, fn ($p) => stock_status((int) $p['stock'], (int) $p['min_stock']) === 'critical'));
$low = count($alerts) - count($critical);

$canSeeCash = can('view_cash', $user);
$balance = $canSeeCash ? cash_balance() : null;
$lastStocktake = can('view_stocktake_history', $user) ? last_completed_stocktake() : null;
$running = running_stocktake();
$activity = array_slice(log_entries($user)['entries'], 0, 8);

view('header', ['pageTitle' => 'Dashboard', 'user' => $user]);
?>
<div class="sl-page-head">
    <div>
        <h1>Welcome, <?= e($user['ingame_name']) ?></h1>
        <p class="sl-muted sl-dash-sub"><?= e($user['rank_name']) ?></p>
    </div>
    <div class="sl-row">
        <?php if (can('log_stock_movement', $user)): ?>
            <a class="sl-btn" href="<?= e(url('stock-movement.php')) ?>">Log a stock movement</a>
        <?php endif; ?>
        <?php if (can('craft', $user)): ?>
            <a class="sl-btn" href="<?= e(url('crafting.php')) ?>">Craft</a>
        <?php endif; ?>
        <?php if (can('make_sales', $user)): ?>
            <a class="sl-btn sl-btn--primary" href="<?= e(url('civilians.php')) ?>">Find a civilian</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($running !== null): ?>
    <div class="sl-alert sl-alert--warning sl-flash" role="status">
        <div>
            <p class="sl-alert__title">Stocktake in progress by <?= e($running['started_by_name']) ?></p>
            <p class="sl-alert__body">Started <?= time_tag($running['started_at']) ?>. Please do not change the stock until it is done.</p>
        </div>
    </div>
<?php endif; ?>

<!-- Figures -->
<div class="sl-stat-row sl-flash">
    <a class="sl-card sl-stat-card<?= $critical ? ' sl-stat-card--danger' : '' ?>" href="<?= e(url('stock.php')) ?>">
        <p class="sl-card__meta">Critical stock</p>
        <div class="sl-stat"><?= count($critical) ?></div>
        <p class="sl-small sl-muted">below half of the minimum</p>
    </a>
    <a class="sl-card sl-stat-card<?= $low ? ' sl-stat-card--warning' : '' ?>" href="<?= e(url('stock.php')) ?>">
        <p class="sl-card__meta">Low stock</p>
        <div class="sl-stat"><?= $low ?></div>
        <p class="sl-small sl-muted">below the minimum</p>
    </a>
    <?php if ($canSeeCash): ?>
        <a class="sl-card sl-stat-card" href="<?= e(url('cash.php')) ?>">
            <p class="sl-card__meta">Cash balance</p>
            <div class="sl-stat"><?= e(money($balance)) ?></div>
            <p class="sl-small sl-muted">sales + deposits − withdrawals</p>
        </a>
    <?php endif; ?>
    <?php if (can('view_stocktake_history', $user)): ?>
        <a class="sl-card sl-stat-card" href="<?= e(url('stocktake-history.php')) ?>">
            <p class="sl-card__meta">Last stocktake</p>
            <?php if ($lastStocktake): ?>
                <div class="sl-stat sl-stat--date"><?= time_tag($lastStocktake['finished_at']) ?></div>
                <p class="sl-small sl-muted">by <?= e($lastStocktake['user_name']) ?></p>
            <?php else: ?>
                <div class="sl-stat sl-stat--small">Never</div>
                <p class="sl-small sl-muted">start one from the Stock page</p>
            <?php endif; ?>
        </a>
    <?php endif; ?>
</div>

<div class="sl-dash-grid">
    <!-- Products below their minimum -->
    <section aria-labelledby="restock-heading">
        <h2 class="sl-section-label" id="restock-heading">Needs restocking</h2>
        <div class="sl-panel">
            <?php if ($alerts === []): ?>
                <p class="sl-panel__body sl-muted">All products are at or above their minimum.</p>
            <?php else: ?>
                <ul class="sl-feed">
                    <?php foreach (array_slice($alerts, 0, 10) as $p): ?>
                        <li class="sl-feed__item">
                            <span class="sl-feed__main">
                                <span class="sl-feed__title"><?= e($p['name']) ?></span>
                                <span class="sl-feed__meta"><?= e($p['category_name']) ?></span>
                            </span>
                            <span class="sl-feed__side">
                                <span class="sl-feed__title sl-num"><?= (int) $p['stock'] ?> / <?= (int) $p['min_stock'] ?></span>
                                <span><?= stock_status_badge((int) $p['stock'], (int) $p['min_stock']) ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($alerts) > 10): ?>
                    <p class="sl-panel__body sl-small"><a href="<?= e(url('stock.php')) ?>">and <?= count($alerts) - 10 ?> more on the Stock page</a></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- Latest activity from the log (filtered by rank, like the Log page) -->
    <section aria-labelledby="activity-heading">
        <h2 class="sl-section-label" id="activity-heading">Latest activity</h2>
        <div class="sl-panel">
            <?php if ($activity === []): ?>
                <p class="sl-panel__body sl-muted">Nothing has happened yet.</p>
            <?php else: ?>
                <ul class="sl-feed">
                    <?php foreach ($activity as $entry): ?>
                        <?php $info = describe_log_entry($entry); ?>
                        <li class="sl-feed__item">
                            <span class="sl-badge sl-badge--<?= e($info['tone']) ?> sl-dash-type"><?= e($info['type']) ?></span>
                            <span class="sl-feed__main">
                                <span class="sl-feed__title"><?= e($info['summary']) ?></span>
                                <span class="sl-feed__meta"><?= e($entry['actor']) ?> · <?= time_tag($entry['created_at']) ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (can('view_log', $user)): ?>
                    <p class="sl-panel__body sl-small"><a href="<?= e(url('log.php')) ?>">Open the full log</a></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php view('footer'); ?>
