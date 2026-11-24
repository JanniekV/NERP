<?php
/**
 * Cash. The balance is never stored: it is all sales plus deposits minus withdrawals (view cash_balance).
 * Senior Doctor+ can see it, Managing Doctor+ can put money in and take money out.
 */

declare(strict_types=1);

const MAX_REASON_LENGTH = 255;

function cash_balance(): float
{
    return (float) db()->query('SELECT balance FROM cash_balance')->fetchColumn();
}

function cash_totals(): array
{
    return [
        'income'    => (float) db()->query('SELECT COALESCE(SUM(total), 0) FROM sale_totals')->fetchColumn(),
        'deposited' => (float) db()->query('SELECT COALESCE(SUM(amount), 0) FROM cash_deposits')->fetchColumn(),
        'withdrawn' => (float) db()->query('SELECT COALESCE(SUM(amount), 0) FROM cash_withdrawals')->fetchColumn(),
    ];
}

/**
 * Parse an amount like "12.50", "$1,200" or "40" into "12.50". Throws when invalid.
 */
function parse_amount(string $raw): string
{
    $raw = str_replace(['$', ',', ' '], '', trim($raw));
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw) || (float) $raw <= 0) {
        throw new ValidationError('Enter an amount like 25.00 (more than zero).');
    }
    return number_format((float) $raw, 2, '.', '');
}

function clean_reason(string $reason): string
{
    $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
    if (mb_strlen($reason) < 3) {
        throw new ValidationError('Write down what the money is for.');
    }
    if (mb_strlen($reason) > MAX_REASON_LENGTH) {
        throw new ValidationError('The reason can be at most ' . MAX_REASON_LENGTH . ' characters.');
    }
    return $reason;
}

/**
 * Put money into the cash ('in') or take it out ('out'). Returns the amount as "12.50".
 */
function log_cash_movement(array $actor, string $direction, string $rawAmount, string $reason): string
{
    if ($direction === 'in') {
        if (!can('deposit_cash', $actor)) {
            throw new ValidationError('Your rank cannot put money into the cash.');
        }
    } elseif ($direction === 'out') {
        if (!can('withdraw_cash', $actor)) {
            throw new ValidationError('Your rank cannot take money out of the cash.');
        }
    } else {
        throw new ValidationError('Choose Put in or Take out.');
    }

    $amount = parse_amount($rawAmount);
    $reason = clean_reason($reason);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($direction === 'out') {
            $balance = cash_balance();
            if ((float) $amount > $balance + 0.001) {
                throw new ValidationError('There is only ' . money($balance) . ' in the cash.');
            }
        }
        $table = $direction === 'in' ? 'cash_deposits' : 'cash_withdrawals'; // fixed names, never from the form
        $pdo->prepare("INSERT INTO $table (user_id, amount, reason) VALUES (?, ?, ?)")
            ->execute([$actor['id'], $amount, $reason]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $amount;
}

/**
 * Money in (sales, deposits) and out (withdrawals), newest first.
 */
function cash_history(int $limit = 50): array
{
    return db()->query(
        'SELECT * FROM (
            SELECT \'sale\' AS kind, s.stock_movement_id AS id, sm.created_at, st.total AS amount,
                   c.name AS detail, c.id AS civilian_id, u.ingame_name AS user_name
            FROM sales s
            JOIN sale_totals st ON st.stock_movement_id = s.stock_movement_id
            JOIN stock_movements sm ON sm.id = s.stock_movement_id
            JOIN civilians c ON c.id = s.civilian_id
            JOIN users u ON u.id = sm.user_id
            UNION ALL
            SELECT \'deposit\', cd.id, cd.created_at, cd.amount, cd.reason, NULL, u.ingame_name
            FROM cash_deposits cd
            JOIN users u ON u.id = cd.user_id
            UNION ALL
            SELECT \'withdrawal\', cw.id, cw.created_at, -cw.amount, cw.reason, NULL, u.ingame_name
            FROM cash_withdrawals cw
            JOIN users u ON u.id = cw.user_id
         ) AS history
         ORDER BY created_at DESC, id DESC
         LIMIT ' . max(1, $limit)
    )->fetchAll();
}
