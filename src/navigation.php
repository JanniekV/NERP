<?php
/**
 * The main navigation. A link only shows when the user has the permission
 * AND the page exists, so pages appear in the menu as they are built.
 * New sale is not in the menu on purpose: a sale always starts from a civilian's page.
 * Stocktake is not in the menu either: it starts from the Stock page.
 */

declare(strict_types=1);

const NAV_ITEMS = [
    ['file' => 'dashboard.php',      'label' => 'Dashboard',      'permission' => null],
    ['file' => 'stock.php',          'label' => 'Stock',          'permission' => 'view_stock', 'also' => ['stocktake.php', 'stocktake-history.php']],
    ['file' => 'stock-movement.php', 'label' => 'Stock movement', 'permission' => 'log_stock_movement'],
    ['file' => 'sales.php',          'label' => 'Sales',          'permission' => 'view_sales'],
    ['file' => 'civilians.php',      'label' => 'Civilians',      'permission' => 'create_civilians', 'also' => ['civilian.php', 'new-sale.php']],
    ['file' => 'crafting.php',       'label' => 'Crafting',       'permission' => 'craft', 'also' => ['crafting-history.php']],
    ['file' => 'cash.php',           'label' => 'Ledger',           'permission' => 'view_cash'],
    ['file' => 'log.php',            'label' => 'Log',            'permission' => 'view_log'],
    ['file' => 'users.php',          'label' => 'Users',          'permission' => 'create_users', 'also' => ['user.php']],
    ['file' => 'products.php',       'label' => 'Products',       'permission' => 'set_min_stock'],
];

function nav_items(array $user): array
{
    return array_values(array_filter(
        NAV_ITEMS,
        fn (array $item): bool => ($item['permission'] === null || can($item['permission'], $user))
            && is_file(PUBLIC_PATH . '/' . $item['file'])
    ));
}

/**
 * Is this menu item the current page (or one of the pages that belong to it)?
 */
function nav_is_active(array $item, string $current): bool
{
    return $item['file'] === $current || in_array($current, $item['also'] ?? [], true);
}

/**
 * The file name of the page being shown, e.g. "dashboard.php".
 */
function current_page(): string
{
    return basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
}
