<?php
/**
 * Page header and navigation.
 *
 * @var string     $pageTitle
 * @var array|null $user     the logged-in user, or null on the login page
 * @var string     $layout   'app' (default) or 'plain' (login page, no nav)
 */
$user ??= null;
$layout ??= 'app';
$current = current_page();
?>
<!doctype html>
<html lang="en" data-theme="light"
      data-ref-tz="<?= e(config('reference_timezone', 'America/New_York')) ?>"
      data-ref-tz-label="<?= e(config('reference_timezone_label', 'ET')) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · PMO Stocklog</title>

    <script>
        // Set the theme before the page draws, so it never flashes the wrong colours.
        (function () {
            var saved = null;
            try { saved = localStorage.getItem('theme'); } catch (e) {}
            var dark = saved ? saved === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
        })();
    </script>

    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="icon" href="<?= e(asset('img/favicon-32.png')) ?>" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="<?= e(asset('img/apple-touch-icon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Rye&family=Source+Sans+3:wght@400;600;700&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/tokens.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/stocklog.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script src="<?= e(asset('js/theme.js')) ?>" defer></script>
    <script src="<?= e(asset('js/time.js')) ?>" defer></script>
    <script src="<?= e(asset('js/countdown.js')) ?>" defer></script>
</head>
<body>

<?php if ($layout === 'app' && $user !== null): ?>
<nav class="sl-nav" aria-label="Main">
    <a class="sl-nav__brand" href="<?= e(url('dashboard.php')) ?>">PMO Stocklog</a>

    <div class="sl-nav__links">
        <?php foreach (nav_items($user) as $item): ?>
            <?php $active = nav_is_active($item, $current); ?>
            <a class="sl-nav__link<?= $active ? ' sl-nav__link--active' : '' ?>"
               href="<?= e(url($item['file'])) ?>"
               <?= $active ? 'aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
        <?php endforeach; ?>
    </div>

    <div class="sl-nav__actions">
        <span class="sl-nav__user">
            <?php if (is_file(PUBLIC_PATH . '/account.php')): ?>
                <a class="sl-nav__link" href="<?= e(url('account.php')) ?>"><?= e($user['ingame_name']) ?></a>
            <?php else: ?>
                <?= e($user['ingame_name']) ?>
            <?php endif; ?>
            · <?= e($user['rank_name']) ?>
        </span>
        <button class="sl-theme-toggle" type="button">Dark mode</button>
        <form class="sl-nav__logout" method="post" action="<?= e(url('logout.php')) ?>">
            <?= csrf_field() ?>
            <button class="sl-theme-toggle" type="submit">Log out</button>
        </form>
    </div>
</nav>
<?php endif; ?>

<main class="<?= $layout === 'plain' ? 'sl-plain' : 'sl-container' ?>">
    <?php foreach (take_flashes() as $message): ?>
        <?php $type = in_array($message['type'], ['success', 'warning', 'danger'], true) ? ' sl-alert--' . $message['type'] : ''; ?>
        <div class="sl-alert<?= $type ?> sl-flash" <?= $message['type'] === 'danger' ? 'role="alert"' : 'role="status"' ?>>
            <div>
                <p class="sl-alert__title"><?= e($message['title']) ?></p>
                <?php if ($message['body'] !== ''): ?>
                    <p class="sl-alert__body"><?= e($message['body']) ?></p>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
