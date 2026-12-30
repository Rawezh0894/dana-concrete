<?php
require_once __DIR__ . '/../config/env_loader.php';
require_once __DIR__ . '/../config/timezone_config.php';

$host = env('DB_HOST', 'localhost');
$db = env('DB_NAME', 'dana_concrete_db');
$user = env('DB_USER', 'dana_user');
$pass = env('DB_PASS', '');
$pdo = new PDO(
    "mysql:host=$host;dbname=$db;charset=utf8mb4",
    $user,
    $pass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$usdRate = 139250;
try {
    $rateStmt = $pdo->query("SELECT value FROM settings WHERE name = 'usd_iqd_rate' LIMIT 1");
    $rateRow = $rateStmt->fetch();
    if ($rateRow && is_numeric($rateRow['value'])) {
        $usdRate = (float)$rateRow['value'];
    }
} catch (Exception $e) {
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
$count = 0;
$withDebt = 0;
$sample = [];
while ($row = $stmt->fetch()) {
    $count++;
    $total = round(
        (float)$row['opening_debt_usd']
        + (float)$row['remaining_usd']
        + (($iqdToUsdRate > 0)
            ? (((float)$row['opening_debt_iqd'] + (float)$row['remaining_iqd']) / $iqdToUsdRate)
            : 0),
        2
    );
    if ($total > 0) {
        $withDebt++;
    }
    if (count($sample) < 5) {
        $sample[] = [
            'name' => $row['name'],
            'mobile1' => $row['mobile1'],
            'mobile2' => $row['mobile2'],
            'remaining' => $total,
        ];
    }
}

echo json_encode([
    'count' => $count,
    'with_debt' => $withDebt,
    'usd_rate' => $usdRate,
    'sample' => $sample,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
