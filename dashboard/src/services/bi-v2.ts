import { emitOperationalChange, type OperationalScope } from './data-events'
import { httpV2 } from './http-v2'
import { isBooleanColumnKey } from '@/components/main/bi/v2/format'
import type {
  BiColumn,
  BiDashboardPayload,
  BiDashboardScope,
  BiDrilldownPayload,
  BiExportFormat,
  BiExpenseHistory,
  BiFilters,
  BiKpiDefinition,
  BiMetric,
  BiPaged,
  BiRegionLookup,
  BiReportDefinition,
  BiReportFilterDefinition,
  BiReportPayload,
  BiRow,
} from '@/types/bi-v2'

export type { BiExpenseHistory, BiRegionLookup } from '@/types/bi-v2'

const isRow = (value: unknown): value is BiRow =>
  Boolean(value) && typeof value === 'object' && !Array.isArray(value)

const stringOf = (value: unknown): string =>
  value === null || value === undefined ? '' : String(value)

const optionalString = (value: unknown): string | null => {
  if (value === null || value === undefined || value === '') return null
  return String(value)
}

const numberOrUndefined = (value: unknown): number | undefined => {
  if (typeof value === 'number' && Number.isFinite(value)) return value
  if (typeof value === 'string' && value.trim() !== '') {
    const parsed = Number(value)
    if (Number.isFinite(parsed)) return parsed
  }
  return undefined
}

const scalar = (value: unknown): number | string | null => {
  if (value === null || value === undefined) return null
  if (typeof value === 'number' && Number.isFinite(value)) return value
  if (typeof value === 'string' || typeof value === 'boolean') return String(value)
  return null
}

const pretty = (key: string): string =>
  key
    .replace(/[_-]+/g, ' ')
    .replace(/\b\w/g, (character) => character.toUpperCase())
    .trim()

/** Response V2: `{ success, message, data }`. */
const unwrap = <T>(payload: unknown): T => {
  if (!isRow(payload)) return payload as T

  const inner = payload.data
  if (inner === undefined || inner === null) return payload as T

  // Response pagination polos (tanpa envelope) tetap perlu meta-nya.
  if (
    Array.isArray(inner) &&
    ('meta' in payload || 'pagination' in payload || 'links' in payload)
  ) {
    return payload as T
  }

  return inner as T
}

const LIST_KEYS = [
  'data',
  'items',
  'rows',
  'details',
  'drilldown',
  'results',
  'reports',
  'definitions',
  'attempts',
  'events',
  'status_histories',
  'audit_trails',
  'provinces',
  'options',
]

/**
 * Backend V2 kadang mengirim array, kadang map `{ KODE: row }`, dan kadang
 * membungkusnya di `data`/`items`. Semua bentuk itu dinormalisasi di sini.
 */
const listOf = <T>(value: unknown, depth = 0): T[] => {
  if (Array.isArray(value)) return value as T[]
  if (!isRow(value) || depth > 4) return []

  for (const key of LIST_KEYS) {
    if (value[key] === undefined || value[key] === null) continue
    const nested = listOf<unknown>(value[key], depth + 1)
    if (nested.length > 0) return nested as T[]
  }

  const values = Object.values(value)
  if (values.length > 0 && values.every(isRow)) return values as T[]

  return []
}

const metaOf = (value: unknown): BiPaged<unknown>['meta'] => {
  if (!isRow(value)) return {}
  return {
    current_page: numberOrUndefined(value.current_page),
    last_page: numberOrUndefined(value.last_page),
    per_page: numberOrUndefined(value.per_page),
    total: numberOrUndefined(value.total),
    from: numberOrUndefined(value.from) ?? null,
    to: numberOrUndefined(value.to) ?? null,
  }
}

export const pagedOf = <T>(value: unknown): BiPaged<T> => {
  // `unwrap` melepas lapisan `{success,message,data}`; beberapa endpoint (mis.
  // `/refunds`) mengirim `data` sebagai array polos tanpa `meta`. Tangani
  // array di sini agar daftar tidak kosong.
  if (Array.isArray(value)) return { items: value as T[], meta: {} }
  if (!isRow(value)) return { items: [], meta: {} }

  return {
    items: listOf<T>(value),
    meta: metaOf(value.meta ?? value.pagination ?? value),
  }
}

