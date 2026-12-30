<?php
session_start();

require_once '../../config/db_conected.php';
require_once '../../config/permissions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!hasPermission('view_customer')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission denied'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $usdRate = 139250;

    try {
        $rateStmt = $pdo->query("SELECT value FROM settings WHERE name = 'usd_iqd_rate' LIMIT 1");
        $rateRow = $rateStmt->fetch(PDO::FETCH_ASSOC);
        if ($rateRow && is_numeric($rateRow['value'])) {
            $usdRate = (float)$rateRow['value'];
        }
    } catch (Exception $e) {
        error_log('Failed to read usd_iqd_rate setting: ' . $e->getMessage());
    }

    $iqdToUsdRate = ($usdRate > 0) ? ($usdRate / 100) : 0;

    $query = "
        SELECT
            c.id,
            c.name,
            c.mobile1,
            c.mobile2,
            IFNULL(c.opening_debt_usd, 0) AS opening_debt_usd,
            IFNULL(c.opening_debt_iqd, 0) AS opening_debt_iqd,
            COALESCE(SUM(CASE
                WHEN s.payment_type = 'قەرز'
                    AND (s.amount_paid_iq IS NULL OR s.amount_paid_iq = 0)
                THEN s.remaining_amount
                ELSE 0
            END), 0) AS remaining_usd,
            COALESCE(SUM(CASE
                WHEN s.payment_type = 'قەرز' AND s.amount_paid_iq > 0
                THEN s.remaining_amount
                ELSE 0
            END), 0) AS remaining_iqd
        FROM customers c
        LEFT JOIN sales s ON c.id = s.customer_id
        GROUP BY c.id, c.name, c.mobile1, c.mobile2, c.opening_debt_usd, c.opening_debt_iqd
        ORDER BY c.name ASC
    ";

    $stmt = $pdo->query($query);
    $rows = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $openingDebtUsd = (float)($row['opening_debt_usd'] ?? 0);
        $openingDebtIqd = (float)($row['opening_debt_iqd'] ?? 0);
        $remainingUsd = (float)($row['remaining_usd'] ?? 0);
        $remainingIqd = (float)($row['remaining_iqd'] ?? 0);
        $iqdAsUsd = ($iqdToUsdRate > 0)
            ? (($openingDebtIqd + $remainingIqd) / $iqdToUsdRate)
            : 0;

        $rows[] = [
            'name' => (string)($row['name'] ?? ''),
            'mobile1' => (string)($row['mobile1'] ?? ''),
            'mobile2' => (string)($row['mobile2'] ?? ''),
            'remaining_amount' => round($openingDebtUsd + $remainingUsd + $iqdAsUsd, 2),
        ];
    }

    echo json_encode([
        'success' => true,
        'exported_at' => date('Y-m-d H:i'),
        'data' => $rows,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log('Customer Excel export failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'هەڵە ڕوویدا لە دروستکردنی فایلەکە',
    ], JSON_UNESCAPED_UNICODE);
}
exit;
