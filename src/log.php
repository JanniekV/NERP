<?php
/**
 * The log: every stock movement, cash withdrawal, rank change and (de)activation, newest first.
 *
 * What you see depends on your rank:
 * - everyone: manual stock movements (see MANUAL_MOVEMENT_TYPES), crafts, rank changes, (de)activations
 * - Senior Doctor and up: also sales and stocktakes
 * - Managing Doctor and up: also cash deposits and withdrawals
 */

declare(strict_types=1);

const LOG_PAGE_SIZE = 50;

/** Log filters: key => label. */
const LOG_FILTERS = [
    ''          => 'Everything',
    'stock'     => 'Stock movements',
    'craft'     => 'Crafts',
    'sale'      => 'Sales',
    'stocktake' => 'Stocktakes',
    'cash'      => 'Cash',
    'users'     => 'Users',
];

/**
 * Movement types this user may see in the log.
 */
function visible_movement_codes(array $user): array
{
    $codes = [...array_keys(MANUAL_MOVEMENT_TYPES), 'craft'];
    if (can('view_sales', $user)) {
        $codes[] = 'sale';
    }
    if (can('view_stocktake_history', $user)) {
        $codes[] = 'stocktake';
    }
    return $codes;
}

/**
 * Filters this user may choose.
 */
function visible_log_filters(array $user): array
{
    $filters = LOG_FILTERS;
    if (!can('view_sales', $user)) {
        unset($filters['sale']);
    }
    if (!can('view_stocktake_history', $user)) {
        unset($filters['stocktake']);
    }
    if (!can('view_cash', $user)) {
        unset($filters['cash']);
    }
    return $filters;
}

/**
 * Read the extra log filters from the query string (doctor, product, date from-to).
 * Dates are whole days in the viewer's time zone (sent along by js/log-filter.js),
 * turned into a UTC range because everything is stored in UTC.
 * Returns ['doctor' => int, 'product' => int, 'from' => 'Y-m-d', 'to' => 'Y-m-d', 'tz' => string,
 *          'from_utc' => ?string, 'to_utc' => ?string].
 */
function log_criteria(array $query): array
{
    $tz = (string) ($query['tz'] ?? '');
    if (!in_array($tz, timezone_identifiers_list(), true)) {
        $tz = 'UTC';
    }
    $zone = new DateTimeZone($tz);
    $utc = new DateTimeZone('UTC');

    $day = function (string $key) use ($query, $zone): ?DateTimeImmutable {
        $raw = (string) ($query[$key] ?? '');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, $zone);
        return ($date && $date->format('Y-m-d') === $raw) ? $date : null;
    };
    $from = $day('from');
    $to = $day('to');
    if ($from && $to && $from > $to) {
        [$from, $to] = [$to, $from];
    }

    return [
        'doctor'   => max(0, (int) ($query['doctor'] ?? 0)),
        'product'  => max(0, (int) ($query['product'] ?? 0)),
        'from'     => $from ? $from->format('Y-m-d') : '',
        'to'       => $to ? $to->format('Y-m-d') : '',
        'tz'       => $tz,
        'from_utc' => $from ? $from->setTimezone($utc)->format('Y-m-d H:i:s') : null,
        // up to (not including) midnight after the "to" day
        'to_utc'   => $to ? $to->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s') : null,
    ];
}

/** True when any of the extra filters is set. */
function log_criteria_active(array $criteria): bool
{
    return $criteria['doctor'] > 0 || $criteria['product'] > 0 || $criteria['from'] !== '' || $criteria['to'] !== '';
}

/** Everyone who can appear in the log (also deactivated accounts), for the Doctor filter. */
function log_doctors(): array
{
    return db()->query('SELECT id, ingame_name, is_active FROM users ORDER BY ingame_name')->fetchAll();
}

/** All products per category, for the Product filter. */
function log_products(): array
{
    return db()->query(
        'SELECT p.id, p.name, c.name AS category_name
         FROM products p JOIN categories c ON c.id = p.category_id
         ORDER BY c.id, p.sort_order IS NULL, p.sort_order, p.name'
    )->fetchAll();
}