const metricFrom = (code: string, raw: unknown): BiMetric => {
  if (!isRow(raw)) {
    return { code, label: pretty(code), value: scalar(raw) }
  }

  const resolvedCode = stringOf(raw.code ?? raw.id ?? raw.metric ?? code) || code

  return {
    code: resolvedCode,
    label: stringOf(raw.label ?? raw.name ?? raw.title ?? pretty(resolvedCode)),
    value: scalar(raw.value ?? raw.nilai ?? raw.total ?? null),
    unit: optionalString(raw.unit ?? raw.satuan),
    numerator: numberOrUndefined(raw.numerator ?? raw.pembilang) ?? null,
    denominator: numberOrUndefined(raw.denominator ?? raw.penyebut) ?? null,
    status: optionalString(raw.status),
    readiness: optionalString(raw.readiness ?? raw.kesiapan),
    group: optionalString(raw.group ?? raw.kategori),
    previousValue: scalar(raw.previous_value ?? raw.previous) ?? undefined,
    change: scalar(raw.change) ?? undefined,
    changePercent: scalar(raw.change_percent) ?? undefined,
    raw,
  }
}

/** Menerima array metric, map `{ KODE: metric }`, atau object `{ metrics: ... }`. */
export const normalizeMetrics = (value: unknown): BiMetric[] => {
  let source = value

  if (isRow(source)) {
    const named = source.metrics ?? source.kpis ?? source.indicators
    if (named !== undefined) source = named
  }

  if (Array.isArray(source)) {
    return source.map((entry, index) =>
      metricFrom(isRow(entry) ? stringOf(entry.code ?? entry.id ?? `M-${index + 1}`) : `M-${index + 1}`, entry),
    )
  }

  if (isRow(source)) {
    const entries = Object.entries(source)
    if (entries.length === 0) return []

    if (entries.every(([, entry]) => isRow(entry))) {
      return entries.map(([code, entry]) => {
        const row = entry as BiRow
        return metricFrom(stringOf(row.code ?? row.id ?? code), row)
      })
    }

    return entries.map(([code, entry]) => metricFrom(code, entry))
  }

  return listOf<unknown>(source).map((entry, index) =>
    metricFrom(
      isRow(entry) ? stringOf(entry.code ?? entry.id ?? `M-${index + 1}`) : `M-${index + 1}`,
      entry,
    ),
  )
}

const stringList = (value: unknown): string[] => {
  if (Array.isArray(value)) {
    return value
      .map((entry) => (isRow(entry) ? stringOf(entry.key ?? entry.name ?? entry.code) : stringOf(entry)))
      .filter((entry) => entry !== '')
  }
  if (isRow(value)) {
    return Object.entries(value)
      .map(([key, entry]) => (isRow(entry) ? stringOf(entry.key ?? entry.name ?? entry.code ?? key) : key))
      .filter((entry) => entry !== '')
  }
  return []
}

const normalizeDefinitions = (value: unknown): BiKpiDefinition[] => {
  const source = isRow(value) ? (value.definitions ?? value.kpis ?? value) : value

  return listOf<BiRow>(source).map((raw, index) => ({
    code: stringOf(raw.code ?? raw.id ?? `METRIC-${index + 1}`),
    label: stringOf(raw.label ?? raw.name ?? raw.title ?? pretty(stringOf(raw.code ?? ''))),
    group: optionalString(raw.group ?? raw.kategori) ?? undefined,
    unit: optionalString(raw.unit ?? raw.satuan) ?? undefined,
    description: optionalString(raw.description ?? raw.deskripsi ?? raw.formula) ?? undefined,
    readiness: optionalString(raw.readiness ?? raw.kesiapan),
    filters: stringList(raw.filters),
    raw,
  }))
}

const metricRows = (value: unknown): BiRow[] =>
  normalizeMetrics(value).map((metric) => metric.raw ?? {
    code: metric.code,
    label: metric.label,
    value: metric.value,
  })

