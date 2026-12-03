<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('make_sales');

$civilianId = (int) ($_GET['civilian_id'] ?? $_POST['civilian_id'] ?? 0);
$error = null;
$selected = []; // [product_id => quantity as typed]

if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'sale') {
            $productIds = (array) ($_POST['product_id'] ?? []);
            $quantities = (array) ($_POST['quantity'] ?? []);
            foreach ($productIds as $i => $productId) {
                if ((int) $productId > 0) {
                    $selected[(int) $productId] = (string) ($quantities[$i] ?? '');
                }
            }

            $result = create_sale($user, $civilianId, parse_product_lines($productIds, $quantities));
            flash('success', 'Sale saved', money($result['total']) . ' sold to ' . $result['civilian'] . '. The stock and the cash have been updated.');
            if ($result['warnings'] !== []) {
                flash('warning', 'Bought within the wait time', implode(', ', $result['warnings'])
                    . ' had already been bought by ' . $result['civilian'] . ' within the wait time.');
            }
            redirect('civilian.php?id=' . $civilianId);
        }

        throw new ValidationError('Unknown action.');
    } catch (ValidationError $e) {
        $error = $e->getMessage();
    }
}

// A sale always starts from a civilian's page, so a civilian must be chosen.
$civilian = $civilianId > 0 ? find_civilian($civilianId) : null;
if ($civilian === null) {
    flash('info', 'Look up the civilian first', 'Find the civilian (or add them) and start the sale from their page.');
    redirect('civilians.php');
}
if (!(int) $civilian['is_active']) {
    flash('danger', 'Not possible', $civilian['name'] . ' is deactivated and cannot buy anything.');
    redirect('civilian.php?id=' . (int) $civilian['id']);
}

$products = sellable_products();
$waiting = waiting_products((int) $civilian['id'], $products);
$lastPurchases = last_purchase_per_product((int) $civilian['id']);
$lastPurchaseAt = $lastPurchases ? max($lastPurchases) : null;

// Group the tiles by purchase limit: Daily, Weekly. Within a group the fixed sort_order applies.
$groups = [];
foreach ($products as $p) {
    $groups[$p['limit_name']][] = $p;
}

view('header', ['pageTitle' => 'New sale', 'user' => $user]);
?>
<h1>New sale</h1>

