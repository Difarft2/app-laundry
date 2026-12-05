<script setup lang="ts">
import { onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { biV2Api } from '@/services/bi-v2'
import { formatCurrency } from '@/utils/format'

interface SaldoRow {
  id_opening_balance?: number
  account_name?: string
  cash_account_id?: number
  amount?: number
  effective_date?: string
  status?: string
}

const saldos = ref<SaldoRow[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null
  try {
    const result = (await biV2Api.saldoAwalList()) as { data?: { items?: SaldoRow[] } }
    saldos.value = result.data?.items ?? []
  } catch {
    loadError.value = 'Gagal memuat daftar saldo awal'
  } finally {
    loading.value = false
  }
}

onMounted(() => { void load() })
</script>

<template>
  <div class="pace-space px-4 py-6">
    <PageBreadcrumb
      pageTitle="Saldo Awal"
      :items="[{ label: 'Keuangan', to: '/keuangan/dashboard' }, { label: 'Saldo Awal' }]"
    />

    <template v-if="loading">
      <div class="text-center text-gray-500">Memuat daftar saldo awal...</div>
    </template>

    <template v-else>
      <p class="p-6 text-gray-600">
        Saldo awal dicatat per akun kas. Tambahkan atau koreksi saldo awal melalui Akun Kas.
      </p>
      <div v-if="saldos.length === 0" class="p-6 text-center text-gray-500">
        Belum ada data saldo awal. Catat saldo awal lewat akun kas.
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
            </tr>
          </thead>
          <tbody>
            <tr v-for="(saldo, index) in saldos" :key="saldo.id_opening_balance ?? index" class="border-b">
              <td class="p-4">{{ index + 1 }}</td>
              <td class="p-4">{{ saldo.account_name ?? '—' }}</td>
              <td class="p-4">
                <Badge :color="(saldo.amount ?? 0) >= 0 ? 'success' : 'error'">{{ formatCurrency(saldo.amount ?? 0) }}</Badge>
              </td>
              <td class="p-4">{{ saldo.effective_date ?? '—' }}</td>
              <td class="p-4">
                <Badge :color="saldo.status === 'active' ? 'success' : saldo.status === 'corrected' ? 'info' : 'error'">
                  {{ saldo.status ?? '—' }}
                </Badge>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>
    <div class="mt-6">
      <RouterLink to="/keuangan/akun-kas" class="link-underline">Kelola akun kas</RouterLink>
    </div>
  </div>
</template>
