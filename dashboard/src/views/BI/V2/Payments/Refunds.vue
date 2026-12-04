<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiFieldErrors from '@/components/main/bi/v2/BiFieldErrors.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { biV2Api } from '@/services/bi-v2'
import { fieldErrorsOf, normalizeV2ApiError, type V2ApiFieldErrors } from '@/services/http-v2'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import type { BiColumn, BiPaged, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const store = useBiV2Store()
const isOwner = computed(() => auth.role === 'owner')

const page = ref(1)
const columns: BiColumn[] = [
  { key: 'kode_refund', label: 'Kode' },
  { key: 'kode_pesanan', label: 'Pesanan' },
  { key: 'jenis_refund', label: 'Jenis' },
  { key: 'status', label: 'Status', type: 'badge' },
  { key: 'nominal', label: 'Nominal', type: 'money' },
  { key: 'metode', label: 'Metode' },
  { key: 'paid_at', label: 'Dibayar', type: 'date' },
  { key: 'alasan', label: 'Alasan' },
]

/** Backend index refund tidak menerima period/from/to. */
const listParams = computed(() => ({ page: page.value }))
const cacheKey = computed(() => `refunds:v2:${page.value}`)
const result = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(cacheKey.value) ?? null,
)
const loading = computed(() => store.isLoading(cacheKey.value))
const error = computed(() => store.errorFor(cacheKey.value))
const totalPages = computed(() => Math.max(1, result.value?.meta.last_page ?? 1))

const canRequest = computed(() => auth.hasPermission('bi.refunds.request'))
const canApprove = computed(() => auth.hasPermission('bi.refunds.approve'))
const canReject = computed(() => auth.hasPermission('bi.refunds.reject'))
const canPay = computed(() => auth.hasPermission('bi.refunds.pay'))
const canVoid = computed(() => auth.hasPermission('bi.refunds.void'))
// The action panel is only rendered when at least one workflow action is allowed.
const canManage = computed(
  () => canApprove.value || canReject.value || canPay.value || canVoid.value,
)

const form = ref({
  jenis_refund: 'pembayaran',
  id_pesanan: '',
  id_pembayaran: '',
  nominal: '',
  metode: 'tunai',
  alasan: '',
})
const formBusy = ref(false)
const formMessage = ref('')
const formError = ref('')
const formFieldErrors = ref<V2ApiFieldErrors>({})

type RefundAction = 'approve' | 'reject' | 'pay' | 'void'
const action = ref<RefundAction | null>(null)
const target = ref<BiRow | null>(null)
const note = ref('')
const reference = ref('')
const actionBusy = ref(false)
const actionError = ref('')
const actionFieldErrors = ref<V2ApiFieldErrors>({})

const idOf = (row: BiRow): string => String(row.id_refund ?? row.id ?? '')

const load = (force = false): void => {
  void store.loadCollection(
    cacheKey.value,
    () => biV2Api.refunds(listParams.value),
    force,
  )
}

const createRefund = async (): Promise<void> => {
  formBusy.value = true
  formMessage.value = ''
  formError.value = ''
  formFieldErrors.value = {}

  if (form.value.jenis_refund === 'expired_funds' && !form.value.id_pembayaran) {
    formError.value = 'Refund dana kedaluwarsa wajib menautkan ID pembayaran.'
    formBusy.value = false
    return
  }

  try {
    await biV2Api.createRefund({
      jenis_refund: form.value.jenis_refund,
      id_pesanan: Number(form.value.id_pesanan),
      id_pembayaran:
        form.value.jenis_refund === 'expired_funds'
          ? Number(form.value.id_pembayaran)
          : undefined,
      nominal: Number(form.value.nominal),
      metode: form.value.metode.trim(),
      alasan: form.value.alasan,
    })
    form.value = {
      jenis_refund: 'pembayaran',
      id_pesanan: '',
      id_pembayaran: '',
      nominal: '',
      metode: 'tunai',
      alasan: '',
    }
    formMessage.value = 'Pengajuan refund berhasil dikirim.'
    store.invalidatePrefixes([
      'refunds:',
      'payments:',
      'dashboard:',
      'kpi:all',
      'report:',
      'drilldown:',
      'audit:',
    ])
    load(true)
  } catch (requestError) {
    formError.value = normalizeV2ApiError(requestError).message
    formFieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    formBusy.value = false
  }
}

const openAction = (row: BiRow, next: RefundAction): void => {
  target.value = row
  action.value = next
  note.value = ''
  reference.value = ''
  actionError.value = ''
  actionFieldErrors.value = {}
}

const needsNote = computed(() => action.value === 'reject' || action.value === 'void')

