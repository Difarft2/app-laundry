<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiFieldErrors from '@/components/main/bi/v2/BiFieldErrors.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { biV2Api } from '@/services/bi-v2'
import { fieldErrorsOf, normalizeV2ApiError, type V2ApiFieldErrors } from '@/services/http-v2'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import type { BiColumn, BiPaged, BiRegionLookup, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const store = useBiV2Store()

const filters = ref({
  search: '',
  level: '',
  parent_code: '',
  provinsi: '',
  kota: '',
  kecamatan: '',
})
const page = ref(1)

const columns: BiColumn[] = [
  { key: 'code', label: 'Kode' },
  { key: 'nama', label: 'Nama' },
  { key: 'level', label: 'Level' },
  { key: 'parent_code', label: 'Induk' },
  { key: 'source', label: 'Sumber' },
  { key: 'aktif', label: 'Aktif', type: 'badge' },
]

const optionColumns: BiColumn[] = [
  { key: 'code', label: 'Kode' },
  { key: 'nama', label: 'Provinsi' },
]

const unmappedColumns: BiColumn[] = [
  { key: 'level', label: 'Level' },
  { key: 'code', label: 'Kode' },
  { key: 'alasan', label: 'Alasan' },
]

const canManage = computed(() => auth.hasPermission('bi.regions.manage'))

const regionParams = computed(() => {
  const params = { ...store.queryParams }
  delete params.period
  delete params.from
  delete params.to

  return {
    ...params,
    search: filters.value.search || undefined,
    level: filters.value.level || undefined,
    parent_code: filters.value.parent_code || undefined,
    page: page.value,
  }
})

const lookupParams = computed(() => ({
  provinsi_code: filters.value.provinsi || undefined,
  kota_kabupaten_code: filters.value.kota || undefined,
  kecamatan_code: filters.value.kecamatan || undefined,
}))

const listKey = computed(() => `regions:v2:${JSON.stringify(regionParams.value)}`)
const lookupKey = computed(() => `regions:lookup:${JSON.stringify(filters.value)}`)
const list = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(listKey.value) ?? null,
)
const lookup = computed<BiRegionLookup | null>(
  () => store.valueFor<BiRegionLookup>(lookupKey.value) ?? null,
)
const loading = computed(() => store.isLoading(listKey.value))
const error = computed(() => store.errorFor(listKey.value))

const importForm = ref({ source: '', version: '', rows: '' })
const importBusy = ref(false)
const importMessage = ref('')
const importError = ref('')
const importFieldErrors = ref<V2ApiFieldErrors>({})

const load = (force = false): void => {
  void store.loadCollection(listKey.value, () => biV2Api.regions(regionParams.value), force)
  void store.loadCollection(
    lookupKey.value,
    () =>
      biV2Api.regionLookup(lookupParams.value),
    force,
  )
}

const submitImport = async (): Promise<void> => {
  importBusy.value = true
  importMessage.value = ''
  importError.value = ''
  importFieldErrors.value = {}

  try {
    const rows = JSON.parse(importForm.value.rows) as unknown
    if (!Array.isArray(rows)) throw new Error('Baris import harus berupa array JSON.')

    await biV2Api.importRegions({
      source: importForm.value.source,
      version: importForm.value.version,
      rows,
    })
    importMessage.value = `${rows.length} baris region berhasil diimpor.`
    store.invalidatePrefixes([
      'regions:',
      'customers:',
      'dashboard:',
      'kpi:all',
      'report:',
      'drilldown:',
      'audit:',
    ])
    load(true)
  } catch (requestError) {
    importError.value = normalizeV2ApiError(requestError).message
    importFieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    importBusy.value = false
  }
}

