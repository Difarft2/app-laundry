<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiFieldErrors from '@/components/main/bi/v2/BiFieldErrors.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { DownloadIcon, FilePdfIcon, TableIcon } from '@/icons/layout'
import { biV2Api } from '@/services/bi-v2'
import { fieldErrorsOf, normalizeV2ApiError, type V2ApiFieldErrors } from '@/services/http-v2'
import { useBiV2Store } from '@/stores/biV2'
import type { BiExportFormat, BiFilters, BiReportDefinition } from '@/types/bi-v2'

const store = useBiV2Store()
const route = useRoute()
const router = useRouter()

const format = ref<BiExportFormat>('pdf')
const busy = ref<BiExportFormat | null>(null)
const message = ref('')
const error = ref('')
const fieldErrors = ref<V2ApiFieldErrors>({})

/** Filter definisi laporan dikirim dari workspace lewat query route. */
const reportFilterParams = computed<BiFilters>(() =>
  Object.fromEntries(
    Object.entries(route.query)
      .filter(([key]) => key !== 'report' && key !== 'format')
      .map(([key, value]) => [
        key,
        Array.isArray(value) ? (value[0] ?? undefined) : (value ?? undefined),
      ]),
  ),
)

const exportParams = computed<BiFilters>(() => ({
  ...store.queryParams,
  ...reportFilterParams.value,
}))

const definitions = computed<BiReportDefinition[]>(
  () => store.valueFor<BiReportDefinition[]>('reports') ?? [],
)
const selectedId = computed(() => {
  const query = route.query.report
  const fromQuery = Array.isArray(query) ? (query[0] ?? '') : (query ?? '')
  return fromQuery || definitions.value[0]?.id || ''
})

const selectReport = (id: string): void => {
  void router.replace({ query: { ...route.query, report: id } })
}

const onReportChange = (value: unknown): void => {
  selectReport(String(value ?? ''))
}

const download = async (target: BiExportFormat): Promise<void> => {
  if (!selectedId.value || busy.value) return

  busy.value = target
  message.value = ''
  error.value = ''
  fieldErrors.value = {}

  try {
    await biV2Api.exportReport(selectedId.value, target, exportParams.value)
    message.value = `Berkas ${target.toUpperCase()} sedang diunduh.`
  } catch (requestError) {
    error.value = normalizeV2ApiError(requestError).message
    fieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    busy.value = null
  }
}

onMounted(() => {
  void store.loadReports()
})
watch(definitions, (items) => {
  if (!selectedId.value && items[0]) selectReport(items[0].id)
})
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Ekspor Laporan · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Ekspor PDF & XLSX</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Nama berkas mengikuti pola <code>{report}-{period}-{timestamp}</code> dari backend.
          </p>
        </div>
        <BiPeriodFilter />
      </div>

      <BiPanel title="Pilih laporan" subtitle="Format XLSX berisi dua sheet sesuai kontrak ExportService.">
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Laporan
            </label>
            <Select :model-value="selectedId" @update:model-value="onReportChange">
              <SelectTrigger class="w-full" aria-label="Pilih laporan">
                <SelectValue placeholder="Pilih laporan" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="definition in definitions"
                  :key="definition.id"
                  :value="definition.id"
                >
                  {{ definition.name }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>

          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Format
            </label>
            <Select v-model="format">
              <SelectTrigger class="w-full" aria-label="Pilih format ekspor">
                <SelectValue placeholder="Pilih format" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="pdf">PDF</SelectItem>
                <SelectItem value="xlsx">XLSX</SelectItem>
              </SelectContent>
            </Select>
          </div>
        </div>

        <div class="mt-5 flex flex-wrap gap-2">
          <Button :disabled="!selectedId || busy !== null" @click="download('pdf')">
            <FilePdfIcon class="size-5" />
            {{ busy === 'pdf' ? 'Menyiapkan...' : 'Unduh PDF' }}
          </Button>
          <Button variant="outline" :disabled="!selectedId || busy !== null" @click="download('xlsx')">
            <TableIcon class="size-5" />
            {{ busy === 'xlsx' ? 'Menyiapkan...' : 'Unduh XLSX' }}
          </Button>
        </div>

        <p v-if="message" role="status" class="mt-4 text-sm text-green-600 dark:text-green-500">
          {{ message }}
        </p>
        <p v-if="error" role="alert" class="mt-4 text-sm text-red-600 dark:text-red-500">
          {{ error }}
        </p>
        <BiFieldErrors :errors="fieldErrors" />
        <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
          <DownloadIcon class="me-1 inline size-4" />
          Ekspor memakai endpoint <code>/api/v2/reports/{report}/export</code>.
        </p>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
