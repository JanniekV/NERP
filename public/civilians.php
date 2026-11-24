<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('create_civilians');

$error = null;
$newName = '';

if (is_post()) {
    verify_csrf();
    try {
        $newName = (string) ($_POST['name'] ?? '');
        $id = create_civilian($user, $newName);
        flash('success', 'Civilian added', trim($newName) . ' has been added.');
        redirect('civilian.php?id=' . $id);
    } catch (ValidationError $e) {
        $error = $e->getMessage();
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$civilians = list_civilians($search);

view('header', ['pageTitle' => 'Civilians', 'user' => $user]);
?>
<h1>Civilians</h1>
<p class="sl-muted">Look up the civilian first, then start a new sale from their page.</p>

<div class="sl-page-grid">
    <section class="sl-stack" aria-label="All civilians">
        <form method="get" class="sl-row sl-row--tight" role="search">
            <label class="sl-visually-hidden" for="q">Search civilians</label>
            <input class="sl-input" id="q" name="q" type="search" placeholder="Search by name…" value="<?= e($search) ?>">
            <button class="sl-btn" type="submit">Search</button>
            <?php if ($search !== ''): ?>
                <a class="sl-btn sl-btn--ghost" href="<?= e(url('civilians.php')) ?>">Clear</a>
            <?php endif; ?>
        </form>

        <div class="sl-table-wrap">
            <table class="sl-table">
                <thead>
                    <tr><th>Name</th><th>Status</th><th>Last purchase</th></tr>
                </thead>
                <tbody>
                    <?php if ($civilians === []): ?>
                        <tr><td colspan="3" class="sl-muted"><?= $search !== '' ? 'No civilians found.' : 'No civilians yet.' ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($civilians as $c): ?>
                        <tr>
                            <td><a href="<?= e(url('civilian.php?id=' . (int) $c['id'])) ?>"><?= e($c['name']) ?></a></td>
                            <td>
                                <?= (int) $c['is_active']
                                    ? '<span class="sl-badge sl-badge--success">Active</span>'
                                    : '<span class="sl-badge sl-badge--danger">Deactivated</span>' ?>
                            </td>
                            <td class="sl-small"><?= $c['last_purchase_at'] ? time_tag($c['last_purchase_at']) : '<span class="sl-muted">Never</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="sl-card" aria-labelledby="new-civilian">
        <h2 class="sl-card__title" id="new-civilian">New civilian</h2>
        <p class="sl-card__meta">Only the name is saved. Check the list first, so nobody is added twice.</p>
        <?php if ($error !== null): ?>
            <div class="sl-alert sl-alert--danger sl-flash" role="alert"><div><p class="sl-alert__title"><?= e($error) ?></p></div></div>
        <?php endif; ?>
        <form method="post" class="sl-stack">
            <?= csrf_field() ?>
            <div class="sl-field">
                <label class="sl-label" for="name">Name</label>
                <input class="sl-input" id="name" name="name" type="text" maxlength="100" value="<?= e($newName) ?>" required>
            </div>
            <button class="sl-btn sl-btn--primary" type="submit">Add civilian</button>
        </form>
    </section>
</div>
<?php view('footer'); ?>
