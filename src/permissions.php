<?php
/**
 * Ranks and permissions.
 *
 * Every rank has a level (1 = Doctor ... 6 = Medical Chief).
 * A higher rank may always do everything a lower rank may do,
 * so each permission only needs the LOWEST level that has it.
 */

declare(strict_types=1);

const RANK_DOCTOR           = 1;
const RANK_SENIOR_DOCTOR    = 2;
const RANK_MANAGING_DOCTOR  = 3;
const RANK_CHIEF_OF_STAFF   = 4;
const RANK_MEDICAL_DIRECTOR = 5;
const RANK_MEDICAL_CHIEF    = 6;

const PERMISSIONS = [
    // Doctor and up
    'view_stock'             => RANK_DOCTOR,
    'log_stock_movement'     => RANK_DOCTOR,

    // Senior Doctor and up
    'create_users'           => RANK_SENIOR_DOCTOR,
    'create_civilians'       => RANK_SENIOR_DOCTOR,
    'make_sales'             => RANK_SENIOR_DOCTOR,
    'view_sales'             => RANK_SENIOR_DOCTOR,
    'craft'                  => RANK_SENIOR_DOCTOR,
    'stocktake'              => RANK_SENIOR_DOCTOR,
    'view_stocktake_history' => RANK_SENIOR_DOCTOR,

    // Managing Doctor and up
    'manage_users'           => RANK_MANAGING_DOCTOR, // change rank
    'edit_users'             => RANK_MANAGING_DOCTOR, // rename, reset password
    'edit_civilians'         => RANK_MANAGING_DOCTOR,
    'set_min_stock'          => RANK_MANAGING_DOCTOR,
    'view_log'               => RANK_MANAGING_DOCTOR, // the full Log page
    'view_cash'              => RANK_MANAGING_DOCTOR, // the Ledger
    'withdraw_cash'          => RANK_MANAGING_DOCTOR,
    'deposit_cash'           => RANK_MANAGING_DOCTOR,
    'view_crafting_history'  => RANK_MANAGING_DOCTOR,

    // Medical Director and up
    'set_prices'             => RANK_MEDICAL_DIRECTOR,
    'deactivate_users'       => RANK_MEDICAL_DIRECTOR, // (re)activate accounts below you
    'deactivate_civilians'   => RANK_MEDICAL_DIRECTOR, // (re)activate civilians
];

/**
 * Can this user do this? Leave $user out to check the logged-in user.
 */
function can(string $permission, ?array $user = null): bool
{
    $user ??= current_user();

    if ($user === null) {
        return false;
    }

    if (!array_key_exists($permission, PERMISSIONS)) {
        throw new InvalidArgumentException('Unknown permission: ' . $permission);
    }

    return (int) $user['rank_level'] >= PERMISSIONS[$permission];
}

/**
 * May $actor change the rank or status of someone at $targetLevel,
 * and give them $newLevel? Only people below you, only to ranks below you.
 */
function can_manage_rank(array $actor, int $targetLevel, ?int $newLevel = null): bool
{
    $actorLevel = (int) $actor['rank_level'];

    if (!can('manage_users', $actor) || $targetLevel >= $actorLevel) {
        return false;
    }

    return $newLevel === null || $newLevel < $actorLevel;
}

/**
 * May $actor rename or reset the password of someone at $targetLevel?
 * Managing Doctor and up, and only people below you.
 */
function can_edit_user(array $actor, int $targetLevel): bool
{
    return can('edit_users', $actor) && $targetLevel < (int) $actor['rank_level'];
}

/**
 * May $actor (de)activate the account of someone at $targetLevel?
 * Medical Director and up, and only people below you.
 */
function can_deactivate_user(array $actor, int $targetLevel): bool
{
    return can('deactivate_users', $actor) && $targetLevel < (int) $actor['rank_level'];
}

/**
 * Some products may only be crafted and sold from a certain rank (products.min_rank_id).
 * $product needs the keys min_rank_level and min_rank_name (NULL when everyone may).
 */
function product_allowed_for(array $product, array $user): bool
{
    return $product['min_rank_level'] === null || (int) $user['rank_level'] >= (int) $product['min_rank_level'];
}

function product_rank_message(array $product): string
{
    return 'Only from ' . $product['min_rank_name'] . ' and up.';
}

/**
 * Stop the page with a 403 if the logged-in user lacks the permission.
 */
function require_permission(string $permission): array
{
    $user = require_login();

    if (!can($permission, $user)) {
        http_response_code(403);
        view('header', ['pageTitle' => 'No access', 'user' => $user]);
        view('forbidden');
        view('footer');
        exit;
    }

    return $user;
}
