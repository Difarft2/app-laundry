<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
import BiReportTable from '@/components/main/bi/v2/BiReportTable.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button, buttonVariants } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { useBiV2Store } from '@/stores/biV2'
import type {
  BiFilterValue,
  BiFilters,
  BiReportDefinition,
  BiReportFilterDefinition,
  BiReportPayload,
} from '@/types/bi-v2'

const props = withDefaults(
  defineProps<{
    title?: string
    operationalOnly?: boolean
    initialReport?: string
  }>(),
  {
    title: 'Laporan BI V2',
    operationalOnly: false,
    initialReport: '',
  },
)

const store = useBiV2Store()
const route = useRoute()
const router = useRouter()

const definitions = computed<BiReportDefinition[]>(
  () => store.valueFor<BiReportDefinition[]>('reports') ?? [],
)

const visibleDefinitions = computed(() => {
  if (!props.operationalOnly) return definitions.value

  return definitions.value.filter((definition) =>
    /operasional|operational|^o-/i.test(
      [definition.code ?? '', definition.group ?? '', definition.category ?? '', definition.id].join(
        ' ',
      ),
    ),
  )
})

const queryReport = computed(() => {
  const value = route.query.report
  return Array.isArray(value) ? (value[0] ?? '') : (value ?? '')
})

const selectedId = computed(
  () => props.initialReport || queryReport.value || visibleDefinitions.value[0]?.id || '',
)

const activeDefinition = computed<BiReportDefinition | null>(
  () => definitions.value.find((definition) => definition.id === selectedId.value) ?? null,
)
const filterDefinitions = computed<BiReportFilterDefinition[]>(
  () => activeDefinition.value?.filters ?? [],
)
const periodFilterKeys = new Set(['period', 'from', 'to'])
const editableFilters = computed(() =>
  filterDefinitions.value.filter((definition) => !periodFilterKeys.has(definition.key)),
)

const reportFilters = ref<BiFilters>({})

const reportParams = computed<BiFilters>(() => {
  const params: BiFilters = {}
  for (const [key, value] of Object.entries(reportFilters.value)) {
    if (value !== undefined && value !== null && value !== '') params[key] = value
  }
  return params
})

const reportKey = computed(() => store.reportKey(selectedId.value, reportParams.value))
const report = computed<BiReportPayload | null>(
  () => store.valueFor<BiReportPayload>(reportKey.value) ?? null,
)
const reportLoading = computed(() => store.isLoading(reportKey.value))
const reportError = computed(() => store.errorFor(reportKey.value))
const reportsLoading = computed(() => store.isLoading('reports'))
const reportsError = computed(() => store.errorFor('reports'))

const loadReports = (force = false): void => {
  void store.loadReports(force)
}

const loadReport = (force = false): void => {
  if (!selectedId.value || !store.canRefresh) return
  void store.loadReport(selectedId.value, force, reportParams.value)
}

const syncFiltersFromRoute = (): void => {
  const next: BiFilters = {}

  for (const definition of editableFilters.value) {
    const fromRoute = route.query[definition.key]
    const value = Array.isArray(fromRoute) ? fromRoute[0] : fromRoute
    next[definition.key] = value ?? definition.default ?? ''
  }

  reportFilters.value = next
}

const selectReport = (id: string): void => {
  void router.replace({ query: { report: id } })
}

const setFilterValue = (key: string, value: unknown): void => {
  reportFilters.value[key] = String(value ?? '') as BiFilterValue
}

const clearFilterValue = (key: string): void => {
  reportFilters.value[key] = ''
}

const applyFilters = (): void => {
  const query: Record<string, string> = { report: selectedId.value }
  for (const [key, value] of Object.entries(reportParams.value)) query[key] = String(value)
  void router.replace({ query })
  loadReport(true)
}

const resetFilters = (): void => {
  reportFilters.value = Object.fromEntries(
    editableFilters.value.map((definition) => [definition.key, definition.default ?? '']),
  )
  applyFilters()
}

const refresh = (force = true): void => {
  loadReports(force)
  loadReport(force)
}

const drilldownUrl = computed(() => ({
  path: props.operationalOnly
    ? `/bi/v2/reports/operational/${encodeURIComponent(selectedId.value)}/drilldown`
    : `/bi/v2/reports/${encodeURIComponent(selectedId.value)}/drilldown`,
  query: { ...reportParams.value, report: selectedId.value },
}))

const exportUrl = computed(() => ({
  path: '/bi/v2/exports',
  query: { ...reportParams.value, report: selectedId.value },
}))

const optionValue = (option: unknown): string => {
  if (option === null || option === undefined) return ''
  if (typeof option === 'object') {
    const row = option as Record<string, unknown>
    return String(row.value ?? row.code ?? row.key ?? row.id ?? row.name ?? row.label ?? '')
  }
  return String(option)
}

const optionLabel = (option: unknown): string => {
  if (option === null || option === undefined) return '—'
  if (typeof option === 'object') {
    const row = option as Record<string, unknown>
    return String(row.label ?? row.name ?? row.nama ?? row.value ?? row.code ?? row.key ?? '')
  }
  return String(option)
}

onMounted(() => {
  loadReports()
  loadReport()
})

