<?php
/**
 * Saves the stocktake counts typed so far (called by js/stocktake.js while you type).
 * Answers with JSON: {"ok": true} or {"ok": false, "error": "..."}.
 */
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('stocktake');
header('Content-Type: application/json');

if (!is_post()) {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Use POST.']);
    exit;
}
verify_csrf();

try {
    save_stocktake_draft($user, (int) ($_POST['stocktake_id'] ?? 0), array_map('strval', (array) ($_POST['counts'] ?? [])));
    echo json_encode(['ok' => true]);
} catch (ValidationError $e) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
