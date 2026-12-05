<script setup lang="ts">
import { onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import { Badge } from '@/components/ui/badge'
import { biV2Api } from '@/services/bi-v2'
import { formatCurrency } from '@/utils/format'

interface CashAccountRow {
  id_cash_account?: number
  nama_akun?: string
  tipe_akun?: string
  deskripsi?: string | null
  is_active?: boolean
  balance?: {
    opening_balance?: number
    cash_in?: number
    cash_out?: number
    external_in?: number
    external_out?: number
    transfer_in?: number
    transfer_out?: number
    ending_balance?: number
    current_balance?: number
  } | number | null
}

const cashAccounts = ref<CashAccountRow[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const balanceOf = (account: CashAccountRow): number => {
  const b = account.balance
  if (typeof b === 'number') return b
  if (b && typeof b === 'object') return Number(b.ending_balance ?? b.current_balance ?? 0)
  return 0
}

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null
  try {
    const result = await biV2Api.cashAccounts()
    cashAccounts.value = (result.items ?? []) as CashAccountRow[]
  } catch {
    loadError.value = 'Gagal memuat daftar akun kas.'
  } finally {
    loading.value = false
  }
}

onMounted(() => { void load() })
</script>

<template>
  <AdminLayout>
  <div class="pace-space px-4 py-6">
    <PageBreadcrumb pageTitle="Akun Kas" :items="[{ label: 'Keuangan', to: '/keuangan/dashboard' }, { label: 'Akun Kas' }]" />

    <div v-if="loading" class="p-6 text-center text-gray-500">Memuat daftar akun kas...</div>
    <div v-else-if="loadError" class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ loadError }}</div>
    <div v-else-if="cashAccounts.length === 0" class="p-6 text-center text-gray-500">Belum ada data akun kas.</div>

    <div v-else class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Nama Akun</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Jenis</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Saldo Saat Ini</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Status</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(account, index) in cashAccounts" :key="account.id_cash_account ?? index" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ account.nama_akun ?? '—' }}</td>
            <td class="p-4">{{ account.tipe_akun ?? '—' }}</td>
            <td class="p-4">
              <Badge :color="balanceOf(account) >= 0 ? 'success' : 'error'">
                {{ formatCurrency(balanceOf(account)) }}
              </Badge>
            </td>
            <td class="p-4">{{ account.is_active ? 'Aktif' : 'Nonaktif' }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="mt-6">
      <RouterLink to="/keuangan/dashboard" class="link-underline">Kembali ke dashboard</RouterLink>
    </div>
  </div>
  </AdminLayout>
</template>
