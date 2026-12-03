/**
 * Domain navigasi produk Management System.
 *
 * Urutan ini dipakai sidebar dan breadcrumb agar label domain konsisten.
 * Route lama (termasuk BI V2) tetap dipertahankan; helper ini hanya
 * memetakan path ke domain tampilan, bukan mengubah akses.
 */

export const NAV_SECTIONS = [
  'Manajemen Operasional',
  'Manajemen Keuangan',
  'Administrasi',
] as const

export type NavSection = (typeof NAV_SECTIONS)[number]

const SECTION_PREFIXES: ReadonlyArray<readonly [string, NavSection]> = [
  // Manajemen Operasional
  ['/orders', 'Manajemen Operasional'],
  ['/payments', 'Manajemen Operasional'],
  ['/customers', 'Manajemen Operasional'],
  ['/laundry-process', 'Manajemen Operasional'],
  ['/pickup-delivery', 'Manajemen Operasional'],
  ['/regions', 'Manajemen Operasional'],
  ['/customers/', 'Manajemen Operasional'],

  // Manajemen Keuangan
  ['/keuangan/', 'Manajemen Keuangan'],

  // Administrasi
  ['/admin/', 'Administrasi'],
  ['/users', 'Administrasi'],
  ['/settings', 'Administrasi'],
  ['/account', 'Administrasi'],

  // Legacy / route lama
  ['/bi/v2/finance', 'Manajemen Keuangan'],
  ['/bi/v2/refunds', 'Manajemen Keuangan'],
  ['/bi/v2/expenses', 'Manajemen Keuangan'],
  ['/bi/v2/payments', 'Manajemen Operasional'],
  ['/bi/v2/customers', 'Manajemen Operasional'],
  ['/bi/v2/regions', 'Manajemen Operasional'],
  ['/bi/v2/audit', 'Administrasi'],
  ['/bi/v2/finance/cash-receipts', 'Manajemen Keuangan'],
  ['/bi/v2/finance/transfers', 'Manajemen Keuangan'],
  ['/bi/v2/finance/opening-balances', 'Manajemen Keuangan'],

  // Route operasional lama.
  ['/laundry-process', 'Manajemen Operasional'],
  ['/services', 'Manajemen Operasional'],
  ['/service-times', 'Manajemen Operasional'],
  ['/payment-methods', 'Manajemen Operasional'],
  ['/notifications', 'Manajemen Operasional'],

  // Route administrasi lama.
  ['/users', 'Administrasi'],
  ['/settings', 'Administrasi'],
  ['/account', 'Administrasi'],

  // Laporan lama tetap terbaca sebagai bagian keuangan.
  ['/reports', 'Manajemen Keuangan'],
]

/**
 * Menentukan domain tampilan dari path. Path yang tidak dipetakan
 * (mis. halaman BI V2 analitik yang dipensiunkan) mengembalikan undefined
 * agar breadcrumb tidak menampilkan domain yang menyesatkan.
 */
export const resolveNavigationSection = (path: string): NavSection | undefined => {
  const cleanPath = path.replace(/\/+$/, '') || '/'

  const match = SECTION_PREFIXES.find(
    ([prefix]) => cleanPath === prefix || cleanPath.startsWith(`${prefix}/`),
  )

  return match?.[1]
}
