<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { LoaderCircleIcon } from '@/icons/layout'
import { useAuthStore } from '@/stores/auth'
import { biV2Api } from '@/services/bi-v2'
import { formatCurrency } from '@/utils/format'
import { useRoute } from 'vue-router'

const auth = useAuthStore()
const route = useRoute()

// Get expenseId from route params
const expenseId = route.params.expenseId as string | undefined

const payments = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

// Form state for recording payment
interface ExpensePaymentForm {
  cash_account_id: string
  amount: number
  paid_at: string
  payment_method: string
  reference: string
  note: string
  idempotency_key: string
}

const form = reactive<ExpensePaymentForm>({
  cash_account_id: '' as string,
  amount: 0 as number,
  paid_at: '' as string,
  payment_method: '' as string,
  reference: '' as string,
  note: '' as string,
  idempotency_key: '' as string
})

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null

  try {
    const result: any = await biV2Api.expensePayments(expenseId)
    payments.value = result.data ?? []
  } catch (error) {
    loadError.value = 'Gagal memuat daftar pembayaran pengeluaran'
  } finally {
    loading.value = false
  }
}

// Permission flags
const canRecord = computed(() => auth.hasPermission('bi.finance.expense_payment.manage'))

// Record payment function
const recordPayment = async (): Promise<void> => {
  if (!expenseId) return
  if (form.amount <= 0) {
    loadError.value = 'Jumlah harus lebih dari 0'
    return
  }
  loadError.value = null
  try {
    await biV2Api.expensePaymentsStore(expenseId, {
      cash_account_id: form.cash_account_id,
      amount: form.amount,
      paid_at: form.paid_at,
      payment_method: form.payment_method,
      reference: form.reference,
      note: form.note,
      idempotency_key: form.idempotency_key
    })
    await load()
    // Reset form
    form.cash_account_id = ''
    form.amount = 0
    form.paid_at = ''
    form.payment_method = ''
    form.reference = ''
    form.note = ''
    form.idempotency_key = ''
    loadError.value = 'Pembayaran berhasil dicatat'
  } catch (error: any) {
    loadError.value = error?.response?.data?.message ?? error?.message ?? 'Gagal mencatat pembayaran'
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
<div class="pace-space px-4 py-6">
  <PageBreadcrumb :pageTitle="payments.length > 0 ? 'Daftar Pembayaran Pengeluaran' : 'Daftar Pembayaran Pengeluaran'" :items="{ label: 'Keuangan', to: '/bi/v2/finance/dashboard' }"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="loading">
    <div class="text-center text-gray-500">Memuat daftar pembayaran pengeluaran...</div>
  </template>

  <template v-if="!loading">
    <div v-if="payments.length === 0" class="p-6 text-center text-gray-500">
      Belum ada data pembayaran pengeluaran
    </div>

    <div v-if="payments.length > 0" class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">ID Pengeluaran</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Akun</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Jenis</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Jumlah</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Metode Pembayaran</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Tanggal</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Status</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(payment, index) in payments" :key="payment.id" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ payment.id_pengeluaran ?? payment.id ?? '—' }}</td>
            <td class="p-4">{{ payment.account_name ?? '—' }}</td>
            <td class="p-4">{{ payment.expense_type ?? '—' }}</td>
            <td class="p-4">
              <Badge :color="payment.amount >= 0 ? 'success' : 'error'">
                {{ formatCurrency(payment.amount) }}
              </Badge>
            </td>
            <td class="p-4">{{ payment.payment_method ?? '—' }}</td>
            <td class="p-4">{{ payment.created_at ? new Date(payment.created_at).toLocaleDateString('id-ID') : '—' }}</td>
            <td class="p-4">
              <Badge :color="payment.status === 'paid' ? 'success' : payment.status === 'pending' ? 'warning' : 'error'">
                {{ payment.status ?? '—' }}
              </Badge>
            </td>
            <td class="p-4">
              <RouterLink :to="'/bi/v2/finance/expense-payments/' + payment.id" class="link-underline text-sm text-primary">Detail</RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="payments.length === 0 && !loading" class="p-6 text-center text-gray-500">
      Belum ada data pembayaran pengeluaran
    </div>
  </template>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <!-- Payment Recording Form - only show if expenseId is provided -->
  <template v-if="expenseId">
    <div v-if="canRecord" class="mt-6 p-4 rounded-lg border" style="background-color: #f0f9ff;">
      <h3 class="font-medium mb-3">Catat Pembayaran Pengeluaran</h3>
      <p class="text-sm text-gray-600 mb-3">Pengeluaran ID: <strong>{{ expenseId }}</strong></p>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div>
          <label class="block text-sm text-gray-700 mb-1">Akun Kas</label>
          <select v-model="form.cash_account_id" class="rounded border px-2 py-1 dark:bg-gray-900 w-full">
            <option value="">-- Pilih Akun --</option>
            <!-- Accounts will be populated if needed -->
          </select>
        </div>
        <div>
          <label class="block text-sm text-gray-700 mb-1">Jumlah</label>
          <input type="number" v-model.number="form.amount" step="0.01" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" required />
        </div>
        <div>
          <label class="block text-sm text-gray-700 mb-1">Metode Pembayaran</label>
          <input type="text" v-model="form.payment_method" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" placeholder="Contoh: Tunai, Transfer" />
        </div>
        <div>
          <label class="block text-sm text-gray-700 mb-1">Dibayar Pada</label>
          <input type="date" v-model="form.paid_at" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" required />
        </div>
      </div>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-3">
        <div>
          <label class="block text-sm text-gray-700 mb-1">Reference</label>
          <input type="text" v-model="form.reference" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
        </div>
        <div>
          <label class="block text-sm text-gray-700 mb-1">IDempotency Key</label>
          <input type="text" v-model="form.idempotency_key" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
        </div>
        <div>
          <label class="block text-sm text-gray-700 mb-1">Catatan</label>
          <input type="text" v-model="form.note" class="rounded border px-2 py-1 dark:bg-gray-900 w-full" />
        </div>
      </div>
      <div class="mt-4">
        <Button @click="recordPayment" class="btn-primary w-full">Catat Pembayaran</Button>
        <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Batal</RouterLink>
      </div>
    </div>
  </template>

  <div class="mt-6">
    <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Kembali ke dashboard</RouterLink>
  </div>
</div>
</template>
