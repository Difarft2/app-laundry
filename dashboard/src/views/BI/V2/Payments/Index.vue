<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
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
import BiFieldErrors from '@/components/main/bi/v2/BiFieldErrors.vue'
import { biV2Api } from '@/services/bi-v2'
import { fieldErrorsOf, normalizeV2ApiError, type V2ApiFieldErrors } from '@/services/http-v2'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import type { BiColumn, BiPaged, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const store = useBiV2Store()

const search = ref('')
const status = ref('all')
const page = ref(1)

const columns: BiColumn[] = [
  { key: 'kode_pesanan', label: 'Pesanan' },
  { key: 'nama_user', label: 'Dicatat oleh' },
  { key: 'status_pembayaran', label: 'Status', type: 'badge' },
  { key: 'is_latest_attempt', label: 'Attempt terakhir', type: 'badge' },
  { key: 'jumlah_bayar', label: 'Jumlah bayar', type: 'money' },
  { key: 'amount_applied', label: 'Amount applied', type: 'money' },
  { key: 'attempt_no', label: 'Attempt', type: 'number' },
  { key: 'tanggal_pembayaran', label: 'Waktu', type: 'date' },
]

/** Endpoint pembayaran menerima tanggal_mulai/tanggal_selesai, bukan from/to/period. */
const listParams = computed(() => {
  const params = { ...store.queryParams }
  delete params.period
  delete params.from
  delete params.to

  const range = store.customRange
  if (range) {
    params.tanggal_mulai = range.from
    params.tanggal_selesai = range.to
  }

  return params
})

const cacheKey = computed(
  () =>
    `payments:v2:${page.value}:${search.value}:${status.value}:${JSON.stringify(
      listParams.value,
    )}`,
)
const result = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(cacheKey.value) ?? null,
)
const loading = computed(() => store.isLoading(cacheKey.value))
const error = computed(() => store.errorFor(cacheKey.value))
const totalPages = computed(() => Math.max(1, result.value?.meta.last_page ?? 1))

const canVerify = computed(() => auth.hasPermission('bi.payments.verify'))
const canCreate = computed(() => auth.hasPermission('bi.payments.create'))
const canReopen = computed(() => auth.hasPermission('bi.payments.reopen'))

type PaymentAction = 'verify' | 'expire' | 'reject' | 'reopen'
const action = ref<PaymentAction | null>(null)
const target = ref<BiRow | null>(null)
const reason = ref('')
const actionBusy = ref(false)
const actionError = ref('')
const actionFieldErrors = ref<V2ApiFieldErrors>({})
const needsReason = computed(() => action.value === 'reject' || action.value === 'reopen')

const idOf = (row: BiRow): string => String(row.id_pembayaran ?? row.id ?? '')

const load = (force = false): void => {
  void store.loadCollection(
    cacheKey.value,
    () =>
      biV2Api.payments({
        ...listParams.value,
        id_pesanan: /^\d+$/.test(search.value.trim()) ? Number(search.value.trim()) : undefined,
        status_pembayaran: status.value === 'all' ? undefined : status.value,
        page: page.value,
      }),
    force,
  )
}

let searchTimer: ReturnType<typeof setTimeout> | undefined

watch([search, status], () => {
  page.value = 1
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => load(true), 300)
})

const openAction = (row: BiRow, next: PaymentAction): void => {
  target.value = row
  action.value = next
  reason.value = ''
  actionError.value = ''
  actionFieldErrors.value = {}
}

const closeAction = (): void => {
  action.value = null
  target.value = null
  reason.value = ''
  actionError.value = ''
  actionFieldErrors.value = {}
}

const performAction = async (): Promise<void> => {
  const current = action.value
  const currentTarget = target.value
  if (!current || !currentTarget || actionBusy.value) return

  if (needsReason.value && !reason.value.trim()) {
    actionError.value = 'Alasan wajib diisi.'
    return
  }

  const id = idOf(currentTarget)
  actionBusy.value = true
  actionError.value = ''
  actionFieldErrors.value = {}

  try {
    if (current === 'verify') await biV2Api.verifyPayment(id)
    if (current === 'expire') await biV2Api.expirePayment(id)
    if (current === 'reject') await biV2Api.rejectPayment(id, { reason: reason.value.trim() })
    if (current === 'reopen') await biV2Api.reopenPayment(id, { reason: reason.value.trim() })

    store.invalidatePrefixes([
      'payments:',
      'dashboard:',
      'kpi:all',
      'report:',
      'drilldown:',
      'audit:',
    ])
    closeAction()
    load(true)
  } catch (requestError) {
    actionError.value = normalizeV2ApiError(requestError).message
    actionFieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    actionBusy.value = false
  }
}

