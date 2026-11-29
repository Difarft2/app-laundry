import type { BiColumn, BiMetric, BiRow } from '@/types/bi-v2'

const moneyFormatter = new Intl.NumberFormat('id-ID', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
})
const numberFormatter = new Intl.NumberFormat('id-ID')
const dateFormatter = new Intl.DateTimeFormat('id-ID', {
  day: '2-digit',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'UTC',
})

export type BiUnitKind = 'money' | 'percent' | 'count' | 'ratio' | 'unknown'

const BOOLEAN_COLUMN_KEY = /^(is_|has_|verified$|aktif$|all_mapped$|biaya_benar_dikeluarkan$|tidak_dapat_dikembalikan$)/

/** Kolom boolean dari resource V2 perlu label Ya/Tidak, bukan `true`/`false`. */
export const isBooleanColumnKey = (key: string): boolean => BOOLEAN_COLUMN_KEY.test(key)

/** Satuan menentukan cara format; jangan mencampur count dengan rupiah. */
export const biUnitKind = (unit?: string | null, code?: string): BiUnitKind => {
  const value = `${unit ?? ''}`.toLowerCase().trim()

  if (/rp|rupiah|idr|idridr/.test(value)) return 'money'
  if (/%|persen/.test(value)) return 'percent'
  if (/^count$|^jumlah$|^unit$|^item$|^record$|^quantity$/.test(value)) return 'count'
  if (/rasio|ratio/.test(value)) return 'ratio'
  if (value && value !== '—') return 'unknown'

  const fallbackCode = code ?? ''
  if (/revenue|pendapatan|omzet|net_income|refund|expense|pengeluaran|amount|nominal/i.test(fallbackCode)) {
    return 'money'
  }
  if (/count|jumlah_|total_/i.test(fallbackCode)) return 'count'

  return 'unknown'
}

export const formatBiMoney = (value: unknown): string => {
  const amount = Number(value)
  return Number.isFinite(amount) ? `Rp${moneyFormatter.format(amount)}` : '—'
}

export const formatBiNumber = (value: unknown): string => {
  const amount = Number(value)
  return Number.isFinite(amount) ? numberFormatter.format(amount) : '—'
}

/** Label konsisten untuk field boolean dari resource V2. */
export const formatBiBoolean = (value: unknown): string => {
  if (value === true || value === 1 || ['1', 'true', 'ya', 'yes'].includes(String(value).toLowerCase())) {
    return 'Ya'
  }
  if (
    value === false ||
    value === 0 ||
    ['0', 'false', 'tidak', 'no'].includes(String(value).toLowerCase())
  ) {
    return 'Tidak'
  }
  return '—'
}

export const formatBiDate = (value: unknown): string => {
  if (value === null || value === undefined || value === '') return '—'

  const numeric = typeof value === 'number' ? value : Number(value)
  const timestamp =
    Number.isFinite(numeric) && numeric > 0 ? (numeric > 1e12 ? numeric : numeric * 1000) : NaN
  const date = Number.isNaN(timestamp) ? new Date(String(value)) : new Date(timestamp)

  return Number.isNaN(date.getTime()) ? String(value) : `${dateFormatter.format(date)} UTC`
}

const formatObjectValue = (value: Record<string, unknown>): string => {
  const label = value.label ?? value.name ?? value.nama ?? value.kode ?? value.code ?? value.value
  if (label !== undefined && label !== null && typeof label !== 'object') return String(label)
  if (Array.isArray(value)) return value.map((entry) => formatBiValue(entry)).join(', ')
  return '—'
}

export const formatBiValue = (value: unknown, type?: BiColumn['type']): string => {
  if (value === null || value === undefined || value === '') return '—'
  if (typeof value === 'boolean') return formatBiBoolean(value)

  if (type === 'money') return formatBiMoney(value)
  if (type === 'number') return formatBiNumber(value)
  if (type === 'percent') return `${formatBiNumber(value)}%`
  if (type === 'date') return formatBiDate(value)
  if (Array.isArray(value)) return value.map((entry) => formatBiValue(entry)).join(', ')
  if (typeof value === 'object') return formatObjectValue(value as Record<string, unknown>)

  return String(value)
}

export const formatBiMetric = (metric: BiMetric): string => {
  const kind = biUnitKind(metric.unit, metric.code)

  if (kind === 'money') return formatBiMoney(metric.value)
  if (kind === 'percent') return `${formatBiNumber(metric.value)}%`
  if (kind === 'count' || kind === 'ratio') return formatBiNumber(metric.value)

  const formatted = formatBiValue(metric.value)
  return metric.unit ? `${formatted} ${metric.unit}` : formatted
}

/** Perbandingan hanya sah bila nilai kini dan sebelumnya memakai satuan yang sama. */
export const hasComparableMetric = (metric: BiMetric): boolean => {
  const kind = biUnitKind(metric.unit, metric.code)
  if (kind === 'unknown') return false

  const current = Number(metric.value)
  const previous = Number(metric.previousValue)
  return (
    metric.previousValue !== null &&
    metric.previousValue !== undefined &&
    metric.value !== null &&
    metric.value !== undefined &&
    Number.isFinite(current) &&
    Number.isFinite(previous)
  )
}

export const formatBiComparison = (metric: BiMetric): string => {
  if (!hasComparableMetric(metric)) return '—'

  const kind = biUnitKind(metric.unit, metric.code)
  const formatPart = (value: unknown): string => {
    if (kind === 'money') return formatBiMoney(value)
    if (kind === 'percent') return `${formatBiNumber(value)}%`
    return formatBiNumber(value)
  }

  const percent = Number(metric.changePercent)
  const change =
    metric.changePercent !== null && metric.changePercent !== undefined && Number.isFinite(percent)
      ? `${percent >= 0 ? '+' : ''}${formatBiNumber(percent)}%`
      : (() => {
          // Backend mengirim `change` sebagai string rupiah; hitung selisih dari
          // dua nilai yang sejenis agar satuan count/rasio tidak tercampur Rp.
          const delta = Number(metric.value) - Number(metric.previousValue)
          return `${delta >= 0 ? '+' : ''}${formatPart(delta)}`
        })()

  return `${formatPart(metric.previousValue)} → ${formatPart(metric.value)} · ${change}`
}

export const statusTone = (
  value: unknown,
): 'success' | 'warning' | 'error' | 'info' | 'gray' => {
  const status = String(value ?? '').toLowerCase()

  if (['berhasil', 'success', 'valid', 'paid', 'lunas', 'aktif', 'approved', 'selesai', 'siap', 'ok'].includes(status)) {
    return 'success'
  }
  if (['menunggu', 'pending', 'perlu_ditinjau', 'review', 'process', 'diproses', 'sebagian'].includes(status)) {
    return 'warning'
  }
  if (['dibatalkan', 'void', 'rejected', 'ditolak', 'expired', 'kedaluwarsa', 'error'].includes(status)) {
    return 'error'
  }
  if (['belum final', 'incomplete', 'info'].includes(status)) return 'info'
  return 'gray'
}

/** Mendukung kunci bertingkat seperti `pelanggan.nama`. */
export const rowValue = (row: BiRow, key: string): unknown =>
  key.split('.').reduce<unknown>((current, part) => {
    if (!current || typeof current !== 'object') return undefined
    return (current as BiRow)[part]
  }, row)
