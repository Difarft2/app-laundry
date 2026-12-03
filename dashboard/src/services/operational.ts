import { httpV2 } from './http-v2'

/** Extract meta pagination from V2 response */
const metaOf = <T>(value: T | null | undefined): Record<string, unknown> => {
  if (!value || typeof value !== 'object') return {} as Record<string, unknown>
  return (value as Record<string, unknown>)
}

/** Extract array from V2 response */
const listOf = <T>(value: unknown, depth = 0): T[] => {
  if (Array.isArray(value)) return value as T[]
  if (!value || typeof value !== 'object' || depth > 4) return [] as T[]
  const LIST_KEYS: string[] = ['data', 'items', 'rows', 'details', 'results', 'reports', 'definitions', 'attempts', 'events']
  for (let i = 0; i < LIST_KEYS.length; i++) {
    const key = LIST_KEYS[i] as string
    if ((value as Record<string, unknown>)[key] === undefined || (value as Record<string, unknown>)[key] === null) continue
    const nested = listOf<unknown>((value as Record<string, unknown>)[key], depth + 1)
    if (nested.length > 0) return nested as T[]
  }
  const safeValue: Record<string, unknown> = (value || {}) as Record<string, unknown>
  const values = Object.values(safeValue)
  if (values.length > 0 && values.every((v: unknown) => typeof v === 'object' && !Array.isArray(v))) return values as T[]
  return [] as T[]
}

/** Paginated orders dari /v2/orders */
export interface PaginatedOrders {
  data: any[]
  meta: Record<string, unknown>
  links: { first: string; last: string; prev: string | null; next: string | null }
}
export interface OrdersParams {
  search?: string
  status_pesanan?: string
  sub_status?: string
  fulfillment_type?: string
  customer_id?: number | string
  from?: string
  to?: string
  per_page?: number
  page?: number
}
export const listOrders = async (params: OrdersParams = {}): Promise<PaginatedOrders> => {
  const { data } = await httpV2.get<{ data: any[]; meta: any; links: any }>('/v2/orders', {
    params: { search: params.search, status_pesanan: params.status_pesanan, sub_status: params.sub_status, fulfillment_type: params.fulfillment_type, customer_id: params.customer_id, from: params.from, to: params.to, per_page: params.per_page, page: params.page }
  })
  const items = listOf(data?.data ?? data) ?? []
  const meta = metaOf(data?.meta ?? data)
  return { data: items, meta: { current_page: meta.current_page ?? 1, last_page: meta.last_page ?? 1, per_page: meta.per_page ?? 15, total: meta.total ?? items.length, from: meta.from ?? null, to: meta.to ?? null }, links: data?.links ?? { first: '', last: '', prev: null, next: null } }
}

