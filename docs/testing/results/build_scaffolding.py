#!/usr/bin/env python3
"""Build Phase 0 result scaffolding from the existing 69-scenario tracker.

Read-only with respect to application code, database, and Git state. This script
only writes documentation scaffolding under docs/testing/results/.
"""

from __future__ import annotations

import csv
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
TESTING = ROOT / "docs" / "testing"
RESULTS = TESTING / "results"
TRACKER = TESTING / "MANUAL_TEST_EXECUTION_TRACKER.md"

LEDGER_COLUMNS = [
    "Test_ID",
    "Name",
    "Module",
    "Role",
    "Preconditions",
    "Data",
    "Steps",
    "Expected_Result",
    "Actual_Result",
    "Status",
    "Evidence",
    "Notes",
    "Bug_Reference",
    "Design_Reference",
]

PROPOSED = {
    "SEC": [
        ("SEC-01", "Matriks endpoint tanpa autentikasi", "Security/Authentication", "guest", "Semua endpoint Core & BI V2 terdaftar"),
        ("SEC-02", "Akses langsung role tanpa permission", "Security/Permission", "4 role + tanpa izin", "Matriks permission Q-C1/Q-O3 sudah diputuskan"),
        ("SEC-03", "IDOR detail/struk pesanan", "Security/IDOR", "Karyawan/Admin", "Dua order milik pelanggan berbeda"),
        ("SEC-04", "IDOR task/payment/refund/expense", "Security/IDOR", "Kurir/Karyawan/Admin", "Dua entitas milik aktor berbeda"),
        ("SEC-05", "Mass assignment parameter sensitif", "Security/Input", "Karyawan/Admin/Owner/guest", "Request SUV",),
        ("SEC-06", "Akses langsung ekspor & enumerasi report", "Security/Export", "Karyawan/Kurir/guest", "14 kode laporan aktif"),
        ("SEC-07", "Upaya mengubah/menghapus audit trail", "Security/Audit", "Admin/Owner", "Audit trail skenario tersedia"),
        ("SEC-08", "Landing API key invalid/missing & throttle", "Security/Integration", "Klien landing", "LANDING_API_KEY testing diberikan Owner"),
    ],
    "INT": [
        ("INT-01", "Order dibuat → antrean & riwayat status", "Integration/Order", "Karyawan", "Order uji unik"),
        ("INT-02", "Penugasan → pekerjaan kurir sesuai permission", "Integration/Logistics", "Admin/Owner/Kurir", "Task uji unik"),
        ("INT-03", "Pengantaran → bukti + status + KPI", "Integration/Logistics", "Kurir/Owner", "Order dengan fulfillment delivery"),
        ("INT-04", "Pembayaran → catatan, struk, KPI periode", "Integration/Payment", "Karyawan/Admin", "Attempt terverifikasi"),
        ("INT-05", "Refund dibayar → F-11/F-12 periode benar", "Integration/Refund", "Owner", "Refund telah diverifikasi & dibayar"),
        ("INT-06", "Expense lifecycle → RPT-04/RPT-14/F-13", "Integration/Expense", "Admin/Owner", "Expense berlaku + void"),
    ],
    "UI": [
        ("UI-01", "Pagination pelanggan & wilayah", "BI V2/UI", "Admin/Owner", "Data > 1 halaman"),
        ("UI-02", "Pencarian pembayaran numerik vs teks", "BI V2/UI", "Admin", "Attempt dengan ID numerik & nama teks"),
        ("UI-03", "Selector format ekspor", "BI V2/UI", "Owner/Admin", "Halaman ekspor tersedia"),
        ("UI-04", "Filter lanjutan audit via API", "BI V2/UI-API", "Owner", "Audit trail dengan aktor berbeda"),
    ],
    "REG": [
        ("REG-01", "Regresi V1 setelah integrasi V2", "Regression/Core", "4 role", "Perubahan V2 sudah diterapkan"),
        ("REG-02", "Regresi automated suite per fase", "Regression/Automated", "Agent/Owner", "phpunit.xml & DB testing tersedia"),
    ],
}


