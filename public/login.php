<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$ingameName = '';
$error = null;

if (is_post()) {
    verify_csrf();

    $ingameName = trim((string) ($_POST['ingame_name'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($ingameName === '' || $password === '') {
        $error = 'Fill in your in-game name and password.';
    } elseif (attempt_login($ingameName, $password)) {
        redirect('dashboard.php');
    } else {
        // One message for every failure, so it does not reveal which names exist.
        $error = 'The name or password is wrong, or this account is deactivated.';
    }
}

view('header', ['pageTitle' => 'Log in', 'layout' => 'plain']);
?>
<div class="sl-login">
    <div class="sl-card sl-login__card">
        <h1 class="sl-login__title">NERP Stocklog</h1>
        <p class="sl-login__sub">Doctor's office ledger</p>

        <?php if ($error !== null): ?>
            <div class="sl-alert sl-alert--danger sl-flash" role="alert">
                <div><p class="sl-alert__title"><?= e($error) ?></p></div>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('login.php')) ?>" class="sl-stack">
            <?= csrf_field() ?>
            <div class="sl-field">
                <label class="sl-label" for="ingame_name">In-game name</label>
                <input class="sl-input" id="ingame_name" name="ingame_name" type="text"
                       value="<?= e($ingameName) ?>" autocomplete="username" required autofocus>
            </div>
            <div class="sl-field">
                <label class="sl-label" for="password">Password</label>
                <input class="sl-input" id="password" name="password" type="password"
                       autocomplete="current-password" required>
            </div>
            <button class="sl-btn sl-btn--primary sl-btn--block" type="submit">Log in</button>
        </form>
    </div>
</div>
<?php view('footer'); ?>
