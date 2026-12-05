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

export const othersItems: NavItem[] = [...adminItems, ...legacyItems]
