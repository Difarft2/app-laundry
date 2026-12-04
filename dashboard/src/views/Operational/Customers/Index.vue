<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import { Button, buttonVariants } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { InboxIcon, LoaderCircleIcon, SearchIcon } from '@/icons/layout'
import { listCustomers } from '@/services/operational'
import type { BiColumn, BiPaged, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const store = useBiV2Store()
const route = useRoute()

const search = ref('')
const page = ref(1)

const columns: BiColumn[] = [
  { key: 'kode_customer', label: 'Kode Customer', type: 'text' },
  { key: 'nama_customer', label: 'Nama Customer', type: 'text' },
  { key: 'no_hp', label: 'No HP', type: 'text' },
  { key: 'provinsi_code', label: 'Provinsi', type: 'text' },
  { key: 'kota_kabupaten_code', label: 'Kota/Kabupaten', type: 'text' },
  { key: 'total_order', label: 'Total Order', type: 'number' },
  { key: 'total_pendapatan', label: 'Total Pendapatan', type: 'money' },
]

const listParams = computed(() => {
  const params = {
    search: search.value,
    no_hp: undefined,
    status_validasi: undefined,
    per_page: 15,
    page: page.value,
  }
  return params
})

const cacheKey = computed(() => `customers:v2:${page.value}:${search.value}`)
const result = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(cacheKey.value) ?? null
)
const loading = computed(() => store.isLoading(cacheKey.value))

const columns2: BiColumn[] = [
  { key: 'kode_customer', label: 'Kode Customer', type: 'text' },
  { key: 'nama_customer', label: 'Nama Customer', type: 'text' },
  { key: 'no_hp', label: 'No HP', type: 'text' },
  { key: 'provinsi_code', label: 'Provinsi', type: 'text' },
  { key: 'kota_kabupaten_code', label: 'Kota/Kabupaten', type: 'text' },
  { key: 'total_order', label: 'Total Order', type: 'number' },
  { key: 'total_pendapatan', label: 'Total Pendapatan', type: 'money' },
]

const load = (force = false): void => {
  void store.loadCollection(
    cacheKey.value,
    () => listCustomers(listParams.value),
    force
  )
}

watch([search], () => {
  page.value = 1
  load(true)
})
</script>

<template>
  <div class="space-y-4 md:space-y-6">
    <PageBreadcrumb page-title="Pelanggan · Operasional" />

    <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
      <div>
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Data Pelanggan</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          Daftar pelanggan terdaftar di sistem.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <Input
          v-model="search"
          placeholder="Cari pelanggan..."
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
        <InboxIcon class="mx-auto size-10 mb-2" /> Tidak ada data pelanggan untuk filter ini.
      </p>
    </template>

    <template v-else>
      <BiDataTable
        :rows="result?.items ?? []"
        :columns="columns2"
        :loading="loading"
      />
    </template>

    <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
      <div>
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Data Pelanggan</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          Daftar pelanggan terdaftar di sistem.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <RouterLink
          to="/bi/v2/customers"
          :class="{ variant: 'outline', size: 'sm' }"
        >
          Kembali ke BI V2
        </RouterLink>
      </div>
    </div>
  </div>
</template>