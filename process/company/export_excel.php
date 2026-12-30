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

if (!hasPermission('view_company')) {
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

    try {
        $latestRate = $pdo->query("
            SELECT exchange_rate
            FROM purchases
            WHERE exchange_rate > 0
            ORDER BY date DESC, id DESC
            LIMIT 1
        ")->fetchColumn();
        if ($latestRate && is_numeric($latestRate) && (float)$latestRate > 0) {
            $usdRate = (float)$latestRate;
        }
    } catch (Exception $e) {
        error_log('Failed to read latest purchase exchange rate: ' . $e->getMessage());
    }

    $iqdToUsdRate = ($usdRate > 0) ? ($usdRate / 100) : 0;
    $creditPaymentType = 'قەرز';

    $companiesStmt = $pdo->query("
        SELECT
            id,
            name,
            currency_type,
            IFNULL(opening_debt_usd, 0) AS opening_debt_usd,
            IFNULL(opening_debt_iqd, 0) AS opening_debt_iqd
        FROM company
        ORDER BY name ASC
    ");
    $companies = $companiesStmt->fetchAll(PDO::FETCH_ASSOC);

    $purchasesStmt = $pdo->prepare("
        SELECT
            company_id,
            COALESCE(SUM(remaining_usd), 0) AS remaining_usd,
            COALESCE(SUM(
                CASE
                    WHEN IFNULL(remaining_iqd, 0) > 0 AND IFNULL(exchange_rate, 0) > 0
                        THEN remaining_iqd / (exchange_rate / 100)
                    WHEN IFNULL(remaining_iqd, 0) > 0 AND ? > 0
                        THEN remaining_iqd / ?
                    ELSE 0
                END
            ), 0) AS remaining_iqd_converted
        FROM purchases
        WHERE payment_type = ?
        GROUP BY company_id
    ");
    $purchasesStmt->execute([$iqdToUsdRate, $iqdToUsdRate, $creditPaymentType]);

    $purchasesByCompany = [];
    while ($purchaseRow = $purchasesStmt->fetch(PDO::FETCH_ASSOC)) {
        $purchasesByCompany[(int)$purchaseRow['company_id']] = [
            'remaining_usd' => (float)$purchaseRow['remaining_usd'],
            'remaining_iqd_converted' => (float)$purchaseRow['remaining_iqd_converted'],
        ];
    }

    $adjustmentsByCompany = [];
    try {
        $adjustmentsStmt = $pdo->query("
            SELECT
                company_id,
                COALESCE(SUM(amount_usd), 0) AS total_adj_usd,
                COALESCE(SUM(amount_iqd), 0) AS total_adj_iqd
            FROM company_adjustments
            GROUP BY company_id
        ");
        while ($adjustmentRow = $adjustmentsStmt->fetch(PDO::FETCH_ASSOC)) {
            $adjustmentsByCompany[(int)$adjustmentRow['company_id']] = [
                'total_adj_usd' => (float)$adjustmentRow['total_adj_usd'],
                'total_adj_iqd' => (float)$adjustmentRow['total_adj_iqd'],
            ];
        }
    } catch (Exception $e) {
        error_log('Company adjustments skipped during Excel export: ' . $e->getMessage());
    }

    $rows = [];
    foreach ($companies as $company) {
        $companyId = (int)$company['id'];
        $openingDebtUsd = (float)($company['opening_debt_usd'] ?? 0);
        $openingDebtIqd = (float)($company['opening_debt_iqd'] ?? 0);
        $purchaseDebt = $purchasesByCompany[$companyId] ?? [
            'remaining_usd' => 0,
            'remaining_iqd_converted' => 0,
        ];
        $adjustmentDebt = $adjustmentsByCompany[$companyId] ?? [
            'total_adj_usd' => 0,
            'total_adj_iqd' => 0,
        ];

        $openingAndAdjIqd = $openingDebtIqd + $adjustmentDebt['total_adj_iqd'];
        $iqdAsUsd = ($iqdToUsdRate > 0) ? ($openingAndAdjIqd / $iqdToUsdRate) : 0;
        $totalDebt = round(
            $openingDebtUsd
            + $adjustmentDebt['total_adj_usd']
            + $purchaseDebt['remaining_usd']
            + $purchaseDebt['remaining_iqd_converted']
            + $iqdAsUsd,
            2
        );

        $rows[] = [
            'name' => (string)($company['name'] ?? ''),
            'currency_type' => (string)($company['currency_type'] ?? ''),
            'total_debt' => $totalDebt,
        ];
    }

    echo json_encode([
        'success' => true,
        'exported_at' => date('Y-m-d H:i'),
        'data' => $rows,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log('Company Excel export failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'هەڵە ڕوویدا لە دروستکردنی فایلەکە',
    ], JSON_UNESCAPED_UNICODE);
}
exit;
