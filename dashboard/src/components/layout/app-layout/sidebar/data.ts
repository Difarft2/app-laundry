import {
  ArchiveIcon,
  BanknoteUndoIcon,
  BarChartIcon,
  BoxIcon,
  BoxTappedIcon,
  CartIcon,
  ClockIcon,
  DatabaseIcon,
  DollarIcon,
  DownloadIcon,
  EyeIcon,
  GearIcon,
  HourglassIcon,
  InboxIcon,
  KeyIcon,
  LayoutGridIcon,
  ListIcon,
  LockIcon,
  MapIcon,
  PieChartIcon,
  TableIcon,
  TagIcon,
  TaskIcon,
  TicketIcon,
  TruckDeliveryIcon,
  UserCircleIcon,
  UsersIcon,
} from '@/icons/layout'
import { BI_V2_DENIED_ROLES } from '@/constants/roles'
import type { NavItem, SubItemGroup } from './types'

export const navItems: NavItem[] = [
  {
    icon: LayoutGridIcon,
    name: 'Dashboard',
    path: '/',
    section: 'Operasional',
  },
  {
    icon: CartIcon,
    name: 'Pesanan',
    readOnlyName: 'Riwayat Pesanan',
    path: '/orders',
    permission: 'orders.view',
    section: 'Operasional',
  },
  {
    icon: TruckDeliveryIcon,
    name: 'Antar-Jemput',
    path: '/pickup-delivery',
    permission: 'delivery.view',
    section: 'Operasional',
  },
]

/**
 * Submenu BI V2 dikelompokkan per fungsi. Owner dan Admin memakai versi
 * berkelompok ini; role lain tetap memakai daftar datar dari `subItems`.
 */
const biV2SubItemGroups: SubItemGroup[] = [
  {
    label: 'Dashboard',
    items: [
      {
        icon: PieChartIcon,
        name: 'Dashboard Owner',
        path: '/bi/v2/dashboard',
        permission: 'bi.finance.view',
      },
      {
        icon: TaskIcon,
        name: 'Dashboard Operasional',
        path: '/bi/v2/dashboard/operational',
        permission: 'bi.reports.operational.view',
      },
      {
        icon: TruckDeliveryIcon,
        name: 'Dashboard Kurir',
        path: '/bi/v2/dashboard/courier',
        permission: 'bi.logistics.view',
      },
    ],
  },
  {
    label: 'Laporan',
    items: [
      {
        icon: BarChartIcon,
        name: 'Laporan',
        path: '/bi/v2/reports',
        permission: 'bi.reports.operational.view',
      },
      {
        icon: ListIcon,
        name: 'Laporan Operasional',
        path: '/bi/v2/reports/operational',
        permission: 'bi.reports.operational.view',
      },
      { icon: DownloadIcon, name: 'Ekspor', path: '/bi/v2/exports', permission: 'bi.export' },
    ],
  },
  {
    label: 'Keuangan',
    items: [
      {
        icon: DollarIcon,
        name: 'Pembayaran',
        path: '/bi/v2/payments',
        permission: 'bi.payments.view',
      },
      {
        icon: HourglassIcon,
        name: 'Payment Attempts',
        path: '/bi/v2/payments/attempts',
        permission: 'bi.payments.view',
      },
      {
        icon: BanknoteUndoIcon,
        name: 'Refund',
        path: '/bi/v2/refunds',
        permission: 'bi.refunds.view',
      },
      {
        icon: TicketIcon,
        name: 'Pengeluaran',
        path: '/bi/v2/expenses',
        permission: 'bi.expenses.view',
      },
    ],
  },
  {
    label: 'Data & Pelanggan',
    items: [
      {
        icon: UserCircleIcon,
        name: 'Pelanggan',
        path: '/bi/v2/customers',
        permission: 'bi.customers.view',
      },
      { icon: MapIcon, name: 'Region', path: '/bi/v2/regions', permission: 'bi.regions.view' },
    ],
  },
  {
    label: 'Audit & Pengawasan',
    items: [{ icon: EyeIcon, name: 'Audit', path: '/bi/v2/audit', permission: 'bi.audit.view' }],
  },
]

export const othersItems: NavItem[] = [
  {
    icon: TagIcon,
    name: 'Layanan',
    path: '/services',
    permission: 'services.view',
    section: 'Master Data',
  },
  {
    icon: ClockIcon,
    name: 'Waktu Layanan',
    path: '/service-times',
    permission: 'service-times.view',
    section: 'Master Data',
  },
  {
    icon: DollarIcon,
    name: 'Metode Pembayaran',
    path: '/payment-methods',
    permission: 'payment-methods.view',
    section: 'Master Data',
  },
  {
    icon: TableIcon,
    name: 'Riwayat Pembayaran',
    path: '/payments',
    permission: 'payments.view',
    section: 'Keuangan',
  },
  {
    icon: UserCircleIcon,
    name: 'Pengguna',
    path: '/users',
    permission: 'users.view',
    section: 'Pengguna & Akses',
  },
  {
    icon: BarChartIcon,
    name: 'Laporan & Histori',
    path: '/reports',
    permission: 'reports.view',
    // Hanya disembunyikan dari sidebar Admin. Route, API, dan permission tetap.
    hiddenForRoles: ['admin'],
  },
  {
    icon: DatabaseIcon,
    name: 'BI V2',
    path: '/bi/v2',
    new: true,
    permission: 'bi.dashboard.view',
    hiddenForRoles: BI_V2_DENIED_ROLES,
    section: 'Analitik',
    subItems: biV2SubItemGroups.flatMap((group) => group.items),
    subItemGroups: biV2SubItemGroups,
  },
  {
    icon: GearIcon,
    name: 'Pengaturan',
    path: '/settings',
    permission: 'settings.manage',
    section: 'Pengaturan',
  },
  {
    icon: LockIcon,
    name: 'Manajemen Akses',
    adminOnly: true,
    section: 'Pengguna & Akses',
    subItems: [
      { icon: KeyIcon, name: 'Role Permission', path: '/settings/role-permission' },
      { icon: UsersIcon, name: 'User Permission', path: '/settings/user-permission' },
    ],
  },
]