const goToPage = (next: number): void => {
  if (next < 1 || next > totalPages.value || next === page.value) return
  page.value = next
  load(true)
}

onMounted(() => load())
onBeforeUnmount(() => {
  if (searchTimer) clearTimeout(searchTimer)
})
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Pembayaran · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Pembayaran & percobaan</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Basis pendapatan adalah <code>amount_applied</code>; refundExpired tidak masuk plafon.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <RouterLink
            to="/bi/v2/payments/attempts"
            :class="buttonVariants({ variant: 'outline', size: 'sm' })"
          >
            Lihat attempts
          </RouterLink>
          <RouterLink
            to="/bi/v2/refunds"
            :class="buttonVariants({ variant: 'outline', size: 'sm' })"
          >
            Refund
          </RouterLink>
          <BiPeriodFilter :busy="loading" @refresh="load(true)" />
        </div>
      </div>

      <BiPanel title="Daftar pembayaran" :padded="false">
        <div class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between lg:px-6">
          <Input v-model="search" placeholder="ID pesanan" class="w-full sm:w-72" />
          <div class="flex flex-wrap gap-2">
            <Select v-model="status">
              <SelectTrigger class="w-full min-w-40 sm:w-auto" aria-label="Filter status pembayaran">
                <SelectValue placeholder="Semua status" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">Semua status</SelectItem>
                <SelectItem value="berhasil">Berhasil</SelectItem>
                <SelectItem value="menunggu">Menunggu</SelectItem>
                <SelectItem value="dibatalkan">Dibatalkan</SelectItem>
                <SelectItem value="kedaluwarsa">Kedaluwarsa</SelectItem>
              </SelectContent>
            </Select>
            <Button variant="ghost" size="sm" @click="load(true)">Muat ulang</Button>
          </div>
        </div>

        <BiStatePanel
          v-if="!result && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />

        <BiDataTable v-else :rows="result?.items ?? []" :columns="columns" :loading="loading">
          <template #actions="{ row }">
            <div class="flex flex-wrap gap-1">
              <Button v-if="canVerify" size="xs" variant="link" @click="openAction(row, 'verify')">
                Verifikasi
              </Button>
              <Button v-if="canCreate" size="xs" variant="link" @click="openAction(row, 'expire')">
                Kedaluwarsa
              </Button>
              <Button v-if="canVerify" size="xs" variant="link" @click="openAction(row, 'reject')">
                Tolak
              </Button>
              <Button v-if="canReopen" size="xs" variant="link" @click="openAction(row, 'reopen')">
                Buka ulang
              </Button>
              <RouterLink
                :to="`/bi/v2/payments/${encodeURIComponent(idOf(row))}/history`"
                :class="buttonVariants({ variant: 'link', size: 'xs' })"
              >
                Riwayat
              </RouterLink>
            </div>
          </template>
        </BiDataTable>

        <div
          class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-4 lg:px-6 dark:border-gray-800"
        >
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ result?.meta.total ?? 0 }} pembayaran · halaman {{ page }} dari {{ totalPages }}
          </p>
          <div class="flex gap-2">
            <Button variant="outline" size="xs" :disabled="page <= 1" @click="goToPage(page - 1)">
              Sebelumnya
            </Button>
            <Button
              variant="outline"
              size="xs"
              :disabled="page >= totalPages"
              @click="goToPage(page + 1)"
            >
              Berikutnya
            </Button>
          </div>
        </div>
      </BiPanel>

      <BiPanel v-if="action" :title="`Konfirmasi ${action}`" subtitle="Perubahan dicatat pada audit trail.">
        <p class="text-sm text-gray-700 dark:text-gray-300">
          Pembayaran <strong>{{ target ? idOf(target) : '' }}</strong>
        </p>
        <div v-if="needsReason" class="mt-4 max-w-xl">
          <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
            Alasan
          </label>
          <Input v-model="reason" placeholder="Alasan tindakan" />
        </div>
        <div class="mt-5 flex gap-2">
          <Button :disabled="actionBusy" @click="performAction">
            {{ actionBusy ? 'Memproses...' : 'Simpan' }}
          </Button>
          <Button variant="ghost" :disabled="actionBusy" @click="closeAction">Batal</Button>
        </div>
        <p v-if="actionError" role="alert" class="mt-3 text-sm text-red-600 dark:text-red-500">
          {{ actionError }}
        </p>
        <BiFieldErrors :errors="actionFieldErrors" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
