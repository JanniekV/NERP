<?php
/**
 * Stock: current stock, stock status and the stock ledger.
 *
 * Stock is never stored as a number. It is the sum of all stock_movement_items
 * per product (view product_stock). Every change goes through create_stock_movement().
 */

declare(strict_types=1);

/**
 * The movement types a doctor can choose on the Stock movement page.
 * direction: -1 = out of stock, +1 = into stock.
 * Sales, crafts and stocktakes create their own movements later.
 */
const MANUAL_MOVEMENT_TYPES = [
    'treatment' => ['label' => 'Treatment', 'direction' => -1],
    'resupply' => ['label' => 'Resupply', 'direction' => -1],
    'otherout' => ['label' => 'Other Out', 'direction' => -1],
    'purchased' => ['label' => 'Purchased', 'direction' => 1],
    'returned'  => ['label' => 'Returned',  'direction' => 1],
    'donation'  => ['label' => 'Donation',  'direction' => 1],
    'otherin'  => ['label' => 'Other In',  'direction' => 1],
];

const MAX_LINE_QUANTITY = 100000;
const MAX_NOTE_LENGTH   = 255;

/**
 * All products with category and current stock, ordered by category and name.
 */
function products_with_stock(): array
{
    return db()->query(
        'SELECT p.id, p.name, p.price, p.min_stock, p.max_stock, p.purchase_limit_id,
                c.id AS category_id, c.name AS category_name, c.is_sellable,
                ps.quantity AS stock
         FROM products p
         JOIN categories c ON c.id = p.category_id
         JOIN product_stock ps ON ps.product_id = p.id
         ORDER BY c.id, p.sort_order IS NULL, p.sort_order, p.name'
    )->fetchAll();
}

/**
 * Group a flat product list per category name.
 */
function group_by_category(array $products): array
{
    $groups = [];
    foreach ($products as $product) {
        $groups[$product['category_name']][] = $product;
    }
    return $groups;
}

/**
 * 'none' (no minimum set), 'ok', 'low' (below minimum), 'critical' (below 50% of minimum)
 * or 'over' (above the maximum; only when a maximum is passed in).
 */
function stock_status(int $stock, int $minStock, ?int $maxStock = null): string
{
    if ($maxStock !== null && $stock > $maxStock) {
        return 'over';
    }
    if ($minStock <= 0) {
        return 'none';
    }
    if ($stock < $minStock / 2) {
        return 'critical';
    }
    if ($stock < $minStock) {
        return 'low';
    }
    return 'ok';
}

function stock_status_badge(int $stock, int $minStock, ?int $maxStock = null): string
{
    return match (stock_status($stock, $minStock, $maxStock)) {
        'over'     => '<span class="sl-badge sl-badge--brand">Above maximum</span>',
        'critical' => '<span class="sl-badge sl-badge--danger">Critical</span>',
        'low'      => '<span class="sl-badge sl-badge--warning">Low stock</span>',
        'ok'       => '<span class="sl-badge sl-badge--success">In stock</span>',
        default    => '<span class="sl-badge">No minimum</span>',
    };
}

/**
 * Products below their minimum, most urgent first. Used on Stock and later on the Dashboard.
 */
function stock_alerts(array $products): array
{
    $alerts = array_values(array_filter(
        $products,
        fn (array $p): bool => in_array(stock_status((int) $p['stock'], (int) $p['min_stock']), ['low', 'critical'], true)
    ));
    usort($alerts, fn (array $a, array $b): int =>
        ((int) $a['stock'] / max(1, (int) $a['min_stock'])) <=> ((int) $b['stock'] / max(1, (int) $b['min_stock'])));
    return $alerts;
}

/**
 * Lock the given products until the transaction ends and return their current stock.
 * Every function that changes stock calls this first, always in the same (id) order,
 * so two doctors can never take the last item at the same moment.
 *
 * @return array<int, array{id:int, name:string, stock:int}>
 */
