import {
  BarChartIcon,
  BoxIcon,
  CartIcon,
  ClockIcon,
  DatabaseIcon,
  DollarIcon,
  GearIcon,
  LayoutGridIcon,
  TagIcon,
  TruckDeliveryIcon,
  UserCircleIcon,
  UsersIcon,
} from '@/icons/layout'
import type { NavItem } from './types'

export const navItems: NavItem[] = [
  {
    icon: LayoutGridIcon,
    name: 'Dashboard',
    path: '/',
  },
  {
    icon: CartIcon,
    name: 'Pesanan',
    readOnlyName: 'Riwayat Pesanan',
    path: '/orders',
    permission: 'orders.view',
  },
  {
    icon: UsersIcon,
    name: 'Pelanggan',
    path: '/customers',
    permission: 'orders.view',
    disabled: true,
  },
  {
    icon: BoxIcon,
    name: 'Proses Laundry',
    path: '/laundry-process',
    permission: 'laundry.view',
    disabled: true,
  },
  {
    icon: TruckDeliveryIcon,
    name: 'Antar-Jemput',
    path: '/pickup-delivery',
    permission: 'delivery.view',
  },
]

export const othersItems: NavItem[] = [
  {
    icon: TagIcon,
    name: 'Layanan',
    path: '/services',
    permission: 'services.view',
  },
  {
    icon: ClockIcon,
    name: 'Waktu Layanan',
    path: '/service-times',
    permission: 'service-times.view',
  },
  {
    icon: DollarIcon,
    name: 'Metode Pembayaran',
    path: '/payment-methods',
    permission: 'payment-methods.view',
  },
  {
    icon: DollarIcon,
    name: 'Riwayat Pembayaran',
    path: '/payments',
    permission: 'payments.view',
  },
  {
    icon: UserCircleIcon,
    name: 'Pengguna',
    path: '/users',
    permission: 'users.view',
  },
  {
    icon: BarChartIcon,
    name: 'Laporan & Histori',
    path: '/reports',
    permission: 'reports.view',
  },
  {
    icon: DatabaseIcon,
    name: 'BI V2',
    new: true,
    permission: 'bi.dashboard.view',
    subItems: [
      { name: 'Ringkasan', path: '/bi/v2', permission: 'bi.dashboard.view' },
      { name: 'Dashboard Owner', path: '/bi/v2/dashboard', permission: 'bi.finance.view' },
      {
        name: 'Dashboard Operasional',
        path: '/bi/v2/dashboard/operational',
        permission: 'bi.reports.operational.view',
      },
      { name: 'Dashboard Kurir', path: '/bi/v2/dashboard/courier', permission: 'bi.logistics.view' },
      { name: 'Laporan', path: '/bi/v2/reports', permission: 'bi.reports.operational.view' },
      {
        name: 'Laporan Operasional',
        path: '/bi/v2/reports/operational',
        permission: 'bi.reports.operational.view',
      },
      { name: 'Ekspor', path: '/bi/v2/exports', permission: 'bi.export' },
      { name: 'Pembayaran', path: '/bi/v2/payments', permission: 'bi.payments.view' },
      {
        name: 'Payment Attempts',
        path: '/bi/v2/payments/attempts',
        permission: 'bi.payments.view',
      },
      { name: 'Refund', path: '/bi/v2/refunds', permission: 'bi.refunds.view' },
      { name: 'Pengeluaran', path: '/bi/v2/expenses', permission: 'bi.expenses.view' },
      { name: 'Pelanggan', path: '/bi/v2/customers', permission: 'bi.customers.view' },
      { name: 'Region', path: '/bi/v2/regions', permission: 'bi.regions.view' },
      { name: 'Audit', path: '/bi/v2/audit', permission: 'bi.audit.view' },
    ],
  },
  {
    icon: GearIcon,
    name: 'Pengaturan',
    path: '/settings',
    permission: 'settings.manage',
  },
  {
    icon: GearIcon,
    name: 'Manajemen Akses',
    adminOnly: true,
    subItems: [
      { name: 'Role Permission', path: '/settings/role-permission' },
      { name: 'User Permission', path: '/settings/user-permission' },
    ],
  },
]
