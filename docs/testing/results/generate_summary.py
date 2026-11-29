#!/usr/bin/env python3
"""Generate SUMMARY.md from the canonical status ledger and bug findings.

This script never executes application tests and never writes to a database.
It only reads/writes documentation files under docs/testing/results/.
"""

from __future__ import annotations

import csv
from collections import Counter
from pathlib import Path

HERE = Path(__file__).resolve().parent
LEDGER = HERE / "STATUS_LEDGER.csv"
BUGS = HERE / "BUG_FINDINGS.md"
OUT = HERE / "SUMMARY.md"

VALID = {"PASS", "FAIL", "BLOCKED", "NOT RUN", "DEFERRED"}
PASS_ONLY = {"PASS"}


def normalize_status(value: str) -> str:
    status = value.strip().upper()
    if status in {"NR", "NOTRUN", "NOT_RUN", "NOT RUN"}:
        return "NOT RUN"
    if status == "DEFERRED":
        return "NOT RUN"
    return status


def count_findings() -> dict[str, int]:
    counts = {"Critical": 0, "High": 0, "Medium": 0, "Low": 0}
    if not BUGS.exists():
        return counts
    for raw in BUGS.read_text(encoding="utf-8").splitlines():
        if not raw.startswith("| F-"):
            continue
        cells = [c.strip() for c in raw.strip().strip("|").split("|")]
        if len(cells) < 2:
            continue
        severity = cells[1]
        for label in counts:
            if severity.lower().startswith(label.lower()):
                counts[label] += 1
                break
    return counts


def main() -> None:
    with LEDGER.open(encoding="utf-8", newline="") as handle:
        rows = list(csv.DictReader(handle))

    statuses = Counter(normalize_status(row["Status"]) for row in rows)
    unknown = sorted(statuses.keys() - VALID)
    if unknown:
        raise SystemExit(f"Unknown status values in ledger: {unknown}")

    total = len(rows)
    passed = statuses["PASS"]
    failed = statuses["FAIL"]
    blocked = statuses["BLOCKED"]
    not_run = statuses["NOT RUN"]
    denominator = total
    percent = (passed / denominator * 100) if denominator else 0.0

    findings = count_findings()
    modules_not_passed = sorted({row["Module"] for row in rows if normalize_status(row["Status"]) not in PASS_ONLY})
    regressions_run = sorted(
        row["Test_ID"]
        for row in rows
        if "Regression" in row["Module"] and normalize_status(row["Status"]) == "PASS"
    )
    regression_candidates = sorted(
        row["Test_ID"] for row in rows if "Regression" in row["Module"]
    )

    lines = [
        "# Ringkasan Pengujian Otomatis",
        "",
        "> Dihasilkan oleh `generate_summary.py` dari `STATUS_LEDGER.csv` dan `BUG_FINDINGS.md`. "
        "Jangan mengedit angka di bawah secara manual; perbarui ledger lalu jalankan ulang generator.",
        "",
        "## 1. Ringkasan skenario",
        "",
        "| Metrik | Nilai |",
        "|---|---:|",
        f"| Total skenario baseline | {total} |",
        f"| Total PASS | {passed} |",
        f"| Total FAIL | {failed} |",
        f"| Total BLOCKED | {blocked} |",
        f"| Total NOT RUN | {not_run} |",
        f"| Persentase keberhasilan | {percent:.2f}% |",
        "",
        "Aturan: `BLOCKED`, `NOT RUN`, dan `DEFERRED` **tidak pernah** dihitung sebagai `PASS`. "
        "Pada ledger ini `DEFERRED` dinormalisasi menjadi `NOT RUN`.",
        "",
        "## 2. Temuan",
        "",
        "| Severity | Jumlah |",
        "|---|---:|",
        f"| Critical | {findings['Critical']} |",
        f"| High | {findings['High']} |",
        f"| Medium | {findings['Medium']} |",
        f"| Low | {findings['Low']} |",
        "",
        "> Temuan di atas adalah temuan statis Phase 0, bukan hasil eksekusi. "
        "Lihat [BUG_FINDINGS.md](BUG_FINDINGS.md).",
        "",
        "## 3. Modul yang belum lolos",
        "",
    ]
    if modules_not_passed:
        lines.extend(f"- {module}" for module in modules_not_passed)
    else:
        lines.append("- Tidak ada")
    lines.extend(
        [
            "",
            "## 4. Regression test",
            "",
            f"- Kandidat regression: {len(regression_candidates)} skenario (`{', '.join(regression_candidates)}`).",
            f"- Regression yang sudah dijalankan dan PASS: {len(regressions_run)}"
            + (f" (`{', '.join(regressions_run)}`)." if regressions_run else "."),
            "- Phase 1 menjalankan 79 metode Core (8 file): 79 PASS, 0 FAIL, 0 ERROR.",
            "- Sisa automated (69 metode) disiapkan untuk Phase 4; belum dijalankan.",
            "",
            "## 5. Status fase",
            "",
            "- Phase 0 selesai; otorisasi operasional `AUTH-P1-DB-RESET` diterima Owner.",
            "- Phase 1 selesai: 79/79 PASS (lihat `evidence/core/PHASE_1_AUTOMATED_RESULT.md`); tidak mengubah 69 status manual.",
            "- Phase 2 menunggu Owner menjalankan Manual UAT; 17 keputusan BLOCKING tetap terbuka pada fase terkait.",
            "",
        ]
    )
    OUT.write_text("\n".join(lines), encoding="utf-8")
    print(f"Wrote {OUT}: {total} scenarios, PASS={passed}, FAIL={failed}, BLOCKED={blocked}, NOT RUN={not_run}")


if __name__ == "__main__":
    main()