const flattenHierarchy = (node: BiRow): BiRow[] => {
  const rows: BiRow[] = [{ ...node, level: stringOf(node.level ?? pretty('provinsi')) }]
  const childKeys = ['provinsi', 'kota_kabupaten', 'kecamatan', 'desa']

  for (const key of childKeys) {
    const child = node[key]
    if (isRow(child)) rows.push(...flattenHierarchy(child))
  }

  return rows
}

const normalizeDashboard = (value: unknown): BiDashboardPayload => {
  const raw: BiRow = isRow(value) ? value : { value }
  const metrics = normalizeMetrics(raw.metrics ?? raw.kpis ?? raw.indicators ?? value)
  const skipKeys = new Set([
    'metrics',
    'kpis',
    'indicators',
    'groups',
    'metadata',
    'meta',
    'filters',
    'period',
    'periods',
    'scope',
    'scope_detail',
    'count',
    'timezone',
  ])

  const sections: BiDashboardPayload['sections'] = []

  if (isRow(raw.groups)) {
    for (const [key, group] of Object.entries(raw.groups)) {
      sections.push({
        key: `group:${key}`,
        title: pretty(key),
        rows: metricRows(group),
      })
    }
  }

  for (const [key, section] of Object.entries(raw)) {
    if (skipKeys.has(key)) continue
    if (Array.isArray(section) && section.length === 0) continue
    if (isRow(section) && listOf(section).length === 0) continue
    if (!Array.isArray(section) && !isRow(section)) continue

    sections.push({
      key,
      title: isRow(section)
        ? stringOf(section.title ?? section.label ?? section.name ?? pretty(key))
        : pretty(key),
      rows: isRow(section) ? listOf<BiRow>(section) : (section as BiRow[]),
    })
  }

  // Preserve top-level fields (trend, comparison, accounts, mutations, summary, etc.)
  // so views can read them directly while also exposing normalized metrics/sections.
  return { ...(isRow(value) ? (value as BiRow) : {}), metrics, sections, raw }
}

/** `filters` bisa berupa map definisi, array definisi, atau array nama field. */
const normalizeReportFilters = (value: unknown): BiReportFilterDefinition[] => {
  let source = value
  if (isRow(source) && source.filters !== undefined) source = source.filters

  const fromEntry = (key: string, entry: unknown): BiReportFilterDefinition => {
    if (!isRow(entry)) {
      return { key, label: pretty(key) }
    }

    return {
      key: stringOf(entry.key ?? entry.name ?? entry.field ?? key) || key,
      label: stringOf(entry.label ?? entry.title ?? pretty(key)),
      type: optionalString(entry.type) ?? undefined,
      required: entry.required === true,
      default: (entry.default ?? undefined) as BiReportFilterDefinition['default'],
      options: Array.isArray(entry.options)
        ? (entry.options as BiReportFilterDefinition['options'])
        : undefined,
      note: optionalString(entry.note ?? entry.description) ?? undefined,
      used_when: optionalString(entry.used_when) ?? undefined,
    }
  }

  if (Array.isArray(source)) {
    return source
      .map((entry) => (isRow(entry) ? fromEntry(stringOf(entry.key ?? entry.name ?? entry.field), entry) : fromEntry(stringOf(entry), entry)))
      .filter((filter) => filter.key !== '')
  }

  if (isRow(source)) {
    return Object.entries(source).map(([key, entry]) => fromEntry(key, entry))
  }

  return []
}

/** Resource mengirim `drilldown`; katalog mentah memakai `drilldown_targets`. */
const normalizeDrilldownTargets = (value: unknown): Array<string | BiRow> => {
  let source = value
  if (isRow(source)) {
    source = source.targets ?? source.drilldown_targets ?? source.drilldown ?? source
  }
  if (!Array.isArray(source)) return []

  return source
    .map((entry) => (isRow(entry) ? entry : stringOf(entry)))
    .filter((entry) => typeof entry === 'string' ? entry !== '' : true)
}

