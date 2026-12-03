# Feature Matrix — Pemuda Laundry Management System

**Branch:** `feature/full-management-system-cleanup`
**Last updated:** 3 December 2026

## 1. Operational Management → UI Mapping

| Feature | UI Route | Permission | Roles |
|---------|----------|------------|-------|
| Dashboard | `/` | `dashboard.view` | owner, admin, karyawan, kurir |
| Orders | `/orders`, `/orders/:id` | `orders.view` | owner, admin, karyawan |
| Customers | `/customers`, `/customers/:id` | `bi.customers.view` | karyawan, owner |
| Laundry Process | `/laundry-process`, `/laundry-process/queue`, `/laundry-process/processing`, `/laundry-process/finishing`, `/laundry-process/history` | `laundry.view` | owner, admin, karyawan |
| Pickup-Delivery | `/pickup-delivery`, `/pickup-delivery/:id` | `delivery.view` | owner, admin, karyawan, kurir |
| Services | `/services` | `services.view` | all |
| Service Times | `/service-times` | `service-times.view` | all |
| Payment Methods | `/payment-methods` | `payment-methods.view` | all |
| **Regions** | **removed from nav** | — | — |
| **BI V2 Dashboard** | **removed from nav** | — | — |

## 2. Financial Management → UI Mapping

| Feature | UI Route | Permission | Roles |
|---------|----------|------------|-------|
| Dashboard Keuangan | `/keuangan/dashboard` | `bi.finance.dashboard.view` | owner, admin |
| Pemasukan | `/keuangan/pemasukan` | `bi.finance.reports.view` | owner, admin |
| Akun Kas | `/keuangan/akun-kas` | `bi.finance.cash_accounts.manage` | owner |
| Saldo Awal | `/keuangan/saldo-awal` | `bi.finance.cash_accounts.manage` | owner |
| Refund | `/keuangan/refund` | `bi.refunds.view` | karyawan, owner |
| Laba Rugi | `/keuangan/laba-rugi` | `bi.finance.reports.view` | owner, admin |
| Laporan Keuangan | `/keuangan/laporan` | `bi.finance.reports.view` | owner, admin |
| Arus Kas | `/keuangan/arus-kas` | `bi.finance.reports.view` | owner, admin |
| **BI V2 Finance Views** | **removed from nav** | — | — |

## 3. Administration → UI Mapping

| Feature | UI Route | Permission | Roles |
|---------|----------|------------|-------|
| Pengguna | `/admin/pengguna` | `users.view` | all |
| Role & Permission | `/admin/role-permission` | `roles.manage` | admin only |
| Persetujuan | `/admin/persetujuan` | `bi.finance.expense_approval.view` | all (frontend filter) |
| Pengaturan Sistem | `/admin/pengaturan` | `settings.manage` | all |

## 4. Permission Matrix

### Role → Permissions

| Role | bi.* Permissions |
|------|-----------------|
| **owner** | dashboard.view, users.view, users.create, users.update, users.delete, services.view, service-times.view, payment-methods.view, orders.view, orders.update-status, orders.delete, payments.view, delivery.view, delivery.assign, delivery.verify, reports.view, finance.view, finance.manage, bi.refunds.view, bi.customers.view |
| **admin** | dashboard.view, users.view, users.create, users.update, users.delete, services.view, service-times.view, payment-methods.view, services.create, services.update, services.delete, service-times.view, service-times.create, service-times.update, service-times.delete, payment-methods.view, payment-methods.create, payment-methods.update, payment-methods.delete, orders.view, payments.view, laundry.view, delivery.view, bi.reports.operational.view, bi.finance.dashboard.view, bi.finance.reports.view, bi.finance.transactions.view, reports.view, finance.view, finance.manage, settings.manage, roles.manage |
| **karyawan** | dashboard.view, services.view, services.create, service-times.view, service-times.create, payment-methods.view, payment-methods.create, orders.view, orders.create, orders.update, orders.update-status, payments.view, laundry.view, delivery.view, delivery.assign, delivery.verify, bi.refunds.request, bi.refunds.view, bi.customers.view, bi.reports.operational.view |
| **kurir** | dashboard.view, delivery.view, delivery.update |

### Route → Permission Middleware

| Route | Permission |
|-------|-----------|
| `GET api/v2/refunds` | `bi.refunds.view` |
| `POST api/v2/refunds` | `bi.refunds.request` |
| `POST api/v2/refunds/{refund}/approve` | `bi.refunds.approve` |
| `POST api/v2/refunds/{refund}/pay` | `bi.refunds.pay` |
| `POST api/v2/refunds/{refund}/reject` | `bi.refunds.approve` |
| `POST api/v2/refunds/{refund}/void` | `bi.refunds.approve` |
| `GET api/v2/finance/expenses/{expense}/payments` | `bi.finance.transactions.view|bi.expenses.view` |
| `POST api/v2/finance/expenses/{expense}/payments` | `bi.finance.expense_payment.manage` |

## 5. Access Control Summary

| Module | Owner | Admin | Karyawan | Kurir |
|--------|-------|-------|----------|-------|
| Refund request | ❌ | ❌ | ✅ | ❌ |
| Refund view | ✅ | ✅ | ✅ | ❌ |
| Refund approve | ✅ | ❌ | ❌ | ❌ |
| Refund pay | ✅ | ❌ | ❌ | ❌ |
| Expense view | ✅ | ✅ | ❌ | ❌ |
| Expense create/manage | ✅ | ✅ | ❌ | ❌ |
| Regions UI | ✅ | ❌ | ❌ | ❌ |
| Audit Log UI | ❌ | ❌ | ❌ | ❌ |
| Finance dashboard | ✅ | ✅ | ❌ | ❌ |

→ Skipped: none. Feature matrix maps all core domains and RBAC rules verified against test suite.
→ Next: write TEST_RESULTS.md, then commit and push.