/** Order detail dari /v2/orders/{id} */
export const getOrder = async (id: number | string): Promise<any> => {
  const { data } = await httpV2.get<any>(`/v2/orders/${id}`)
  return {
    id_pesanan: data.id_pesanan ?? Number(id),
    kode_pesanan: data.kode_pesanan ?? '',
    pelanggan: data.pelanggan ?? { nama: data.nama_pelanggan ?? '', no_hp: data.no_hp ?? '', alamat: data.alamat ?? null },
    tanggal_masuk: data.tanggal_masuk ?? '',
    estimasi_selesai: data.estimasi_selesai ?? null,
    tanggal_selesai: data.tanggal_selesai ?? null,
    status_pesanan: data.status_pesanan ?? 'menunggu',
    sub_status: data.sub_status ?? null,
    fulfillment_type: data.fulfillment_type ?? null,
    subtotal: Number(data.subtotal) ?? 0,
    diskon: Number(data.diskon) ?? 0,
    total_harga: Number(data.total_harga) ?? 0,
    total_terbayar: Number(data.total_terbayar) ?? 0,
    sisa_pembayaran: Number(data.sisa_pembayaran) ?? 0,
    catatan: data.catatan ?? null,
    pembayaran: data.pembayaran ? data.pembayaran.map((p: any) => ({
      id_pembayaran: p.id_pembayaran ?? '',
      kode_pembayaran: p.kode_pembayaran ?? null,
      id_percobaan: p.id_percobaan ?? null,
      parent_attempt_id: p.parent_attempt_id ?? null,
      attempt_no: Number(p.attempt_no) ?? 1,
      is_latest_attempt: p.is_latest_attempt ?? false,
      status_pembayaran: p.status_pembayaran ?? 'menunggu',
      jenis_pembayaran: p.jenis_pembayaran ?? 'dp',
      jumlah_bayar: Number(p.jumlah_bayar) ?? 0,
      amount_received: Number(p.amount_received) ?? 0,
      amount_applied: Number(p.amount_applied) ?? 0,
      change_amount: p.change_amount != null ? Number(p.change_amount) : null,
      expires_at: p.expires_at ?? null,
      expired_at: p.expired_at ?? null,
      verified_at: p.verified_at ?? null,
      rejected_at: p.rejected_at ?? null,
      reopened_at: p.reopened_at ?? null,
      reopen_count: Number(p.reopen_count) ?? 0,
      catatan: p.catatan ?? null,
      id_pesanan: p.id_pesanan ?? '',
      kode_pesanan: p.kode_pesanan ?? ''
    })) : [],
    detail_pesanan: data.detail_pesanan ? data.detail_pesanan.map((d: any) => ({
      id_detail_pesanan: d.id_detail_pesanan ?? 0,
      id_layanan: d.id_layanan ?? 0,
      nama_layanan: d.nama_layanan ?? '',
      harga_satuan: Number(d.harga_satuan) ?? 0,
      jumlah: Number(d.jumlah) ?? 1,
      satuan: d.satuan ?? 'kg',
      subtotal: Number(d.subtotal) ?? 0,
      catatan: d.catatan ?? null,
      jenis_finishing: d.jenis_finishing ?? null
    })) : [],
    riwayat_status: data.riwayat_status ? data.riwayat_status.map((h: any) => ({
      status_sebelumnya: h.status_sebelumnya ?? '',
      status_selanjutnya: h.status_selanjutnya ?? '',
      keterangan: h.keterangan ?? '',
      tanggal_perubahan: h.tanggal_perubahan ?? '',
      user: h.actor_name ?? h.user_name ?? null
    })) : [],
    riwayat_proses: data.riwayat_proses ? data.riwayat_proses.map((p: any) => ({
      id_proses_laundry: p.id_proses_laundry ?? 0,
      status_proses: p.status_proses ?? 'menunggu',
      mulai_proses: p.mulai_proses ?? null,
      selesai_proses: p.selesai_proses ?? null,
      petugas: p.petugas ?? null,
      riwayat_proses: (p.riwayat_proses ?? []).map((rp: any) => ({
        status_sebelumnya: rp.status_sebelumnya ?? '',
        status_selanjutnya: rp.status_selanjutnya ?? '',
        keterangan: rp.keterangan ?? '',
        tanggal_perubahan: rp.tanggal_perubahan ?? '',
        user: rp.user ?? null
      }))
    })) : [],
    antar_jemput: data.antar_jemput ? data.antar_jemput.map((t: any) => ({
      id_antar_jemput: t.id_antar_jemput ?? 0,
      sumber: t.sumber ?? 'internal',
      jenis_antar_jemput: t.jenis_antar_jemput ?? 'penjemputan',
      status_antar_jemput: t.status_antar_jemput ?? 'menunggu',
      alamat_tujuan: t.alamat_tujuan ?? '',
      nama_penerima: t.nama_penerima ?? null,
      no_hp_penerima: t.no_hp_penerima ?? null,
      provinsi_code: t.provinsi_code ?? null,
      kota_kabupaten_code: t.kota_kabupaten_code ?? null,
      kecamatan_code: t.kecamatan_code ?? null,
      jadwal: t.jadwal ?? null,
      tanggal_selesai: t.tanggal_selesai ?? null,
      catatan: t.catatan ?? null,
      biaya_aktual: t.biaya_aktual != null ? Number(t.biaya_aktual) : null,
      verified_at: t.verified_at ?? null,
      verified_by: t.verified_by ?? null,
      void_at: t.void_at ?? null,
      void_by: t.void_by ?? null,
      void_reason: t.void_reason ?? null,
      id_kurir: t.id_kurir ?? null,
      kurir: t.kurir ? { id: String(t.kurir.id ?? ''), name: t.kurir.name ?? '', no_hp: t.kurir.no_hp ?? null } : null,
      pesanan: t.pesanan ? { id_pesanan: t.pesanan.id_pesanan ?? 0, kode_pesanan: t.pesanan.kode_pesanan ?? '', status_pesanan: t.pesanan.status_pesanan ?? 'menunggu' } : null
    })) : [],
    created_at: data.created_at ?? '',
    updated_at: data.updated_at ?? ''
  }
}