const normalizeReportDefinitions = (value: unknown): BiReportDefinition[] =>
  listOf<BiRow>(value).map((raw, index) => {
    const id = stringOf(raw.id ?? raw.report_id ?? raw.code ?? raw.name ?? `RPT-${index + 1}`)
    const drilldownSources = [raw.drilldown, raw.drilldown_targets, raw.drilldownTargets]

    return {
      id,
      code: optionalString(raw.code ?? raw.report_id) ?? undefined,
      name: stringOf(raw.name ?? raw.title ?? raw.label ?? id),
      description: optionalString(raw.description ?? raw.deskripsi) ?? undefined,
      group: optionalString(raw.group ?? raw.category ?? raw.kind) ?? undefined,
      category: optionalString(raw.category ?? raw.kategori ?? raw.kind) ?? undefined,
      filters: normalizeReportFilters(raw.filters ?? raw.filter_definitions),
      kpis: stringList(raw.kpis),
      drilldown: drilldownSources.flatMap(normalizeDrilldownTargets),
      raw,
    }
  })

const columnType = (value: unknown): BiColumn['type'] | undefined => {
  const allowed: BiColumn['type'][] = ['text', 'money', 'number', 'percent', 'date', 'badge']
  return allowed.find((type) => type === value)
}

const MONEY_COLUMNS = new Set([
  'amount_applied',
  'amount_received',
  'change_amount',
  'jumlah',
  'jumlah_bayar',
  'net_income',
  'nominal',
  'nominal_refund',
  'nominal_tampilan',
  'pengeluaran',
  'pendapatan',
  'refund',
  'sisa_tagihan',
  'subtotal',
  'total_harga',
])
const DATE_COLUMNS = new Set([
  'created_at',
  'expired_at',
  'expires_at',
  'paid_at',
  'printed_at',
  'reopened_at',
  'tanggal',
  'tanggal_pembayaran',
  'verified_at',
])

export const columnsFrom = (explicit: unknown, rows: BiRow[]): BiColumn[] => {
  if (Array.isArray(explicit)) {
    const columns = explicit.filter(isRow).map((column, index) => {
      const key = stringOf(column.key ?? column.field ?? column.name ?? index)
      return {
        key,
        label: stringOf(column.label ?? column.title ?? pretty(key)),
        type: columnType(column.type) ?? inferredColumnType(key),
      }
    })

    if (columns.length > 0) return columns
  }

  const keys = Array.from(new Set(rows.flatMap((row) => Object.keys(row)))).slice(0, 14)
  return keys.map((key) => ({ key, label: pretty(key), type: inferredColumnType(key) }))
}

const inferredColumnType = (key: string): BiColumn['type'] | undefined => {
  // Flag boolean harus menang sebelum heuristic uang (mis. biaya_benar_dikeluarkan).
  if (isBooleanColumnKey(key)) return 'badge'
  if (MONEY_COLUMNS.has(key)) return 'money'
  if (DATE_COLUMNS.has(key)) return 'date'
  return undefined
}

const nestedDrilldownRows = (value: unknown): BiRow[] => {
  if (Array.isArray(value) && value.every(isRow)) return value as BiRow[]
  if (!isRow(value)) return []

  return listOf<BiRow>(
    value.rows ?? value.details ?? value.items ?? value.data ?? value.results,
  ).filter(isRow)
}

const reportRows = (raw: BiRow): BiRow[] =>
  listOf<BiRow>(raw.details ?? raw.rows ?? raw.data ?? raw.items ?? raw.results).filter(isRow)

const normalizeReport = (value: unknown): BiReportPayload => {
  const raw: BiRow = isRow(value) ? value : {}
  const details = reportRows(raw)
  const drilldownRows = nestedDrilldownRows(raw.drilldown)
  const meta = isRow(raw.metadata) ? raw.metadata : {}
  const nestedMeta = isRow(raw.drilldown) ? raw.drilldown : {}

  return {
    summary: normalizeMetrics(raw.summary ?? raw.metrics ?? []),
    details,
    drilldownRows,
    drilldownMeta: { ...nestedMeta, ...(isRow(meta.drilldown) ? meta.drilldown : {}) },
    columns: columnsFrom(raw.columns, [...details, ...drilldownRows]),
    metadata: meta,
    filters: isRow(raw.filters) ? raw.filters : {},
    raw,
  }
}

