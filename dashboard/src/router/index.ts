import { createRouter, createWebHistory } from 'vue-router'
import { pinia } from '@/stores'
import { useAuthStore } from '@/stores/auth'
import { useSettingsStore } from '@/stores/settings'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  scrollBehavior(to, from, savedPosition) {
    return savedPosition || { left: 0, top: 0 }
  },
  routes: [
    {
      path: '/',
      name: 'Dashboard',
      component: () => import('../views/Dashboard/Laundry.vue'),
      meta: {
        title: 'Dashboard',
        permission: 'dashboard.view',
        section: 'Operasional',
      },
    },

    // ── Manajemen Operasional ─────────────────────────────────────────────
    {
      path: '/orders',
      name: 'Orders',
      component: () => import('../views/Orders/Index.vue'),
      meta: {
        title: 'Pesanan',
        permission: 'orders.view',
        section: 'Operasional',
      },
    },
    {
      path: '/orders/:id',
      name: 'OrderDetail',
      component: () => import('../views/Orders/Show.vue'),
      meta: {
        title: 'Detail Pesanan',
        permission: 'orders.view',
        section: 'Operasional',
      },
    },
    {
      path: '/payments',
      name: 'Payments',
      component: () => import('../views/Payments/Index.vue'),
      meta: {
        title: 'Pembayaran',
        permission: 'payments.view',
        section: 'Operasional',
      },
    },
    {
      path: '/customers',
      name: 'Customers',
      component: () => import('../views/Operational/Customers/Index.vue'),
      meta: {
        title: 'Pelanggan',
        permission: 'bi.customers.view',
        section: 'Operasional',
      },
    },
    {
      path: '/customers/:id',
      name: 'CustomerDetail',
      component: () => import('../views/Operational/Customers/Show.vue'),
      meta: {
        title: 'Detail Pelanggan',
        permission: 'bi.customers.view',
        section: 'Operasional',
      },
    },
    {
      path: '/laundry-process',
      name: 'LaundryProcess',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Proses Laundry',
        permission: 'laundry.view',
        processView: 'summary',
        section: 'Operasional',
      },
    },
    {
      path: '/laundry-process/queue',
      name: 'LaundryProcessQueue',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Antrean Laundry',
        permission: 'laundry.view',
        processView: 'queue',
        section: 'Operasional',
      },
    },
    {
      path: '/laundry-process/processing',
      name: 'LaundryProcessActive',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Sedang Diproses',
        permission: 'laundry.view',
        processView: 'processing',
        section: 'Operasional',
      },
    },
    {
      path: '/laundry-process/finishing',
      name: 'LaundryProcessFinishing',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Finishing',
        permission: 'laundry.view',
        processView: 'finishing',
        section: 'Operasional',
      },
    },
    {
      path: '/laundry-process/history',
      name: 'LaundryProcessHistory',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Riwayat Proses',
        permission: 'laundry.view',
        processView: 'history',
        section: 'Operasional',
      },
    },
    {
      path: '/pickup-delivery',
      name: 'PickupDelivery',
      component: () => import('../views/Courier/Index.vue'),
      meta: {
        title: 'Logistik',
        permission: 'delivery.view',
        section: 'Operasional',
      },
    },
    {
      path: '/pickup-delivery/:id',
      name: 'PickupDeliveryDetail',
      component: () => import('../views/Courier/Show.vue'),
      meta: {
        title: 'Detail Logistik',
        permission: 'delivery.view',
        section: 'Operasional',
      },
    },
    /* Requirement 4: Sistem Wilayah dihilangkan dari navigasi dan antarmuka.
    {
      path: '/regions',
      name: 'Regions',
      component: () => import('../views/Operational/Regions/Index.vue'),
      meta: {
        title: 'Wilayah',
        permission: 'bi.regions.view',
        section: 'Operasional',
      },
    },
    {
      path: '/regions/:id',
      name: 'RegionDetail',
      component: () => import('../views/Operational/Regions/Show.vue'),
      meta: {
        title: 'Detail Wilayah',
        permission: 'bi.regions.view',
        section: 'Operasional',
      },
    },
    */

    // ── Manajemen Keuangan ────────────────────────────────────────────────
    {
      path: '/keuangan/dashboard',
      name: 'KeuanganDashboard',
      component: () => import('../views/BI/V2/Finance/DashboardKeuangan.vue'),
      meta: {
        title: 'Dashboard Keuangan',
        permission: 'bi.finance.dashboard.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/pemasukan',
      name: 'FinancePemasukan',
      component: () => import('../views/BI/V2/Finance/Pendapatan.vue'),
      meta: {
        title: 'Pemasukan',
        permission: 'bi.finance.reports.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/pengeluaran/:expenseId/pembayaran',
      name: 'KeuanganExpensePayments',
      component: () => import('../views/BI/V2/Finance/ExpensePayments.vue'),
      meta: {
        title: 'Pembayaran Pengeluaran',
        permission: 'bi.expenses.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/akun-kas',
      name: 'FinanceAkunKas',
      component: () => import('../views/BI/V2/Finance/CashAccounts.vue'),
      meta: {
        title: 'Akun Kas',
        permission: 'bi.finance.cash_accounts.manage',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/saldo-awal',
      name: 'FinanceSaldoAwal',
      component: () => import('../views/BI/V2/Finance/SaldoAwal.vue'),
      meta: {
        title: 'Saldo Awal',
        permission: 'bi.finance.cash_accounts.manage',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/refund',
      name: 'FinanceRefund',
      component: () => import('../views/BI/V2/Payments/Refunds.vue'),
      meta: {
        title: 'Refund',
        permission: 'bi.refunds.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/laba-rugi',
      name: 'FinanceLabaRugi',
      component: () => import('../views/BI/V2/Finance/LabaRugi.vue'),
      meta: {
        title: 'Laporan Laba Rugi',
        permission: 'bi.finance.reports.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/saldo-awal',
      name: 'FinanceSaldoAwal',
      component: () => import('../views/BI/V2/Finance/SaldoAwal.vue'),
      meta: {
        title: 'Saldo Awal',
        permission: 'bi.finance.cash_accounts.manage',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/arus-kas',
      name: 'FinanceArusKas',
      component: () => import('../views/BI/V2/Finance/ArusKas.vue'),
      meta: {
        title: 'Arus Kas',
        permission: 'bi.finance.reports.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/pemasukan',
      name: 'FinancePemasikan',
      component: () => import('../views/BI/V2/Finance/Pendapatan.vue'),
      meta: {
        title: 'Pemasikan',
        permission: 'bi.finance.reports.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/pengeluaran',
      name: 'FinancePengeluaran',
      component: () => import('../views/BI/V2/Finance/Pengeluaran.vue'),
      meta: {
        title: 'Pengeluaran',
        permission: 'bi.finance.reports.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/pembayaran-pengeluaran',
      name: 'FinancePembayaranPengeluaran',
      component: () => import('../views/BI/V2/Finance/ExpensePayments.vue'),
      meta: {
        title: 'Pembayaran Pengeluaran',
        permission: 'bi.expenses.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/transfer-antara-akun',
      name: 'FinanceTransferAntarAkun',
      component: () => import('../views/BI/V2/Finance/TransferAntarAkun.vue'),
      meta: {
        title: 'Transfer Antar-Akun',
        permission: 'bi.logistics.view',
        section: 'Operasional',
      },
    },
    {
      path: '/keuangan/kash-accounts',
      name: 'FinanceKashAccounts',
      component: () => import('../views/BI/V2/Finance/CashAccounts.vue'),
      meta: {
        title: 'Akun Kas',
        permission: 'bi.finance.cash_accounts.manage',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/pengeluaran-kas',
      name: 'FinancePengeluaranKas',
      component: () => import('../views/BI/V2/Finance/CashOutflows.vue'),
      meta: {
        title: 'Pengeluaran Kas',
        permission: 'bi.finance.reports.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/penerimaan-kas',
      name: 'FinancePenerimaanKas',
      component: () => import('../views/BI/V2/Finance/CashReceipts.vue'),
      meta: {
        title: 'Penerimaan Kas',
        permission: 'bi.finance.transactions.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/budgets',
      name: 'FinanceBudgets',
      component: () => import('../views/BI/V2/Finance/Budgets.vue'),
      meta: {
        title: 'Budget',
        permission: 'bi.finance.budget.manage',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/targets',
      name: 'FinanceTargets',
      component: () => import('../views/BI/V2/Finance/Targets.vue'),
      meta: {
        title: 'Target',
        permission: 'bi.finance.target.view',
        section: 'Keuangan',
      },
    },
    {
      path: '/keuangan/rekonsiliasi',
      name: 'FinanceRekonsiliasi',
      component: () => import('../views/BI/V2/Finance/Reconciliations.vue'),
      meta: {
        title: 'Rekonsiliasi',
        permission: 'bi.finance.reconciliation.view',
        section: 'Keuangan',
      },
    },

    // ── Administrasi ──────────────────────────────────────────────────────
    {
      path: '/admin/pengguna',
      name: 'AdminPengguna',
      component: () => import('../views/Users/Index.vue'),
      meta: {
        title: 'Pengguna',
        permission: 'users.view',
        section: 'Administrasi',
      },
    },
    {
      path: '/admin/role-permission',
      name: 'AdminRolePermission',
      component: () => import('../views/Settings/RolePermission.vue'),
      meta: {
        title: 'Role & Permission',
        permission: 'roles.manage',
        adminOnly: true,
        section: 'Administrasi',
      },
    },
    {
      path: '/admin/pengaturan',
      name: 'AdminPengaturan',
      component: () => import('../views/Settings/Index.vue'),
      meta: {
        title: 'Pengaturan Sistem',
        permission: 'settings.manage',
        section: 'Administrasi',
      },
    },

    // ── Legacy routes (backward compatibility) ─────────────────────────────
    {
      path: '/notifications',
      name: 'Notifications',
      component: () => import('../views/Notifications/Index.vue'),
      meta: {
        title: 'Notifikasi',
        permission: 'dashboard.view',
      },
    },
    {
      path: '/users',
      name: 'Users',
      component: () => import('../views/Users/Index.vue'),
      meta: {
        title: 'Pengguna',
        permission: 'users.view',
      },
    },
    {
      path: '/services',
      name: 'Services',
      component: () => import('../views/Services/Index.vue'),
      meta: {
        title: 'Layanan',
        permission: 'services.view',
      },
    },
    {
      path: '/service-times',
      name: 'ServiceTimes',
      component: () => import('../views/ServiceTimes/Index.vue'),
      meta: {
        title: 'Waktu Layanan',
        permission: 'service-times.view',
      },
    },
    {
      path: '/payment-methods',
      name: 'PaymentMethods',
      component: () => import('../views/PaymentMethods/Index.vue'),
      meta: {
        title: 'Metode Pembayaran',
        permission: 'payment-methods.view',
      },
    },
    {
      path: '/reports',
      name: 'Reports',
      component: () => import('../views/Reports/Index.vue'),
      meta: {
        title: 'Laporan & Histori',
        permission: 'reports.view',
      },
    },
    {
      path: '/settings',
      name: 'Settings',
      component: () => import('../views/Settings/Index.vue'),
      meta: {
        title: 'Pengaturan',
        permission: 'settings.manage',
      },
    },
    {
      path: '/settings/role-permission',
      name: 'RolePermission',
      component: () => import('../views/Settings/RolePermission.vue'),
      meta: {
        title: 'Role Permission',
        permission: 'roles.manage',
        adminOnly: true,
      },
    },
    {
      path: '/settings/user-permission',
      name: 'UserPermission',
      component: () => import('../views/Settings/UserPermission.vue'),
      meta: {
        title: 'User Permission',
        permission: 'roles.manage',
        adminOnly: true,
      },
    },
    {
      path: '/account',
      name: 'Account',
      component: () => import('../views/Account.vue'),
      meta: {
        title: 'Akun Saya',
      },
    },
    {
      path: '/signin',
      name: 'Signin',
      component: () => import('../views/Auth/Signin.vue'),
      meta: {
        title: 'Masuk',
        public: true,
      },
    },
    {
      path: '/forbidden',
      name: 'Forbidden',
      component: () => import('../views/Errors/Forbidden.vue'),
      meta: {
        title: 'Akses Ditolak',
      },
    },
    {
      path: '/error-404',
      name: '404 Error',
      component: () => import('../views/Errors/FourZeroFour.vue'),
      meta: {
        title: '404 Error',
        public: true,
      },
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'NotFound',
      component: () => import('../views/Errors/FourZeroFour.vue'),
      meta: {
        title: '404 Error',
        public: true,
      },
    },
    {
      path: '/operations/dashboard',
      name: 'OperationalDashboard',
      component: () => import('../views/Operational/Dashboard.vue'),
      meta: {
        title: 'Dashboard Operasional',
        permission: 'bi.reports.operational.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/orders',
      name: 'OperationalOrders',
      component: () => import('../views/Orders/Index.vue'),
      meta: {
        title: 'Daftar Pesanan',
        permission: 'bi.orders.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/orders/:id',
      name: 'OperationalOrderDetail',
      component: () => import('../views/Orders/Show.vue'),
      meta: {
        title: 'Detail Pesanan',
        permission: 'bi.orders.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/payments',
      name: 'OperationalPayments',
      component: () => import('../views/Operational/Payments/Index.vue'),
      meta: {
        title: 'Daftar Pembayaran',
        permission: 'bi.payments.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/payments/:id',
      name: 'OperationalPaymentDetail',
      component: () => import('../views/Operational/Payments/Show.vue'),
      meta: {
        title: 'Detail Pembayaran',
        permission: 'bi.payments.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/payments/attempts',
      name: 'OperationalPaymentAttempts',
      component: () => import('../views/Operational/Payments/Attempts.vue'),
      meta: {
        title: 'Percobaan Pembayaran',
        permission: 'bi.payments.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/payments/attempts/:order',
      name: 'OperationalPaymentAttemptsDetail',
      component: () => import('../views/Operational/Payments/Attempts.vue'),
      meta: {
        title: 'Percobaan Pembayaran per Pesanan',
        permission: 'bi.payments.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/customers',
      name: 'OperationalCustomers',
      component: () => import('../views/Operational/Customers/Index.vue'),
      meta: {
        title: 'Daftar Pelanggan',
        permission: 'bi.customers.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/customers/:id',
      name: 'OperationalCustomerDetail',
      component: () => import('../views/Operational/Customers/Show.vue'),
      meta: {
        title: 'Detail Pelanggan',
        permission: 'bi.customers.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/logistics',
      name: 'OperationalLogistics',
      component: () => import('../views/Operational/Logistics/Index.vue'),
      meta: {
        title: 'Daftar Tugas Antar-Jemput',
        permission: 'bi.logistics.view',
        section: 'Operasional',
      },
    },
    {
      path: '/operations/logistics/:id',
      name: 'OperationalLogisticsDetail',
      component: () => import('../views/Operational/Logistics/Show.vue'),
      meta: {
        title: 'Detail Tugas Antar-Jemput',
        permission: 'bi.logistics.view',
        section: 'Operasional',
      },
    },

  ],
})

router.beforeEach(async (to) => {
  const settings = useSettingsStore(pinia)
  document.title = to.meta.title ? `${to.meta.title} | ${settings.namaApp}` : settings.namaApp

  const auth = useAuthStore(pinia)

  if (to.meta.public) {
    // Sudah login lalu membuka halaman masuk: alihkan ke dashboard.
    if (to.name === 'Signin' && auth.token) {
      await auth.ensureLoaded()

      if (auth.isAuthenticated) {
        return { name: 'Dashboard' }
      }
    }

    return true
  }

  if (!auth.token) {
    return { name: 'Signin', query: { redirect: to.fullPath } }
  }

  await auth.ensureLoaded()

  if (!auth.isAuthenticated) {
    return { name: 'Signin', query: { redirect: to.fullPath } }
  }

  if (to.meta.adminOnly && !auth.hasRole('admin')) {
    return { name: 'Forbidden' }
  }

  if (to.meta.karyawanOnly && !auth.hasRole('karyawan')) {
    return { name: 'Forbidden' }
  }

  if (to.meta.permission && !auth.hasPermission(to.meta.permission)) {
    return { name: 'Forbidden' }
  }

  return true
})

export default router
