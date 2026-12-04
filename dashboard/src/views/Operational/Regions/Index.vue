<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import { Button, buttonVariants } from '@/components/ui/button'
import { InboxIcon, LoaderCircleIcon, SearchIcon } from '@/icons/layout'
import { listRegions } from '@/services/operational'
import type { BiColumn, BiPaged, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const store = useBiV2Store()
const route = useRoute()

const search = ref('')
const page = ref(1)

const columns: BiColumn[] = [
  { key: 'kode_region', label: 'Kode Wilayah', type: 'text' },
  { key: 'nama', label: 'Nama', type: 'text' },
  { key: 'level', label: 'Level', type: 'text' },
  { key: 'provinsi', label: 'Provinsi', type: 'text' },
  { key: 'kota', label: 'Kota', type: 'text' },
  { key: 'aktif', label: 'Aktif', type: 'badge' },
]

const listParams = computed(() => {
  const params = {
    search: search.value,
    level: undefined,
    aktif: undefined,
    per_page: 15,
    page: page.value,
  }
  return params
})

const cacheKey = computed(() => `regions:v2:${page.value}:${search.value}`)
const result = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(cacheKey.value) ?? null
)
const loading = computed(() => store.isLoading(cacheKey.value))

watch([search], () => {
  page.value = 1
  load(true)
})

const load = (force = false): void => {
  void store.loadCollection(
    cacheKey.value,
    () => listRegions(listParams.value),
    force
  )
}
</script>

<template>
  <div class="space-y-4 md:space-y-6">
    <PageBreadcrumb page-title="Wilayah · Operasional" />

    <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
      <div>
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Daftar Wilayah</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          Daftar wilayah untuk pengelolaan operasi.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <Input
          v-model="search"
          placeholder="Cari wilayah..."
          class="w-auto sm:w-40"
          @keyup.enter="load(true)"
        />
        <Button
          variant="outline"
          size="sm"
          :class="buttonVariants({ variant: 'outline', size: 'sm' })"
        >
          <InboxIcon class="size-4 mr-1" /> Baru
        </Button>
      </div>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-8">
      <LoaderCircleIcon class="size-6 animate-spin" /> Memuat data...
    </div>

    <template v-if="!result || !result.items || result.items.length === 0">
      <p class="py-12 text-center text-gray-500 dark:text-gray-400">
        <InboxIcon class="mx-auto size-10 mb-2" /> Tidak ada data wilayah untuk filter ini.
      </p>
    </template>

    <template v-else>
      <BiDataTable
        :rows="result?.items ?? []"
        :columns="columns"
        :loading="loading"
      />
    </template>

    <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
      <div>
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Daftar Wilayah</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          Daftar wilayah untuk pengelolaan operasi.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <RouterLink
          to="/bi/v2/regions"
          :class="{ variant: 'outline', size: 'sm' }"
        >
          Kembali ke BI V2
        </RouterLink>
      </div>
    </div>
  </div>
</template>