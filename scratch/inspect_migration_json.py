# -*- coding: utf-8 -*-
import json
import re
from pathlib import Path

sql_path = Path(r"c:\xampp\htdocs\dana-concrete\backups\backup_customers_sales_2026-10-19.sql\backup_customers_sales_2026-10-19.sql")
json_path = Path(r"c:\xampp\htdocs\dana-concrete\dana_concrete_backup_migration.json")

sql = sql_path.read_text(encoding="utf-8", errors="replace")
# Parse first few sales tuples with a simple splitter that respects quotes
idx = sql.find("INSERT INTO `sales` VALUES")
assert idx >= 0, "sales insert not found"
part = sql[idx + len("INSERT INTO `sales` VALUES ") :]
end = part.find(";\n")
if end < 0:
    end = part.find(";")
part = part[:end]

# Take first 3 row groups by finding ),( at top level
rows = []
buf = []
depth = 0
in_str = False
escape = False
i = 0
current = ""
while i < len(part) and len(rows) < 5:
    ch = part[i]
    if in_str:
        current += ch
        if escape:
            escape = False
        elif ch == "\\":
            escape = True
        elif ch == "'":
            in_str = False
        i += 1
        continue
    if ch == "'":
        in_str = True
        current += ch
        i += 1
        continue
    if ch == "(":
        depth += 1
        if depth == 1:
            current = ""
            i += 1
            continue
        current += ch
        i += 1
        continue
    if ch == ")":
        depth -= 1
        if depth == 0:
            rows.append(current)
            current = ""
            i += 1
            continue
        current += ch
        i += 1
        continue
    current += ch
    i += 1

cols = [
    "id",
    "customer_id",
    "recipient",
    "location",
    "quantity",
    "price_per_unit",
    "total_price",
    "payment_type",
    "amount_paid_usd",
    "amount_paid_iq",
    "dolar_rate",
    "remaining_amount",
    "invoice_number",
    "order_date",
    "notes",
    "formula_id",
    "discount",
    "change_back_usd",
    "change_back_iq",
]


def split_vals(s: str):
    vals = []
    cur = ""
    in_s = False
    esc = False
    for ch in s:
        if in_s:
            cur += ch
            if esc:
                esc = False
            elif ch == "\\":
                esc = True
            elif ch == "'":
                in_s = False
            continue
        if ch == "'":
            in_s = True
            cur += ch
            continue
        if ch == ",":
            vals.append(cur.strip())
            cur = ""
            continue
        cur += ch
    if cur.strip() != "" or s.endswith(","):
        vals.append(cur.strip())
    return vals


out = Path(r"c:\xampp\htdocs\dana-concrete\scratch\inspect_out.txt")
lines = []
lines.append("=== SQL first sales ===")
for r in rows:
    vals = split_vals(r)
    lines.append(json.dumps({c: vals[i] if i < len(vals) else None for i, c in enumerate(cols)}, ensure_ascii=False))
    lines.append(f"n_vals={len(vals)}")
    lines.append("---")

data = json.loads(json_path.read_text(encoding="utf-8"))
lines.append(f"customers {len(data['customers'])}")
lines.append(f"sales {len(data['sales'])}")
lines.append("=== JSON first sale ===")
lines.append(json.dumps(data["sales"][0], ensure_ascii=False, indent=2))
lines.append("=== JSON second sale ===")
lines.append(json.dumps(data["sales"][1], ensure_ascii=False, indent=2))
lines.append("keys: " + ", ".join(data["sales"][0].keys()))
# Find SQL row with same id as json first sale id if different numbering
# Also dump a few customer samples
lines.append("=== JSON customer sample ===")
lines.append(json.dumps(data["customers"][0], ensure_ascii=False, indent=2))
lines.append(json.dumps(data["customers"][1], ensure_ascii=False, indent=2))
out.write_text("\n".join(lines), encoding="utf-8")
print("wrote", out)
