<?php
/**
 * Stocktakes: count the whole stock and correct the database.
 *
 * - Senior Doctor+ starts, completes and cancels. One stocktake at a time.
 * - Starting saves the stock of every product at that moment (quantity_at_start).
 * - An empty count means "unchanged".
 * - While counting, the typed numbers are saved as a draft in stocktake_items.counted_quantity
 *   (NULL = not filled in yet), so you can leave the page and continue later.
 * - On completion only the DIFFERENCE (counted - at start) is added to the current stock,
 *   so anything a colleague booked during the count is not lost.
 * - Status is derived: completed = stock_movement_id set, cancelled = cancelled_at set.
 */

declare(strict_types=1);

const MAX_COUNT = 1000000;
const MAX_STOCKTAKE_COMMENT = 500;

function running_stocktake(): ?array
{
    $row = db()->query(
        'SELECT st.id, st.started_at, st.started_by, u.ingame_name AS started_by_name
         FROM stocktakes st
         JOIN users u ON u.id = st.started_by
         WHERE st.stock_movement_id IS NULL AND st.cancelled_at IS NULL
         ORDER BY st.id
         LIMIT 1'
    )->fetch();

    return $row ?: null;
}

function last_completed_stocktake(): ?array
{
    $row = db()->query(
        'SELECT st.id, sm.created_at AS finished_at, u.ingame_name AS user_name
         FROM stocktakes st
         JOIN stock_movements sm ON sm.id = st.stock_movement_id
         JOIN users u ON u.id = st.started_by
         ORDER BY sm.created_at DESC
         LIMIT 1'
    )->fetch();

    return $row ?: null;
}