/**
 * One page of log entries.
 * Returns ['entries' => [...], 'page' => int, 'pages' => int, 'total' => int, 'has_more' => bool].
 * A page past the end shows the last page.
 * $criteria comes from log_criteria(); a product filter only shows stock movements
 * (sales, crafts, stocktakes, ...) that contain that product.
 */
function log_entries(array $user, string $filter = '', int $page = 1, array $criteria = []): array
{
    $criteria += ['doctor' => 0, 'product' => 0, 'from_utc' => null, 'to_utc' => null];
    $productId = (int) $criteria['product'];

    $filters = visible_log_filters($user);
    if (!array_key_exists($filter, $filters)) {
        $filter = '';
    }

    $codes = visible_movement_codes($user);
    if ($filter === 'stock') {
        $codes = array_values(array_intersect($codes, array_keys(MANUAL_MOVEMENT_TYPES)));
    } elseif (in_array($filter, ['craft', 'sale', 'stocktake'], true)) {
        $codes = [$filter];
    } elseif ($filter !== '') {
        $codes = [];
    }

    $parts = [];
    $params = [];

    if ($codes !== []) {
        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $sql = "SELECT 'movement' AS kind, sm.id AS ref_id, sm.created_at, u.ingame_name AS actor, u.id AS actor_id
                FROM stock_movements sm
                JOIN movement_types mt ON mt.id = sm.movement_type_id
                JOIN users u ON u.id = sm.user_id
                WHERE mt.code IN ($placeholders)";
        array_push($params, ...$codes);
        if ($productId > 0) {
            $sql .= ' AND EXISTS (SELECT 1 FROM stock_movement_items smi
                                  WHERE smi.stock_movement_id = sm.id AND smi.product_id = ?)';
            $params[] = $productId;
        }
        $parts[] = $sql;
    }
    // Cash and user changes have no products, so they are left out when filtering on a product.
    if ($productId === 0 && ($filter === '' || $filter === 'cash') && can('view_cash', $user)) {
        $parts[] = "SELECT 'withdrawal' AS kind, cw.id AS ref_id, cw.created_at, u.ingame_name AS actor, u.id AS actor_id
                    FROM cash_withdrawals cw JOIN users u ON u.id = cw.user_id";
        $parts[] = "SELECT 'deposit' AS kind, cd.id AS ref_id, cd.created_at, u.ingame_name AS actor, u.id AS actor_id
                    FROM cash_deposits cd JOIN users u ON u.id = cd.user_id";
    }
    if ($productId === 0 && ($filter === '' || $filter === 'users')) {
        $parts[] = "SELECT 'rank_change' AS kind, urc.id AS ref_id, urc.created_at, u.ingame_name AS actor, u.id AS actor_id
                    FROM user_rank_changes urc JOIN users u ON u.id = urc.changed_by";
        $parts[] = "SELECT 'status_change' AS kind, usc.id AS ref_id, usc.created_at, u.ingame_name AS actor, u.id AS actor_id
                    FROM user_status_changes usc JOIN users u ON u.id = usc.changed_by";
        $parts[] = "SELECT 'account_change' AS kind, uac.id AS ref_id, uac.created_at, u.ingame_name AS actor, u.id AS actor_id
                    FROM user_account_changes uac JOIN users u ON u.id = uac.changed_by";
    }

    if ($parts === []) {
        return ['entries' => [], 'page' => 1, 'pages' => 1, 'total' => 0, 'has_more' => false];
    }

    $where = [];
    if ((int) $criteria['doctor'] > 0) {
        $where[] = 'actor_id = ?';
        $params[] = (int) $criteria['doctor'];
    }
    if ($criteria['from_utc'] !== null) {
        $where[] = 'created_at >= ?';
        $params[] = $criteria['from_utc'];
    }
    if ($criteria['to_utc'] !== null) {
        $where[] = 'created_at < ?';
        $params[] = $criteria['to_utc'];
    }

    $from = ' FROM (' . implode(' UNION ALL ', $parts) . ') AS log'
          . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where));

    // Count first, so we know how many pages there are.
    $stmt = db()->prepare('SELECT COUNT(*)' . $from);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    $pages = max(1, (int) ceil($total / LOG_PAGE_SIZE));
    $page = min(max(1, $page), $pages);

    $stmt = db()->prepare('SELECT *' . $from . '
        ORDER BY created_at DESC, ref_id DESC
        LIMIT ' . LOG_PAGE_SIZE . ' OFFSET ' . (($page - 1) * LOG_PAGE_SIZE));
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    return [
        'entries'  => add_log_details($rows),
        'page'     => $page,
        'pages'    => $pages,
        'total'    => $total,
        'has_more' => $page < $pages,
    ];
}