/** Paginated payments dari /v2/payments */
export interface PaginatedPayments {
  data: any[]
  meta: Record<string, unknown>
}
export interface PaymentParams {
  status_pembayaran?: 'berhasil' | 'menunggu' | 'dibatalkan' | 'kedaluwarsa'
  kode_metode?: number | string
  jenis_pembayaran?: 'dp' | 'angsuran' | 'pelunasan'
  id_pesanan?: number | string
  is_latest_attempt?: boolean
  tanggal_mulai?: string
  tanggal_selesai?: string
  per_page?: number
  page?: number
}
export const listPayments = async (params: PaymentParams = {}): Promise<PaginatedPayments> => {
  const { data } = await httpV2.get<{ data: any[]; meta: any }>('/v2/payments', {
    params: { status_pembayaran: params.status_pembayaran, kode_metode: params.kode_metode, jenis_pembayaran: params.jenis_pembayaran, id_pesanan: params.id_pesanan, is_latest_attempt: params.is_latest_attempt, tanggal_mulai: params.tanggal_mulai, tanggal_selesai: params.tanggal_selesai, per_page: params.per_page, page: params.page }
  })
  const items = listOf(data?.data ?? data) ?? []
  const meta = metaOf(data?.meta ?? data)
  return { data: items, meta: { current_page: meta.current_page ?? 1, last_page: meta.last_page ?? 1, per_page: meta.per_page ?? 15, total: meta.total ?? items.length, from: meta.from ?? null, to: meta.to ?? null } }
}
export const getPayment = async (id: number | string): Promise<any> => {
  const { data } = await httpV2.get<any>(`/v2/payments/${id}`)
  return {
    id_pembayaran: data.id_pembayaran ?? id,
    kode_pembayaran: data.kode_pembayaran ?? null,
    id_pesanan: data.id_pesanan ?? '',
    kode_pesanan: data.kode_pesanan ?? null,
    total_harga: Number(data.total_harga) ?? 0,
    user: data.user ? { id: data.user.id ?? 0, name: data.user.name ?? '', no_hp: data.user.no_hp ?? '' } : undefined,
    attempt_no: Number(data.attempt_no) ?? 1,
    is_latest_attempt: data.is_latest_attempt ?? false,
    status_pembayaran: data.status_pembayaran ?? 'menunggu',
    jenis_pembayaran: data.jenis_pembayaran ?? 'dp',
    jumlah_bayar: Number(data.jumlah_bayar) ?? 0,
    amount_received: Number(data.amount_received) ?? 0,
    amount_applied: Number(data.amount_applied) ?? 0,
    change_amount: data.change_amount != null ? Number(data.change_amount) : null,
    expires_at: data.expires_at ?? null,
    expired_at: data.expired_at ?? null,
    verified_at: data.verified_at ?? null,
    rejected_at: data.rejected_at ?? null,
    reopened_at: data.reopened_at ?? null,
    reopen_count: Number(data.reopen_count) ?? 0,
    catatan: data.catatan ?? null,
    created_at: data.created_at ?? '',
    updated_at: data.updated_at ?? ''
  }
}

