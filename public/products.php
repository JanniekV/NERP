<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('set_min_stock');
$canPrice = can('set_prices', $user);
$error = null;

if (is_post()) {
    verify_csrf();
    try {
        $changed = save_product_settings($user, (array) ($_POST['min_stock'] ?? []), (array) ($_POST['price'] ?? []), (array) ($_POST['max_stock'] ?? []));
        flash('success', 'Products saved', $changed === 0 ? 'Nothing was changed.' : $changed . ' product' . ($changed === 1 ? '' : 's') . ' updated.');
        redirect('products.php');
    } catch (ValidationError $e) {
        $error = $e->getMessage();
    }
}

$groups = group_by_category(products_with_stock());

view('header', ['pageTitle' => 'Products', 'user' => $user]);
?>
<h1>Products</h1>
<p class="sl-muted">
    Set the minimum stock for each product: below the minimum it shows as Low stock, below half of it as Critical.
    The maximum is optional: above it the Stock page shows Above maximum, and crafting warns you.
    <?= $canPrice ? 'Sale prices can be set for Sellables.' : 'Sale prices are set by the Medical Director and Medical Chief.' ?>
</p>

<?php if ($error !== null): ?>
    <div class="sl-alert sl-alert--danger sl-flash" role="alert">
        <div><p class="sl-alert__title">Not saved</p><p class="sl-alert__body"><?= e($error) ?></p></div>
    </div>
<?php endif; ?>

<form method="post" class="sl-stack">
    <?= csrf_field() ?>

    <?php foreach ($groups as $category => $items): ?>
        <?php $sellable = (int) $items[0]['is_sellable'] === 1; ?>
        <details class="sl-category" open>
            <summary class="sl-category__summary"><span><?= e($category) ?></span></summary>
            <div class="sl-table-wrap">
                <table class="sl-table sl-table--fixed">
                    <colgroup>
                        <col>
                        <col style="width: 140px">
                        <col style="width: 160px">
                        <col style="width: 160px">
                        <col style="width: 180px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="sl-col-num">In stock</th>
                            <th>Minimum stock</th>
                            <th>Maximum stock</th>
                            <th>Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $p): ?>
                            <?php $id = (int) $p['id']; ?>
                            <tr>
                                <td><label for="min-<?= $id ?>"><?= e($p['name']) ?></label></td>
                                <td class="sl-col-num"><?= (int) $p['stock'] ?></td>
                                <td>
                                    <input class="sl-input sl-input--narrow" id="min-<?= $id ?>" name="min_stock[<?= $id ?>]"
                                           type="number" min="0" step="1" value="<?= (int) $p['min_stock'] ?>">
                                </td>
                                <td>
                                    <label class="sl-visually-hidden" for="max-<?= $id ?>">Maximum stock of <?= e($p['name']) ?></label>
                                    <input class="sl-input sl-input--narrow" id="max-<?= $id ?>" name="max_stock[<?= $id ?>]"
                                           type="number" min="0" step="1" placeholder="None"
                                           value="<?= $p['max_stock'] === null ? '' : (int) $p['max_stock'] ?>">
                                </td>
                                <?php if (!$sellable): ?>
                                    <td><span class="sl-muted sl-small">Not for sale</span></td>
                                <?php else: ?>
                                    <td>
                                        <?php if ($canPrice): ?>
                                            <label class="sl-visually-hidden" for="price-<?= $id ?>">Price of <?= e($p['name']) ?></label>
                                            <input class="sl-input sl-input--narrow" id="price-<?= $id ?>" name="price[<?= $id ?>]"
                                                   type="text" inputmode="decimal" placeholder="0.00"
                                                   value="<?= $p['price'] === null ? '' : e(number_format((float) $p['price'], 2, '.', '')) ?>">
                                        <?php else: ?>
                                            <?= $p['price'] === null ? '<span class="sl-muted">Not set</span>' : e(money($p['price'])) ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endforeach; ?>

    <div class="sl-row">
        <button class="sl-btn sl-btn--primary" type="submit">Save changes</button>
    </div>
</form>
<?php view('footer'); ?>
