<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('log_stock_movement');

$error = null;
$direction = 'out';   // Taking out is selected by default
$type = 'treatment';
$note = '';
$selected = [];       // [product_id => quantity as typed]

if (is_post()) {
    verify_csrf();

    $direction = (string) ($_POST['direction'] ?? '');
    $type = (string) ($_POST['type'] ?? '');
    $note = (string) ($_POST['note'] ?? '');
    $productIds = (array) ($_POST['product_id'] ?? []);
    $quantities = (array) ($_POST['quantity'] ?? []);

    try {
        $lines = parse_product_lines($productIds, $quantities);
        $summary = log_manual_movement($user, $direction, $type, $lines, $note);
        flash('success', 'Movement logged', MANUAL_MOVEMENT_TYPES[$type]['label'] . ': ' . $summary);
        redirect('stock-movement.php');
    } catch (ValidationError $e) {
        $error = $e->getMessage();
        // Keep what the doctor filled in.
        foreach ($productIds as $i => $productId) {
            if ((int) $productId > 0) {
                $selected[(int) $productId] = (string) ($quantities[$i] ?? '');
            }
        }
    }
}

$products = products_with_stock();
$productsById = array_column($products, null, 'id');
$groups = group_by_category($products);
$recent = recent_manual_movements(15);

view('header', ['pageTitle' => 'Stock movement', 'user' => $user]);
?>
<h1>Stock movement</h1>

