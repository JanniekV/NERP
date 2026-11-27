<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('create_users');

$id = (int) ($_GET['id'] ?? 0);
$target = find_user($id);
if ($target === null) {
    flash('danger', 'User not found');
    redirect('users.php');
}

$canEdit = can_edit_user($user, (int) $target['rank_level']);
$error = null;
$newName = $target['ingame_name'];
$newPassword = null; // shown once, right after a reset

if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'rename') {
            $newName = (string) ($_POST['ingame_name'] ?? '');
            $result = rename_user($user, $id, $newName);
            flash('success', 'Name changed', $result['old'] . ' is now called ' . $result['new'] . '. They log in with the new name from now on.');
            redirect('user.php?id=' . $id);
        } elseif ($action === 'reset_password') {
            // No redirect: the new password is shown on this page once and never stored anywhere readable.
            $newPassword = reset_user_password($user, $id)['password'];
        } else {
            throw new ValidationError('Unknown action.');
        }
    } catch (ValidationError $e) {
        $error = $e->getMessage();
    }
}

view('header', ['pageTitle' => $target['ingame_name'], 'user' => $user]);
?>
<p class="sl-small"><a href="<?= e(url('users.php')) ?>">← All users</a></p>
<h1><?= e($target['ingame_name']) ?></h1>

<?php if ($error !== null): ?>
    <div class="sl-alert sl-alert--danger sl-flash" role="alert"><div><p class="sl-alert__title">Not changed</p><p class="sl-alert__body"><?= e($error) ?></p></div></div>
<?php endif; ?>

<?php if ($newPassword !== null): ?>
    <div class="sl-alert sl-alert--success sl-flash" role="status">
        <div>
            <p class="sl-alert__title">New temporary password for <?= e($target['ingame_name']) ?></p>
            <p class="sl-alert__body">
                <code class="sl-temp-password"><?= e($newPassword) ?></code><br>
                Give this to them yourself. It is shown only now. They can change it under My account after logging in.
            </p>
        </div>
    </div>
<?php endif; ?>

<div class="sl-page-grid">
    <div class="sl-stack">
        <div class="sl-card">
            <p class="sl-card__meta">Rank</p>
            <p><strong><?= e($target['rank_name']) ?></strong></p>
            <p class="sl-card__meta">Status</p>
            <p><?= (int) $target['is_active']
                ? '<span class="sl-badge sl-badge--success">Active</span>'
                : '<span class="sl-badge sl-badge--danger">Deactivated</span>' ?></p>
            <p class="sl-small sl-muted">
                Account created <?= time_tag($target['created_at']) ?><?= $target['created_by_name'] ? ' by ' . e($target['created_by_name']) : '' ?>
            </p>
        </div>
        <?php if (!$canEdit): ?>
            <p class="sl-muted">Only a Managing Doctor or higher can change the name or password of someone with a lower rank.</p>
        <?php endif; ?>
    </div>

    <?php if ($canEdit): ?>
        <aside class="sl-stack">
            <section class="sl-card" aria-labelledby="rename-heading">
                <h2 class="sl-card__title" id="rename-heading">Change name</h2>
                <form method="post" class="sl-stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="rename">
                    <div class="sl-field">
                        <label class="sl-label" for="ingame_name">In-game name</label>
                        <input class="sl-input" id="ingame_name" name="ingame_name" type="text" maxlength="100"
                               value="<?= e($newName) ?>" required>
                        <span class="sl-hint">This is also the name they log in with.</span>
                    </div>
                    <button class="sl-btn" type="submit">Save name</button>
                </form>
            </section>

            <section class="sl-card" aria-labelledby="reset-heading">
                <h2 class="sl-card__title" id="reset-heading">Reset password</h2>
                <p class="sl-card__meta">For when someone forgot their password. The site makes a new temporary password and shows it once.</p>
                <form method="post" onsubmit="return confirm('Reset the password of <?= e(addslashes($target['ingame_name'])) ?>? Their old password stops working.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_password">
                    <button class="sl-btn sl-btn--danger" type="submit">Reset password</button>
                </form>
            </section>
        </aside>
    <?php endif; ?>
</div>
<?php view('footer'); ?>
