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