/**
 * Page numbers to show in the pager, webshop style: always the first and last page,
 * plus 2 pages around the current one. null = a gap (shown as "…").
 * Example for page 7 of 20: [1, null, 5, 6, 7, 8, 9, null, 20]
 */
function pager_pages(int $page, int $pages, int $around = 2): array
{
    $list = [];
    $previous = 0;
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === 1 || $i === $pages || abs($i - $page) <= $around) {
            if ($previous > 0 && $i - $previous === 2) {
                $list[] = $previous + 1;   // a gap of one page: just show that page
            } elseif ($previous > 0 && $i - $previous > 2) {
                $list[] = null;
            }
            $list[] = $i;
            $previous = $i;
        }
    }
    return $list;
}

/**
 * Fill in the details of each entry with one query per kind.
 */
function add_log_details(array $rows): array
{
    $idsByKind = [];
    foreach ($rows as $row) {
        $idsByKind[$row['kind']][] = (int) $row['ref_id'];
    }

    $details = [];

    if (!empty($idsByKind['movement'])) {
        $ids = $idsByKind['movement'];
        $in = implode(',', array_fill(0, count($ids), '?'));

        $stmt = db()->prepare(
            "SELECT sm.id, sm.note, mt.code, c.name AS civilian_name, c.id AS civilian_id,
                    cr.craft_count, cr.recipe_product_id, stt.id AS stocktake_id, stt.comment AS stocktake_comment
             FROM stock_movements sm
             JOIN movement_types mt ON mt.id = sm.movement_type_id
             LEFT JOIN crafts cr ON cr.stock_movement_id = sm.id
             LEFT JOIN stocktakes stt ON stt.stock_movement_id = sm.id
             LEFT JOIN sales s ON s.stock_movement_id = sm.id
             LEFT JOIN civilians c ON c.id = s.civilian_id
             WHERE sm.id IN ($in)"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $m) {
            $details['movement'][(int) $m['id']] = $m + ['items' => []];
        }

        $stmt = db()->prepare(
            "SELECT smi.stock_movement_id, smi.product_id, p.name, smi.quantity, smi.unit_price
             FROM stock_movement_items smi
             JOIN products p ON p.id = smi.product_id
             WHERE smi.stock_movement_id IN ($in)
             ORDER BY smi.quantity > 0, p.name"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $item) {
            $details['movement'][(int) $item['stock_movement_id']]['items'][] = $item;
        }
    }

    if (!empty($idsByKind['withdrawal'])) {
        $ids = $idsByKind['withdrawal'];
        $stmt = db()->prepare('SELECT id, amount, reason FROM cash_withdrawals WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $w) {
            $details['withdrawal'][(int) $w['id']] = $w;
        }
    }

    if (!empty($idsByKind['deposit'])) {
        $ids = $idsByKind['deposit'];
        $stmt = db()->prepare('SELECT id, amount, reason FROM cash_deposits WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $d) {
            $details['deposit'][(int) $d['id']] = $d;
        }
    }

    if (!empty($idsByKind['rank_change'])) {
        $ids = $idsByKind['rank_change'];
        $stmt = db()->prepare(
            'SELECT urc.id, u.ingame_name AS target, o.name AS old_rank, n.name AS new_rank, n.level > o.level AS promoted
             FROM user_rank_changes urc
             JOIN users u ON u.id = urc.user_id
             JOIN ranks o ON o.id = urc.old_rank_id
             JOIN ranks n ON n.id = urc.new_rank_id
             WHERE urc.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $r) {
            $details['rank_change'][(int) $r['id']] = $r;
        }
    }

    if (!empty($idsByKind['status_change'])) {
        $ids = $idsByKind['status_change'];
        $stmt = db()->prepare(
            'SELECT usc.id, u.ingame_name AS target, usc.is_active
             FROM user_status_changes usc JOIN users u ON u.id = usc.user_id
             WHERE usc.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $s) {
            $details['status_change'][(int) $s['id']] = $s;
        }
    }

    if (!empty($idsByKind['account_change'])) {
        $ids = $idsByKind['account_change'];
        $stmt = db()->prepare(
            'SELECT uac.id, uac.change_type, uac.old_name, uac.new_name, u.ingame_name AS target
             FROM user_account_changes uac JOIN users u ON u.id = uac.user_id
             WHERE uac.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $a) {
            $details['account_change'][(int) $a['id']] = $a;
        }
    }

    foreach ($rows as &$row) {
        $row['detail'] = $details[$row['kind']][(int) $row['ref_id']] ?? null;
    }
    unset($row);

    return array_values(array_filter($rows, fn (array $r): bool => $r['detail'] !== null));
}

