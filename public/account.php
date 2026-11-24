<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$error = null;

if (is_post()) {
    verify_csrf();

    try {
        change_own_password(
            $user,
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['new_password'] ?? ''),
            (string) ($_POST['new_password_confirmation'] ?? '')
        );
        flash('success', 'Password changed', 'Use your new password the next time you log in.');
        redirect('account.php');
    } catch (ValidationError $e) {
        $error = $e->getMessage();
    }
}

view('header', ['pageTitle' => 'My account', 'user' => $user]);
?>
<h1>My account</h1>

<div class="sl-narrow sl-stack">
    <div class="sl-card">
        <h2 class="sl-card__title"><?= e($user['ingame_name']) ?></h2>
        <p class="sl-card__meta"><?= e($user['rank_name']) ?> · account created <?= time_tag($user['created_at']) ?></p>
    </div>

    <section class="sl-card" aria-labelledby="password-heading">
        <h2 id="password-heading" class="sl-card__title">Change password</h2>

        <?php if ($error !== null): ?>
            <div class="sl-alert sl-alert--danger sl-flash" role="alert">
                <div><p class="sl-alert__title"><?= e($error) ?></p></div>
            </div>
        <?php endif; ?>

        <form method="post" class="sl-stack">
            <?= csrf_field() ?>
            <div class="sl-field">
                <label class="sl-label" for="current_password">Current password</label>
                <input class="sl-input" id="current_password" name="current_password" type="password"
                       autocomplete="current-password" required>
            </div>
            <div class="sl-field">
                <label class="sl-label" for="new_password">New password</label>
                <input class="sl-input" id="new_password" name="new_password" type="password"
                       minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required>
                <span class="sl-hint">At least <?= PASSWORD_MIN_LENGTH ?> characters.</span>
            </div>
            <div class="sl-field">
                <label class="sl-label" for="new_password_confirmation">Repeat new password</label>
                <input class="sl-input" id="new_password_confirmation" name="new_password_confirmation" type="password"
                       minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required>
            </div>
            <button class="sl-btn sl-btn--primary" type="submit">Change password</button>
        </form>
    </section>
</div>
<?php view('footer'); ?>