function lock_products(array $productIds): array
{
    $productIds = array_values(array_unique(array_map('intval', $productIds)));
    sort($productIds);
    if ($productIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($productIds), '?'));

    $lock = db()->prepare("SELECT id FROM products WHERE id IN ($placeholders) ORDER BY id FOR UPDATE");
    $lock->execute($productIds);
    if (count($lock->fetchAll()) !== count($productIds)) {
        throw new ValidationError('One of the chosen products does not exist.');
    }

    $stmt = db()->prepare(
        "SELECT p.id, p.name, COALESCE(SUM(smi.quantity), 0) AS stock
         FROM products p
         LEFT JOIN stock_movement_items smi ON smi.product_id = p.id
         WHERE p.id IN ($placeholders)
         GROUP BY p.id, p.name"
    );
    $stmt->execute($productIds);

    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $result[(int) $row['id']] = ['id' => (int) $row['id'], 'name' => $row['name'], 'stock' => (int) $row['stock']];
    }
    return $result;
}

/**
 * Write one stock movement with its items. MUST run inside a transaction.
 * $items: list of ['product_id' => int, 'quantity' => int (+ in, - out), 'unit_price' => ?string]
 * Refuses when any product would go below zero.
 */
function create_stock_movement(int $userId, string $typeCode, array $items, ?string $note = null): int
{
    $pdo = db();
    if (!$pdo->inTransaction()) {
        throw new LogicException('create_stock_movement() must run inside a transaction.');
    }

    $stocks = lock_products(array_column($items, 'product_id'));

    $short = [];
    foreach ($items as $item) {
        $product = $stocks[(int) $item['product_id']];
        if ($product['stock'] + (int) $item['quantity'] < 0) {
            $short[] = $product['name'] . ': need ' . abs((int) $item['quantity']) . ', in stock ' . $product['stock'];
        }
    }
    if ($short !== []) {
        throw new ValidationError('Not enough stock. ' . implode('; ', $short) . '.');
    }

    $type = $pdo->prepare('SELECT id FROM movement_types WHERE code = ?');
    $type->execute([$typeCode]);
    $typeId = $type->fetchColumn();
    if ($typeId === false) {
        throw new LogicException('Unknown movement type: ' . $typeCode);
    }

    $pdo->prepare('INSERT INTO stock_movements (movement_type_id, user_id, note) VALUES (?, ?, ?)')
        ->execute([$typeId, $userId, $note]);
    $movementId = (int) $pdo->lastInsertId();

    $insert = $pdo->prepare(
        'INSERT INTO stock_movement_items (stock_movement_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)'
    );
    foreach ($items as $item) {
        $insert->execute([$movementId, (int) $item['product_id'], (int) $item['quantity'], $item['unit_price'] ?? null]);
    }

    return $movementId;
}

/**
 * Turn the posted product/quantity rows into [product_id => total quantity].
 * Empty rows are skipped; the same product twice is added up.
 */
function parse_product_lines(array $productIds, array $quantities): array
{
    $lines = [];
    foreach ($productIds as $i => $productId) {
        $productId = (int) $productId;
        $raw = trim((string) ($quantities[$i] ?? ''));

        if ($productId === 0 && $raw === '') {
            continue; // empty row
        }
        if ($productId === 0) {
            throw new ValidationError('Choose a product on every row that has a quantity.');
        }
        if (!ctype_digit($raw) || (int) $raw < 1 || (int) $raw > MAX_LINE_QUANTITY) {
            throw new ValidationError('Every quantity must be a whole number from 1 to ' . number_format(MAX_LINE_QUANTITY) . '.');
        }

        $lines[$productId] = ($lines[$productId] ?? 0) + (int) $raw;
    }

    if ($lines === []) {
        throw new ValidationError('Add at least one product.');
    }

    return $lines;
}

/**
 * Clean an optional note: trimmed, max length, empty becomes null.
 */
