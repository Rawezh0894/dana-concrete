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
    $creditPaymentType = 'قەرز';

    $customersStmt = $pdo->query("
        SELECT
            id,
            name,
            mobile1,
            mobile2,
            IFNULL(opening_debt_usd, 0) AS opening_debt_usd,
            IFNULL(opening_debt_iqd, 0) AS opening_debt_iqd
        FROM customers
        ORDER BY name ASC
    ");
    $customers = $customersStmt->fetchAll(PDO::FETCH_ASSOC);

    $salesStmt = $pdo->prepare("
        SELECT
            customer_id,
            COALESCE(SUM(remaining_amount), 0) AS sales_remaining_usd
        FROM sales
        WHERE payment_type = ?
          AND remaining_amount > 0
        GROUP BY customer_id
    ");
    $salesStmt->execute([$creditPaymentType]);

    $salesRemainingByCustomer = [];
    while ($saleRow = $salesStmt->fetch(PDO::FETCH_ASSOC)) {
        $salesRemainingByCustomer[(int)$saleRow['customer_id']] = (float)$saleRow['sales_remaining_usd'];
    }

    $rows = [];
    foreach ($customers as $customer) {
        $customerId = (int)$customer['id'];
        $openingDebtUsd = (float)($customer['opening_debt_usd'] ?? 0);
        $openingDebtIqd = (float)($customer['opening_debt_iqd'] ?? 0);
        $salesRemainingUsd = $salesRemainingByCustomer[$customerId] ?? 0;
        $openingDebtIqdUsd = ($iqdToUsdRate > 0) ? ($openingDebtIqd / $iqdToUsdRate) : 0;
        $totalDebt = round($openingDebtUsd + $openingDebtIqdUsd + $salesRemainingUsd, 2);

        $rows[] = [
            'name' => (string)($customer['name'] ?? ''),
            'mobile1' => (string)($customer['mobile1'] ?? ''),
            'mobile2' => (string)($customer['mobile2'] ?? ''),
            'total_debt' => $totalDebt,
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
