<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { LoaderCircleIcon } from '@/icons/layout'
import { useAuthStore } from '@/stores/auth'
import { biV2Api } from '@/services/bi-v2'
import { formatCurrency } from '@/utils/format'
import type { BiRow } from '@/types/bi-v2'

const auth = useAuthStore()

const receipts = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

// Form state for creating new receipt - using reactive() for proper template narrowing
interface CashReceiptForm {
  cash_account_id: string
  finance_category_id: string
  amount: number
  received_at: string
  source_type: string
  source_id: number
  reference: string
  idempotency_key: string
  description: string
  reason: string
}

const form = reactive<CashReceiptForm>({
  cash_account_id: '',
  finance_category_id: '',
  amount: 0,
  received_at: '',
  source_type: '',
  source_id: 0,
  reference: '',
  idempotency_key: '',
  description: '',
  reason: ''
})

// Available accounts for the form
const availableAccounts = ref<any[]>([])

// Permission flag - can create receipts
const canCreate = computed(() => auth.hasPermission('bi.finance.cash_in.create'))

// Load receipts list
const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null

  try {
    const result: any = await biV2Api.cashReceipts()
    receipts.value = result.data ?? []
  } catch (error) {
    loadError.value = 'Gagal memuat daftar penerimaan kas'
  } finally {
    loading.value = false
  }
}

// Load accounts for the form
const loadAccounts = async (): Promise<void> => {
  try {
    const result: any = await biV2Api.cashAccounts()
    availableAccounts.value = result.data ?? []
  } catch (error) {
    // Ignore errors for account loading in form
  }
}

// Save new receipt
const saveReceipt = async (): Promise<void> => {
  if (form.amount <= 0) {
    loadError.value = 'Jumlah harus lebih dari 0'
    return
  }
  loadError.value = null
  try {
    const result: any = await biV2Api.cashReceiptsStore({
      cash_account_id: form.cash_account_id,
      finance_category_id: form.finance_category_id,
      amount: form.amount,
      received_at: form.received_at,
      source_type: form.source_type,
      source_id: form.source_id,
      reference: form.reference,
      idempotency_key: form.idempotency_key,
      description: form.description,
      reason: form.reason
    } as BiRow)
    // Refresh the list
    void load()
    // Reset form
    form.cash_account_id = ''
    form.finance_category_id = ''
    form.amount = 0
    form.received_at = ''
    form.source_type = ''
    form.source_id = 0
    form.reference = ''
    form.idempotency_key = ''
    form.description = ''
    form.reason = ''
    loadError.value = 'Penerimaan kas berhasil dicatat'
  } catch (error: any) {
    loadError.value = error?.response?.data?.message ?? error?.message ?? 'Gagal menyimpan penerimaan kas'
  }
}

onMounted(() => {
  void load()
  void loadAccounts()
})
</script>

<template>
<div class="pace-space px-4 py-6">
  <PageBreadcrumb :pageTitle="receipts.length > 0 ? 'Daftar Penerimaan Kas' : 'Daftar Penerimaan Kas'" :items="[{ label: 'Keuangan', to: '/bi/v2/finance/dashboard' }, { label: 'Penerimaan Kas' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="loading">
    <div class="text-center text-gray-500">Memuat daftar penerimaan kas...</div>
  </template>

  <template v-if="!loading">
    <div v-if="receipts.length === 0" class="p-6 text-center text-gray-500">
      Belum ada data penerimaan kas
    </div>

    <div v-if="receipts.length > 0" class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">ID Penerimaan</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Akun</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Sumber</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Jumlah</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Tanggal</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(receipt, index) in receipts" :key="receipt.id" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ receipt.id ?? '—' }}</td>
            <td class="p-4">{{ receipt.account_name ?? '—' }}</td>
            <td class="p-4">{{ receipt.source ?? '—' }}</td>
            <td class="p-4">
              <Badge :color="receipt.amount >= 0 ? 'success' : 'error'">
                {{ formatCurrency(receipt.amount) }}
              </Badge>
            </td>
            <td class="p-4">{{ receipt.created_at ? new Date(receipt.created_at).toLocaleDateString('id-ID') : '—' }}</td>
            <td class="p-4">
              <RouterLink :to="'/bi/v2/finance/cash-receipts/' + receipt.id" class="link-underline text-sm text-primary">Detail</RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="receipts.length === 0 && !loading" class="p-6 text-center text-gray-500">
      Belum ada data penerimaan kas
    </div>
  </template>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <!-- Create Receipt Form -->
  <div v-if="canCreate" class="mt-6 p-4 rounded-lg border" style="background-color: #f0f9ff;">
    <h3 class="font-medium mb-3">Catat Penerimaan Kas Baru</h3>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      <div>
        <label class="block text-sm text-gray-700 mb-1">Akun Kas</label>
        <select v-model="form.cash_account_id" class="rounded border px-2 py-1 dark:bg-gray-900 w-full">
          <option value="">-- Pilih Akun --</option>
          <option v-for="account in availableAccounts" :key="account.id" :value="account.id">{{ account.name }}</option>
        </select>
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Kategori</label>
        <select v-model="form.finance_category_id" class="rounded border px-2 py-1 dark:bg-gray-900 w-full">
          <option value="">-- Pilih Kategori --</option>
        </select>
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Jumlah</label>
        <input type="number" v-model.number="form.amount" step="0.01" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" required />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Diterima Pada</label>
        <input type="date" v-model="form.received_at" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-3">
      <div>
        <label class="block text-sm text-gray-700 mb-1">Sumber Tipe</label>
        <input type="text" v-model="form.source_type" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" placeholder="Contoh: Penjualan" />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Sumber ID</label>
        <input type="number" v-model="form.source_id" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Reference</label>
        <input type="text" v-model="form.reference" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" placeholder="No. Transaksi" />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">IDempotency Key</label>
        <input type="text" v-model="form.idempotency_key" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
      <div>
        <label class="block text-sm text-gray-700 mb-1">Keterangan</label>
        <input type="text" v-model="form.description" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
      </div>
    </div>
    <div class="mt-4">
      <label class="block text-sm text-gray-700 mb-1">Alasan</label>
      <input type="text" v-model="form.reason" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" placeholder="Alasan pencatatan" />
    </div>
    <div class="mt-4">
      <Button @click="saveReceipt" class="btn-primary w-full">Simpan Penerimaan</Button>
      <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Batal</RouterLink>
    </div>
  </div>

  <div class="mt-6">
    <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Kembali ke dashboard</RouterLink>
  </div>
</div>
</template>