function start_stocktake(array $actor): int
{
    if (!can('stocktake', $actor)) {
        throw new ValidationError('Your rank cannot do stocktakes.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $running = running_stocktake();
        if ($running !== null) {
            throw new ValidationError('A stocktake by ' . $running['started_by_name'] . ' is already in progress.');
        }

        $pdo->prepare('INSERT INTO stocktakes (started_by) VALUES (?)')->execute([$actor['id']]);
        $id = (int) $pdo->lastInsertId();

        // Save every product's stock at this moment.
        $pdo->prepare(
            'INSERT INTO stocktake_items (stocktake_id, product_id, quantity_at_start)
             SELECT ?, ps.product_id, ps.quantity FROM product_stock ps'
        )->execute([$id]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $id;
}

function find_stocktake(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT st.id, st.started_at, st.started_by, st.comment, st.stock_movement_id, st.cancelled_at,
                su.ingame_name AS started_by_name, cu.ingame_name AS cancelled_by_name,
                sm.created_at AS finished_at
         FROM stocktakes st
         JOIN users su ON su.id = st.started_by
         LEFT JOIN users cu ON cu.id = st.cancelled_by
         LEFT JOIN stock_movements sm ON sm.id = st.stock_movement_id
         WHERE st.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }
    $row['status'] = $row['stock_movement_id'] !== null ? 'completed' : ($row['cancelled_at'] !== null ? 'cancelled' : 'in_progress');
    return $row;
}

/**
 * All products of a stocktake with category, start quantity and count, per category.
 */
function stocktake_items(int $stocktakeId): array
{
    $stmt = db()->prepare(
        'SELECT sti.product_id, sti.quantity_at_start, sti.counted_quantity, p.name, c.name AS category_name
         FROM stocktake_items sti
         JOIN products p ON p.id = sti.product_id
         JOIN categories c ON c.id = p.category_id
         WHERE sti.stocktake_id = ?
         ORDER BY c.id, p.sort_order IS NULL, p.sort_order, p.name'
    );
    $stmt->execute([$stocktakeId]);
    return $stmt->fetchAll();
}

/**
 * Turn the posted counts into [product_id => counted]. Empty = unchanged (= the start quantity).
 */
function parse_counts(array $items, array $posted): array
{
    $counts = [];
    foreach ($items as $item) {
        $id = (int) $item['product_id'];
        $raw = trim((string) ($posted[$id] ?? ''));

        if ($raw === '') {
            $counts[$id] = (int) $item['quantity_at_start'];
            continue;
        }
        if (!ctype_digit($raw) || (int) $raw > MAX_COUNT) {
            throw new ValidationError('The count for ' . $item['name'] . ' must be a whole number of 0 or more.');
        }
        $counts[$id] = (int) $raw;
    }
    return $counts;
}

/**
 * Only the products where the count differs from the start quantity.
 */
function stocktake_differences(array $items, array $counts): array
{
    $differences = [];
    foreach ($items as $item) {
        $id = (int) $item['product_id'];
        $difference = $counts[$id] - (int) $item['quantity_at_start'];
        if ($difference !== 0) {
            $differences[] = $item + ['counted' => $counts[$id], 'difference' => $difference];
        }
    }
    return $differences;
}

/**
 * Save the counts typed so far as a draft, so they are still there when you come back.
 * Only the posted products change. Empty = not filled in yet (NULL). Invalid numbers are skipped;
 * the Review step reports those.
 */
function save_stocktake_draft(array $actor, int $stocktakeId, array $posted): void
{
    if (!can('stocktake', $actor)) {
        throw new ValidationError('Your rank cannot do stocktakes.');
    }
    require_running_stocktake_of($actor, $stocktakeId);

    $save = db()->prepare(
        'UPDATE stocktake_items SET counted_quantity = ? WHERE stocktake_id = ? AND product_id = ?'
    );
    foreach ($posted as $productId => $raw) {
        $raw = trim((string) $raw);
        if ($raw === '') {
            $save->execute([null, $stocktakeId, (int) $productId]);
        } elseif (ctype_digit($raw) && (int) $raw <= MAX_COUNT) {
            $save->execute([(int) $raw, $stocktakeId, (int) $productId]);
        }
    }
}

/**
 * The saved draft as [product_id => string], for filling in the count screen.
 */
function stocktake_draft_counts(array $items): array
{
    $draft = [];
    foreach ($items as $item) {
        if ($item['counted_quantity'] !== null) {
            $draft[(int) $item['product_id']] = (string) $item['counted_quantity'];
        }
    }
    return $draft;
}

function require_running_stocktake_of(array $actor, int $stocktakeId): array
{
    $stocktake = find_stocktake($stocktakeId);
    if ($stocktake === null || $stocktake['status'] !== 'in_progress') {
        throw new ValidationError('This stocktake is no longer in progress.');
    }
    if ((int) $stocktake['started_by'] !== (int) $actor['id']) {
        throw new ValidationError('Only ' . $stocktake['started_by_name'] . ', who started this stocktake, can complete it.');
    }
    return $stocktake;
}

/**
 * Save the counts and apply the differences to the stock.
 */
function complete_stocktake(array $actor, int $stocktakeId, array $posted, string $comment): int
{
    if (!can('stocktake', $actor)) {
        throw new ValidationError('Your rank cannot do stocktakes.');
    }

    $comment = trim(preg_replace('/\s+/u', ' ', $comment) ?? '');
    if (mb_strlen($comment) < 3) {
        throw new ValidationError('Add a comment before confirming the stocktake.');
    }
    if (mb_strlen($comment) > MAX_STOCKTAKE_COMMENT) {
        throw new ValidationError('The comment can be at most ' . MAX_STOCKTAKE_COMMENT . ' characters.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM stocktakes WHERE id = ? FOR UPDATE')->execute([$stocktakeId]);
        require_running_stocktake_of($actor, $stocktakeId);

        $items = stocktake_items($stocktakeId);
        $counts = parse_counts($items, $posted);
        $differences = stocktake_differences($items, $counts);

        $movementItems = array_map(
            fn (array $d): array => ['product_id' => (int) $d['product_id'], 'quantity' => $d['difference']],
            $differences
        );
        try {
            $movementId = create_stock_movement((int) $actor['id'], 'stocktake', $movementItems);
        } catch (ValidationError $e) {
            throw new ValidationError('Stock changed during the count and a product would go below zero. '
                . preg_replace('/^Not enough stock\. /', '', $e->getMessage()));
        }

        $save = $pdo->prepare('UPDATE stocktake_items SET counted_quantity = ? WHERE stocktake_id = ? AND product_id = ?');
        foreach ($counts as $productId => $counted) {
            $save->execute([$counted, $stocktakeId, $productId]);
        }

        $pdo->prepare('UPDATE stocktakes SET stock_movement_id = ?, comment = ? WHERE id = ?')
            ->execute([$movementId, $comment, $stocktakeId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return count($differences);
}

function cancel_stocktake(array $actor, int $stocktakeId): void
{
    if (!can('stocktake', $actor)) {
        throw new ValidationError('Your rank cannot cancel stocktakes.');
    }
    $stocktake = find_stocktake($stocktakeId);
    if ($stocktake === null || $stocktake['status'] !== 'in_progress') {
        throw new ValidationError('This stocktake is no longer in progress.');
    }

    db()->prepare(
        'UPDATE stocktakes SET cancelled_by = ?, cancelled_at = CURRENT_TIMESTAMP
         WHERE id = ? AND stock_movement_id IS NULL AND cancelled_at IS NULL'
    )->execute([$actor['id'], $stocktakeId]);
}

/**
 * All stocktakes, newest first, with the number of differences.
 */
function list_stocktakes(int $limit = 100): array
{
    $rows = db()->query(
        'SELECT st.id, st.started_at, st.comment, st.stock_movement_id, st.cancelled_at,
                su.ingame_name AS started_by_name, cu.ingame_name AS cancelled_by_name,
                sm.created_at AS finished_at,
                (SELECT COUNT(*) FROM stocktake_items sti
                 WHERE sti.stocktake_id = st.id AND st.stock_movement_id IS NOT NULL
                   AND sti.counted_quantity IS NOT NULL
                   AND sti.counted_quantity <> sti.quantity_at_start) AS differences
         FROM stocktakes st
         JOIN users su ON su.id = st.started_by
         LEFT JOIN users cu ON cu.id = st.cancelled_by
         LEFT JOIN stock_movements sm ON sm.id = st.stock_movement_id
         ORDER BY st.started_at DESC, st.id DESC
         LIMIT ' . max(1, $limit)
    )->fetchAll();

    foreach ($rows as &$row) {
        $row['status'] = $row['stock_movement_id'] !== null ? 'completed' : ($row['cancelled_at'] !== null ? 'cancelled' : 'in_progress');
    }
    unset($row);
    return $rows;
}
