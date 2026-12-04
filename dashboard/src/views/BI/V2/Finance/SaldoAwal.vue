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

const saldos = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null

  try {
    const result: any = await biV2Api.saldoAwal()
    saldos.value = result.data ?? []
  } catch (error) {
    loadError.value = 'Gagal memuat daftar saldo awal'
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
  <PageBreadcrumb :pageTitle="saldos.length > 0 ? 'Daftar Saldo Awal' : 'Daftar Saldo Awal'" :items="[{ label: 'Keuangan', to: '/bi/v2/finance/dashboard' }, { label: 'Saldo Awal' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="loading">
    <div class="text-center text-gray-500">Memuat daftar saldo awal...</div>
  </template>

  <template v-if="!loading">
      <p v-if="saldos.length === 0" class="p-6 text-center text-gray-500 mb-3">
        <strong>Data tidak tersedia.</strong> Endpoint listing saldo awal (GET) belum tersedia di backend. Saldo awal hanya dapat dicreate atau correct melalui POST.</p>
      <div v-if="saldos.length === 0" class="p-6 text-center text-gray-500">
      Belum ada data saldo awal
      </div>

    <div v-if="saldos.length > 0" class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Akun</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Saldo Awal</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Tanggal Efektif</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Status</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(saldo, index) in saldos" :key="saldo.id" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ saldo.account_name ?? '—' }}</td>
            <td class="p-4">
              <Badge :color="saldo.balance >= 0 ? 'success' : 'error'">
                {{ formatCurrency(saldo.balance) }}
              </Badge>
            </td>
            <td class="p-4">{{ saldo.effective_date ?? '—' }}</td>
            <td class="p-4">
              <Badge :color="saldo.status === 'active' ? 'success' : saldo.status === 'corrected' ? 'info' : 'error'">
                {{ saldo.status ?? '—' }}
              </Badge>
            </td>
            <td class="p-4">
              <RouterLink :to="'/bi/v2/finance/saldo-awal/' + saldo.id" class="link-underline text-sm text-primary">Detail</RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

  </template>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Kembali ke dashboard</RouterLink>
  </div>
</div>
</template>