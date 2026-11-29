<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiFieldErrors from '@/components/main/bi/v2/BiFieldErrors.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button, buttonVariants } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { RouterLink } from 'vue-router'
import { biV2Api } from '@/services/bi-v2'
import { fieldErrorsOf, normalizeV2ApiError, type V2ApiFieldErrors } from '@/services/http-v2'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import type { BiColumn, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const store = useBiV2Store()
const route = useRoute()

const initialOrder = route.query.order
const orderId = ref(
  Array.isArray(initialOrder) ? (initialOrder[0] ?? '') : (initialOrder ?? ''),
)

const columns: BiColumn[] = [
  { key: 'attempt_no', label: 'Attempt', type: 'number' },
  { key: 'id_percobaan', label: 'ID Percobaan' },
  { key: 'status_pembayaran', label: 'Status', type: 'badge' },
  { key: 'is_latest_attempt', label: 'Attempt terakhir', type: 'badge' },
  { key: 'jumlah_bayar', label: 'Jumlah bayar', type: 'money' },
  { key: 'amount_received', label: 'Diterima', type: 'money' },
  { key: 'amount_applied', label: 'Amount applied', type: 'money' },
  { key: 'change_amount', label: 'Kembalian', type: 'money' },
  { key: 'expires_at', label: 'Kedaluwarsa', type: 'date' },
  { key: 'created_at', label: 'Dibuat', type: 'date' },
]

const key = computed(() => `payments:attempts:${orderId.value}`)
const attempts = computed<BiRow[] | null>(() => store.valueFor<BiRow[]>(key.value) ?? null)
const loading = computed(() => store.isLoading(key.value))
const error = computed(() => store.errorFor(key.value))

const canRetry = computed(() => auth.hasPermission('bi.payments.create'))
const retryTarget = ref<BiRow | null>(null)
const retryForm = ref({
  id_metode_pembayaran: '',
  jumlah_bayar: '',
  amount_received: '',
  jenis_pembayaran: 'dp',
  catatan: '',
})
const retryBusy = ref(false)
const retryError = ref('')
const retryFieldErrors = ref<V2ApiFieldErrors>({})

const idOf = (row: BiRow): string => String(row.id_pembayaran ?? row.id ?? '')

const load = (force = true): void => {
  if (!orderId.value) return
  void store.loadCollection(key.value, () => biV2Api.paymentAttempts(orderId.value), force)
}

const openRetry = (row: BiRow): void => {
  retryTarget.value = row
  retryForm.value = {
    id_metode_pembayaran: String(row.id_metode_pembayaran ?? ''),
    jumlah_bayar: String(row.jumlah_bayar ?? ''),
    amount_received: String(row.amount_received ?? ''),
    jenis_pembayaran: String(row.jenis_pembayaran ?? 'dp'),
    catatan: '',
  }
  retryError.value = ''
  retryFieldErrors.value = {}
}

const submitRetry = async (): Promise<void> => {
  if (!retryTarget.value || retryBusy.value) return

  const form = retryForm.value
  if (!form.id_metode_pembayaran || !form.jumlah_bayar || !form.amount_received) {
    retryError.value = 'Metode, jumlah bayar, dan jumlah diterima wajib diisi.'
    return
  }

  retryBusy.value = true
  retryError.value = ''
  retryFieldErrors.value = {}

  try {
    await biV2Api.retryPayment(idOf(retryTarget.value), {
      id_metode_pembayaran: Number(form.id_metode_pembayaran),
      jumlah_bayar: Number(form.jumlah_bayar),
      amount_received: Number(form.amount_received),
      jenis_pembayaran: form.jenis_pembayaran,
      idempotency_key: crypto.randomUUID(),
      catatan: form.catatan || undefined,
    })
    retryTarget.value = null
    store.invalidatePrefixes([
      'payments:',
      'dashboard:',
      'kpi:all',
      'report:',
      'drilldown:',
      'audit:',
    ])
    load(true)
  } catch (requestError) {
    retryError.value = normalizeV2ApiError(requestError).message
    retryFieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    retryBusy.value = false
  }
}

onMounted(() => {
  if (orderId.value) load()
})
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Payment Attempts · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat percobaan pembayaran</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Setiap percobaan memiliki <code>id_percobaan</code>, nomor urut, dan event tersendiri.
          </p>
        </div>
        <RouterLink
          to="/bi/v2/payments"
          :class="buttonVariants({ variant: 'outline', size: 'sm' })"
        >
          Kembali ke pembayaran
        </RouterLink>
      </div>

      <BiPanel title="Cari berdasarkan pesanan">
        <form class="flex flex-wrap gap-2" @submit.prevent="load(true)">
          <Input v-model="orderId" placeholder="ID pesanan" class="w-full sm:w-64" />
          <Button type="submit" :disabled="!orderId || loading">Tampilkan</Button>
        </form>
      </BiPanel>

      <BiPanel title="Attempt" :padded="false">
        <BiStatePanel
          v-if="!orderId"
          title="Masukkan ID pesanan."
          description="Attempt akan ditampilkan setelah ID pesanan diisi."
        />
        <BiStatePanel
          v-else-if="!attempts && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />
        <BiDataTable v-else :rows="attempts ?? []" :columns="columns" :loading="loading">
          <template #actions="{ row }">
            <div class="flex flex-wrap gap-1">
              <Button v-if="canRetry" size="xs" variant="link" @click="openRetry(row)">
                Retry
              </Button>
              <RouterLink
                :to="`/bi/v2/payments/${encodeURIComponent(idOf(row))}/history`"
                :class="buttonVariants({ variant: 'link', size: 'xs' })"
              >
                Event
              </RouterLink>
            </div>
          </template>
        </BiDataTable>
      </BiPanel>

      <BiPanel v-if="retryTarget" title="Percobaan ulang" subtitle="Nominal akan dihitung ulang dari outstanding.">
        <div class="grid max-w-2xl gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              ID metode pembayaran
            </label>
            <Input v-model="retryForm.id_metode_pembayaran" type="number" min="1" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Jenis pembayaran
            </label>
            <Select v-model="retryForm.jenis_pembayaran">
              <SelectTrigger class="w-full" aria-label="Jenis pembayaran retry">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="dp">DP</SelectItem>
                <SelectItem value="angsuran">Angsuran</SelectItem>
                <SelectItem value="pelunasan">Pelunasan</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Jumlah bayar
            </label>
            <Input v-model="retryForm.jumlah_bayar" type="number" min="0" step="0.01" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Jumlah diterima
            </label>
            <Input v-model="retryForm.amount_received" type="number" min="0" step="0.01" />
          </div>
          <div class="sm:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Catatan
            </label>
            <Input v-model="retryForm.catatan" placeholder="Opsional" />
          </div>
        </div>
        <div class="mt-4 flex gap-2">
          <Button :disabled="retryBusy" @click="submitRetry">
            {{ retryBusy ? 'Memproses...' : 'Kirim retry' }}
          </Button>
          <Button variant="ghost" :disabled="retryBusy" @click="retryTarget = null">Batal</Button>
        </div>
        <p v-if="retryError" role="alert" class="mt-3 text-sm text-red-600 dark:text-red-500">
          {{ retryError }}
        </p>
        <BiFieldErrors :errors="retryFieldErrors" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
