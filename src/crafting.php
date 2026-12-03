<?php
/**
 * Crafting: turn ingredients into an item, following a fixed recipe.
 *
 * - Senior Doctor+ crafts; Managing Doctor+ sees the crafting history.
 * - You enter how many of the END PRODUCT you want. When one craft makes more than one
 *   (e.g. Anti venom makes 3), the number of crafts is rounded UP: 50 -> 17 crafts -> 51.
 * - Not enough of an ingredient blocks the craft.
 * - One craft = one stock movement (type 'craft'): ingredients out, the item in.
 */

declare(strict_types=1);

const MAX_CRAFT_QUANTITY = 10000;

/**
 * Every recipe with its item, the item's category and current stock, and its ingredients.
 * [product_id => ['product_id', 'name', 'yield', 'category_name', 'stock', 'ingredients' => [...]]]
 */
function crafting_recipes(): array
{
    $recipes = [];

    $rows = db()->query(
        'SELECT r.product_id, r.yield, p.name, p.max_stock, c.id AS category_id, c.name AS category_name, ps.quantity AS stock,
                mr.level AS min_rank_level, mr.name AS min_rank_name
         FROM recipes r
         JOIN products p ON p.id = r.product_id
         JOIN categories c ON c.id = p.category_id
         JOIN product_stock ps ON ps.product_id = p.id
         LEFT JOIN ranks mr ON mr.id = p.min_rank_id
         ORDER BY c.id, p.sort_order IS NULL, p.sort_order, p.name'
    )->fetchAll();
    foreach ($rows as $row) {
        $recipes[(int) $row['product_id']] = [
            'product_id'    => (int) $row['product_id'],
            'name'          => $row['name'],
            'yield'         => (int) $row['yield'],
            'category_name' => $row['category_name'],
            'stock'         => (int) $row['stock'],
            'max_stock'     => $row['max_stock'] === null ? null : (int) $row['max_stock'],
            'min_rank_level' => $row['min_rank_level'] === null ? null : (int) $row['min_rank_level'],
            'min_rank_name'  => $row['min_rank_name'],
            'ingredients'   => [],
        ];
    }

    $ingredients = db()->query(
        'SELECT ri.recipe_product_id, ri.ingredient_product_id, ri.quantity, p.name, ps.quantity AS stock
         FROM recipe_ingredients ri
         JOIN products p ON p.id = ri.ingredient_product_id
         JOIN product_stock ps ON ps.product_id = p.id
         ORDER BY ri.quantity DESC, p.name'
    )->fetchAll();
    foreach ($ingredients as $i) {
        $recipes[(int) $i['recipe_product_id']]['ingredients'][] = [
            'product_id' => (int) $i['ingredient_product_id'],
            'name'       => $i['name'],
            'per_craft'  => (int) $i['quantity'],
            'stock'      => (int) $i['stock'],
        ];
    }

    return $recipes;
}

/**
 * What crafting $wanted items takes: crafts, items produced, and per ingredient needed / in stock / short.
 */
function craft_plan(array $recipe, int $wanted): array
{
    $crafts = (int) ceil($wanted / max(1, $recipe['yield']));
    $lines = [];
    $short = false;

    foreach ($recipe['ingredients'] as $ingredient) {
        $needed = $ingredient['per_craft'] * $crafts;
        $missing = max(0, $needed - $ingredient['stock']);
        $short = $short || $missing > 0;
        $lines[] = $ingredient + ['needed' => $needed, 'short' => $missing];
    }

    return ['crafts' => $crafts, 'produced' => $crafts * $recipe['yield'], 'lines' => $lines, 'short' => $short];
}

/**
 * Craft and log. Returns ['name', 'crafts', 'produced'].
 */