/**
 * Label and short summary for one entry: ['type' => ..., 'tone' => ..., 'summary' => ...].
 */
function describe_log_entry(array $entry): array
{
    $d = $entry['detail'];

    switch ($entry['kind']) {
        case 'deposit':
            return ['type' => 'Cash deposit', 'tone' => 'success', 'summary' => '+' . money($d['amount']) . ' · ' . $d['reason']];

        case 'withdrawal':
            return ['type' => 'Cash withdrawal', 'tone' => 'danger', 'summary' => '−' . money($d['amount']) . ' · ' . $d['reason']];

        case 'rank_change':
            return [
                'type'    => (int) $d['promoted'] ? 'Promotion' : 'Demotion',
                'tone'    => 'brand',
                'summary' => $d['target'] . ': ' . $d['old_rank'] . ' → ' . $d['new_rank'],
            ];

        case 'account_change':
            return $d['change_type'] === 'rename'
                ? ['type' => 'Renamed', 'tone' => 'brand', 'summary' => $d['old_name'] . ' → ' . $d['new_name']]
                : ['type' => 'Password reset', 'tone' => 'warning', 'summary' => $d['target']];

        case 'status_change':
            return [
                'type'    => (int) $d['is_active'] ? 'Reactivated' : 'Deactivated',
                'tone'    => (int) $d['is_active'] ? 'success' : 'danger',
                'summary' => $d['target'],
            ];
    }

    // Stock movements
    $items = $d['items'];
    $count = count($items);
    $label = MANUAL_MOVEMENT_TYPES[$d['code']]['label'] ?? match ($d['code']) {
        'sale'      => 'Sale',
        'craft'     => 'Craft',
        'stocktake' => 'Stocktake',
        default     => ucfirst($d['code']),
    };

    if ($d['code'] === 'stocktake') {
        $summary = ($count === 0 ? 'No differences' : $count . ' difference' . ($count === 1 ? '' : 's'))
            . ($d['stocktake_comment'] !== null ? ' · ' . $d['stocktake_comment'] : '');
    } elseif ($d['code'] === 'craft') {
        $made = array_values(array_filter($items, fn ($i) => (int) $i['product_id'] === (int) $d['recipe_product_id']))[0] ?? null;
        $summary = $made
            ? '+' . (int) $made['quantity'] . ' ' . $made['name'] . ' (' . (int) $d['craft_count'] . ' craft' . ((int) $d['craft_count'] === 1 ? '' : 's') . ')'
            : $count . ' products';
    } elseif ($d['code'] === 'sale') {
        $total = array_sum(array_map(fn ($i) => -(int) $i['quantity'] * (float) $i['unit_price'], $items));
        $summary = money($total) . ' to ' . $d['civilian_name'];
    } elseif ($count === 1) {
        $q = (int) $items[0]['quantity'];
        $summary = ($q > 0 ? '+' : '−') . abs($q) . ' ' . $items[0]['name'];
    } else {
        $summary = $count . ' products';
    }
    if ($d['note'] !== null) {
        $summary .= ' · ' . $d['note'];
    }

    // Out of stock (sale, treatment, resupply ...) = amber, into stock = green, craft/stocktake = brass.
    $tone = match (true) {
        $d['code'] === 'sale' => 'warning',
        in_array($d['code'], ['craft', 'stocktake'], true) => 'brand',
        (MANUAL_MOVEMENT_TYPES[$d['code']]['direction'] ?? 1) < 0 => 'warning',
        default => 'success',
    };

    return ['type' => $label, 'tone' => $tone, 'summary' => $summary];
}
