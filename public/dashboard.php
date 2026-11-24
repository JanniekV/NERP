<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();

view('header', ['pageTitle' => 'Dashboard', 'user' => $user]);
?>
<h1>Dashboard</h1>

<div class="sl-card">
    <h2 class="sl-card__title">Welcome, <?= e($user['ingame_name']) ?></h2>
    <p class="sl-card__meta"><?= e($user['rank_name']) ?> · account created <?= time_tag($user['created_at']) ?></p>
    <p>Stock alerts, the cash balance and the last stocktake will appear here.</p>
</div>
<?php view('footer'); ?>
