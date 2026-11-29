import axios from 'axios'
import { clearToken, getToken } from './token'

/**
 * Klien HTTP khusus BI V2.
 *
 * `VITE_API_BASE_URL` berisi base URL tanpa versi, contoh:
 * http://127.0.0.1:8000/api
 *
 * Semua permintaan BI V2 memakai prefix `/api/v2` dan tidak boleh
 * memakai klien V1 (`services/http.ts`).
 */
const rawBaseUrl = import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/api'
const baseURL = `${rawBaseUrl.replace(/\/+$/, '')}/v2`

export const httpV2 = axios.create({
  baseURL,
  timeout: 20000,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

httpV2.interceptors.request.use((config) => {
  const token = getToken()

  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }

  return config
})

httpV2.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error.response?.status
    const url = String(error.config?.url ?? '')
    const isLoginRequest = url.includes('/auth/login')

    if (status === 401 && !isLoginRequest) {
      clearToken()

      if (!window.location.pathname.startsWith('/signin')) {
        const redirect = encodeURIComponent(`${window.location.pathname}${window.location.search}`)
        window.location.assign(`/signin?redirect=${redirect}&expired=1`)
      }
    }

    return Promise.reject(error)
  },
)

export interface V2ApiFieldErrors {
  [field: string]: string[]
}

export interface V2ApiError {
  status?: number
  message: string
  errors?: V2ApiFieldErrors
  isNetworkError?: boolean
}

const fieldErrorsFrom = (error: unknown): V2ApiFieldErrors | undefined => {
  if (!axios.isAxiosError(error)) return undefined
  const raw = error.response?.data as { errors?: V2ApiFieldErrors } | undefined
  if (!raw?.errors || typeof raw.errors !== 'object' || Array.isArray(raw.errors)) return undefined

  const cleaned: V2ApiFieldErrors = {}
  for (const [field, messages] of Object.entries(raw.errors)) {
    const list = Array.isArray(messages) ? messages : [messages]
    const values = list
      .map((message) => String(message ?? '').trim())
      .filter((message) => message.length > 0)
    if (values.length > 0) cleaned[field] = values
  }

  return Object.keys(cleaned).length > 0 ? cleaned : undefined
}

/** Validation Laravel `errors` per field, siap ditampilkan di formulir. */
export const fieldErrorsOf = (error: unknown): V2ApiFieldErrors => fieldErrorsFrom(error) ?? {}

/** Ringkasan field-by-field bila hanya ada satu tempat pesan error. */
export const formatV2FieldErrors = (error: unknown): string => {
  const errors = fieldErrorsFrom(error)
  if (!errors) return ''

  return Object.entries(errors)
    .map(([field, messages]) => `${field}: ${messages.join(', ')}`)
    .join(' · ')
}

const genericMessage: Record<number, string> = {
  400: 'Permintaan tidak dapat diproses.',
  401: 'Sesi Anda berakhir. Silakan login kembali.',
  403: 'Anda tidak memiliki izin untuk tindakan ini.',
  404: 'Data yang diminta tidak ditemukan.',
  422: 'Data yang dikirim belum valid.',
  429: 'Terlalu banyak percobaan. Coba lagi dalam satu menit.',
  500: 'Terjadi kesalahan pada server. Coba beberapa saat lagi.',
}

export const normalizeV2ApiError = (error: unknown): V2ApiError => {
  if (axios.isAxiosError(error)) {
    if (!error.response) {
      return {
        message: `Tidak dapat terhubung ke server API V2. Pastikan backend berjalan di ${rawBaseUrl.replace(/\/+$/, '')}`,
        isNetworkError: true,
      }
    }

    const status = error.response.status
    const raw = error.response.data as { message?: string; errors?: V2ApiFieldErrors } | undefined
    const errors = fieldErrorsOf(error)
    const fieldSummary = formatV2FieldErrors(error)

    return {
      status,
      message:
        status === 422 && fieldSummary
          ? `${genericMessage[422]} ${fieldSummary}`
          : (raw?.message ?? genericMessage[status] ?? 'Terjadi kesalahan.'),
      errors: Object.keys(errors).length > 0 ? errors : raw?.errors,
    }
  }

  if (error instanceof Error && error.message) {
    return { message: error.message }
  }

  return { message: 'Terjadi kesalahan tak terduga.' }
}
