#!/bin/bash
set -euo pipefail

DB_NAME="dana_concrete_db"
DB_USER="dana_user"
DB_PASS='Rawezh.Jaza@0894'
OUT_DIR="/var/www/dana-concrete/backups"
STAMP=$(date +%Y-%m-%d_%H-%M-%S)
OUT_FILE="${OUT_DIR}/backup_customers_sales_${STAMP}.sql"

echo "=== Tables ==="
mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" -e "SHOW TABLES LIKE '%customer%';"
mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" -e "SHOW TABLES LIKE '%sale%';"

echo "=== Counts ==="
mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" -e "
SELECT 'customers' AS table_name, COUNT(*) AS rows_count FROM customers
UNION ALL
SELECT 'sales', COUNT(*) FROM sales;
"

echo "=== Dumping customers + sales ==="
mysqldump -u "$DB_USER" -p"$DB_PASS" \
  --single-transaction \
  --routines=false \
  --triggers \
  --default-character-set=utf8mb4 \
  "$DB_NAME" customers sales > "$OUT_FILE"

gzip -f "$OUT_FILE"
echo "CREATED=${OUT_FILE}.gz"
ls -lh "${OUT_FILE}.gz"