function craft_item(array $actor, int $productId, string $rawQuantity): array
{
    if (!can('craft', $actor)) {
        throw new ValidationError('Your rank cannot craft.');
    }

    $recipes = crafting_recipes();
    $recipe = $recipes[$productId] ?? null;
    if ($recipe === null) {
        throw new ValidationError('Choose an item to craft.');
    }
    if (!product_allowed_for($recipe, $actor)) {
        throw new ValidationError($recipe['name'] . ': ' . product_rank_message($recipe));
    }

    $rawQuantity = trim($rawQuantity);
    if (!ctype_digit($rawQuantity) || (int) $rawQuantity < 1 || (int) $rawQuantity > MAX_CRAFT_QUANTITY) {
        throw new ValidationError('Enter how many ' . $recipe['name'] . ' you want to make (1 to ' . number_format(MAX_CRAFT_QUANTITY) . ').');
    }

    $plan = craft_plan($recipe, (int) $rawQuantity);

    $items = [];
    foreach ($plan['lines'] as $line) {
        $items[] = ['product_id' => $line['product_id'], 'quantity' => -$line['needed']];
    }
    $items[] = ['product_id' => $productId, 'quantity' => $plan['produced']];

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // create_stock_movement() locks the products and refuses when an ingredient would go below zero,
        // so the check is also safe when someone else changes the stock at the same moment.
        $movementId = create_stock_movement((int) $actor['id'], 'craft', $items);
        $pdo->prepare('INSERT INTO crafts (stock_movement_id, recipe_product_id, craft_count) VALUES (?, ?, ?)')
            ->execute([$movementId, $productId, $plan['crafts']]);
        $pdo->commit();
    } catch (ValidationError $e) {
        $pdo->rollBack();
        throw new ValidationError('Not enough ingredients. ' . preg_replace('/^Not enough stock\. /', '', $e->getMessage()));
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return [
        'name'      => $recipe['name'],
        'crafts'    => $plan['crafts'],
        'produced'  => $plan['produced'],
        'stock'     => $recipe['stock'] + $plan['produced'],   // stock of the item right after crafting
        'max_stock' => $recipe['max_stock'],
    ];
}

/**
 * Crafts with what was made and what was used, newest first. Optionally only one doctor.
 */
function crafting_history(int $limit = 100, ?int $userId = null): array
{
    $sql = 'SELECT cr.stock_movement_id AS id, sm.created_at, u.ingame_name AS user_name,
                   p.name AS product_name, cr.recipe_product_id, cr.craft_count
            FROM crafts cr
            JOIN stock_movements sm ON sm.id = cr.stock_movement_id
            JOIN users u ON u.id = sm.user_id
            JOIN products p ON p.id = cr.recipe_product_id';
    $params = [];
    if ($userId !== null) {
        $sql .= ' WHERE sm.user_id = ?';
        $params[] = $userId;
    }
    $sql .= ' ORDER BY sm.created_at DESC, cr.stock_movement_id DESC LIMIT ' . max(1, $limit);

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $crafts = $stmt->fetchAll();
    if ($crafts === []) {
        return [];
    }

    $ids = array_column($crafts, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $itemStmt = db()->prepare(
        "SELECT smi.stock_movement_id, smi.product_id, smi.quantity, p.name
         FROM stock_movement_items smi
         JOIN products p ON p.id = smi.product_id
         WHERE smi.stock_movement_id IN ($in)
         ORDER BY p.name"
    );
    $itemStmt->execute($ids);

    $items = [];
    foreach ($itemStmt->fetchAll() as $item) {
        $items[(int) $item['stock_movement_id']][] = $item;
    }

    foreach ($crafts as &$craft) {
        $craft['produced'] = 0;
        $craft['used'] = [];
        foreach ($items[(int) $craft['id']] ?? [] as $item) {
            if ((int) $item['product_id'] === (int) $craft['recipe_product_id']) {
                $craft['produced'] = (int) $item['quantity'];
            } else {
                $craft['used'][] = ['name' => $item['name'], 'quantity' => -(int) $item['quantity']];
            }
        }
    }
    unset($craft);

    return $crafts;
}

/**
 * Doctors who have crafted something (for the history filter).
 */
function crafters(): array
{
    return db()->query(
        'SELECT DISTINCT u.id, u.ingame_name
         FROM crafts cr
         JOIN stock_movements sm ON sm.id = cr.stock_movement_id
         JOIN users u ON u.id = sm.user_id
         ORDER BY u.ingame_name'
    )->fetchAll();
}