function clean_note(string $note): ?string
{
    $note = trim(preg_replace('/\s+/u', ' ', $note) ?? '');
    if (mb_strlen($note) > MAX_NOTE_LENGTH) {
        throw new ValidationError('The note can be at most ' . MAX_NOTE_LENGTH . ' characters.');
    }
    return $note === '' ? null : $note;
}

/**
 * Treatment, Purchased or Returned, booked by a doctor. Returns a short summary.
 * $direction is 'in' or 'out' as chosen on the page; it must match the reason.
 */
function log_manual_movement(array $user, string $direction, string $typeCode, array $lines, string $note = ''): string
{
    if (!can('log_stock_movement', $user)) {
        throw new ValidationError('Your rank cannot change the stock.');
    }
    if (!in_array($direction, ['in', 'out'], true)) {
        throw new ValidationError('Choose Putting in or Taking out.');
    }
    if (!isset(MANUAL_MOVEMENT_TYPES[$typeCode])) {
        throw new ValidationError('Choose a reason.');
    }

    $direction = $direction === 'in' ? 1 : -1;
    if (MANUAL_MOVEMENT_TYPES[$typeCode]['direction'] !== $direction) {
        throw new ValidationError(MANUAL_MOVEMENT_TYPES[$typeCode]['label'] . ' does not go with '
            . ($direction > 0 ? 'Putting in' : 'Taking out') . '. Choose another reason.');
    }
    $note = clean_note($note);
    $items = [];
    foreach ($lines as $productId => $quantity) {
        $items[] = ['product_id' => $productId, 'quantity' => $direction * $quantity];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        create_stock_movement((int) $user['id'], $typeCode, $items, $note);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $total = array_sum($lines);
    return count($lines) . ' product' . (count($lines) === 1 ? '' : 's') . ', ' . $total . ' item' . ($total === 1 ? '' : 's')
        . ($direction < 0 ? ' taken out of' : ' added to') . ' stock.';
}

/**
 * The feed under Stock movement: the latest manual movements (one row per product)
 * plus crafts (ONE row per craft: the item that was made, with the ingredients as details).
 */
function recent_manual_movements(int $limit = 15): array
{
    $limit = max(1, $limit);
    $codes = array_keys(MANUAL_MOVEMENT_TYPES);
    $placeholders = implode(',', array_fill(0, count($codes), '?'));

    $stmt = db()->prepare(
        "SELECT sm.id, sm.created_at, sm.note, mt.code AS type_code,
                u.ingame_name AS user_name, p.name AS product_name, smi.quantity
         FROM stock_movements sm
         JOIN movement_types mt ON mt.id = sm.movement_type_id
         JOIN users u ON u.id = sm.user_id
         JOIN stock_movement_items smi ON smi.stock_movement_id = sm.id
         JOIN products p ON p.id = smi.product_id
         WHERE mt.code IN ($placeholders)
         ORDER BY sm.created_at DESC, sm.id DESC, p.name
         LIMIT $limit"
    );
    $stmt->execute($codes);
    $rows = $stmt->fetchAll();

    // Crafts: only the row of the item that was made.
    $crafts = db()->query(
        "SELECT sm.id, sm.created_at, sm.note, 'craft' AS type_code,
                u.ingame_name AS user_name, p.name AS product_name, smi.quantity, cr.craft_count
         FROM crafts cr
         JOIN stock_movements sm ON sm.id = cr.stock_movement_id
         JOIN users u ON u.id = sm.user_id
         JOIN stock_movement_items smi ON smi.stock_movement_id = sm.id AND smi.product_id = cr.recipe_product_id
         JOIN products p ON p.id = cr.recipe_product_id
         ORDER BY sm.created_at DESC, sm.id DESC
         LIMIT $limit"
    )->fetchAll();

    if ($crafts !== []) {
        $ids = array_column($crafts, 'id');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $used = db()->prepare(
            "SELECT smi.stock_movement_id, p.name, -smi.quantity AS quantity
             FROM stock_movement_items smi
             JOIN products p ON p.id = smi.product_id
             WHERE smi.stock_movement_id IN ($in) AND smi.quantity < 0
             ORDER BY p.name"
        );
        $used->execute($ids);
        $ingredients = [];
        foreach ($used->fetchAll() as $u) {
            $ingredients[(int) $u['stock_movement_id']][] = $u;
        }
        foreach ($crafts as &$craft) {
            $craft['ingredients'] = $ingredients[(int) $craft['id']] ?? [];
        }
        unset($craft);
        $rows = array_merge($rows, $crafts);
    }

    usort($rows, fn (array $a, array $b): int => [$b['created_at'], (int) $b['id']] <=> [$a['created_at'], (int) $a['id']]);

    return array_slice($rows, 0, $limit);
}

/**
 * A short CSS-friendly name for a category, e.g. "Base ingredients" -> "base-ingredients".
 */
function category_slug(string $name): string
{
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
}

/**
 * Save minimum and maximum stock (Managing Doctor+) and prices (Medical Director+, Sellables only).
 * An empty maximum means no maximum.
 * Only values that changed are written. Returns the number of changed products.
 */
function save_product_settings(array $user, array $minStocks, array $prices, array $maxStocks = []): int
{
    if (!can('set_min_stock', $user)) {
        throw new ValidationError('Your rank cannot change product settings.');
    }
    $canPrice = can('set_prices', $user);

    $products = [];
    foreach (products_with_stock() as $p) {
        $products[(int) $p['id']] = $p;
    }

    $updates = [];
    foreach ($minStocks as $id => $raw) {
        $id = (int) $id;
        if (!isset($products[$id])) {
            continue;
        }
        $raw = trim((string) $raw);
        if (!ctype_digit($raw) || (int) $raw > 1000000) {
            throw new ValidationError('Minimum stock for ' . $products[$id]['name'] . ' must be a whole number of 0 or more.');
        }
        if ((int) $raw !== (int) $products[$id]['min_stock']) {
            $updates[$id]['min_stock'] = (int) $raw;
        }
    }

    foreach ($maxStocks as $id => $raw) {
        $id = (int) $id;
        if (!isset($products[$id])) {
            continue;
        }
        $raw = trim((string) $raw);
        if ($raw === '') {
            $max = null;
        } elseif (ctype_digit($raw) && (int) $raw <= 1000000) {
            $max = (int) $raw;
        } else {
            throw new ValidationError('Maximum stock for ' . $products[$id]['name'] . ' must be a whole number, or empty for no maximum.');
        }
        $min = $updates[$id]['min_stock'] ?? (int) $products[$id]['min_stock'];
        if ($max !== null && $max < $min) {
            throw new ValidationError('Maximum stock for ' . $products[$id]['name'] . ' (' . $max . ') cannot be lower than its minimum (' . $min . ').');
        }
        $old = $products[$id]['max_stock'] === null ? null : (int) $products[$id]['max_stock'];
        if ($max !== $old) {
            $updates[$id]['max_stock'] = $max;
        }
    }

    if ($canPrice) {
        foreach ($prices as $id => $raw) {
            $id = (int) $id;
            if (!isset($products[$id]) || !(int) $products[$id]['is_sellable']) {
                continue;
            }
            $raw = str_replace(['$', ',', ' '], '', trim((string) $raw));
            if ($raw === '') {
                $price = null;
            } elseif (preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw)) {
                $price = number_format((float) $raw, 2, '.', '');
            } else {
                throw new ValidationError('The price for ' . $products[$id]['name'] . ' must look like 12.50.');
            }
            $old = $products[$id]['price'] === null ? null : number_format((float) $products[$id]['price'], 2, '.', '');
            if ($price !== $old) {
                $updates[$id]['price'] = $price;
            }
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($updates as $id => $fields) {
            $sets = [];
            $values = [];
            foreach ($fields as $column => $value) {
                $sets[] = "$column = ?";   // column names come from this function, never from the form
                $values[] = $value;
            }
            $values[] = $id;
            $pdo->prepare('UPDATE products SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($values);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return count($updates);
}
