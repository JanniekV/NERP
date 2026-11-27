<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('stocktake');

$error = null;
$screen = 'count';   // 'count' or 'review'
$posted = [];        // counts as typed: [product_id => string]
$comment = '';

if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $stocktakeId = (int) ($_POST['stocktake_id'] ?? 0);
    $posted = array_map('strval', (array) ($_POST['counts'] ?? []));
    $comment = (string) ($_POST['comment'] ?? '');

    try {
        switch ($action) {
            case 'start':
                start_stocktake($user);
                flash('success', 'Stocktake started', 'Count everything in storage and fill in the numbers. Empty means unchanged.');
                redirect('stocktake.php');

            case 'cancel':
                cancel_stocktake($user, $stocktakeId);
                flash('info', 'Stocktake cancelled', 'Nothing in the stock was changed.');
                redirect('stock.php');

            case 'review':
                save_stocktake_draft($user, $stocktakeId, $posted);
                parse_counts(stocktake_items($stocktakeId), $posted); // only validates
                $screen = 'review';
                break;

            case 'back':
                save_stocktake_draft($user, $stocktakeId, $posted);
                $screen = 'count';
                break;

            case 'complete':
                $changed = complete_stocktake($user, $stocktakeId, $posted, $comment);
                flash('success', 'Stocktake completed',
                    $changed === 0 ? 'Everything matched. The stocktake has been saved.' : $changed . ' product' . ($changed === 1 ? '' : 's') . ' corrected in the stock.');
                redirect('stocktake-history.php?id=' . $stocktakeId);

            default:
                throw new ValidationError('Unknown action.');
        }
    } catch (ValidationError $e) {
        $error = $e->getMessage();
        $screen = $action === 'complete' ? 'review' : 'count';
    }
}

$running = running_stocktake();
$isMine = $running !== null && (int) $running['started_by'] === (int) $user['id'];
$items = $isMine ? stocktake_items((int) $running['id']) : [];

// Coming back to a running stocktake: fill in the counts saved so far.
if ($isMine && !is_post()) {
    $posted = stocktake_draft_counts($items);
}

$differences = [];
if ($isMine && $screen === 'review') {
    try {
        $differences = stocktake_differences($items, parse_counts($items, $posted));
    } catch (ValidationError $e) {
        $error = $e->getMessage();
        $screen = 'count';
    }
}

$groups = [];
foreach ($items as $item) {
    $groups[$item['category_name']][] = $item;
}

view('header', ['pageTitle' => 'Stocktake', 'user' => $user]);
?>
<p class="sl-small"><a href="<?= e(url('stock.php')) ?>">← Stock</a></p>
<div class="sl-page-head">
    <h1>Stocktake</h1>
    <a class="sl-btn" href="<?= e(url('stocktake-history.php')) ?>">Stocktake history</a>
</div>

<?php if ($error !== null): ?>
    <div class="sl-alert sl-alert--danger sl-flash" role="alert"><div><p class="sl-alert__title">Not saved</p><p class="sl-alert__body"><?= e($error) ?></p></div></div>
<?php endif; ?>

<?php if ($running === null): ?>
    <!-- No stocktake running -->
    <div class="sl-card sl-narrow sl-stack">
        <?php $last = last_completed_stocktake(); ?>
        <p class="sl-card__meta">
            <?= $last ? 'Last stocktake ' . time_tag($last['finished_at']) . ' by ' . e($last['user_name']) . '.' : 'No stocktake has been done yet.' ?>
        </p>
        <p>Let your colleagues know before you start, so nobody changes the stock while you count.</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="start">
            <button class="sl-btn sl-btn--primary" type="submit">Start stocktake</button>
        </form>
    </div>

<?php elseif (!$isMine): ?>
    <!-- Someone else is counting -->
    <div class="sl-alert sl-flash">
        <div>
            <p class="sl-alert__title">A stocktake by <?= e($running['started_by_name']) ?> is in progress</p>
            <p class="sl-alert__body">Started <?= time_tag($running['started_at']) ?>. Only <?= e($running['started_by_name']) ?> can complete it. If it was left open by mistake, you can cancel it.</p>
        </div>
    </div>
    <form method="post" onsubmit="return confirm('Cancel the stocktake of <?= e(addslashes($running['started_by_name'])) ?>? Their counts are lost.');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="stocktake_id" value="<?= (int) $running['id'] ?>">
        <button class="sl-btn sl-btn--danger" type="submit">Cancel this stocktake</button>
    </form>

