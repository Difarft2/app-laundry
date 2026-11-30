import { createRouter, createWebHistory } from 'vue-router'
import { pinia } from '@/stores'
import { useAuthStore } from '@/stores/auth'
import { useSettingsStore } from '@/stores/settings'
import { BI_V2_DENIED_ROLES } from '@/constants/roles'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  scrollBehavior(to, from, savedPosition) {
    return savedPosition || { left: 0, top: 0 }
  },
  routes: [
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
      path: '/',
      name: 'Dashboard',
      component: () => import('../views/Dashboard/Laundry.vue'),
      meta: {
        title: 'Dashboard',
        permission: 'dashboard.view',
      },
    },
    {
      path: '/orders',
      name: 'Orders',
      component: () => import('../views/Orders/Index.vue'),
      meta: {
        title: 'Pesanan',
        permission: 'orders.view',
      },
    },
    {
      path: '/orders/:id',
      name: 'OrderDetail',
      component: () => import('../views/Orders/Show.vue'),
      meta: {
        title: 'Detail Pesanan',
        permission: 'orders.view',
      },
    },
    {
      path: '/laundry-process',
      name: 'LaundryProcess',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Proses Laundry',
        permission: 'laundry.view',
        karyawanOnly: true,
        processView: 'summary',
      },
    },
    {
      path: '/laundry-process/queue',
      name: 'LaundryProcessQueue',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Antrean Laundry',
        permission: 'laundry.view',
        karyawanOnly: true,
        processView: 'queue',
      },
    },
    {
      path: '/laundry-process/processing',
      name: 'LaundryProcessActive',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Sedang Diproses',
        permission: 'laundry.view',
        karyawanOnly: true,
        processView: 'processing',
      },
    },
    {
      path: '/laundry-process/finishing',
      name: 'LaundryProcessFinishing',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Finishing',
        permission: 'laundry.view',
        karyawanOnly: true,
        processView: 'finishing',
      },
    },
    {
      path: '/laundry-process/history',
      name: 'LaundryProcessHistory',
      component: () => import('../views/LaundryProcess/Index.vue'),
      meta: {
        title: 'Riwayat Proses',
        permission: 'laundry.view',
        karyawanOnly: true,
        processView: 'history',
      },
    },
    {
      path: '/payments',
      name: 'Payments',
      component: () => import('../views/Payments/Index.vue'),
      meta: {
        title: 'Riwayat Pembayaran',
        permission: 'payments.view',
      },
    },
    {
      path: '/pickup-delivery',
      name: 'PickupDelivery',
      component: () => import('../views/Courier/Index.vue'),
      meta: {
        title: 'Antar-Jemput',
        permission: 'delivery.view',
      },
    },
    {
      path: '/pickup-delivery/:id',
      name: 'PickupDeliveryDetail',
      component: () => import('../views/Courier/Show.vue'),
      meta: {
        title: 'Detail Antar-Jemput',
        permission: 'delivery.view',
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
    // BI V2 — seluruh halaman memakai klien /api/v2 dan permission V2.
    {
      path: '/bi/v2',
      name: 'BiV2Home',
      component: () => import('../views/BI/V2/Home.vue'),
      meta: {
        title: 'BI V2',
        permission: 'bi.dashboard.view',
      },
    },
    {
      path: '/bi/v2/dashboard',
      name: 'BiV2DashboardOwner',
      component: () => import('../views/BI/V2/Dashboard/OwnerView.vue'),
      meta: {
        title: 'Dashboard Owner · BI V2',
        permission: 'bi.finance.view',
      },
    },
    {
      path: '/bi/v2/dashboard/operational',
      name: 'BiV2DashboardOperational',
      component: () => import('../views/BI/V2/Dashboard/OperationalView.vue'),
      meta: {
        title: 'Dashboard Operasional · BI V2',
        permission: 'bi.reports.operational.view',
      },
    },
    {
      path: '/bi/v2/dashboard/courier',
      name: 'BiV2DashboardCourier',
      component: () => import('../views/BI/V2/Dashboard/CourierView.vue'),
      meta: {
        title: 'Dashboard Kurir · BI V2',
        permission: 'bi.logistics.view',
      },
    },
    {
      path: '/bi/v2/reports',
      name: 'BiV2Reports',
      component: () => import('../views/BI/V2/Reports/Index.vue'),
      meta: {
        title: 'Laporan · BI V2',
        // Rute /reports backend memakai middleware bi.reports.operational.view.
        permission: 'bi.reports.operational.view',
      },
    },
    {
      path: '/bi/v2/reports/operational',
      name: 'BiV2ReportsOperational',
      component: () => import('../views/BI/V2/Reports/Operational.vue'),
      meta: {
        title: 'Laporan Operasional · BI V2',
        permission: 'bi.reports.operational.view',
      },
    },
    {
      path: '/bi/v2/reports/operational/:report/drilldown',
      name: 'BiV2OperationalReportDrilldown',
      component: () => import('../views/BI/V2/Reports/Drilldown.vue'),
      meta: {
        title: 'Drill-down Operasional · BI V2',
        permission: 'bi.reports.operational.view',
      },
    },
    {
      path: '/bi/v2/reports/:report/drilldown',
      name: 'BiV2ReportDrilldown',
      component: () => import('../views/BI/V2/Reports/Drilldown.vue'),
      meta: {
        title: 'Drill-down Laporan · BI V2',
        permission: 'bi.reports.operational.view',
      },
    },
    {
      path: '/bi/v2/reports/:report',
      name: 'BiV2ReportDetail',
      component: () => import('../views/BI/V2/Reports/ReportDetail.vue'),
      meta: {
        title: 'Detail Laporan · BI V2',
        permission: 'bi.reports.operational.view',
      },
    },
    {
      path: '/bi/v2/exports',
      name: 'BiV2Exports',
      component: () => import('../views/BI/V2/Exports/Index.vue'),
      meta: {
        title: 'Ekspor · BI V2',
        permission: 'bi.export',
      },
    },
    {
      path: '/bi/v2/payments/attempts',
      name: 'BiV2PaymentAttempts',
      component: () => import('../views/BI/V2/Payments/Attempts.vue'),
      meta: {
        title: 'Payment Attempts · BI V2',
        permission: 'bi.payments.view',
      },
    },
    {
      path: '/bi/v2/payments/:payment/history',
      name: 'BiV2PaymentHistory',
      component: () => import('../views/BI/V2/Payments/PaymentHistory.vue'),
      meta: {
        title: 'Riwayat Pembayaran · BI V2',
        permission: 'bi.payments.view',
      },
    },
    {
      path: '/bi/v2/payments',
      name: 'BiV2Payments',
      component: () => import('../views/BI/V2/Payments/Index.vue'),
      meta: {
        title: 'Pembayaran · BI V2',
        permission: 'bi.payments.view',
      },
    },
    {
      path: '/bi/v2/refunds',
      name: 'BiV2Refunds',
      component: () => import('../views/BI/V2/Payments/Refunds.vue'),
      meta: {
        title: 'Refund · BI V2',
        permission: 'bi.refunds.view',
      },
    },
    {
      path: '/bi/v2/expenses',
      name: 'BiV2Expenses',
      component: () => import('../views/BI/V2/Expenses/Index.vue'),
      meta: {
        title: 'Pengeluaran · BI V2',
        permission: 'bi.expenses.view',
      },
    },
    {
      path: '/bi/v2/customers',
      name: 'BiV2Customers',
      component: () => import('../views/BI/V2/Customers/Index.vue'),
      meta: {
        title: 'Pelanggan · BI V2',
        permission: 'bi.customers.view',
      },
    },
    {
      path: '/bi/v2/regions',
      name: 'BiV2Regions',
      component: () => import('../views/BI/V2/Regions/Index.vue'),
      meta: {
        title: 'Region · BI V2',
        permission: 'bi.regions.view',
      },
    },
    {
      path: '/bi/v2/audit',
      name: 'BiV2Audit',
      component: () => import('../views/BI/V2/Audit/Index.vue'),
      meta: {
        title: 'Audit · BI V2',
        permission: 'bi.audit.view',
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

  // BI V2 ditutup untuk role kurir dan karyawan, termasuk akses langsung via URL.
  const isBiV2Route = to.path === '/bi/v2' || to.path.startsWith('/bi/v2/')

  if (isBiV2Route && BI_V2_DENIED_ROLES.some((role) => auth.hasRole(role))) {
    return { name: 'Forbidden' }
  }

  if (to.meta.permission && !auth.hasPermission(to.meta.permission)) {
    return { name: 'Forbidden' }
  }

  return true
})

export default router
