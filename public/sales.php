<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('view_sales');
$sales = list_sales(100);

view('header', ['pageTitle' => 'Sales', 'user' => $user]);
?>
<h1>Sales</h1>
<p class="sl-muted">The latest 100 sales. To start a new sale, open the civilian on the <a href="<?= e(url('civilians.php')) ?>">Civilians</a> page.</p>
<?php view('sales-table', ['sales' => $sales, 'showCivilian' => true]); ?>
<?php view('footer'); ?>