/** Percobaan pembayaran dari /v2/payments/attempts/{order} */
export const listPaymentAttempts = async (orderId: number | string): Promise<any[]> => {
  const { data } = await httpV2.get<{ attempts: any[] }>(`/v2/payments/attempts/${orderId}`)
  return listOf(data?.attempts ?? data) ?? []
}
export const historyPaymentAttempts = async (orderId: number | string): Promise<any[]> => listPaymentAttempts(orderId)
export const paymentHistory = async (paymentId: number | string): Promise<{ attempts: any[]; events: any[] }> => {
  const { data } = await httpV2.get<{ attempts: any[]; events: any[] }>(`/v2/payments/${paymentId}/history`)
  return { attempts: listOf(data?.attempts ?? data) ?? [], events: data?.events ?? [] }
}

/** Pelanggan dari /v2/customers */
export const listCustomers = async (params: any = {}): Promise<{ data: any[]; meta: Record<string, unknown> }> => {
  const { data } = await httpV2.get<{ data: any[]; meta: any }>('/v2/customers', {
    params: { search: params.search, no_hp: params.no_hp, status_validasi: params.status_validasi, per_page: params.per_page, page: params.page }
  })
  return { data: listOf(data?.data ?? data) ?? [], meta: metaOf(data?.meta ?? data) }
}
export const getCustomer = async (id: number | string): Promise<any> => {
  const { data } = await httpV2.get<any>(`/v2/customers/${id}`)
  return {
    id_customer: data.id_customer ?? id,
    kode_customer: data.kode_customer ?? null,
    nama_customer: data.nama_customer ?? data.nama ?? '',
    nama: data.nama ?? null,
    no_hp: data.no_hp ?? '',
    alamat: data.alamat ?? null,
    provinsi_code: data.provinsi_code ?? null,
    kota_kabupaten_code: data.kota_kabupaten_code ?? null,
    kecamatan_code: data.kecamatan_code ?? null,
    status_validasi: data.status_validasi ?? null,
    sumber: data.sumber ?? null,
    total_order: Number(data.total_order) ?? 0,
    total_pendapatan: Number(data.total_pendapatan) ?? 0,
    created_at: data.created_at ?? ''
  }
}

/** Tugas antar-jemput dari /v2/tasks */
export const listTasks = async (params: any = {}): Promise<{ data: any[]; meta: Record<string, unknown> }> => {
  const { data } = await httpV2.get<{ data: any[]; meta: any }>('/v2/tasks', {
    params: { search: params.search, status: params.status, sumber: params.sumber, jenis: params.jenis, id_kurir: params.id_kurir, unassigned: params.unassigned, from: params.from, to: params.to, include_void: params.include_void, per_page: params.per_page, page: params.page }
  })
  return { data: listOf(data?.data ?? data) ?? [], meta: metaOf(data?.meta ?? data) }
}
export const getTask = async (id: number | string): Promise<any> => {
  const { data } = await httpV2.get<any>(`/v2/tasks/${id}`)
  return {
    id_antar_jemput: data.id_antar_jemput ?? id,
    sumber: data.sumber ?? 'internal',
    jenis_antar_jemput: data.jenis_antar_jemput ?? 'penjemputan',
    status_antar_jemput: data.status_antar_jemput ?? 'menunggu',
    alamat_tujuan: data.alamat_tujuan ?? '',
    nama_penerima: data.nama_penerima ?? null,
    no_hp_penerima: data.no_hp_penerima ?? null,
    provinsi_code: data.provinsi_code ?? null,
    kota_kabupaten_code: data.kota_kabupaten_code ?? null,
    kecamatan_code: data.kecamatan_code ?? null,
    jadwal: data.jadwal ?? null,
    tanggal_selesai: data.tanggal_selesai ?? null,
    catatan: data.catatan ?? null,
    biaya_aktual: data.biaya_aktual != null ? Number(data.biaya_aktual) : null,
    verified_at: data.verified_at ?? null,
    verified_by: data.verified_by ?? null,
    void_at: data.void_at ?? null,
    void_by: data.void_by ?? null,
    void_reason: data.void_reason ?? null,
    id_kurir: data.id_kurir ?? null,
    kurir: data.kurir ? { id: String(data.kurir.id ?? ''), name: data.kurir.name ?? '', no_hp: data.kurir.no_hp ?? null } : null,
    pesanan: data.pesanan ? { id_pesanan: data.pesanan.id_pesanan ?? 0, kode_pesanan: data.pesanan.kode_pesanan ?? '', status_pesanan: data.pesanan.status_pesanan ?? 'menunggu' } : null,
    created_at: data.created_at ?? '',
    updated_at: data.updated_at ?? ''
  }
}