const submitAction = async (): Promise<void> => {
  const current = action.value
  const currentTarget = target.value
  if (!current || !currentTarget || actionBusy.value) return

  if (needsNote.value && !note.value.trim()) {
    actionError.value = 'Alasan wajib diisi.'
    return
  }
  if (current === 'pay' && !reference.value.trim()) {
    actionError.value = 'Nomor referensi pembayaran wajib diisi.'
    return
  }

  const id = idOf(currentTarget)
  actionBusy.value = true
  actionError.value = ''
  actionFieldErrors.value = {}

  try {
    if (current === 'approve') await biV2Api.approveRefund(id)
    if (current === 'reject') await biV2Api.rejectRefund(id, { reason: note.value.trim() })
    if (current === 'pay') {
      await biV2Api.payRefund(id, { reference_number: reference.value.trim() })
    }
    if (current === 'void') await biV2Api.voidRefund(id, { reason: note.value.trim() })

    action.value = null
    target.value = null
    actionFieldErrors.value = {}
    store.invalidatePrefixes([
      'refunds:',
      'payments:',
      'dashboard:',
      'kpi:all',
      'report:',
      'drilldown:',
      'audit:',
    ])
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
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Refund · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Refund pembayaran</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Refund dipotong pada periode <code>paid_at</code> dan F-12 boleh negatif. Daftar refund
            tidak memakai filter tanggal.
          </p>
        </div>
        <Button variant="outline" size="sm" :disabled="loading" @click="load(true)">
          Muat ulang
        </Button>
      </div>

      <BiPanel v-if="canRequest && !isOwner" title="Ajukan refund">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Jenis</label>
            <Select v-model="form.jenis_refund">
              <SelectTrigger class="w-full" aria-label="Jenis refund">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="pembayaran">Pembayaran</SelectItem>
                <SelectItem value="expired_funds">Expired funds</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">ID pesanan</label>
            <Input v-model="form.id_pesanan" placeholder="ID pesanan" />
          </div>
          <div v-if="form.jenis_refund === 'expired_funds'">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              ID pembayaran kedaluwarsa
            </label>
            <Input v-model="form.id_pembayaran" placeholder="ID pembayaran" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Nominal</label>
            <Input v-model="form.nominal" type="number" min="0" step="0.01" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Metode</label>
            <Input v-model="form.metode" placeholder="Metode refund" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Alasan</label>
            <Input v-model="form.alasan" placeholder="Alasan refund" />
          </div>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-3">
          <Button
            :disabled="
              formBusy ||
              !form.id_pesanan ||
              !form.nominal ||
              !form.metode ||
              !form.alasan ||
              (form.jenis_refund === 'expired_funds' && !form.id_pembayaran)
            "
            @click="createRefund"
          >
            {{ formBusy ? 'Mengirim...' : 'Ajukan' }}
          </Button>
          <p v-if="formMessage" role="status" class="text-sm text-green-600 dark:text-green-500">
            {{ formMessage }}
          </p>
          <p v-if="formError" role="alert" class="text-sm text-red-600 dark:text-red-500">
            {{ formError }}
          </p>
        </div>
        <BiFieldErrors :errors="formFieldErrors" />
      </BiPanel>

      <BiPanel title="Daftar refund" :padded="false">
        <BiStatePanel
          v-if="!result && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />
        <BiDataTable v-else :rows="result?.items ?? []" :columns="columns" :loading="loading">
          <template #actions="{ row }">
            <div v-if="canManage" class="flex flex-wrap gap-1">
              <Button v-if="canApprove" size="xs" variant="link" @click="openAction(row, 'approve')">Setujui</Button>
              <Button v-if="canReject" size="xs" variant="link" @click="openAction(row, 'reject')">Tolak</Button>
              <Button v-if="canPay" size="xs" variant="link" @click="openAction(row, 'pay')">Bayar</Button>
              <Button v-if="canVoid" size="xs" variant="link" @click="openAction(row, 'void')">Void</Button>
            </div>
            <span v-else class="text-xs text-gray-400">-</span>
          </template>
        </BiDataTable>
        <div
          class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-4 lg:px-6 dark:border-gray-800"
        >
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ result?.meta.total ?? 0 }} refund · halaman {{ page }} dari {{ totalPages }}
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

      <BiPanel v-if="action" :title="`Konfirmasi ${action}`" subtitle="Persetujuan refund hanya untuk Owner.">
        <p class="text-sm text-gray-700 dark:text-gray-300">Refund #{{ target ? idOf(target) : '' }}</p>
        <div class="mt-4 grid max-w-xl gap-4 sm:grid-cols-2">
          <div v-if="needsNote">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Alasan</label>
            <Input v-model="note" />
          </div>
          <div v-if="action === 'pay'">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Nomor referensi
            </label>
            <Input v-model="reference" />
          </div>
        </div>
        <div class="mt-5 flex gap-2">
          <Button :disabled="actionBusy" @click="submitAction">
            {{ actionBusy ? 'Memproses...' : 'Simpan' }}
          </Button>
          <Button
            variant="ghost"
            :disabled="actionBusy"
            @click="action = null; actionFieldErrors = {}"
          >
            Batal
          </Button>
        </div>
        <p v-if="actionError" role="alert" class="mt-3 text-sm text-red-600 dark:text-red-500">
          {{ actionError }}
        </p>
        <BiFieldErrors :errors="actionFieldErrors" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