<?php else: ?>
    <form method="post" class="sl-stack" data-stocktake data-save-url="<?= e(url('stocktake-save.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="stocktake_id" value="<?= (int) $running['id'] ?>">

        <?php if ($screen === 'count'): ?>
            <!-- Step 1: count -->
            <p class="sl-muted">
                Started <?= time_tag($running['started_at']) ?>. Fill in what is in storage now.
                Leave a field empty, or press <strong>Unchanged</strong>, when the number in the database is right.
                Your counts are saved as you type, so you can leave this page and continue later.
            </p>

            <?php foreach ($groups as $category => $rows): ?>
                <details class="sl-category" open>
                    <summary class="sl-category__summary">
                        <span><?= e($category) ?></span>
                        <span class="sl-muted sl-small"><?= count($rows) ?> products</span>
                    </summary>
                    <div class="sl-table-wrap">
                        <table class="sl-table sl-table--fixed">
                            <colgroup>
                                <col>
                                <col style="width: 140px">
                                <col style="width: 160px">
                                <col style="width: 130px">
                                <col style="width: 140px">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="sl-col-num">In database</th>
                                    <th>Counted</th>
                                    <th class="sl-col-num">Difference</th>
                                    <th><span class="sl-visually-hidden">Unchanged</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <?php $id = (int) $row['product_id']; ?>
                                    <tr data-count-row data-start="<?= (int) $row['quantity_at_start'] ?>">
                                        <td><label for="count-<?= $id ?>"><?= e($row['name']) ?></label></td>
                                        <td class="sl-col-num"><?= (int) $row['quantity_at_start'] ?></td>
                                        <td>
                                            <input class="sl-input sl-input--narrow" id="count-<?= $id ?>" name="counts[<?= $id ?>]"
                                                   type="number" min="0" max="<?= MAX_COUNT ?>" step="1" value="<?= e($posted[$id] ?? '') ?>">
                                        </td>
                                        <td class="sl-col-num" data-diff></td>
                                        <td><button class="sl-btn sl-btn--ghost sl-btn--sm" type="button" data-unchanged>Unchanged</button></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </details>
            <?php endforeach; ?>

            <div class="sl-row sl-sticky-actions">
                <button class="sl-btn sl-btn--ghost" type="submit" form="cancel-stocktake">Cancel stocktake</button>
                <span class="sl-small sl-muted sl-save-status" data-save-status aria-live="polite"></span>
                <button class="sl-btn sl-btn--primary" type="submit" name="action" value="review">Review differences</button>
            </div>

        <?php else: ?>
            <!-- Step 2: review the differences -->
            <?php foreach ($posted as $id => $value): ?>
                <input type="hidden" name="counts[<?= (int) $id ?>]" value="<?= e($value) ?>">
            <?php endforeach; ?>

            <section class="sl-panel" aria-labelledby="review-heading">
                <h2 class="sl-panel__head" id="review-heading">Differences</h2>
                <div class="sl-panel__body sl-stack">
                    <?php if ($differences === []): ?>
                        <div class="sl-alert sl-alert--success"><div><p class="sl-alert__title">Everything matches</p><p class="sl-alert__body">The counts are the same as the database. Confirm to save the stocktake.</p></div></div>
                    <?php else: ?>
                        <div class="sl-table-wrap">
                            <table class="sl-table">
                                <thead>
                                    <tr><th>Product</th><th class="sl-col-num">In database</th><th class="sl-col-num">Counted</th><th class="sl-col-num">Difference</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($differences as $d): ?>
                                        <tr>
                                            <td><?= e($d['name']) ?></td>
                                            <td class="sl-col-num"><?= (int) $d['quantity_at_start'] ?></td>
                                            <td class="sl-col-num"><?= (int) $d['counted'] ?></td>
                                            <td class="sl-col-num">
                                                <span class="<?= $d['difference'] > 0 ? 'sl-diff--plus' : 'sl-diff--minus' ?>">
                                                    <?= $d['difference'] > 0 ? '+' . $d['difference'] : '−' . abs($d['difference']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="sl-hint">Only the difference is added to the stock, so anything booked during the count is kept.</p>
                    <?php endif; ?>

                    <div class="sl-field">
                        <label class="sl-label" for="comment">Comment (required)</label>
                        <textarea class="sl-textarea" id="comment" name="comment" rows="3" maxlength="<?= MAX_STOCKTAKE_COMMENT ?>" required
                                  placeholder="e.g. Weekly count, 2 splints were broken"><?= e($comment) ?></textarea>
                    </div>

                    <div class="sl-panel__actions">
                        <button class="sl-btn sl-btn--ghost sl-actions-left" type="submit" form="cancel-stocktake">Cancel stocktake</button>
                        <button class="sl-btn" type="submit" name="action" value="back" formnovalidate>Back to counting</button>
                        <button class="sl-btn sl-btn--primary" type="submit" name="action" value="complete">Confirm stocktake</button>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </form>

    <!-- The Cancel buttons above submit this form (form="cancel-stocktake"); forms cannot be nested. -->
    <form method="post" id="cancel-stocktake" hidden
          onsubmit="return confirm('Cancel this stocktake? Your counts are lost and nothing changes in the stock.');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="stocktake_id" value="<?= (int) $running['id'] ?>">
    </form>
<?php endif; ?>

<script src="<?= e(asset('js/stocktake.js')) ?>" defer></script>
<?php view('footer'); ?>
