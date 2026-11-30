import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { biV2Api } from '@/services/bi-v2'
import { onOperationalChange } from '@/services/data-events'
import { normalizeV2ApiError } from '@/services/http-v2'
import { onSessionEvent } from '@/services/session-events'
import type { BiDashboardScope, BiFilterValue, BiFilters, BiPeriod } from '@/types/bi-v2'

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/

/** Frontend mengirim rentang custom hanya sebagai Y-m-d yang benar-benar valid. */
const validDate = (value: string): string | null => {
  if (!DATE_PATTERN.test(value)) return null

  const [year, month, day] = value.split('-').map(Number)
  const date = new Date(Date.UTC(year, month - 1, day))
  if (
    date.getUTCFullYear() !== year ||
    date.getUTCMonth() !== month - 1 ||
    date.getUTCDate() !== day
  ) {
    return null
  }

  return value
}

const stableJson = (value: BiFilters): string =>
  JSON.stringify(
    Object.fromEntries(
      Object.entries(value)
        .filter(([, entry]) => entry !== undefined && entry !== null && entry !== '')
        .sort(([left], [right]) => left.localeCompare(right)),
    ),
  )

/**
 * State bersama BI V2: periode, filter, cache data, status loading, dan error.
 * Setiap halaman memakai key unik agar tidak saling menimpa.
 */
