<?php
/**
 * Civilians and sales.
 *
 * Rules:
 * - Senior Doctor+ creates civilians and makes sales; Managing Doctor+ edits and (de)activates civilians.
 * - Only Sellables with a price can be sold, at their fixed price.
 * - Max per product per sale is a hard limit (daily 5, weekly 2).
 * - The wait time (24 hours / 7 days since the civilian last bought that product)
 *   is only a warning: the sale may still go through.
 */

declare(strict_types=1);

// ------------------------------------------------------------
// Civilians
// ------------------------------------------------------------

function clean_civilian_name(string $name): string
{
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        throw new ValidationError('The name must be between 2 and 100 characters.');
    }
    return $name;
}

/**
 * Civilians with their last purchase, optionally filtered on (part of) the name.
 */
function list_civilians(string $search = '', bool $activeOnly = false): array
{
    $sql = 'SELECT c.id, c.name, c.is_active, c.created_at,
                   (SELECT MAX(sm.created_at)
                    FROM sales s JOIN stock_movements sm ON sm.id = s.stock_movement_id
                    WHERE s.civilian_id = c.id) AS last_purchase_at
            FROM civilians c
            WHERE 1 = 1';
    $params = [];

    if ($search !== '') {
        $sql .= ' AND c.name LIKE ?';
        $params[] = '%' . addcslashes($search, '%_\\') . '%';
    }
    if ($activeOnly) {
        $sql .= ' AND c.is_active = 1';
    }
    $sql .= ' ORDER BY c.is_active DESC, c.name';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function find_civilian(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT c.id, c.name, c.is_active, c.created_at, u.ingame_name AS created_by_name
         FROM civilians c
         JOIN users u ON u.id = c.created_by
         WHERE c.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function create_civilian(array $actor, string $name): int
{
    if (!can('create_civilians', $actor)) {
        throw new ValidationError('Your rank cannot add civilians.');
    }
    $name = clean_civilian_name($name);

    db()->prepare('INSERT INTO civilians (name, created_by) VALUES (?, ?)')
        ->execute([$name, $actor['id']]);

    return (int) db()->lastInsertId();
}

function rename_civilian(array $actor, int $id, string $name): void
{
    if (!can('edit_civilians', $actor)) {
        throw new ValidationError('Your rank cannot edit civilians.');
    }
    if (find_civilian($id) === null) {
        throw new ValidationError('This civilian does not exist.');
    }

    db()->prepare('UPDATE civilians SET name = ? WHERE id = ?')
        ->execute([clean_civilian_name($name), $id]);
}

function set_civilian_active(array $actor, int $id, bool $active): void
{
    if (!can('deactivate_civilians', $actor)) {
        throw new ValidationError('Only the Medical Director and Medical Chief can (de)activate civilians.');
    }
    if (find_civilian($id) === null) {
        throw new ValidationError('This civilian does not exist.');
    }

    db()->prepare('UPDATE civilians SET is_active = ? WHERE id = ?')
        ->execute([(int) $active, $id]);
}

/**
 * Other civilians with exactly the same name (to warn about duplicates).
 */
function civilians_named(string $name, int $exceptId = 0): array
{
    $stmt = db()->prepare('SELECT id, name, is_active FROM civilians WHERE name = ? AND id <> ?');
    $stmt->execute([trim($name), $exceptId]);
    return $stmt->fetchAll();
}

// ------------------------------------------------------------
// Products for sale and wait times
// ------------------------------------------------------------

/**
 * All Sellables with stock, price and their purchase limit.
 */
function sellable_products(): array
{
    return db()->query(
        'SELECT p.id, p.name, p.price, ps.quantity AS stock,
                pl.name AS limit_name, pl.wait_hours, pl.max_per_sale,
                mr.level AS min_rank_level, mr.name AS min_rank_name,
                p.purchase_group_id, pg.name AS group_name
         FROM products p
         JOIN categories c ON c.id = p.category_id AND c.is_sellable = 1
         JOIN product_stock ps ON ps.product_id = p.id
         JOIN purchase_limits pl ON pl.id = p.purchase_limit_id
         LEFT JOIN ranks mr ON mr.id = p.min_rank_id
         LEFT JOIN purchase_groups pg ON pg.id = p.purchase_group_id
         ORDER BY p.sort_order IS NULL, p.sort_order, p.name'
    )->fetchAll();
}

/**
 * When the civilian last bought each product: [product_id => 'Y-m-d H:i:s' (UTC)].
 */
function last_purchase_per_product(int $civilianId): array
{
    $stmt = db()->prepare(
        'SELECT smi.product_id, MAX(sm.created_at) AS last_at
         FROM sales s
         JOIN stock_movements sm ON sm.id = s.stock_movement_id
         JOIN stock_movement_items smi ON smi.stock_movement_id = sm.id
         WHERE s.civilian_id = ?
         GROUP BY smi.product_id'
    );
    $stmt->execute([$civilianId]);

    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $result[(int) $row['product_id']] = $row['last_at'];
    }
    return $result;
}

/**
 * Per product: when the civilian may buy it again, only for products still in their wait time.
 * Products in the same purchase group share one wait time: buying one starts it for all of them.
 * [product_id => DateTimeImmutable (UTC)]
 */
function waiting_products(int $civilianId, array $products): array
{
    $lastPurchases = last_purchase_per_product($civilianId);
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $waiting = [];

    // Latest purchase per group, over ALL products in that group.
    $groupOf = [];
    foreach (db()->query('SELECT id, purchase_group_id FROM products WHERE purchase_group_id IS NOT NULL') as $row) {
        $groupOf[(int) $row['id']] = (int) $row['purchase_group_id'];
    }
    $lastPerGroup = [];
    foreach ($lastPurchases as $productId => $at) {
        if (isset($groupOf[$productId])) {
            $group = $groupOf[$productId];
            $lastPerGroup[$group] = max($lastPerGroup[$group] ?? '', $at);
        }
    }

    foreach ($products as $p) {
        $last = isset($groupOf[(int) $p['id']])
            ? ($lastPerGroup[$groupOf[(int) $p['id']]] ?? null)
            : ($lastPurchases[(int) $p['id']] ?? null);
        if ($last === null) {
            continue;
        }
        $availableAt = (new DateTimeImmutable($last, new DateTimeZone('UTC')))
            ->modify('+' . (int) $p['wait_hours'] . ' hours');
        if ($availableAt > $now) {
            $waiting[(int) $p['id']] = $availableAt;
        }
    }

    return $waiting;
}

/**
 * Names of the products in a purchase group, e.g. ['Mint salts', 'Strawberry salts'].
 */
function group_member_names(array $products, int $groupId): array
{
    $names = [];
    foreach ($products as $p) {
        if ((int) ($p['purchase_group_id'] ?? 0) === $groupId) {
            $names[] = $p['name'];
        }
    }
    return $names;
}

/**
 * Seconds as a short duration: "6h 12m", "3d 4h", "12m".
 */
function format_duration(int $seconds): string
{
    $seconds = max(0, $seconds);
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);

    if ($days > 0) {
        return $days . 'd ' . $hours . 'h';
    }
    if ($hours > 0) {
        return $hours . 'h ' . $minutes . 'm';
    }
    return max(1, $minutes) . 'm';
}

