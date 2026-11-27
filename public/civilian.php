<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('create_civilians');
$canEdit = can('edit_civilians', $user);              // rename: Managing Doctor+
$canDeactivate = can('deactivate_civilians', $user);  // (de)activate: Medical Director+

$id = (int) ($_GET['id'] ?? 0);
$civilian = find_civilian($id);
if ($civilian === null) {
    flash('danger', 'Civilian not found');
    redirect('civilians.php');
}

$error = null;

if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'rename':
                $name = (string) ($_POST['name'] ?? '');
                rename_civilian($user, $id, $name);
                flash('success', 'Name changed', $civilian['name'] . ' is now called ' . trim($name) . '.');
                break;
            case 'deactivate':
            case 'reactivate':
                set_civilian_active($user, $id, $action === 'reactivate');
                flash('success', $action === 'reactivate' ? 'Civilian reactivated' : 'Civilian deactivated');
                break;
            default:
                throw new ValidationError('Unknown action.');
        }
        redirect('civilian.php?id=' . $id);
    } catch (ValidationError $e) {
        $error = $e->getMessage();
    }
}

$products = sellable_products();
$waiting = waiting_products($id, $products);
$sales = list_sales(100, $id);
$duplicates = civilians_named($civilian['name'], $id);

view('header', ['pageTitle' => $civilian['name'], 'user' => $user]);
?>
<p class="sl-small"><a href="<?= e(url('civilians.php')) ?>">← All civilians</a></p>
<div class="sl-page-head">
    <h1><?= e($civilian['name']) ?></h1>
    <?php if ((int) $civilian['is_active'] && can('make_sales', $user)): ?>
        <a class="sl-btn sl-btn--primary" href="<?= e(url('new-sale.php?civilian_id=' . $id)) ?>">New sale</a>
    <?php endif; ?>
</div>

<?php if ($error !== null): ?>
    <div class="sl-alert sl-alert--danger sl-flash" role="alert"><div><p class="sl-alert__title">Not changed</p><p class="sl-alert__body"><?= e($error) ?></p></div></div>
<?php endif; ?>
<?php if ($duplicates !== []): ?>
    <div class="sl-alert sl-alert--warning sl-flash"><div>
        <p class="sl-alert__title">Another civilian has the same name</p>
        <p class="sl-alert__body">
            <?php foreach ($duplicates as $d): ?>
                <a href="<?= e(url('civilian.php?id=' . (int) $d['id'])) ?>">#<?= (int) $d['id'] ?></a><?= (int) $d['is_active'] ? '' : ' (deactivated)' ?>
            <?php endforeach; ?>
            — if it is the same person, a Medical Director or Medical Chief can deactivate the double.
        </p>
    </div></div>
<?php endif; ?>

<div class="sl-page-grid">
    <div class="sl-stack">
        <section aria-labelledby="availability">
            <h2 class="sl-section-label" id="availability">Can buy</h2>
            <div class="sl-table-wrap">
                <table class="sl-table">
                    <thead><tr><th>Product</th><th>Limit</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($products as $p): ?>
                            <?php $until = $waiting[(int) $p['id']] ?? null; ?>
                            <tr>
                                <td><?= e($p['name']) ?></td>
                                <td class="sl-small"><?= e(ucfirst($p['limit_name'])) ?> · max <?= (int) $p['max_per_sale'] ?></td>
                                <td>
                                    <?php if ($until): ?>
                                        <span class="sl-badge sl-badge--warning">Wait <?= countdown_tag($until) ?></span>
                                    <?php else: ?>
                                        <span class="sl-badge sl-badge--success">Available</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section aria-labelledby="history">
            <h2 class="sl-section-label" id="history">Purchase history</h2>
            <?php view('sales-table', ['sales' => $sales, 'showCivilian' => false]); ?>
        </section>
    </div>

    <aside class="sl-stack">
        <div class="sl-card">
            <p class="sl-card__meta">Status</p>
            <p><?= (int) $civilian['is_active']
                ? '<span class="sl-badge sl-badge--success">Active</span>'
                : '<span class="sl-badge sl-badge--danger">Deactivated</span>' ?></p>
            <p class="sl-small sl-muted">Added by <?= e($civilian['created_by_name']) ?> on <?= time_tag($civilian['created_at']) ?></p>
        </div>

        <?php if ($canEdit || $canDeactivate): ?>
            <div class="sl-card sl-stack">
                <?php if ($canEdit): ?>
                <form method="post" class="sl-stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="rename">
                    <div class="sl-field">
                        <label class="sl-label" for="name">Name</label>
                        <input class="sl-input" id="name" name="name" type="text" maxlength="100" value="<?= e($civilian['name']) ?>" required>
                    </div>
                    <button class="sl-btn" type="submit">Save name</button>
                </form>
                <?php endif; ?>
                <?php if ($canEdit && $canDeactivate): ?><hr class="sl-rule"><?php endif; ?>
                <?php if ($canDeactivate): ?>
                <form method="post" onsubmit="return confirm('<?= (int) $civilian['is_active'] ? 'Deactivate' : 'Reactivate' ?> this civilian?');">
                    <?= csrf_field() ?>
                    <?php if ((int) $civilian['is_active']): ?>
                        <input type="hidden" name="action" value="deactivate">
                        <button class="sl-btn sl-btn--danger" type="submit">Deactivate civilian</button>
                        <p class="sl-hint">A deactivated civilian cannot buy anything. Their history stays.</p>
                    <?php else: ?>
                        <input type="hidden" name="action" value="reactivate">
                        <button class="sl-btn" type="submit">Reactivate civilian</button>
                    <?php endif; ?>
                </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </aside>
</div>
<?php view('footer'); ?>
