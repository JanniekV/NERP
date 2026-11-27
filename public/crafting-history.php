<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('view_crafting_history');

$doctorId = (int) ($_GET['doctor'] ?? 0);
$crafts = crafting_history(100, $doctorId ?: null);

view('header', ['pageTitle' => 'Crafting history', 'user' => $user]);
?>
<p class="sl-small"><a href="<?= e(url('crafting.php')) ?>">← Crafting</a></p>
<h1>Crafting history</h1>

<form method="get" class="sl-row sl-row--tight sl-flash" data-autosubmit>
    <label class="sl-label" for="doctor">Doctor</label>
    <select class="sl-select sl-select--auto" id="doctor" name="doctor">
        <option value="">Everyone</option>
        <?php foreach (crafters() as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $doctorId ? 'selected' : '' ?>><?= e($c['ingame_name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="sl-btn sl-btn--sm" type="submit">Show</button>
</form>

<div class="sl-table-wrap">
    <table class="sl-table">
        <thead>
            <tr>
                <th>Time</th>
                <th>Doctor</th>
                <th>Item</th>
                <th class="sl-col-num">Crafts</th>
                <th class="sl-col-num">Made</th>
                <th>Ingredients used</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($crafts === []): ?>
                <tr><td colspan="6" class="sl-muted">No crafts yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($crafts as $craft): ?>
                <tr>
                    <td class="sl-small sl-log__time"><?= time_tag($craft['created_at']) ?></td>
                    <td><?= e($craft['user_name']) ?></td>
                    <td><?= e($craft['product_name']) ?></td>
                    <td class="sl-col-num"><?= (int) $craft['craft_count'] ?></td>
                    <td class="sl-col-num"><span class="sl-diff--plus">+<?= (int) $craft['produced'] ?></span></td>
                    <td class="sl-small"><?= e(implode(', ', array_map(fn ($u) => $u['quantity'] . '× ' . $u['name'], $craft['used']))) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="sl-muted sl-small">The latest 100 crafts.</p>

<script src="<?= e(asset('js/item-picker.js')) ?>" defer></script>
<?php view('footer'); ?>
