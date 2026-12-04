<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { LoaderCircleIcon } from '@/icons/layout'
import { useAuthStore } from '@/stores/auth'
import { biV2Api } from '@/services/bi-v2'
import { formatCurrency } from '@/utils/format'
import { useBiV2Store } from '@/stores/biV2'

const auth = useAuthStore()
const store = useBiV2Store()

const outflows = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null

  try {
    const result: any = await biV2Api.cashOutflows()
    outflows.value = result.data ?? []
  } catch (error) {
    loadError.value = 'Gagal memuat daftar pengeluaran kas'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
<div class="pace-space px-4 py-6">
  <PageBreadcrumb :pageTitle="outflows.length > 0 ? 'Daftar Pengeluaran Kas' : 'Daftar Pengeluaran Kas'" :items="[{ label: 'Keuangan', to: '/bi/v2/finance/dashboard' }, { label: 'Pengeluaran Kas' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="loading">
    <div class="text-center text-gray-500">Memuat daftar pengeluaran kas...</div>
  </template>

  <template v-if="!loading">
    <div v-if="outflows.length === 0" class="p-6 text-center text-gray-500">
      Belum ada data pengeluaran kas
    </div>

    <div v-if="outflows.length > 0" class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">ID Transaksi</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Akun</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Sumber</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Jumlah</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Tanggal</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(outflow, index) in outflows" :key="outflow.id" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ outflow.id ?? '—' }}</td>
            <td class="p-4">{{ outflow.account_name ?? '—' }}</td>
            <td class="p-4">{{ outflow.source ?? '—' }}</td>
            <td class="p-4">
              <Badge :color="outflow.amount >= 0 ? 'success' : 'error'">
                {{ formatCurrency(outflow.amount) }}
              </Badge>
            </td>
            <td class="p-4">{{ outflow.created_at ? new Date(outflow.created_at).toLocaleDateString('id-ID') : '—' }}</td>
            <td class="p-4">
              <RouterLink :to="'/bi/v2/finance/cash-outflows/' + outflow.id" class="link-underline text-sm text-primary">Detail</RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="outflows.length === 0 && !loading" class="p-6 text-center text-gray-500">
      Belum ada data pengeluaran kas
    </div>
  </template>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Kembali ke dashboard</RouterLink>
  </div>
</div>
</template>