export const useBiV2Store = defineStore('biV2', () => {
  const period = ref<BiPeriod>('monthly')
  const from = ref('')
  const to = ref('')
  const filters = ref<BiFilters>({})
  const accountKey = ref<string | null>(null)

  const data = ref<Record<string, unknown>>({})
  const loading = ref<Record<string, boolean>>({})
  const errors = ref<Record<string, string | null>>({})
  const loaded = ref<Record<string, boolean>>({})

  const customRange = computed<{ from: string; to: string } | null>(() => {
    if (period.value !== 'custom') return null

    const start = validDate(from.value)
    const end = validDate(to.value)
    if (!start || !end || start > end) return null

    return { from: start, to: end }
  })

  const customPeriodError = computed<string | null>(() => {
    if (period.value !== 'custom') return null
    if (!from.value || !to.value) return 'Pilih tanggal mulai dan tanggal akhir.'
    if (!validDate(from.value) || !validDate(to.value)) return 'Tanggal harus berformat YYYY-MM-DD.'
    if (from.value > to.value) return 'Tanggal akhir tidak boleh sebelum tanggal mulai.'
    return null
  })

  /** Refresh dimatikan sampai rentang custom lengkap dan valid. */
  const canRefresh = computed(() => customPeriodError.value === null)

  const periodParams = computed<BiFilters>(() => {
    const range = customRange.value
    if (range) return { period: 'custom', from: range.from, to: range.to }

    // Jangan pernah mengirim from/to setengah path atau untuk periode non-custom.
    return { period: period.value === 'custom' ? 'monthly' : period.value }
  })

  const queryParams = computed<BiFilters>(() => {
    const extra = { ...filters.value }
    delete extra.period
    delete extra.from
    delete extra.to

    return { ...periodParams.value, ...extra }
  })

  const isLoading = (key: string): boolean => Boolean(loading.value[key])
  const errorFor = (key: string): string | null => errors.value[key] ?? null
  const isLoaded = (key: string): boolean => Boolean(loaded.value[key])
  const valueFor = <T>(key: string): T | undefined => data.value[key] as T | undefined

  const setPeriod = (next: BiPeriod): void => {
    period.value = next
  }

  const setRange = (nextFrom: string, nextTo: string): void => {
    from.value = nextFrom
    to.value = nextTo
    if (nextFrom || nextTo) period.value = 'custom'
  }

  const setFilter = (key: string, value: BiFilterValue): void => {
    if (value === undefined || value === null || value === '') {
      delete filters.value[key]
      return
    }
    filters.value[key] = value
  }

  const setFilters = (next: BiFilters): void => {
    filters.value = { ...next }
  }

  const resetFilters = (): void => {
    period.value = 'monthly'
    from.value = ''
    to.value = ''
    filters.value = {}
  }

  const invalidatePrefix = (prefix: string): void => {
    for (const key of Object.keys(data.value)) {
      if (!key.startsWith(prefix)) continue
      delete data.value[key]
      delete errors.value[key]
      delete loaded.value[key]
    }
  }

  const invalidatePrefixes = (prefixes: string[]): void => {
    for (const prefix of prefixes) invalidatePrefix(prefix)
  }

  const invalidateAll = (): void => {
    data.value = {}
    errors.value = {}
    loaded.value = {}
  }

  const invalidate = (key?: string): void => {
    if (!key) {
      invalidateAll()
      return
    }

    delete data.value[key]
    delete errors.value[key]
    delete loaded.value[key]
  }

  /** Satu jalur untuk seluruh request: cache, loading, dan error terpusat. */
  const run = async <T>(
    key: string,
    fetcher: () => Promise<T>,
    force = false,
  ): Promise<T | null> => {
    if (!force && loaded.value[key] && data.value[key] !== undefined) {
      return data.value[key] as T
    }

    loading.value[key] = true
    errors.value[key] = null

    try {
      const result = await fetcher()
      data.value[key] = result
      loaded.value[key] = true
      return result
    } catch (error) {
      errors.value[key] = normalizeV2ApiError(error).message
      delete data.value[key]
      loaded.value[key] = false
      return null
    } finally {
      loading.value[key] = false
    }
  }

  const refresh = async <T>(key: string, fetcher: () => Promise<T>): Promise<T | null> =>
    run(key, fetcher, true)

  const loadCollection = async <T>(
    key: string,
    fetcher: () => Promise<T>,
    force = false,
  ): Promise<T | null> => run(key, fetcher, force)

  const loadDashboard = (scope: BiDashboardScope, force = false) =>
    run(`dashboard:${scope}`, () => biV2Api.dashboard(scope, queryParams.value), force)

  const loadKpiDefinitions = (force = false) =>
    run('kpi:definitions', () => biV2Api.kpiDefinitions(), force)

  const loadKpis = (force = false) => run('kpi:all', () => biV2Api.kpis(queryParams.value), force)

  const loadReports = (force = false) => run('reports', () => biV2Api.reports(), force)

  /** Hasil laporan bergantung pada periode store dan filter definisinya. */
  const reportKey = (reportId: string, extra: BiFilters = {}): string =>
    `report:${reportId}:${stableJson({ ...queryParams.value, ...extra })}`

  const drilldownKey = (reportId: string, extra: BiFilters = {}): string =>
    `drilldown:${reportId}:${stableJson({ ...queryParams.value, ...extra })}`

  const loadReport = (reportId: string, force = false, extra: BiFilters = {}) =>
    run(reportKey(reportId, extra), () => biV2Api.report(reportId, { ...queryParams.value, ...extra }), force)

  const loadDrilldown = (reportId: string, extra: BiFilters = {}, force = false) =>
    run(
      drilldownKey(reportId, extra),
      () => biV2Api.drilldown(reportId, { ...queryParams.value, ...extra }),
      force,
    )

  /**
   * Seluruh cache BI V2 mengikuti akun aktif. Filter dan cache lama dibuang
   * ketika sesi berganti agar tidak ada angka dari akun sebelumnya.
   */
  const beginAccount = (key: string | null): void => {
    if (accountKey.value === key) return
    accountKey.value = key
    data.value = {}
    errors.value = {}
    loaded.value = {}
    loading.value = {}
    resetFilters()
  }

  onOperationalChange(() => invalidateAll())

  onSessionEvent((event) => {
    if (event === 'access-denied') {
      invalidateAll()
      return
    }
    beginAccount(null)
  })

  return {
    accountKey,
    period,
    from,
    to,
    filters,
    periodParams,
    queryParams,
    customRange,
    customPeriodError,
    canRefresh,
    data,
    loading,
    errors,
    loaded,
    isLoading,
    errorFor,
    isLoaded,
    valueFor,
    setPeriod,
    setRange,
    setFilter,
    setFilters,
    resetFilters,
    beginAccount,
    invalidate,
    invalidateAll,
    invalidatePrefix,
    invalidatePrefixes,
    run,
    refresh,
    loadCollection,
    loadDashboard,
    loadKpiDefinitions,
    loadKpis,
    loadReports,
    reportKey,
    drilldownKey,
    loadReport,
    loadDrilldown,
  }
})