onMounted(() => load())
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Region · BI V2" />

      <div
        class="rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Wilayah BI V2</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          Rantai provinsi → kota/kabupaten → kecamatan wajib; desa opsional.
        </p>
      </div>

      <BiPanel title="Cari wilayah" subtitle="Pencarian master memakai search/level/parent_code; lookup memakai kode hierarki.">
        <div class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Cari nama/kode
            </label>
            <Input v-model="filters.search" placeholder="Nama atau kode wilayah" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Level</label>
            <Input v-model="filters.level" placeholder="provinsi | kota_kabupaten | kecamatan | desa" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Kode induk
            </label>
            <Input v-model="filters.parent_code" placeholder="parent_code" />
          </div>
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Kode provinsi
            </label>
            <Input v-model="filters.provinsi" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Kode kota/kabupaten
            </label>
            <Input v-model="filters.kota" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Kode kecamatan
            </label>
            <Input v-model="filters.kecamatan" />
          </div>
        </div>
        <div class="mt-4 flex gap-2">
          <Button :disabled="loading" @click="load(true)">Cari</Button>
          <Button
            variant="ghost"
            @click="
              filters = {
                search: '',
                level: '',
                parent_code: '',
                provinsi: '',
                kota: '',
                kecamatan: '',
              };
              load(true)
            "
          >
            Reset
          </Button>
        </div>
      </BiPanel>

      <BiPanel title="Daftar region" :padded="false">
        <BiStatePanel
          v-if="!list && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />
        <BiDataTable v-else :rows="list?.items ?? []" :columns="columns" :loading="loading" />
      </BiPanel>

      <BiPanel
        title="Hasil lookup"
        :subtitle="lookup ? (lookup.all_mapped ? 'Semua kode terpetakan.' : 'Ada kode yang belum terpetakan.') : undefined"
        :padded="false"
      >
        <template v-if="lookup?.master">
          <p class="px-5 py-3 text-xs text-gray-500 dark:text-gray-400 lg:px-6">
            Master: {{ String(lookup.master.source ?? '-') }} · {{ String(lookup.master.version ?? '-') }}
          </p>
        </template>
        <BiDataTable
          :rows="lookup?.hierarchy ?? []"
          :columns="columns"
          empty-text="Hierarki tidak ditemukan untuk kode tersebut."
        />
        <div class="border-t border-gray-100 dark:border-gray-800">
          <BiDataTable
            :rows="lookup?.options ?? []"
            :columns="optionColumns"
            empty-text="Tidak ada opsi provinsi."
          />
        </div>
        <div class="border-t border-gray-100 dark:border-gray-800">
          <BiDataTable
            :rows="lookup?.unmapped ?? []"
            :columns="unmappedColumns"
            empty-text="Semua kode terpetakan."
          />
        </div>
      </BiPanel>

      <BiPanel v-if="canManage" title="Impor region" subtitle="Source dan version wajib diisi.">
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Source</label>
            <Input v-model="importForm.source" placeholder="mis. kemendagri" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Version</label>
            <Input v-model="importForm.version" placeholder="mis. 2026-01" />
          </div>
        </div>
        <div class="mt-4">
          <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
            Baris (JSON array)
          </label>
          <Textarea
            v-model="importForm.rows"
            rows="6"
            placeholder='[{"code":"32","nama":"Jawa Tengah","level":"provinsi"},{"code":"32.01","nama":"Kota Semarang","level":"kota_kabupaten","parent_code":"32"}]'
          />
          <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
            Setiap baris wajib memiliki <code>code</code>, <code>nama</code>, dan <code>level</code>
            (provinsi | kota_kabupaten | kecamatan); kecamatan wajib memiliki
            <code>parent_code</code>.
          </p>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-3">
          <Button
            :disabled="importBusy || !importForm.source || !importForm.version || !importForm.rows"
            @click="submitImport"
          >
            {{ importBusy ? 'Mengimpor...' : 'Impor' }}
          </Button>
          <p v-if="importMessage" role="status" class="text-sm text-green-600 dark:text-green-500">
            {{ importMessage }}
          </p>
          <p v-if="importError" role="alert" class="text-sm text-red-600 dark:text-red-500">
            {{ importError }}
          </p>
        </div>
        <BiFieldErrors :errors="importFieldErrors" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
