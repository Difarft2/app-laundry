<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import { Button, buttonVariants } from '@/components/ui/button'
import { InboxIcon, LoaderCircleIcon, SearchIcon } from '@/icons/layout'
import { listTasks } from '@/services/operational'
import type { BiColumn, BiPaged, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const store = useBiV2Store()
const route = useRoute()

const search = ref('')
const page = ref(1)

const columns: BiColumn[] = [
  { key: 'id_antar_jemput', label: 'ID Tugas', type: 'text' },
  { key: 'jenis_antar_jemput', label: 'Jenis', type: 'badge' },
  { key: 'status_antar_jemput', label: 'Status', type: 'badge' },
  { key: 'alamat_tujuan', label: 'Alamat Tujuan', type: 'text' },
  { key: 'nama_penerima', label: 'Nama Penerima', type: 'text' },
  { key: 'biaya_aktual', label: 'Biaya', type: 'money' },
  { key: 'created_at', label: 'Tanggal', type: 'date' },
]

const listParams = computed(() => {
  const params = {
    search: search.value,
    status: undefined,
    sumber: undefined,
    jenis: undefined,
    id_kurir: undefined,
    unassigned: undefined,
    from: undefined,
    to: undefined,
    include_void: undefined,
    per_page: 15,
    page: page.value,
  }
  return params
})

const cacheKey = computed(() => `tasks:v2:${page.value}:${search.value}`)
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
    () => listTasks(listParams.value),
    force
  )
}
</script>

<template>
  <div class="space-y-4 md:space-y-6">
    <PageBreadcrumb page-title="Tugas Antar-Jemput · Operasional" />

    <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
      <div>
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Daftar Tugas Antar-Jemput</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          Daftar tugas antar-jemput yang ditugaskan ke kurir.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <Input
          v-model="search"
          placeholder="Cari tugas..."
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
        <InboxIcon class="mx-auto size-10 mb-2" /> Tidak ada data tugas untuk filter ini.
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
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Daftar Tugas Antar-Jemput</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          Daftar tugasantar-jemput yang ditugaskan ke kurir.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <RouterLink
          to="/bi/v2/tasks"
          :class="{ variant: 'outline', size: 'sm' }"
        >
          Kembali ke BI V2
        </RouterLink>
      </div>
    </div>
  </div>
</template>