<section class="sl-panel" aria-labelledby="new-movement">
    <h2 class="sl-panel__head" id="new-movement">New movement</h2>

    <form method="post" class="sl-panel__body sl-stack" data-item-picker>
        <?= csrf_field() ?>

        <?php if ($error !== null): ?>
            <div class="sl-alert sl-alert--danger" role="alert">
                <div><p class="sl-alert__title">Not logged</p><p class="sl-alert__body"><?= e($error) ?></p></div>
            </div>
        <?php endif; ?>

        <!-- 1. Pick items -->
        <div>
            <p class="sl-label">Items — tap to choose one or more</p>
            <?php foreach ($groups as $category => $items): ?>
                <?php
                // Sellables and Medications are always open; the others open when one of their items is chosen.
                $hasSelected = array_intersect_key($selected, array_flip(array_column($items, 'id'))) !== [];
                $alwaysOpen = in_array($category, ['Sellable', 'Medications'], true);
                ?>
                <details class="sl-picker-group" <?= $hasSelected || $alwaysOpen ? 'open' : '' ?>>
                    <summary class="sl-picker-group__summary">
                        <span class="sl-dot sl-dot--<?= e(category_slug($category)) ?>" aria-hidden="true"></span>
                        <span class="sl-picker-group__name"><?= e($category) ?></span>
                        <span class="sl-picker-group__count">(<?= count($items) ?>)</span>
                    </summary>
                    <div class="sl-tiles">
                        <?php foreach ($items as $p): ?>
                            <button type="button"
                                    class="sl-tile<?= (int) $p['stock'] === 0 ? ' sl-tile--empty' : '' ?>"
                                    data-id="<?= (int) $p['id'] ?>"
                                    data-name="<?= e($p['name']) ?>"
                                    data-stock="<?= (int) $p['stock'] ?>"
                                    aria-pressed="<?= isset($selected[(int) $p['id']]) ? 'true' : 'false' ?>">
                                <span class="sl-tile__name"><?= e($p['name']) ?></span>
                                <span class="sl-tile__meta"><?= (int) $p['stock'] ?> units on hand</span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>

        <!-- 2. Amounts for the chosen items -->
        <div>
            <p class="sl-label" id="amounts-label">Amounts</p>
            <div class="sl-amounts" data-amounts aria-labelledby="amounts-label">
                <p class="sl-amounts__empty" data-amounts-empty <?= $selected ? 'hidden' : '' ?>>
                    No items selected yet — tap items above to add them.
                </p>
                <?php foreach ($selected as $productId => $quantity): ?>
                    <?php if (!isset($productsById[$productId])) { continue; } $p = $productsById[$productId]; ?>
                    <div class="sl-amount" data-amount-for="<?= (int) $productId ?>">
                        <input type="hidden" name="product_id[]" value="<?= (int) $productId ?>">
                        <label class="sl-amount__name" for="qty-<?= (int) $productId ?>">
                            <?= e($p['name']) ?> <span class="sl-amount__stock"><?= (int) $p['stock'] ?> on hand</span>
                        </label>
                        <input class="sl-input sl-amount__qty" id="qty-<?= (int) $productId ?>" name="quantity[]"
                               type="number" min="1" max="<?= MAX_LINE_QUANTITY ?>" step="1" value="<?= e($quantity) ?>" required>
                        <button class="sl-btn sl-btn--ghost sl-btn--sm" type="button" data-remove
                                aria-label="Remove <?= e($p['name']) ?>">Remove</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <template data-amount-template>
                <div class="sl-amount">
                    <input type="hidden" name="product_id[]">
                    <label class="sl-amount__name"><span data-name></span> <span class="sl-amount__stock"></span></label>
                    <input class="sl-input sl-amount__qty" name="quantity[]" type="number" min="1" max="<?= MAX_LINE_QUANTITY ?>" step="1" value="1" required>
                    <button class="sl-btn sl-btn--ghost sl-btn--sm" type="button" data-remove>Remove</button>
                </div>
            </template>
        </div>

        <!-- 3. Direction, reason, note -->
        <fieldset class="sl-toggle">
            <legend class="sl-label">Direction</legend>
            <div class="sl-toggle__options">
                <input type="radio" id="direction-in" name="direction" value="in" <?= $direction === 'in' ? 'checked' : '' ?>>
                <label class="sl-toggle__option sl-toggle__option--in" for="direction-in">Putting in</label>
                <input type="radio" id="direction-out" name="direction" value="out" <?= $direction !== 'in' ? 'checked' : '' ?>>
                <label class="sl-toggle__option sl-toggle__option--out" for="direction-out">Taking out</label>
            </div>
        </fieldset>

        <div class="sl-grid-2">
            <div class="sl-field">
                <label class="sl-label" for="type">Reason</label>
                <select class="sl-select" id="type" name="type" required data-reason>
                    <?php foreach (MANUAL_MOVEMENT_TYPES as $code => $info): ?>
                        <option value="<?= e($code) ?>" data-direction="<?= $info['direction'] > 0 ? 'in' : 'out' ?>"
                            <?= $code === $type ? 'selected' : '' ?>><?= e($info['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sl-field">
                <label class="sl-label" for="note">Note (optional)</label>
                <input class="sl-input" id="note" name="note" type="text" maxlength="<?= MAX_NOTE_LENGTH ?>"
                       placeholder="Add a note…" value="<?= e($note) ?>">
            </div>
        </div>

        <div class="sl-panel__actions">
            <button class="sl-btn sl-btn--primary" type="submit">Log movement</button>
        </div>
    </form>
</section>

<section aria-labelledby="recent-movements">
    <h2 class="sl-section-label" id="recent-movements">Recent movements</h2>
    <div class="sl-panel">
        <?php if ($recent === []): ?>
            <p class="sl-panel__body sl-muted">No movements yet.</p>
        <?php else: ?>
            <ul class="sl-feed">
                <?php foreach ($recent as $row): ?>
                    <?php $qty = (int) $row['quantity']; $isCraft = $row['type_code'] === 'craft'; ?>
                    <li class="sl-feed__item">
                        <span class="sl-qty-badge <?= $isCraft ? 'sl-qty-badge--craft' : ($qty > 0 ? 'sl-qty-badge--plus' : 'sl-qty-badge--minus') ?>">
                            <?= $qty > 0 ? '+' . $qty : '−' . abs($qty) ?>
                        </span>
                        <span class="sl-feed__main">
                            <span class="sl-feed__title"><?= e($row['product_name']) ?></span>
                            <?php if ($isCraft): ?>
                                <details class="sl-feed__details">
                                    <summary class="sl-feed__meta">
                                        Crafted · <?= (int) $row['craft_count'] ?> craft<?= (int) $row['craft_count'] === 1 ? '' : 's' ?>
                                    </summary>
                                    <span class="sl-feed__meta">
                                        Used <?= e(implode(', ', array_map(fn ($i) => $i['quantity'] . '× ' . $i['name'], $row['ingredients']))) ?>
                                    </span>
                                </details>
                            <?php else: ?>
                                <span class="sl-feed__meta">
                                    <?= e(MANUAL_MOVEMENT_TYPES[$row['type_code']]['label'] ?? $row['type_code']) ?><?= $row['note'] !== null ? ' · ' . e($row['note']) : '' ?>
                                </span>
                            <?php endif; ?>
                        </span>
                        <span class="sl-feed__side">
                            <span class="sl-feed__title"><?= e($row['user_name']) ?></span>
                            <span class="sl-feed__meta"><?= time_tag($row['created_at']) ?></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>

<script src="<?= e(asset('js/item-picker.js')) ?>" defer></script>
<?php view('footer'); ?>