<section class="sl-panel" aria-labelledby="sale-heading">
    <h2 class="sl-panel__head" id="sale-heading">New sale</h2>

    <div class="sl-panel__body sl-stack">
        <?php if ($error !== null): ?>
            <div class="sl-alert sl-alert--danger" role="alert">
                <div><p class="sl-alert__title">Not saved</p><p class="sl-alert__body"><?= e($error) ?></p></div>
            </div>
        <?php endif; ?>

        <!-- 1. Civilian -->
        <div>
            <p class="sl-label">Civilian</p>
                <div class="sl-chosen">
                    <div>
                        <span class="sl-chosen__name"><?= e($civilian['name']) ?></span>
                        <span class="sl-chosen__meta">
                            <?= $lastPurchaseAt ? 'Last purchase ' . time_tag($lastPurchaseAt) : 'No purchases yet' ?>
                        </span>
                    </div>
                    <a class="sl-btn sl-btn--ghost sl-btn--sm" href="<?= e(url('civilians.php')) ?>">Change civilian</a>
                </div>
        </div>

            <form method="post" class="sl-stack" data-item-picker>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="sale">
                <input type="hidden" name="civilian_id" value="<?= (int) $civilian['id'] ?>">

                <!-- 2. Items -->
                <div>
                    <p class="sl-label">Items — tap to choose one or more</p>
                    <?php foreach ($groups as $limitName => $items): ?>
                        <details class="sl-picker-group" open>
                            <summary class="sl-picker-group__summary">
                                <span class="sl-dot sl-dot--<?= $limitName === 'weekly' ? 'medications' : 'sellable' ?>" aria-hidden="true"></span>
                                <span class="sl-picker-group__name"><?= e(ucfirst($limitName)) ?></span>
                                <span class="sl-picker-group__count">max <?= (int) $items[0]['max_per_sale'] ?> per sale · wait <?= (int) $items[0]['wait_hours'] === 24 ? '24 hours' : ((int) $items[0]['wait_hours'] / 24) . ' days' ?></span>
                            </summary>
                            <div class="sl-tiles">
                                <?php foreach ($items as $p): ?>
                                    <?php
                                    $id = (int) $p['id'];
                                    $noPrice = $p['price'] === null;
                                    $notAllowed = !product_allowed_for($p, $user);
                                    $waitUntil = $waiting[$id] ?? null;
                                    $waitText = $waitUntil
                                        ? 'Bought within the last ' . ((int) $p['wait_hours'] === 24 ? '24 hours' : '7 days') . '. Available again in ' . format_duration($waitUntil->getTimestamp() - time()) . '.'
                                        : '';
                                    ?>
                                    <button type="button"
                                            class="sl-tile<?= $waitUntil && !$notAllowed ? ' sl-tile--waiting' : '' ?><?= (int) $p['stock'] === 0 ? ' sl-tile--empty' : '' ?><?= $notAllowed ? ' sl-tile--locked' : '' ?>"
                                            data-id="<?= $id ?>"
                                            data-name="<?= e($p['name']) ?>"
                                            data-stock="<?= (int) $p['stock'] ?>"
                                            data-max="<?= (int) $p['max_per_sale'] ?>"
                                            data-group="<?= e($p['group_name'] ?? '') ?>"
                                            data-price="<?= $noPrice ? '' : e($p['price']) ?>"
                                            data-warning="<?= e($waitText) ?>"
                                            <?= $noPrice || $notAllowed ? 'disabled' : '' ?>
                                            <?= $notAllowed ? 'title="' . e(product_rank_message($p)) . '"' : '' ?>
                                            aria-pressed="<?= isset($selected[$id]) ? 'true' : 'false' ?>">
                                        <span class="sl-tile__name"><?= e($p['name']) ?></span>
                                        <span class="sl-tile__meta">
                                            <?= $noPrice ? 'No price set' : e(money($p['price'])) ?> · <?= (int) $p['stock'] ?> on hand
                                        </span>
                                        <?php if ($p['group_name'] !== null): ?>
                                            <span class="sl-tile__meta">Shared limit with <?= e(implode(', ', array_diff(group_member_names($products, (int) $p['purchase_group_id']), [$p['name']]))) ?></span>
                                        <?php endif; ?>
                                        <?php if ($notAllowed): ?>
                                            <span class="sl-tile__lock"><?= e(product_rank_message($p)) ?></span>
                                        <?php elseif ($waitUntil): ?>
                                            <span class="sl-tile__wait">Wait <?= countdown_tag($waitUntil) ?></span>
                                        <?php endif; ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>

                <!-- 3. Amounts and total -->
                <div>
                    <p class="sl-label" id="amounts-label">Amounts</p>
                    <div class="sl-amounts" data-amounts aria-labelledby="amounts-label">
                        <p class="sl-amounts__empty" data-amounts-empty <?= $selected ? 'hidden' : '' ?>>
                            No items selected yet — tap items above to add them.
                        </p>
                        <?php foreach ($selected as $productId => $quantity): ?>
                            <?php
                            $p = array_column($products, null, 'id')[$productId] ?? null;
                            if ($p === null || $p['price'] === null) { continue; }
                            $waitUntil = $waiting[$productId] ?? null;
                            ?>
                            <div class="sl-amount" data-amount-for="<?= (int) $productId ?>">
                                <input type="hidden" name="product_id[]" value="<?= (int) $productId ?>">
                                <label class="sl-amount__name" for="qty-<?= (int) $productId ?>">
                                    <?= e($p['name']) ?> <span class="sl-amount__stock"><?= e(money($p['price'])) ?> each · max <?= (int) $p['max_per_sale'] ?></span>
                                </label>
                                <input class="sl-input sl-amount__qty" id="qty-<?= (int) $productId ?>" name="quantity[]"
                                       type="number" min="1" max="<?= (int) $p['max_per_sale'] ?>" step="1" value="<?= e($quantity) ?>"
                                       data-price="<?= e($p['price']) ?>" data-group="<?= e($p['group_name'] ?? '') ?>"
                                       data-group-max="<?= (int) $p['max_per_sale'] ?>" required>
                                <span class="sl-amount__total" data-line-total></span>
                                <button class="sl-btn sl-btn--ghost sl-btn--sm" type="button" data-remove aria-label="Remove <?= e($p['name']) ?>">Remove</button>
                                <?php if ($waitUntil): ?>
                                    <p class="sl-amount__warning" data-warning>Bought within the wait time. Available again in <?= countdown_tag($waitUntil) ?>.</p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <template data-amount-template>
                        <div class="sl-amount">
                            <input type="hidden" name="product_id[]">
                            <label class="sl-amount__name"><span data-name></span> <span class="sl-amount__stock"></span></label>
                            <input class="sl-input sl-amount__qty" name="quantity[]" type="number" min="1" step="1" value="1" required>
                            <span class="sl-amount__total" data-line-total></span>
                            <button class="sl-btn sl-btn--ghost sl-btn--sm" type="button" data-remove>Remove</button>
                            <p class="sl-amount__warning" data-warning hidden></p>
                        </div>
                    </template>
                </div>

                <div class="sl-alert sl-alert--danger" role="alert" data-group-alert hidden>
                    <div><p class="sl-alert__title">Too many in one sale</p><p class="sl-alert__body" data-group-alert-text></p></div>
                </div>

                <div class="sl-sale-footer">
                    <p class="sl-sale-total">Total <span data-total>$0.00</span></p>
                    <button class="sl-btn sl-btn--primary" type="submit" data-save>Save sale</button>
                </div>
            </form>
    </div>
</section>

<script src="<?= e(asset('js/item-picker.js')) ?>" defer></script>
<?php view('footer'); ?>
