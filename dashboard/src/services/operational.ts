import { http } from './http'

/** Paginated orders dari V1 `/api/v1/orders`. */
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

const metaOf = <T>(value: T | null | undefined): Record<string, unknown> => {
  if (!value || typeof value !== 'object') return {} as Record<string, unknown>
  return value as Record<string, unknown>
}

/** Paginated orders dari `/v1/orders`. */
export const fetchOrders = async (params: OrdersParams = {}): Promise<PaginatedOrders> => {
  const { data } = await http.get<{ data: any[]; meta?: Record<string, unknown>; links?: any }>(
    '/orders',
    { params: { ...params, per_page: params.per_page ?? 15 } },
  )
  return {
    data: data.data ?? [],
    meta: metaOf(data.meta),
    links: data.links ?? { first: '', last: '', prev: null, next: null },
  }
}

export const fetchOrder = async (id: string | number): Promise<any> => {
  const { data } = await http.get<{ data: any }>(`/orders/${id}`)
  return data.data
}

/** Paginated payments dari `/v1/payments`. */
export interface PaginatedPayments {
  data: any[]
  meta: Record<string, unknown>
  links: { first: string; last: string; prev: string | null; next: string | null }
}
export interface PaymentsParams {
  order_id?: number | string
  status?: string
  payment_method_id?: number
  per_page?: number
  page?: number
}

export const fetchPayments = async (params: PaymentsParams = {}): Promise<PaginatedPayments> => {
  const { data } = await http.get<{ data: any[]; meta?: Record<string, unknown>; links?: any }>(
    '/payments',
    { params: { ...params, per_page: params.per_page ?? 15 } },
  )
  return {
    data: data.data ?? [],
    meta: metaOf(data.meta),
    links: data.links ?? { first: '', last: '', prev: null, next: null },
  }
}

export const fetchPayment = async (id: string | number): Promise<any> => {
  const { data } = await http.get<{ data: any }>(`/payments/${id}`)
  return data.data
}

export const fetchPaymentAttempts = async (orderId: string | number): Promise<any[]> => {
  const { data } = await http.get<{ data: any[] }>(`/payments/attempts/${orderId}`)
  return data.data ?? []
}

export const fetchPaymentHistory = async (paymentId: string | number): Promise<any[]> => {
  const { data } = await http.get<{ data: any[] }>(`/payments/${paymentId}/history`)
  return data.data ?? []
}

/** Pelanggan dari V1 `/v1/customers` (Baca saja). */
export interface CustomersParams {
  search?: string
  per_page?: number
  page?: number
}

export interface PaginatedCustomers {
  data: any[]
  meta: Record<string, unknown>
  links: { first: string; last: string; prev: string | null; next: string | null }
}

export const fetchCustomers = async (params: CustomersParams = {}): Promise<PaginatedCustomers> => {
  const { data } = await http.get<{ data: any[]; meta?: Record<string, unknown>; links?: any }>(
    '/customers',
    { params: { ...params, per_page: params.per_page ?? 15 } },
  )
  return {
    data: data.data ?? [],
    meta: metaOf(data.meta),
    links: data.links ?? { first: '', last: '', prev: null, next: null },
  }
}

export const fetchCustomer = async (id: string | number): Promise<any> => {
  const { data } = await http.get<{ data: any }>(`/customers/${id}`)
  return data.data
}

/** Tugas antar-jemput dari V1 `/v1/tasks`. */
export interface TasksParams {
  status?: string
  courier_id?: number
  per_page?: number
  page?: number
}

export interface PaginatedTasks {
  data: any[]
  meta: Record<string, unknown>
  links: { first: string; last: string; prev: string | null; next: string | null }
}

export const fetchTasks = async (params: TasksParams = {}): Promise<PaginatedTasks> => {
  const { data } = await http.get<{ data: any[]; meta?: Record<string, unknown>; links?: any }>(
    '/tasks',
    { params: { ...params, per_page: params.per_page ?? 15 } },
  )
  return {
    data: data.data ?? [],
    meta: metaOf(data.meta),
    links: data.links ?? { first: '', last: '', prev: null, next: null },
  }
}

export const fetchTask = async (id: string | number): Promise<any> => {
  const { data } = await http.get<{ data: any }>(`/tasks/${id}`)
  return data.data
}

/** Region lookup dari V1 `/v1/regions`. */
export interface RegionsParams {
  search?: string
  per_page?: number
  page?: number
}

export const fetchRegions = async (params: RegionsParams = {}): Promise<any[]> => {
  const { data } = await http.get<{ data: any[] }>('/regions', { params: { per_page: 100 } })
  return data.data ?? []
}

export const lookupRegions = async (search?: string): Promise<any[]> => {
  const { data } = await http.get<{ data: any[] }>('/regions', {
    params: { search, per_page: 100 },
  })
  return data.data ?? []
}