const normalizeDrilldown = (value: unknown): BiDrilldownPayload => {
  const raw: BiRow = isRow(value) ? value : {}
  const rows = reportRows(raw)
  const nested = nestedDrilldownRows(raw.drilldown)
  const allRows = rows.length > 0 ? rows : nested

  return {
    rows: allRows,
    columns: columnsFrom(raw.columns, allRows),
    summary: normalizeMetrics(raw.summary ?? raw.metrics ?? []),
    meta: isRow(raw.meta) ? raw.meta : isRow(raw.metadata) ? raw.metadata : {},
    raw,
  }
}

export interface BiPaymentHistory {
  attempts: BiRow[]
  events: BiRow[]
  raw: BiRow
}

const normalizePaymentHistory = (value: unknown): BiPaymentHistory => {
  if (Array.isArray(value)) return { attempts: value.filter(isRow), events: [], raw: {} }

  const raw: BiRow = isRow(value) ? value : {}
  const attempts = listOf<BiRow>(raw.attempts ?? raw.data ?? raw.payments)
  const events = listOf<BiRow>(raw.events ?? raw.logs)

  if (events.length === 0) {
    for (const attempt of attempts) {
      events.push(...listOf<BiRow>(attempt.events))
    }
  }

  return { attempts, events, raw }
}

const normalizeExpenseHistory = (value: unknown): BiExpenseHistory => {
  const raw: BiRow = isRow(value) ? value : {}

  return {
    expense: isRow(raw.expense) ? raw.expense : {},
    status_histories: listOf<BiRow>(
      raw.status_histories ?? raw.histories ?? raw.data ?? raw.items,
    ),
    audit_trails: listOf<BiRow>(raw.audit_trails ?? raw.audits),
    raw,
  }
}

const normalizeRegionLookup = (value: unknown): BiRegionLookup => {
  const raw: BiRow = isRow(value) ? value : {}
  const hierarchy = isRow(raw.hierarchy) ? raw.hierarchy : {}
  const root = isRow(hierarchy.provinsi) ? (hierarchy.provinsi as BiRow) : hierarchy
  const unmapped = listOf<BiRow>(raw.unmapped_codes ?? raw.unmapped)

  return {
    hierarchy: isRow(root) && Object.keys(root).length > 0 ? flattenHierarchy(root) : [],
    options: listOf<BiRow>(raw.provinsi_options ?? raw.options),
    unmapped,
    all_mapped: raw.all_mapped === true,
    master: isRow(raw.master) ? raw.master : null,
    raw,
  }
}

const get = async <T>(url: string, params?: BiFilters): Promise<T> => {
  const response = await httpV2.get<unknown>(url, { params })
  return unwrap<T>(response.data)
}

const scopeOfMutation = (url: string): OperationalScope => {
  if (url.startsWith('/payments')) return 'payments'
  if (url.startsWith('/refunds')) return 'refunds'
  if (url.startsWith('/expenses') || url.startsWith('/expense-categories')) return 'expenses'
  if (url.startsWith('/customers')) return 'customers'
  if (url.startsWith('/regions')) return 'regions'
  return 'master'
}

const post = async <T>(url: string, data?: BiRow): Promise<T> => {
  const response = await httpV2.post<unknown>(url, data ?? {})
  emitOperationalChange(scopeOfMutation(url))
  return unwrap<T>(response.data)
}

const encoded = (value: string | number): string => encodeURIComponent(String(value))