/** Region lookup dari /v2/regions/lookup */
export const regionLookup = async (params: { provinsi_code?: string; kota_kabupaten_code?: string; kecamatan_code?: string; desa_code?: string } = {}): Promise<any> => {
  const { data } = await httpV2.get<any>('/v2/regions/lookup', { params: { provinsi_code: params.provinsi_code, kota_kabupaten_code: params.kota_kabupaten_code, kecamatan_code: params.kecamatan_code, desa_code: params.desa_code } })
  return data
}

/** Region dari /v2/regions */
export const listRegions = async (params: any = {}): Promise<{ data: any[]; meta: Record<string, unknown> }> => {
  const { data } = await httpV2.get<{ data: any[]; meta: any }>('/v2/regions', { params: { search: params.search, level: params.level, aktif: params.aktif, per_page: params.per_page, page: params.page } })
  return { data: listOf(data?.data ?? data) ?? [], meta: metaOf(data?.meta ?? data) }
}
export const getRegion = async (id: number | string): Promise<any> => {
  const { data } = await httpV2.get<any>(`/v2/regions/${id}`)
  return {
    id_region: data.id_region ?? id,
    code: data.code ?? null,
    nama: data.nama ?? '',
    level: data.level ?? 'provinsi',
    parent_code: data.parent_code ?? null,
    parent_name: data.parent_name ?? null,
    source: data.source ?? null,
    version: data.version ?? null,
    aktif: data.aktif ?? false,
    provinsi: data.provinsi ?? null,
    kota: data.kota ?? null,
    kota_kabupaten: data.kota_kabupaten ?? null,
    kecamatan: data.kecamatan ?? null,
    desa: data.desa ?? null
  }
}

/** Import wilayah (mutasi management) */
export interface ImportRegionsPayload {
  source: string
  version: string
  rows: Array<{ code: string; name: string; level: string; parent_code?: string; aktif?: boolean }>
}
export interface ImportRegionsResult {
  id_region_import: number
  source: string
  version: string
  row_count: number
}
export const importRegions = async (payload: ImportRegionsPayload): Promise<ImportRegionsResult> => {
  const { data } = await httpV2.post<{ id_region_import: number; source: string; version: string; row_count: number }>('/v2/regions/import', payload)
  return data
}

/** Operational dashboard dari /v2/dashboard/operational */
export const operationalDashboard = async (scope: 'owner' | 'operational' | 'courier' = 'operational', params: { period?: string; from?: string; to?: string; compare?: boolean } = {}): Promise<any> => {
  const { data } = await httpV2.get<any>(`/v2/dashboard/${scope}`, { params: { period: params.period, from: params.from, to: params.to, compare: params.compare } })
  return data || { scope, scope_detail: { role: null, courier_id: null }, period: { type: 'monthly', timezone: 'Asia/Jakarta', inclusive: true, start: '', end: '', previous_start: '', previous_end: '' }, groups: {}, metrics: [] }
}