def module_for(test_id: str) -> str:
    if test_id.startswith("CORE-"):
        n = int(test_id.split("-")[1])
        if n <= 4:
            return "Core/Auth & Master"
        if n <= 11:
            return "Core/Order & Process"
        if n <= 18:
            return "Core/Logistics & Tasks"
        if n <= 23:
            return "Core/Payments"
        if n <= 27:
            return "Core/Expenses"
        if n <= 29:
            return "Core/Access Control"
        if n <= 33:
            return "Core/Boundary & Error"
        return "Core/Regression"
    n = int(test_id.split("-")[1])
    if n <= 7:
        return "BI V2/Dashboard & KPI"
    if n <= 24:
        return "BI V2/Reports & Filters"
    if n <= 28:
        return "BI V2/Payments & Expenses"
    if n <= 30:
        return "BI V2/Customers & Regions"
    if n == 35:
        return "BI V2/UI Inventory"
    return "BI V2/Audit & Exports"


def design_for(test_id: str) -> str:
    if test_id.startswith("CORE-"):
        return "../CORE_MANUAL_TEST_PLAN.md"
    if test_id.startswith("BI2-"):
        return "../BI_V2_MANUAL_TEST_PLAN.md"
    return "../ADDITIONAL_TEST_DESIGN.md"


def parse_tracker() -> list[dict[str, str]]:
    rows: list[dict[str, str]] = []
    for raw in TRACKER.read_text(encoding="utf-8").splitlines():
        if not re.match(r"^\|\s*(CORE|BI2)-\d+\s*\|", raw):
            continue
        cells = [c.strip() for c in raw.strip().strip("|").split("|")]
        if len(cells) < 12:
            continue
        test_id, name, kind, role, status = cells[:5]
        decision = cells[11] if len(cells) > 11 else ""
        rows.append(
            {
                "Test_ID": test_id,
                "Name": name,
                "Module": module_for(test_id),
                "Role": role,
                "Preconditions": f"Lihat rencana {test_id}",
                "Data": f"Data demo {test_id} sesuai rencana",
                "Steps": f"Langkah {test_id} sesuai rencana",
                "Expected_Result": f"Kriteria PASS {test_id} sesuai rencana",
                "Actual_Result": "Belum ada eksekusi",
                "Status": "NOT RUN" if status == "NR" else status,
                "Evidence": "Belum ada bukti",
                "Notes": f"Jenis: {kind}" + (f"; keputusan: {decision}" if decision else ""),
                "Bug_Reference": "",
                "Design_Reference": design_for(test_id),
            }
        )
    return rows


def write_ledger(rows: list[dict[str, str]]) -> None:
    path = RESULTS / "STATUS_LEDGER.csv"
    with path.open("w", encoding="utf-8", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=LEDGER_COLUMNS)
        writer.writeheader()
        writer.writerows(rows)


def md_table(rows: list[dict[str, str]]) -> str:
    header = "| Test ID | Nama pengujian | Modul | Role | Preconditions | Data | Langkah | Expected result | Actual result | Status | Bukti | Catatan | Bug ref. |\n"
    header += "|---|---|---|---|---|---|---|---|---|---|---|---|---|\n"
    lines = [header]
    for row in rows:
        cells = [
            row["Test_ID"],
            row["Name"],
            row["Module"],
            row["Role"],
            f"[{row['Preconditions']}]({row['Design_Reference']})",
            f"[{row['Data']}]({row['Design_Reference']})",
            f"[{row['Steps']}]({row['Design_Reference']})",
            f"[{row['Expected_Result']}]({row['Design_Reference']})",
            row["Actual_Result"],
            row["Status"],
            row["Evidence"],
            row["Notes"],
            row["Bug_Reference"] or "—",
        ]
        escaped = [c.replace("|", "\\|").replace("\n", " ") for c in cells]
        lines.append("| " + " | ".join(escaped) + " |\n")
    return "".join(lines)