const downloadExport = async (
  reportId: string,
  format: BiExportFormat,
  params: BiFilters,
  basePath = '/reports',
): Promise<void> => {
  const response = await httpV2.get<Blob>(`${basePath}/${encoded(reportId)}/export`, {
    params: { ...params, format },
    responseType: 'blob',
  })

  const disposition = String(response.headers['content-disposition'] ?? '')
  const matched = /filename\*?=(?:UTF-8'')?["']?([^;"']+)/i.exec(disposition)
  const timestamp = new Date().toISOString().replace(/[:.]/g, '-')
  const fallback = `bi-${reportId.replace(/[^a-z0-9_-]+/gi, '-')}-${String(
    params.period ?? 'all',
  )}-${timestamp}.${format}`
  const filename = matched ? decodeURIComponent(matched[1]) : fallback

  const blobUrl = window.URL.createObjectURL(new Blob([response.data]))
  const anchor = document.createElement('a')
  anchor.href = blobUrl
  anchor.download = filename
  document.body.appendChild(anchor)
  anchor.click()
  anchor.remove()
  window.URL.revokeObjectURL(blobUrl)
}

export const biV2Api = {
  kpiDefinitions: async (): Promise<BiKpiDefinition[]> =>
    normalizeDefinitions(await get<unknown>('/kpi/definitions')),

  kpis: async (params: BiFilters = {}): Promise<BiMetric[]> =>
    normalizeMetrics(await get<unknown>('/kpi', params)),

  metric: async (code: string, params: BiFilters = {}): Promise<BiMetric> => {
    const raw = await get<BiRow>(`/kpi/${encoded(code)}`, params)
    return metricFrom(code, raw.metric ?? raw)
  },

  dashboard: async (scope: BiDashboardScope, params: BiFilters = {}): Promise<BiDashboardPayload> =>
    normalizeDashboard(await get<unknown>(`/dashboard/${encoded(scope)}`, params)),

  reports: async (): Promise<BiReportDefinition[]> =>
    normalizeReportDefinitions(await get<unknown>('/reports')),

  report: async (reportId: string, params: BiFilters = {}): Promise<BiReportPayload> =>
    normalizeReport(await get<unknown>(`/reports/${encoded(reportId)}`, params)),

  drilldown: async (reportId: string, params: BiFilters = {}): Promise<BiDrilldownPayload> =>
    normalizeDrilldown(await get<unknown>(`/reports/${encoded(reportId)}/drilldown`, params)),

  exportReport: downloadExport,

  payments: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/payments', params)),

  paymentAttempts: async (order: string | number): Promise<BiRow[]> =>
    listOf<BiRow>(await get<unknown>(`/payments/attempts/${encoded(order)}`)),

  paymentHistory: async (payment: string | number): Promise<BiPaymentHistory> =>
    normalizePaymentHistory(await get<unknown>(`/payments/${encoded(payment)}/history`)),

  createPayment: (payload: BiRow) => post<BiRow>('/payments', payload),
  verifyPayment: (payment: string | number, payload: BiRow = {}) =>
    post<BiRow>(`/payments/${encoded(payment)}/verify`, payload),
  rejectPayment: (payment: string | number, payload: BiRow) =>
    post<BiRow>(`/payments/${encoded(payment)}/reject`, payload),
  expirePayment: (payment: string | number, payload: BiRow = {}) =>
    post<BiRow>(`/payments/${encoded(payment)}/expire`, payload),
  expireDuePayments: (payload: BiRow = {}) => post<BiRow>('/payments/expire-due', payload),
  reopenPayment: (payment: string | number, payload: BiRow) =>
    post<BiRow>(`/payments/${encoded(payment)}/reopen`, payload),
  retryPayment: (payment: string | number, payload: BiRow) =>
    post<BiRow>(`/payments/${encoded(payment)}/retry`, payload),

  refunds: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/refunds', params)),

  createRefund: (payload: BiRow) => post<BiRow>('/refunds', payload),
  refundRemaining: async (params: BiFilters = {}): Promise<BiRow> =>
    get<BiRow>('/refunds/remaining', params),
  refundCashAccounts: async (): Promise<BiRow[]> =>
    pagedOf<BiRow>(await get<unknown>('/refunds/cash-accounts')).items,
  approveRefund: (refund: string | number, payload: BiRow = {}) =>
    post<BiRow>(`/refunds/${encoded(refund)}/approve`, payload),
  rejectRefund: (refund: string | number, payload: BiRow) =>
    post<BiRow>(`/refunds/${encoded(refund)}/reject`, payload),
  payRefund: (refund: string | number, payload: BiRow) =>
    post<BiRow>(`/refunds/${encoded(refund)}/pay`, payload),
  voidRefund: (refund: string | number, payload: BiRow) =>
    post<BiRow>(`/refunds/${encoded(refund)}/void`, payload),

  expenses: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/expenses', params)),

  createExpense: (payload: BiRow) => post<BiRow>('/expenses', payload),
  expenseHistory: async (expense: string | number): Promise<BiExpenseHistory> =>
    normalizeExpenseHistory(await get<unknown>(`/expenses/${encoded(expense)}/history`)),
  changeExpenseStatus: (expense: string | number, payload: BiRow) =>
    post<BiRow>(`/expenses/${encoded(expense)}/status`, payload),
  correctExpense: (expense: string | number, payload: BiRow) =>
    post<BiRow>(`/expenses/${encoded(expense)}/correct`, payload),
  voidExpense: (expense: string | number, payload: BiRow) =>
    post<BiRow>(`/expenses/${encoded(expense)}/void`, payload),

  expenseCategories: async (): Promise<BiRow[]> =>
    listOf<BiRow>(await get<unknown>('/expense-categories')),
  createExpenseCategory: (payload: BiRow) => post<BiRow>('/expense-categories', payload),

  customers: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/customers', params)),
  createCustomer: (payload: BiRow) => post<BiRow>('/customers', payload),
  mappingReviews: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/customers/mapping-reviews', params)),
  reviewMapping: (review: string | number, payload: BiRow) =>
    post<BiRow>(`/customers/mapping-reviews/${encoded(review)}/review`, payload),

  regions: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/regions', params)),
  regionLookup: async (params: BiFilters = {}): Promise<BiRegionLookup> =>
    normalizeRegionLookup(await get<unknown>('/regions/lookup', params)),
  importRegions: (payload: BiRow) => post<BiRow>('/regions/import', payload),

  audit: async (
    section: 'all' | 'payment-attempts' | 'expense-status' | 'refunds' | 'void',
    params: BiFilters = {},
  ): Promise<BiPaged<BiRow>> => {
    const suffix = section === 'all' ? '' : `/${section}`
    return pagedOf<BiRow>(await get<unknown>(`/audit${suffix}`, params))
  },

  // Finance — Cash Accounts
  cashAccounts: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/finance/cash-accounts', params)),
  cashAccountsStore: (payload: BiRow) => post<BiRow>('/finance/cash-accounts', payload),

  // Finance — Transfers
  transfers: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/finance/transfers', params)),
  transfersStore: (payload: BiRow) => post<BiRow>('/finance/transfers', payload),

  // Finance — Cash Receipts
  cashReceipts: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/finance/cash-receipts', params)),
  cashReceiptsStore: (payload: BiRow) => post<BiRow>('/finance/cash-receipts', payload),

  // Finance — Expense Payments
  expensePayments: async (expenseId?: string, params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    expenseId
      ? pagedOf<BiRow>(await get<unknown>(`/finance/expenses/${expenseId}/payments`, params))
      : pagedOf<BiRow>(await get<unknown>('/finance/expense-payments', params)),
  expensePaymentsStore: (expenseId: string | number, payload: BiRow) =>
    post<BiRow>(`/finance/expenses/${encoded(expenseId)}/payments`, payload),

  // Finance — Opening Balances (Saldo Awal)
  saldoAwalList: async (params: BiFilters = {}): Promise<unknown> =>
    get<unknown>('/finance/opening-balances', params),
  createOpeningBalance: (cashAccountId: string | number, payload: BiRow) =>
    post<BiRow>(`/finance/cash-accounts/${encoded(cashAccountId)}/opening-balance`, payload),
  correctOpeningBalance: (openingBalanceId: string | number, payload: BiRow) =>
    post<BiRow>(`/finance/opening-balances/${encoded(openingBalanceId)}/correct`, payload),

  // Finance P4 — Budgets
  financeP4Budgets: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/finance/p4/budgets', params)),
  financeP4UpsertBudget: (payload: BiRow) => post<BiRow>('/finance/p4/budgets', payload),

  // Finance P4 — Reconciliations
  financeP4Reconciliations: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/finance/p4/reconciliations', params)),
  financeP4CreateReconciliation: (payload: BiRow) => post<BiRow>('/finance/p4/reconciliations', payload),
  financeP4UpdateReconciliationStatus: (reconciliation: string | number, payload: BiRow) =>
    post<BiRow>(`/finance/p4/reconciliations/${encoded(reconciliation)}/status`, payload),

  // Finance P4 — Expense Approvals
  financeP4ExpenseApprovals: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/finance/p4/expense-approvals', params)),
  financeP4SubmitExpenseApproval: (expense: string | number, payload: BiRow = {}) =>
    post<BiRow>(`/finance/p4/expense-approvals/${encoded(expense)}/submit`, payload),
  financeP4DecideExpenseApproval: (approval: string | number, payload: BiRow) =>
    post<BiRow>(`/finance/p4/expense-approvals/${encoded(approval)}/decide`, payload),

  // Finance P3 — Reports & Analytics
  financeP3Dashboard: async (params: BiFilters = {}): Promise<BiDashboardPayload> =>
    normalizeDashboard(await get<unknown>('/finance/p3/dashboard', params)),
  financeP3Revenue: async (params: BiFilters = {}): Promise<BiRow> =>
    get<BiRow>('/finance/p3/revenue', params),
  financeP3Expenses: async (params: BiFilters = {}): Promise<BiRow> =>
    get<BiRow>('/finance/p3/expenses', params),
  financeP3ProfitLoss: async (params: BiFilters = {}): Promise<BiDashboardPayload> =>
    normalizeDashboard(await get<unknown>('/finance/p3/profit-loss', params)),
  financeP3CashFlow: async (params: BiFilters = {}): Promise<BiDashboardPayload> =>
    normalizeDashboard(await get<unknown>('/finance/p3/cash-flow', params)),
  financeP3Reports: async (params: BiFilters = {}): Promise<BiReportDefinition[]> =>
    normalizeReportDefinitions(await get<unknown>('/finance/p3/reports', params)),
  financeP3Report: async (reportId: string, params: BiFilters = {}): Promise<BiReportPayload> =>
    normalizeReport(await get<unknown>(`/finance/p3/reports/${encoded(reportId)}`, params)),
  financeP3ReportDrilldown: async (reportId: string, params: BiFilters = {}): Promise<BiDrilldownPayload> =>
    normalizeDrilldown(await get<unknown>(`/finance/p3/reports/${encoded(reportId)}/drilldown`, params)),
  exportFinanceP3Report: (reportId: string, format: BiExportFormat, params: BiFilters = {}) =>
    downloadExport(reportId, format, params, '/finance/p3/reports'),

  // Finance P5 — Alerts
  financeP5Alerts: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/finance/p5/alerts', params)),
  financeP5Alert: async (alertId: string | number): Promise<BiRow> =>
    get<BiRow>(`/finance/p5/alerts/${encoded(alertId)}`),
  financeP5AlertRead: (alertId: string | number) =>
    post<BiRow>(`/finance/p5/alerts/${encoded(alertId)}/read`),
  financeP5AlertAcknowledge: (alertId: string | number, payload: BiRow = {}) =>
    post<BiRow>(`/finance/p5/alerts/${encoded(alertId)}/acknowledge`, payload),
  financeP5AlertDismiss: (alertId: string | number, payload: BiRow = {}) =>
    post<BiRow>(`/finance/p5/alerts/${encoded(alertId)}/dismiss`, payload),

  // Finance P5 — Service Performance
  financeP5ServicePerformance: async (params: BiFilters = {}): Promise<BiRow> =>
    get<BiRow>('/finance/p5/service-performance', params),

  // Finance P5 — Summaries
  financeP5Summaries: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
    pagedOf<BiRow>(await get<unknown>('/finance/p5/summaries', params)),
  financeP5Summary: async (snapshotId: string | number): Promise<BiRow> =>
    get<BiRow>(`/finance/p5/summaries/${encoded(snapshotId)}`),
  financeP5GenerateSummary: (payload: BiRow) =>
    post<BiRow>('/finance/p5/summaries/generate', payload),
  financeP5RegenerateSummary: (snapshotId: string | number, payload: BiRow = {}) =>
    post<BiRow>(`/finance/p5/summaries/${encoded(snapshotId)}/regenerate`, payload),
}
