import {
  ArchiveIcon,
  BanknoteUndoIcon,
  BarChartIcon,
  BoxIcon,
  BoxTappedIcon,
  CartIcon,
  ChevronUpDownIcon,
  ClockIcon,
  DatabaseIcon,
  DollarIcon,
  DownloadIcon,
  EyeIcon,
  FolderIcon,
  FolderOpenIcon,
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
import type { NavItem, SubItemGroup } from './types'

// ── Dashboard (standalone) ──────────────────────────────────────────────────
export const dashboardItem: NavItem = {
  icon: LayoutGridIcon,
  name: 'Dashboard',
  path: '/',
  section: 'Manajemen Operasional',
}

// ── Manajemen Operasional ───────────────────────────────────────────────────
export const operationalItems: NavItem[] = [
  {
    icon: CartIcon,
    name: 'Pesanan',
    readOnlyName: 'Riwayat Pesanan',
    path: '/orders',
    permission: 'orders.view',
    section: 'Manajemen Operasional',
  },
  {
    icon: TableIcon,
    name: 'Pembayaran',
    path: '/payments',
    permission: 'payments.view',
    section: 'Manajemen Operasional',
  },
  {
    icon: UserCircleIcon,
    name: 'Pelanggan',
    path: '/customers',
    permission: 'bi.customers.view',
    section: 'Manajemen Operasional',
    // NOTE: Pelanggan menu/script does not manage, only shows matching batch.
    // No admin action widget upon deliberate spec restrictions.
  },
  {
    icon: TaskIcon,
    name: 'Proses Laundry',
    path: '/laundry-process',
    permission: 'laundry.view',
    section: 'Manajemen Operasional',
    // Requirement 6: Owner/Admin dapat melihat (read-only), Karyawan full access.
  },
  {
    icon: TruckDeliveryIcon,
    name: 'Kurir',
    path: '/pickup-delivery',
    permission: 'delivery.view',
    section: 'Manajemen Operasional',
  },
]

// ── Manajemen Keuangan ──────────────────────────────────────────────────────
export const financeItems: NavItem[] = [
  {
    icon: PieChartIcon,
    name: 'Dashboard Keuangan',
    path: '/keuangan/dashboard',
    permission: 'bi.finance.dashboard.view',
    section: 'Manajemen Keuangan',
  },
  {
    icon: DollarIcon,
    name: 'Pemasukan',
    path: '/keuangan/pemasukan',
    permission: 'bi.finance.reports.view',
    section: 'Manajemen Keuangan',
  },
  {
    icon: ArchiveIcon,
    name: 'Saldo Awal',
    path: '/keuangan/saldo-awal',
    permission: 'bi.finance.cash_accounts.manage',
    section: 'Manajemen Keuangan',
  },
  {
    icon: TicketIcon,
    name: 'Refund',
    path: '/keuangan/refund',
    permission: 'bi.refunds.view',
    section: 'Manajemen Keuangan',
  },
  {
    icon: BarChartIcon,
    name: 'Laporan Laba Rugi',
    path: '/keuangan/laba-rugi',
    permission: 'bi.finance.reports.view',
    section: 'Manajemen Keuangan',
  },
  {
    icon: ChevronUpDownIcon,
    name: 'Arus Kas',
    path: '/keuangan/arus-kas',
    permission: 'bi.finance.reports.view',
    section: 'Manajemen Keuangan',
  },
  {
    icon: FolderIcon,
    name: 'Laporan Keuangan',
    path: '/keuangan/laporan',
    permission: 'bi.finance.reports.view',
    section: 'Manajemen Keuangan',
  },
]

// ── Administrasi ────────────────────────────────────────────────────────────
export const adminItems: NavItem[] = [
  {
    icon: UsersIcon,
    name: 'Pengguna',
    path: '/admin/pengguna',
    permission: 'users.view',
    section: 'Administrasi',
  },
  {
    icon: KeyIcon,
    name: 'Role & Permission',
    path: '/admin/role-permission',
    permission: 'roles.manage',
    adminOnly: true,
    section: 'Administrasi',
  },
  {
    icon: ArchiveIcon,
    name: 'Persetujuan',
    path: '/admin/persetujuan',
    permission: 'bi.finance.expense_approval.view',
    section: 'Administrasi',
  },
  {
    icon: GearIcon,
    name: 'Pengaturan Sistem',
    path: '/admin/pengaturan',
    permission: 'settings.manage',
    section: 'Administrasi',
  },
]

// ── Legacy / backward compatibility items (tidak tampil di sidebar utama) ──
export const legacyItems: NavItem[] = [
  {
    icon: TagIcon,
    name: 'Layanan',
    path: '/services',
    permission: 'services.view',
    section: 'Manajemen Operasional',
  },
  {
    icon: ClockIcon,
    name: 'Waktu Layanan',
    path: '/service-times',
    permission: 'service-times.view',
    section: 'Manajemen Operasional',
  },
  {
    icon: DollarIcon,
    name: 'Metode Pembayaran',
    path: '/payment-methods',
    permission: 'payment-methods.view',
    section: 'Manajemen Operasional',
  },
  {
    icon: BarChartIcon,
    name: 'Laporan & Histori',
    path: '/reports',
    permission: 'reports.view',
    section: 'Manajemen Keuangan',
    hiddenForRoles: ['admin'],
  },
  {
    icon: LockIcon,
    name: 'Manajemen Akses',
    adminOnly: true,
    section: 'Administrasi',
    subItems: [
      { icon: KeyIcon, name: 'Role Permission', path: '/settings/role-permission' },
      { icon: UsersIcon, name: 'User Permission', path: '/settings/user-permission' },
    ],
  },
]

// ── Legacy exports untuk backward compatibility ────────────────────────────
export const navItems: NavItem[] = [dashboardItem, ...operationalItems]

export const othersItems: NavItem[] = [...financeItems, ...adminItems, ...legacyItems]
