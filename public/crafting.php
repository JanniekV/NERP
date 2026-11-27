<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('craft');

$error = null;
$selectedId = (int) ($_GET['item'] ?? 0);
$quantity = '';

if (is_post()) {
    verify_csrf();
    $selectedId = (int) ($_POST['product_id'] ?? 0);
    $quantity = (string) ($_POST['quantity'] ?? '');
    try {
        $result = craft_item($user, $selectedId, $quantity);
        flash('success', 'Crafted ' . $result['produced'] . ' ' . $result['name'],
            $result['crafts'] . ' craft' . ($result['crafts'] === 1 ? '' : 's') . ' logged. The ingredients have been taken out of stock.');
        if ($result['max_stock'] !== null && $result['stock'] > $result['max_stock']) {
            flash('warning', $result['name'] . ' is above its maximum',
                'There are now ' . $result['stock'] . ' in stock; the maximum is ' . $result['max_stock'] . '.');
        }
        redirect('crafting.php?item=' . $selectedId);
    } catch (ValidationError $e) {
        $error = $e->getMessage();
    }
}

$recipes = crafting_recipes();
if (!isset($recipes[$selectedId])) {
    $selectedId = 0;
}

$groups = [];
foreach ($recipes as $recipe) {
    $groups[$recipe['category_name']][] = $recipe;
}

view('header', ['pageTitle' => 'Crafting', 'user' => $user]);
?>
<div class="sl-page-head">
    <h1>Crafting</h1>
    <?php if (can('view_crafting_history', $user)): ?>
        <a class="sl-btn" href="<?= e(url('crafting-history.php')) ?>">Crafting history</a>
    <?php endif; ?>
</div>

<section class="sl-panel" aria-labelledby="craft-heading">
    <h2 class="sl-panel__head" id="craft-heading">New craft</h2>

    <form method="post" class="sl-panel__body sl-stack" data-crafting>
        <?= csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= $selectedId ?: '' ?>" data-product>

        <?php if ($error !== null): ?>
            <div class="sl-alert sl-alert--danger" role="alert">
                <div><p class="sl-alert__title">Not crafted</p><p class="sl-alert__body"><?= e($error) ?></p></div>
            </div>
        <?php endif; ?>

        <!-- 1. Choose the item -->
        <div>
            <p class="sl-label">Item — tap the one you want to make</p>
            <?php foreach ($groups as $category => $items): ?>
                <?php $hasSelected = in_array($selectedId, array_column($items, 'product_id'), true); ?>
                <details class="sl-picker-group" <?= $hasSelected || $selectedId === 0 ? 'open' : '' ?>>
                    <summary class="sl-picker-group__summary">
                        <span class="sl-dot sl-dot--<?= e(category_slug($category)) ?>" aria-hidden="true"></span>
                        <span class="sl-picker-group__name"><?= e($category) ?></span>
                        <span class="sl-picker-group__count">(<?= count($items) ?>)</span>
                    </summary>
                    <div class="sl-tiles">
                        <?php foreach ($items as $r): ?>
                            <?php $notAllowed = !product_allowed_for($r, $user); ?>
                            <button type="button" class="sl-tile<?= $notAllowed ? ' sl-tile--locked' : '' ?>" data-recipe="<?= $r['product_id'] ?>"
                                    <?= $notAllowed ? 'disabled title="' . e(product_rank_message($r)) . '"' : '' ?>
                                    aria-pressed="<?= $r['product_id'] === $selectedId ? 'true' : 'false' ?>">
                                <span class="sl-tile__name"><?= e($r['name']) ?></span>
                                <span class="sl-tile__meta"><?= $r['stock'] ?> on hand<?= $r['yield'] > 1 ? ' · makes ' . $r['yield'] : '' ?></span>
                                <?php if ($notAllowed): ?>
                                    <span class="sl-tile__lock"><?= e(product_rank_message($r)) ?></span>
                                <?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>

        <!-- 2. How many, and what it takes (filled in by js/crafting.js) -->
        <div class="sl-craft" data-craft-panel <?= $selectedId ? '' : 'hidden' ?>>
            <div class="sl-craft__head">
                <div class="sl-field">
                    <label class="sl-label" for="quantity">How many <span data-recipe-name></span> do you want to make?</label>
                    <input class="sl-input sl-input--narrow" id="quantity" name="quantity" type="number"
                           min="1" max="<?= MAX_CRAFT_QUANTITY ?>" step="1" value="<?= e($quantity) ?>" required data-quantity>
                </div>
                <p class="sl-craft__summary" data-summary aria-live="polite"></p>
            </div>

            <div class="sl-table-wrap">
                <table class="sl-table">
                    <thead>
                        <tr>
                            <th>Ingredient</th>
                            <th class="sl-col-num">Per craft</th>
                            <th class="sl-col-num">Needed</th>
                            <th class="sl-col-num">In stock</th>
                            <th class="sl-col-num">Short</th>
                        </tr>
                    </thead>
                    <tbody data-ingredients></tbody>
                </table>
            </div>

            <div class="sl-alert sl-alert--warning" role="status" data-max-alert hidden>
                <div>
                    <p class="sl-alert__title">Above the maximum</p>
                    <p class="sl-alert__body" data-max-text></p>
                </div>
            </div>

            <div class="sl-alert sl-alert--danger" role="alert" data-short-alert hidden>
                <div>
                    <p class="sl-alert__title">Not enough ingredients</p>
                    <p class="sl-alert__body" data-short-text></p>
                </div>
            </div>

            <div class="sl-panel__actions">
                <button class="sl-btn sl-btn--primary" type="submit" data-submit>Craft and log</button>
            </div>
        </div>

        <p class="sl-amounts__empty" data-craft-empty <?= $selectedId ? 'hidden' : '' ?>>No item chosen yet — tap an item above.</p>
    </form>
</section>

<script type="application/json" id="recipes-data"><?= json_encode(array_values($recipes), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= e(asset('js/crafting.js')) ?>" defer></script>
<?php view('footer'); ?>