def report_header(title: str, scope: str) -> str:
    return f"""# {title}

**Status:** NOT RUN — Phase 0 hanya menyiapkan desain dan placeholder. **Tidak ada skenario yang dijalankan.**

| Atribut | Nilai |
|---|---|
| Phase | 0 — Testing Readiness Audit |
| Lingkup | {scope} |
| Baseline | 69 skenario: CORE-01..CORE-34 dan BI2-01..BI2-35 |
| Database | Tidak dipakai untuk eksekusi; target konfigurasi `mysql/laundry_phase1_test` |
| Ringkasan otomatis | [SUMMARY.md](SUMMARY.md) |
| Aturan status | `PASS` hanya dengan bukti. `FAIL`, `BLOCKED`, `NOT RUN`, dan `DEFERRED` tidak pernah dihitung sebagai PASS. |

> Field lengkap (`Test ID`, nama, modul, role, preconditions, data, langkah, expected result, actual result, status, bukti, catatan, referensi bug) tersedia pada tabel berikut. Tautan **Rencana** mengarah ke desain detail yang sudah ada; results tidak mengubah desain tersebut.

---

"""


def write_reports(rows: list[dict[str, str]]) -> None:
    core = [r for r in rows if r["Test_ID"].startswith("CORE-")]
    bi = [r for r in rows if r["Test_ID"].startswith("BI2-")]

    core_doc = report_header("Laporan Pengujian Core", "Core: autentikasi, operasional, pembayaran, pengeluaran, akses, regresi V1")
    core_doc += "## 1. Daftar skenario Core (34)\n\n" + md_table(core)
    core_doc += "\n## 2. Catatan eksekusi\n\n- 34 skenario berstatus NOT RUN.\n- Bukti belum dikumpulkan.\n- Temuan statis Phase 0 lihat [BUG_FINDINGS.md](BUG_FINDINGS.md).\n"
    (RESULTS / "CORE_TESTING_REPORT.md").write_text(core_doc, encoding="utf-8")

    bi_doc = report_header("Laporan Pengujian BI V2", "BI V2: dashboard, KPI, RPT-01..RPT-14, filter, ekspor, audit, permission")
    bi_doc += "## 1. Daftar skenario BI V2 (35)\n\n" + md_table(bi)
    bi_doc += "\n## 2. Matriks ekspor 14×5×2\n\n- 140 permintaan: 0 dijalankan, 0 PASS, 0 FAIL, 140 NOT RUN.\n- Rincian sel ada di [MANUAL_TEST_EXECUTION_TRACKER.md](../MANUAL_TEST_EXECUTION_TRACKER.md#4-matriks-ekspor-bi2-32).\n"
    bi_doc += "\n## 3. Catatan eksekusi\n\n- 35 skenario berstatus NOT RUN.\n- Bukti belum dikumpulkan.\n- Angka 62 rute/95 KPI masih menunggu Q-O13; jangan dipakai sebagai PASS sebelum keputusan Owner.\n"
    (RESULTS / "BI_V2_TESTING_REPORT.md").write_text(bi_doc, encoding="utf-8")

    sec_ids = {"CORE-01", "CORE-02", "CORE-03", "CORE-04", "CORE-07", "CORE-18", "CORE-28", "CORE-29", "CORE-31", "CORE-32", "CORE-33", "BI2-03", "BI2-07", "BI2-24", "BI2-31", "BI2-33"}
    sec_rows = [r for r in rows if r["Test_ID"] in sec_ids]
    sec_doc = report_header("Laporan Pengujian Security & Permission", "Security: autentikasi, permission, IDOR, mass assignment, export, audit")
    sec_doc += "## 1. Skenario baseline yang terkait\n\n" + md_table(sec_rows)
    sec_doc += "\n## 2. Desain tambahan (menunggu persetujuan Owner; tidak masuk 69 baseline)\n\n"
    sec_doc += "| ID | Nama | Modul | Role | Status | Bukti | Catatan | Referensi |\n|---|---|---|---|---|---|---|---|\n"
    for tid, name, module, role, _ in PROPOSED["SEC"]:
        sec_doc += f"| {tid} | {name} | {module} | {role} | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |\n"
    sec_doc += "\n## 3. Catatan\n\n- IDOR dan mass assignment belum memiliki skenario khusus pada 69 baseline; lihat SEC-03..SEC-05.\n- Jangan menandai PASS tanpa matrix permission hasil keputusan Q-C1/Q-O3.\n"
    (RESULTS / "SECURITY_TESTING_REPORT.md").write_text(sec_doc, encoding="utf-8")

    int_ids = {"CORE-06", "CORE-07", "CORE-08", "CORE-10", "CORE-14", "CORE-15", "CORE-16", "CORE-17", "CORE-20", "CORE-22", "CORE-26", "BI2-05", "BI2-14", "BI2-23", "BI2-27"}
    int_rows = [r for r in rows if r["Test_ID"] in int_ids]
    int_doc = report_header("Laporan Pengujian Integration", "Integration: Core → antrean, status, task, pembayaran, refund, BI")
    int_doc += "## 1. Skenario baseline yang terkait\n\n" + md_table(int_rows)
    int_doc += "\n## 2. Desain tambahan (menunggu persetujuan Owner)\n\n"
    int_doc += "| ID | Nama | Modul | Role | Status | Bukti | Catatan | Referensi |\n|---|---|---|---|---|---|---|---|\n"
    for tid, name, module, role, _ in PROPOSED["INT"]:
        int_doc += f"| {tid} | {name} | {module} | {role} | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |\n"
    int_doc += "\n## 3. Catatan\n\n- Integrasi dibuktikan dengan delta agregat dan ID entitas, bukan hanya HTTP 200.\n"
    (RESULTS / "INTEGRATION_TESTING_REPORT.md").write_text(int_doc, encoding="utf-8")

    reg_ids = {"CORE-30", "CORE-34", "BI2-23", "BI2-35"}
    reg_rows = [r for r in rows if r["Test_ID"] in reg_ids]
    reg_doc = report_header("Laporan Pengujian Regression", "Regression: regresi V1, boundary V1/V2, automated suite")
    reg_doc += "## 1. Skenario baseline yang terkait\n\n" + md_table(reg_rows)
    reg_doc += "\n## 2. Desain tambahan (menunggu persetujuan Owner)\n\n"
    reg_doc += "| ID | Nama | Modul | Role | Status | Bukti | Catatan | Referensi |\n|---|---|---|---|---|---|---|---|\n"
    for tid, name, module, role, _ in PROPOSED["REG"]:
        reg_doc += f"| {tid} | {name} | {module} | {role} | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |\n"
    reg_doc += "\n## 3. Automated regression inventory (statik, belum dijalankan Phase 0)\n\n"
    reg_doc += "- `backend/tests/Feature/V2/V1RegressionTest.php` — 2 metode.\n- `backend/tests/Feature/BiOwnerRemediationTest.php` — 12 metode.\n- `backend/tests/Feature/RolePermissionTest.php` — 10 metode.\n- Total static inventory backend: 148 metode `test*` pada 22 berkas.\n- Hasil 148/148 yang disebut user **belum diverifikasi ulang** pada Phase 0 ini.\n"
    (RESULTS / "REGRESSION_TESTING_REPORT.md").write_text(reg_doc, encoding="utf-8")


def main() -> None:
    RESULTS.mkdir(parents=True, exist_ok=True)
    rows = parse_tracker()
    if len(rows) != 69:
        raise SystemExit(f"Expected 69 tracker rows, found {len(rows)}")
    write_ledger(rows)
    write_reports(rows)
    print(f"Wrote {RESULTS / 'STATUS_LEDGER.csv'} with {len(rows)} baseline scenarios")
    print("Wrote CORE/BI/Security/Integration/Regression report scaffolding")


if __name__ == "__main__":
    main()
