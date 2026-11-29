/** Tipe-tipe frontend untuk BI V2. Semua permintaan memakai prefix /api/v2. */

export type BiPeriod = 'daily' | 'weekly' | 'monthly' | 'yearly' | 'custom'
export type BiExportFormat = 'pdf' | 'xlsx'
export type BiDashboardScope = 'owner' | 'operational' | 'courier'
export type BiFilterValue = string | number | boolean | null | undefined
export type BiFilters = Record<string, BiFilterValue>

/** Baris generik: backend V2 dapat menambah kolom tanpa mengubah frontend. */
export type BiRow = Record<string, unknown>

export interface BiApiEnvelope<T> {
  success?: boolean
  message?: string
  data?: T
  errors?: Record<string, string[]>
}

export interface BiPaginationMeta {
  current_page?: number
  last_page?: number
  per_page?: number
  total?: number
  from?: number | null
  to?: number | null
}

export interface BiPaged<T> {
  items: T[]
  meta: BiPaginationMeta
}

export interface BiColumn {
  key: string
  label: string
  type?: 'text' | 'money' | 'number' | 'percent' | 'date' | 'badge'
}

export interface BiMetric {
  code: string
  label: string
  value: number | string | null
  unit?: string | null
  numerator?: number | null
  denominator?: number | null
  status?: string | null
  readiness?: string | null
  group?: string | null
  /** Hanya diisi backend bila compare=true dan satuan nilainya sejenis. */
  previousValue?: number | string | null
  change?: number | string | null
  changePercent?: number | string | null
  raw?: BiRow
}

export interface BiKpiDefinition {
  code: string
  label: string
  group?: string
  unit?: string
  description?: string
  readiness?: string | null
  filters?: string[]
  raw?: BiRow
}

export interface BiDashboardSection {
  key: string
  title: string
  rows: BiRow[]
}

export interface BiDashboardPayload {
  metrics: BiMetric[]
  sections: BiDashboardSection[]
  raw: BiRow
}

/** Filter dari ReportDefinitionCatalog (`filters` pada resource V2). */
export interface BiReportFilterDefinition {
  key: string
  label: string
  type?: string
  required?: boolean
  default?: BiFilterValue
  options?: Array<BiFilterValue | BiRow>
  note?: string
  used_when?: string
}

export interface BiReportDefinition {
  id: string
  code?: string
  name: string
  description?: string
  group?: string
  category?: string
  filters: BiReportFilterDefinition[]
  kpis: string[]
  drilldown: Array<string | BiRow>
  raw?: BiRow
}

export interface BiReportPayload {
  summary: BiMetric[]
  details: BiRow[]
  drilldownRows: BiRow[]
  drilldownMeta: BiRow
  columns: BiColumn[]
  metadata: BiRow
  filters: BiRow
  raw: BiRow
}

export interface BiDrilldownPayload {
  rows: BiRow[]
  columns: BiColumn[]
  summary: BiMetric[]
  meta: BiRow
  raw: BiRow
}

export type BiPaymentAttempt = BiRow & {
  id?: number | string
  id_percobaan?: string
  parent_attempt_id?: number | string | null
  attempt_no?: number | string
  is_latest_attempt?: boolean
  status_pembayaran?: string
  jumlah_bayar?: number | string
  amount_received?: number | string
  amount_applied?: number | string
  change_amount?: number | string
  expires_at?: string | null
  expired_at?: string | null
  verified_at?: string | null
  rejected_at?: string | null
  reopened_at?: string | null
  reopen_count?: number
  catatan?: string | null
  id_pesanan?: number | string
  kode_pesanan?: string
}

export type BiRefund = BiRow & {
  id?: number | string
  jenis_refund?: string
  status?: string
  status_refund?: string
  nominal?: number | string
  jumlah?: number | string
  paid_at?: string | null
  id_pesanan?: number | string
  kode_pesanan?: string
  alasan?: string | null
}

export type BiExpense = BiRow & {
  id?: number | string
  id_pengeluaran?: number | string
  kode_pengeluaran?: string
  deskripsi?: string
  kategori?: string
  kategori_id?: number | string
  jumlah?: number | string
  biaya?: number | string
  status_pengeluaran?: string
  is_automatic?: boolean
  tanggal?: string | null
  created_at?: string | null
  bukti_biaya?: string | null
}

export interface BiExpenseHistory {
  expense: BiRow
  status_histories: BiRow[]
  audit_trails: BiRow[]
  raw: BiRow
}

export type BiCustomer = BiRow & {
  id?: number | string
  id_customer?: number | string
  kode_customer?: string
  nama?: string
  nama_customer?: string
  no_hp?: string
  alamat?: string | null
  provinsi_code?: string | null
  kota_kabupaten_code?: string | null
  kecamatan_code?: string | null
  status_validasi?: string
  sumber?: string
  total_order?: number | string
  total_pendapatan?: number | string
  created_at?: string | null
}

export type BiRegion = BiRow & {
  id?: number | string
  id_region?: number | string
  kode?: string
  code?: string
  nama?: string
  level?: string
  parent_code?: string | null
  source?: string | null
  aktif?: boolean
  provinsi?: string | null
  kota?: string | null
  kota_kabupaten?: string | null
  kecamatan?: string | null
  desa?: string | null
}

export interface BiRegionLookup {
  hierarchy: BiRow[]
  options: BiRow[]
  unmapped: BiRow[]
  all_mapped: boolean
  master: BiRow | null
  raw: BiRow
}