watch(selectedId, () => {
  syncFiltersFromRoute()
  loadReport()
})
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb :page-title="title" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ title }}</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Pilih definisi laporan untuk melihat ringkasan, tabel detail, dan drill-down.
          </p>
        </div>
        <BiPeriodFilter :busy="reportLoading" @refresh="refresh" />
      </div>

      <BiPanel
        v-if="selectedId"
        title="Filter laporan"
        :subtitle="
          activeDefinition
            ? `Definisi ${activeDefinition.id} · ${activeDefinition.kpis.join(', ') || 'tanpa KPI'}`
            : undefined
        "
      >
        <div v-if="editableFilters.length === 0" class="text-sm text-gray-500 dark:text-gray-400">
          Laporan ini hanya memakai periode; atur tanggal pada kontrol di atas.
        </div>
        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <div v-for="definition in editableFilters" :key="definition.key">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              {{ definition.label }}
              <span v-if="definition.required" class="text-red-500">*</span>
            </label>
            <Select
              v-if="definition.options && definition.options.length > 0"
              :model-value="String(reportFilters[definition.key] ?? '')"
              @update:model-value="setFilterValue(definition.key, $event)"
            >
              <SelectTrigger class="w-full" :aria-label="definition.label">
                <SelectValue :placeholder="`Pilih ${definition.label.toLowerCase()}`" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem v-if="!definition.required" value="">
                  Semua
                </SelectItem>
                <SelectItem
                  v-for="(option, index) in definition.options"
                  :key="index"
                  :value="optionValue(option)"
                >
                  {{ optionLabel(option) }}
                </SelectItem>
              </SelectContent>
            </Select>
            <Input
              v-else
              :model-value="String(reportFilters[definition.key] ?? '')"
              :type="definition.type === 'date' ? 'date' : 'text'"
              :placeholder="definition.label"
              :aria-label="definition.label"
              @update:model-value="setFilterValue(definition.key, $event)"
              @keyup.enter="applyFilters"
            />
            <p
              v-if="definition.note || definition.used_when"
              class="mt-1 text-[11px] text-gray-400 dark:text-gray-500"
            >
              {{ [definition.note, definition.used_when].filter(Boolean).join(' · ') }}
            </p>
          </div>
        </div>

        <div class="mt-5 flex flex-wrap items-center gap-2">
          <Button size="sm" :disabled="!store.canRefresh || reportLoading" @click="applyFilters">
            Terapkan filter
          </Button>
          <Button variant="ghost" size="sm" :disabled="reportLoading" @click="resetFilters">
            Reset
          </Button>
          <p class="text-xs text-gray-500 dark:text-gray-400">
            Periode, dari, dan sampai mengikuti kontrol periode BI V2 di atas.
          </p>
        </div>
      </BiPanel>

      <div class="grid gap-4 xl:grid-cols-4">
        <BiPanel title="Daftar laporan" :padded="false">
          <BiStatePanel
            v-if="reportsLoading && definitions.length === 0"
            :loading="true"
            @retry="loadReports(true)"
          />
          <BiStatePanel
            v-else-if="reportsError && visibleDefinitions.length === 0"
            :error="reportsError"
            @retry="loadReports(true)"
          />
          <ul v-else class="max-h-140 divide-y divide-gray-100 overflow-y-auto dark:divide-gray-800">
            <li v-for="definition in visibleDefinitions" :key="definition.id">
              <button
                type="button"
                class="w-full px-5 py-3 text-start transition-colors lg:px-6"
                :class="
                  definition.id === selectedId
                    ? 'bg-brand-50 dark:bg-brand-500/10'
                    : 'hover:bg-gray-50 dark:hover:bg-white/5'
                "
                @click="selectReport(definition.id)"
              >
                <span class="block text-sm font-medium text-gray-800 dark:text-white/90">
                  {{ definition.name }}
                </span>
                <span
                  v-if="definition.code || definition.description"
                  class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400"
                >
                  {{ [definition.code, definition.description].filter(Boolean).join(' · ') }}
                </span>
              </button>
            </li>
            <li v-if="visibleDefinitions.length === 0" class="px-5 py-8 text-center lg:px-6">
              <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada laporan untuk cakupan ini.</p>
            </li>
          </ul>
        </BiPanel>

        <div class="space-y-4 xl:col-span-3">
          <p
            v-if="!selectedId"
            class="rounded-2xl border border-gray-200 bg-white px-5 py-8 text-center text-sm text-gray-500 dark:border-gray-800 dark:bg-white/3 dark:text-gray-400"
          >
            Pilih laporan terlebih dahulu.
          </p>

          <BiReportTable
            v-else
            :payload="report"
            :loading="reportLoading"
            :error="reportError"
            @retry="loadReport(true)"
          >
            <template #actions>
              <RouterLink
                :to="drilldownUrl"
                :class="buttonVariants({ variant: 'default', size: 'sm' })"
              >
                Lihat drill-down
              </RouterLink>
              <RouterLink
                :to="exportUrl"
                :class="buttonVariants({ variant: 'outline', size: 'sm' })"
              >
                Ekspor
              </RouterLink>
              <Button variant="ghost" size="sm" @click="loadReport(true)">Muat ulang</Button>
            </template>
          </BiReportTable>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
