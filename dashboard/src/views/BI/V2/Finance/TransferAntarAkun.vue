<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { LoaderCircleIcon } from '@/icons/layout'
import { useAuthStore } from '@/stores/auth'
import { biV2Api } from '@/services/bi-v2'
import { formatCurrency } from '@/utils/format'

const auth = useAuthStore()

const transfers = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)
const form = reactive({
  from_account_id: '' as string,
  to_account_id: '' as string,
  amount: 0 as number,
  occurred_at: '' as string,
  description: '' as string,
  reference: '' as string,
  idempotency_key: '' as string,
  reason: '' as string
})

const availableAccounts = ref<any[]>([])

const canCreate = computed(() => auth.hasPermission('bi.finance.transfer.create'))

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null

  try {
    const result: any = await biV2Api.transfers()
    transfers.value = result.data ?? []
  } catch (error) {
    loadError.value = 'Gagal memuat daftar transfer'
  } finally {
    loading.value = false
  }
}

const loadAccounts = async (): Promise<void> => {
  try {
    const result: any = await biV2Api.cashAccounts()
    availableAccounts.value = result.data ?? []
  } catch (error) {
    // Ignore errors
  }
}

const saveTransfer = async (): Promise<void> => {
  if (form.amount <= 0) {
    loadError.value = 'Jumlah harus lebih dari 0'
    return
  }
  if (form.from_account_id === form.to_account_id) {
    loadError.value = 'Akun sumber dan tujuan harus berbeda'
    return
  }
  loadError.value = null
  try {
    const result: any = await biV2Api.transfersStore({
      from_account_id: form.from_account_id,
      to_account_id: form.to_account_id,
      amount: form.amount,
      occurred_at: form.occurred_at,
      description: form.description,
      reference: form.reference,
      idempotency_key: form.idempotency_key,
      reason: form.reason
    } as any)
    void load()
    // Reset form
    form.from_account_id = ''
    form.to_account_id = ''
    form.amount = 0
    form.occurred_at = ''
    form.description = ''
    form.reference = ''
    form.idempotency_key = ''
    form.reason = ''
    loadError.value = 'Transfer antar akun berhasil dicatat'
  } catch (error: any) {
    loadError.value = error?.response?.data?.message ?? error?.message ?? 'Gagal mencatat transfer'
  }
}

onMounted(() => {
  void load()
  void loadAccounts()
})
</script>

<template>
<div class="pace-space px-4 py-6">
  <PageBreadcrumb :pageTitle="transfers.length > 0 ? 'Daftar Transfer Antar-Akun' : 'Daftar Transfer Antar-Akun'" :items="[{ label: 'Keuangan', to: '/bi/v2/finance/dashboard' }, { label: 'Transfer Antar-Akun' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="loading">
    <div class="text-center text-gray-500">Memuat daftar transfer...</div>
  </template>

  <template v-if="!loading">
    <div v-if="transfers.length === 0" class="p-6 text-center text-gray-500">
      Belum ada data transfer
    </div>

    <div v-if="transfers.length > 0" class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Akun Sumber</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Akun Tujuan</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Nominal</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Keterangan</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Tanggal</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Status</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(transfer, index) in transfers" :key="transfer.id" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ transfer.from_account_name ?? '—' }}</td>
            <td class="p-4">{{ transfer.to_account_name ?? '—' }}</td>
            <td class="p-4">
              <Badge :color="transfer.amount >= 0 ? 'success' : 'error'">
                {{ formatCurrency(transfer.amount) }}
              </Badge>
            </td>
            <td class="p-4">{{ transfer.description ?? '—' }}</td>
            <td class="p-4">{{ transfer.created_at ? new Date(transfer.created_at).toLocaleDateString('id-ID') : '—' }}</td>
            <td class="p-4">
              <Badge :color="transfer.status === 'completed' ? 'success' : transfer.status === 'pending' ? 'warning' : 'error'">
                {{ transfer.status ?? '—' }}
              </Badge>
            </td>
            <td class="p-4">
              <RouterLink :to="'/bi/v2/finance/transfer-antara-akun/' + transfer.id" class="link-underline text-sm text-primary">Detail</RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="transfers.length === 0 && !loading" class="p-6 text-center text-gray-500">
      Belum ada data transfer
    </div>
  </template>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <!-- Create Transfer Form -->
  <div v-if="canCreate" class="mt-6 p-4 rounded-lg border" style="background-color: #f0f9ff;">
    <h3 class="font-medium mb-3">Catat Transfer Antar-Akun Baru</h3>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      <div>
        <label class="block text-sm text-gray-700 mb-1">Akun Sumber</label>
        <select v-model="form.from_account_id" class="rounded border px-2 py-1 dark:bg-gray-900 w-full">
          <option value="">-- Pilih Akun --</option>
          <option v-for="account in availableAccounts" :key="account.id" :value="account.id">{{ account.name }}</option>
        </select>
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Akun Tujuan</label>
        <select v-model="form.to_account_id" class="rounded border px-2 py-1 dark:bg-gray-900 w-full">
          <option value="">-- Pilih Akun --</option>
          <option v-for="account in availableAccounts" :key="account.id" :value="account.id">{{ account.name }}</option>
        </select>
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Jumlah</label>
        <input type="number" v-model.number="form.amount" step="0.01" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" required />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Tanggal</label>
        <input type="date" v-model="form.occurred_at" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-3">
      <div>
        <label class="block text-sm text-gray-700 mb-1">Keterangan</label>
        <input type="text" v-model="form.description" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Reference</label>
        <input type="text" v-model="form.reference" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">IDempotency Key</label>
        <input type="text" v-model="form.idempotency_key" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Alasan</label>
        <input type="text" v-model="form.reason" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
    </div>
    <div class="mt-4">
      <Button @click="saveTransfer" class="btn-primary w-full">Catat Transfer</Button>
      <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Batal</RouterLink>
    </div>
  </div>

  <div class="mt-6">
    <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Kembali ke dashboard</RouterLink>
  </div>
</div>
</template>