/**
 * A live countdown tag (updated by js/countdown.js).
 */
function countdown_tag(DateTimeImmutable $until): string
{
    $seconds = $until->getTimestamp() - time();
    return '<span class="js-countdown" data-until="' . e($until->format('Y-m-d\TH:i:s\Z')) . '">'
        . e(format_duration($seconds)) . '</span>';
}

// ------------------------------------------------------------
// Sales
// ------------------------------------------------------------

/**
 * Save a sale. $lines = [product_id => quantity].
 * Returns ['total' => string, 'warnings' => [product names bought within their wait time]].
 */
function create_sale(array $actor, int $civilianId, array $lines): array
{
    if (!can('make_sales', $actor)) {
        throw new ValidationError('Your rank cannot make sales.');
    }

    $civilian = find_civilian($civilianId);
    if ($civilian === null) {
        throw new ValidationError('Choose a civilian first.');
    }
    if (!(int) $civilian['is_active']) {
        throw new ValidationError($civilian['name'] . ' is deactivated and cannot buy anything.');
    }

    $products = array_column(sellable_products(), null, 'id');
    $items = [];
    $total = 0.0;

    foreach ($lines as $productId => $quantity) {
        $product = $products[$productId] ?? null;
        if ($product === null) {
            throw new ValidationError('Only Sellables can be sold.');
        }
        if (!product_allowed_for($product, $actor)) {
            throw new ValidationError($product['name'] . ': ' . product_rank_message($product));
        }
        if ($product['price'] === null) {
            throw new ValidationError($product['name'] . ' has no price yet. Ask a Medical Director to set it on the Products page.');
        }
        if ($quantity > (int) $product['max_per_sale']) {
            throw new ValidationError($product['name'] . ': at most ' . $product['max_per_sale'] . ' per sale ('
                . $product['limit_name'] . ' product).');
        }

        $items[] = ['product_id' => (int) $productId, 'quantity' => -$quantity, 'unit_price' => $product['price']];
        $total += $quantity * (float) $product['price'];
    }

    // Products in one purchase group share the max per sale (e.g. Salts: together at most 2).
    $perGroup = [];
    foreach ($lines as $productId => $quantity) {
        $groupId = $products[$productId]['purchase_group_id'];
        if ($groupId !== null) {
            $perGroup[(int) $groupId]['quantity'] = ($perGroup[(int) $groupId]['quantity'] ?? 0) + $quantity;
            $perGroup[(int) $groupId]['product'] = $products[$productId];
        }
    }
    foreach ($perGroup as $group) {
        if ($group['quantity'] > (int) $group['product']['max_per_sale']) {
            throw new ValidationError($group['product']['group_name'] . ': at most ' . $group['product']['max_per_sale']
                . ' together per sale (' . implode(' + ', group_member_names($products, (int) $group['product']['purchase_group_id'])) . ').');
        }
    }

    // Wait times are a warning only: collect them for the message.
    $waiting = waiting_products($civilianId, array_intersect_key($products, $lines));
    $warnings = array_map(
        fn (int $id): string => $products[$id]['name']
            . ($products[$id]['group_name'] !== null ? ' (' . $products[$id]['group_name'] . ' share one wait time)' : ''),
        array_keys($waiting)
    );

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $movementId = create_stock_movement((int) $actor['id'], 'sale', $items);
        $pdo->prepare('INSERT INTO sales (stock_movement_id, civilian_id) VALUES (?, ?)')
            ->execute([$movementId, $civilianId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['total' => number_format($total, 2, '.', ''), 'warnings' => $warnings, 'civilian' => $civilian['name']];
}

/**
 * Sales with their items, newest first. Filter on a civilian with $civilianId.
 */
function list_sales(int $limit = 50, ?int $civilianId = null): array
{
    $sql = 'SELECT s.stock_movement_id AS id, sm.created_at, c.id AS civilian_id, c.name AS civilian_name,
                   u.ingame_name AS seller_name
            FROM sales s
            JOIN stock_movements sm ON sm.id = s.stock_movement_id
            JOIN civilians c ON c.id = s.civilian_id
            JOIN users u ON u.id = sm.user_id';
    $params = [];
    if ($civilianId !== null) {
        $sql .= ' WHERE s.civilian_id = ?';
        $params[] = $civilianId;
    }
    $sql .= ' ORDER BY sm.created_at DESC, s.stock_movement_id DESC LIMIT ' . max(1, $limit);

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $sales = $stmt->fetchAll();
    if ($sales === []) {
        return [];
    }

    // Items of these sales in one query.
    $ids = array_column($sales, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itemStmt = db()->prepare(
        "SELECT smi.stock_movement_id, p.name, -smi.quantity AS quantity, smi.unit_price
         FROM stock_movement_items smi
         JOIN products p ON p.id = smi.product_id
         WHERE smi.stock_movement_id IN ($placeholders)
         ORDER BY p.name"
    );
    $itemStmt->execute($ids);

    $items = [];
    foreach ($itemStmt->fetchAll() as $item) {
        $items[(int) $item['stock_movement_id']][] = $item;
    }

    foreach ($sales as &$sale) {
        $sale['items'] = $items[(int) $sale['id']] ?? [];
        $sale['total'] = array_sum(array_map(
            fn (array $i): float => (int) $i['quantity'] * (float) $i['unit_price'],
            $sale['items']
        ));
    }
    unset($sale);

    return $sales;
}
