import type { RoleBadgeColor } from './roles'
import type { OrderStatus, ProcessStatus, ServiceFinishing } from '@/types/order'

export interface OrderStatusOption {
  value: OrderStatus
  label: string
  color: RoleBadgeColor
}

export const ORDER_STATUS_OPTIONS: OrderStatusOption[] = [
  { value: 'menunggu', label: 'Menunggu giliran', color: 'gray' },
  { value: 'diproses', label: 'Diproses', color: 'info' },
  { value: 'finishing', label: 'Finishing', color: 'warning' },
  { value: 'siap_diambil', label: 'Siap diambil', color: 'warning' },
  { value: 'selesai', label: 'Selesai', color: 'success' },
  { value: 'dibatalkan', label: 'Dibatalkan', color: 'error' },
]

/**
 * Urutan tahapan laundry yang dipakai setelah scan QR. Status pengantaran
 * sengaja tidak dimasukkan karena dikelola dari modul antar-jemput.
 */
export const LAUNDRY_STATUS_FLOW: OrderStatus[] = [
  'menunggu',
  'diproses',
  'finishing',
  'selesai',
]

export const nextLaundryStatus = (status: OrderStatus): OrderStatus | null => {
  const index = LAUNDRY_STATUS_FLOW.indexOf(status)
  if (index === -1 || index === LAUNDRY_STATUS_FLOW.length - 1) return null
  return LAUNDRY_STATUS_FLOW[index + 1] ?? null
}

/** Tahapan proses laundry yang benar-benar tersimpan di backend. */
export const PROCESS_STATUS_FLOW: ProcessStatus[] = [
  'menunggu',
  'pencucian',
  'pengeringan',
  'finishing',
  'selesai',
]

const PROCESS_STATUS_META: Record<ProcessStatus, { label: string; color: RoleBadgeColor }> = {
  menunggu: { label: 'Menunggu giliran cuci', color: 'gray' },
  pencucian: { label: 'Giliran dicuci', color: 'info' },
  pengeringan: { label: 'Dikeringkan', color: 'info' },
  finishing: { label: 'Dilipat / disetrika', color: 'warning' },
  selesai: { label: 'Proses selesai', color: 'success' },
}

export const processStatusLabel = (status: string): string =>
  PROCESS_STATUS_META[status as ProcessStatus]?.label ?? status

export const processStatusColor = (status: string): RoleBadgeColor =>
  PROCESS_STATUS_META[status as ProcessStatus]?.color ?? 'gray'

export const nextProcessStatus = (status: string): ProcessStatus | null => {
  const index = PROCESS_STATUS_FLOW.indexOf(status as ProcessStatus)
  if (index === -1 || index === PROCESS_STATUS_FLOW.length - 1) return null
  return PROCESS_STATUS_FLOW[index + 1] ?? null
}

/** Status pesanan utama yang setara dengan tahapan proses laundry. */
export const mainStatusOfProcess = (status: ProcessStatus): OrderStatus => {
  if (status === 'menunggu') return 'menunggu'
  if (status === 'pencucian' || status === 'pengeringan') return 'diproses'
  if (status === 'finishing') return 'finishing'
  return 'selesai'
}

const FINISHING_LABELS: Record<ServiceFinishing, string> = {
  lipat: 'Lipat',
  setrika: 'Setrika',
  tanpa_finishing: 'Tanpa finishing',
}

export const finishingLabel = (status?: ServiceFinishing | null): string =>
  status ? FINISHING_LABELS[status] : '-'

const statusMap = new Map(ORDER_STATUS_OPTIONS.map((opt) => [opt.value, opt]))

export const orderStatusLabel = (status: string): string =>
  statusMap.get(status as OrderStatus)?.label ?? status

export const orderStatusColor = (status: string): RoleBadgeColor =>
  statusMap.get(status as OrderStatus)?.color ?? 'gray'
