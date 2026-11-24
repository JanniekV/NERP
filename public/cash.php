<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('view_cash');
$canWithdraw = can('withdraw_cash', $user);
$canDeposit = can('deposit_cash', $user);
$canChange = $canWithdraw || $canDeposit;

$error = null;
$amount = '';
$reason = '';
$direction = $canDeposit ? 'in' : 'out';

if (is_post()) {
    verify_csrf();
    $direction = (string) ($_POST['direction'] ?? '');
    $amount = (string) ($_POST['amount'] ?? '');
    $reason = (string) ($_POST['reason'] ?? '');
    try {
        $logged = log_cash_movement($user, $direction, $amount, $reason);
        flash('success', $direction === 'in' ? 'Deposit logged' : 'Withdrawal logged',
            money($logged) . ($direction === 'in' ? ' put into the cash.' : ' taken out of the cash.'));
        redirect('cash.php');
    } catch (ValidationError $e) {
        $error = $e->getMessage();
    }
}

$balance = cash_balance();
$totals = cash_totals();
$history = cash_history(50);

view('header', ['pageTitle' => 'Cash', 'user' => $user]);
?>
<h1>Ledger</h1>

<?php if ($error !== null && !$canChange): ?>
    <div class="sl-alert sl-alert--danger sl-flash" role="alert"><div><p class="sl-alert__title">Not logged</p><p class="sl-alert__body"><?= e($error) ?></p></div></div>
<?php endif; ?>

<div class="sl-stat-row">
    <div class="sl-card">
        <p class="sl-card__meta">Cash balance</p>
        <div class="sl-stat"><?= e(money($balance)) ?></div>
    </div>
    <div class="sl-card">
        <p class="sl-card__meta">Total from sales</p>
        <div class="sl-stat sl-stat--small"><?= e(money($totals['income'])) ?></div>
    </div>
    <div class="sl-card">
        <p class="sl-card__meta">Total put in</p>
        <div class="sl-stat sl-stat--small"><?= e(money($totals['deposited'])) ?></div>
    </div>
    <div class="sl-card">
        <p class="sl-card__meta">Total taken out</p>
        <div class="sl-stat sl-stat--small"><?= e(money($totals['withdrawn'])) ?></div>
    </div>
</div>

<div class="<?= $canChange ? 'sl-page-grid' : '' ?>">
    <section aria-labelledby="history-heading">
        <h2 class="sl-section-label" id="history-heading">Cash history</h2>
        <div class="sl-panel">
            <?php if ($history === []): ?>
                <p class="sl-panel__body sl-muted">No money has come in or gone out yet.</p>
            <?php else: ?>
                <ul class="sl-feed">
                    <?php foreach ($history as $row): ?>
                        <?php $in = $row['kind'] !== 'withdrawal'; ?>
                        <li class="sl-feed__item">
                            <span class="sl-qty-badge <?= $in ? 'sl-qty-badge--plus' : 'sl-qty-badge--minus' ?> sl-qty-badge--money">
                                <?= ($in ? '+' : '−') . e(money(abs((float) $row['amount']))) ?>
                            </span>
                            <span class="sl-feed__main">
                                <span class="sl-feed__title"><?= ['sale' => 'Sale', 'deposit' => 'Deposit', 'withdrawal' => 'Withdrawal'][$row['kind']] ?></span>
                                <span class="sl-feed__meta">
                                    <?php if ($row['kind'] === 'sale'): ?>
                                        to <a href="<?= e(url('civilian.php?id=' . (int) $row['civilian_id'])) ?>"><?= e($row['detail']) ?></a>
                                    <?php else: ?>
                                        <?= e($row['detail']) ?>
                                    <?php endif; ?>
                                </span>
                            </span>
                            <span class="sl-feed__side">
                                <span class="sl-feed__title"><?= e($row['user_name']) ?></span>
                                <span class="sl-feed__meta"><?= time_tag($row['created_at']) ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($canChange): ?>
        <section class="sl-card sl-withdraw" aria-labelledby="cash-form-heading">
            <h2 class="sl-card__title" id="cash-form-heading">Put in or take out</h2>
            <p class="sl-card__meta">Every change is logged with your name and the reason.</p>
            <?php if ($error !== null): ?>
                <div class="sl-alert sl-alert--danger sl-flash" role="alert"><div><p class="sl-alert__title">Not logged</p><p class="sl-alert__body"><?= e($error) ?></p></div></div>
            <?php endif; ?>
            <form method="post" class="sl-stack" onsubmit="return confirm(this.direction.value === 'in' ? 'Put this money into the cash?' : 'Take this money out of the cash?');">
                <?= csrf_field() ?>
                <fieldset class="sl-toggle">
                    <legend class="sl-label">Direction</legend>
                    <div class="sl-toggle__options">
                        <input type="radio" id="cash-in" name="direction" value="in" <?= $direction === 'in' ? 'checked' : '' ?> <?= $canDeposit ? '' : 'disabled' ?>>
                        <label class="sl-toggle__option sl-toggle__option--in" for="cash-in">Put in</label>
                        <input type="radio" id="cash-out" name="direction" value="out" <?= $direction === 'out' ? 'checked' : '' ?> <?= $canWithdraw ? '' : 'disabled' ?>>
                        <label class="sl-toggle__option sl-toggle__option--out" for="cash-out">Take out</label>
                    </div>
                </fieldset>
                <div class="sl-field">
                    <label class="sl-label" for="amount">Amount ($)</label>
                    <input class="sl-input" id="amount" name="amount" type="text" inputmode="decimal"
                           placeholder="25.00" value="<?= e($amount) ?>" required>
                    <span class="sl-hint">You can take out at most <?= e(money($balance)) ?>.</span>
                </div>
                <div class="sl-field">
                    <label class="sl-label" for="reason">Reason</label>
                    <input class="sl-input" id="reason" name="reason" type="text" maxlength="<?= MAX_REASON_LENGTH ?>"
                           placeholder="e.g. Base ingredients from the general store" value="<?= e($reason) ?>" required>
                </div>
                <button class="sl-btn sl-btn--primary" type="submit">Log</button>
            </form>
        </section>
    <?php endif; ?>
</div>
<?php view('footer'); ?>
