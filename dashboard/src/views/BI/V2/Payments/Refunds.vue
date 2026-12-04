
<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiFieldErrors from '@/components/main/bi/v2/BiFieldErrors.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import OrderQrScanDialog from '@/components/main/orders/OrderQrScanDialog.vue'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { CheckCircleIcon, XIcon, DollarIcon, BanknoteUndoIcon } from '@/icons/layout'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { orderStatusLabel } from '@/constants/orders'
import { ordersApi } from '@/services/orders'
import { biV2Api } from '@/services/bi-v2'
import {
  fieldErrorsOf,
  formatV2FieldErrors,
  normalizeV2ApiError,
  type V2ApiFieldErrors,
} from '@/services/http-v2'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import { extractOrderCode } from '@/utils/order-qr'
import { formatCurrency, formatDateTime } from '@/utils/format'
import type { BiColumn, BiPaged, BiRow } from '@/types/bi-v2'
import type { Order } from '@/types/order'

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

const statusFilter = ref('all')

const listParams = computed(() => ({
  page: page.value,
  ...(statusFilter.value !== 'all' ? { status: statusFilter.value } : {}),
}))

const cacheKey = computed(
  () => `refunds:v2:${statusFilter.value}:${page.value}`,
)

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

const form = ref({
  jenis_refund: 'pembayaran',
  kode_pesanan: '',
  id_pembayaran: '',
  nominal: '',
  metode: 'tunai',
  alasan: '',
  evidence_type: '',
  evidence_reference: '',
  evidence_detail: '',
})

const formBusy = ref(false)
const formMessage = ref('')
const formError = ref('')
const formFieldErrors = ref<V2ApiFieldErrors>({})
const orderLookupBusy = ref(false)
const orderLookupError = ref('')
const selectedOrder = ref<Order | null>(null)
const qrDialogOpen = ref(false)
const refundRemaining = ref<BiRow | null>(null)
const cashAccounts = ref<BiRow[]>([])
const cashAccountId = ref('')
const cashAccountsError = ref('')

const appliedTotal = computed(() => {
  const fromRemaining = Number(refundRemaining.value?.total_pembayaran_applied)
  if (Number.isFinite(fromRemaining)) return fromRemaining

  const fromOrder = Number(selectedOrder.value?.total_pembayaran_applied)
  if (Number.isFinite(fromOrder)) return fromOrder

  return Number(selectedOrder.value?.total_terbayar ?? 0)
})

const activeTotal = computed(() => {
  const fromRemaining = Number(refundRemaining.value?.total_refund_aktif)
  if (Number.isFinite(fromRemaining)) return fromRemaining

  const fromOrder = Number(selectedOrder.value?.total_refund_aktif)
  if (Number.isFinite(fromOrder)) return fromOrder

  return 0
})

const remainingTotal = computed(() => {
  const fromRemaining = Number(refundRemaining.value?.sisa_nominal_refund)
  if (Number.isFinite(fromRemaining)) return Math.max(0, fromRemaining)

  const fromOrder = Number(selectedOrder.value?.sisa_nominal_refund)
  if (Number.isFinite(fromOrder)) return Math.max(0, fromOrder)

  return Math.max(0, appliedTotal.value - activeTotal.value)
})

const activeRefunds = computed<BiRow[]>(() => {
  const rows = refundRemaining.value?.refund_aktif ?? selectedOrder.value?.refund_aktif ?? []
  return Array.isArray(rows) ? (rows as BiRow[]) : []
})

const activeCashAccounts = computed(() =>
  cashAccounts.value.filter(
    (account) => account.is_active !== false && String(account.is_active) !== '0',
  ),
)

const isExpiredTarget = computed(
  () => String(target.value?.jenis_refund ?? '') === 'expired_funds',
)

const orderRefundable = computed(() => {
  if (!selectedOrder.value) return false
  if (form.value.jenis_refund === 'expired_funds') return true
  return remainingTotal.value > 0
})

watch(
  () => form.value.kode_pesanan,
  (value) => {
    if (selectedOrder.value && value.trim() !== selectedOrder.value.kode_pesanan) {
      selectedOrder.value = null
      refundRemaining.value = null
      orderLookupError.value = ''
    }
  },
)

const loadRemaining = async (): Promise<void> => {
  const kode = form.value.kode_pesanan.trim()

  if (!kode || !selectedOrder.value) {
    refundRemaining.value = null
    return
  }

  try {
    refundRemaining.value = await biV2Api.refundRemaining({
      kode_pesanan: kode,
      jenis_refund: form.value.jenis_refund,
      id_pembayaran:
        form.value.jenis_refund === 'expired_funds' && form.value.id_pembayaran
          ? Number(form.value.id_pembayaran)
          : undefined,
      per_page: undefined,
    })
  } catch {
    refundRemaining.value = null
  }
}

const lookupOrder = async (input?: string): Promise<void> => {
  const code = extractOrderCode(input ?? form.value.kode_pesanan)

  selectedOrder.value = null
  refundRemaining.value = null
  orderLookupError.value = ''

  if (!code) {
    orderLookupError.value = 'Nomor nota tidak valid. Gunakan format ORD-...'
    return
  }

  form.value.kode_pesanan = code
  orderLookupBusy.value = true

  try {
    const order = await ordersApi.lookupByCode(code)
    selectedOrder.value = order

    await loadRemaining()

    if (
      form.value.jenis_refund === 'pembayaran' &&
      appliedTotal.value <= 0 &&
      remainingTotal.value <= 0
    ) {
      orderLookupError.value =
        'Pesanan ini belum memiliki pembayaran berhasil sehingga belum dapat direfund.'
    }
  } catch {
    orderLookupError.value = 'Nomor nota tidak ditemukan.'
  } finally {
    orderLookupBusy.value = false
  }
}

const resetForm = (): void => {
  form.value = {
    jenis_refund: 'pembayaran',
    kode_pesanan: '',
    id_pembayaran: '',
    nominal: '',
    metode: 'tunai',
    alasan: '',
    evidence_type: '',
    evidence_reference: '',
    evidence_detail: '',
  }

  selectedOrder.value = null
  refundRemaining.value = null
  orderLookupError.value = ''
  formFieldErrors.value = {}
}

type RefundAction = 'approve' | 'reject' | 'pay' | 'void'

const action = ref<RefundAction | null>(null)
const target = ref<BiRow | null>(null)
const note = ref('')
const reference = ref('')
const verifiedAmount = ref('')
const evidenceConfirmation = ref(false)
const actionBusy = ref(false)
const actionError = ref('')
const actionFieldErrors = ref<V2ApiFieldErrors>({})

const detail = ref<BiRow | null>(null)

const statusLabels: Record<string, string> = {
  diajukan: 'Diajukan',
  disetujui: 'Disetujui',
  ditolak: 'Ditolak',
  dibayarkan: 'Dibayarkan',
  void: 'Void',
}

const jenisLabels: Record<string, string> = {
  pembayaran: 'Pembayaran',
  expired_funds: 'Expired funds',
}

const dateTimeText = (value: unknown): string =>
  value === null || value === undefined || typeof value === 'string'
    ? formatDateTime(value)
    : formatDateTime(String(value))

const statusLabel = (value: unknown): string =>
  statusLabels[String(value ?? '')] ?? String(value ?? '-')

const jenisLabel = (value: unknown): string =>
  jenisLabels[String(value ?? '')] ?? String(value ?? '-')

const statusOf = (row: BiRow | null): string => String(row?.status ?? '')

const idOf = (row: BiRow): string => String(row.id_refund ?? row.id ?? '')

const canApproveRow = (row: BiRow): boolean =>
  canApprove.value && statusOf(row) === 'diajukan'

const canRejectRow = (row: BiRow): boolean =>
  canReject.value && ['diajukan', 'disetujui'].includes(statusOf(row))

const canPayRow = (row: BiRow): boolean =>
  canPay.value && statusOf(row) === 'disetujui'

const canVoidRow = (row: BiRow): boolean =>
  canVoid.value && ['diajukan', 'disetujui', 'dibayarkan'].includes(statusOf(row))

const hasRowActions = (row: BiRow): boolean =>
  canApproveRow(row) || canRejectRow(row) || canPayRow(row) || canVoidRow(row)

const openDetail = (row: BiRow): void => {
  action.value = null
  detail.value = row
}

const closeDetail = (): void => {
  detail.value = null
}

const closeAction = (): void => {
  if (actionBusy.value) return

  action.value = null
  target.value = null
  actionError.value = ''
  actionFieldErrors.value = {}
}

const onDetailOpenChange = (open: boolean): void => {
  if (!open) closeDetail()
}

const onActionOpenChange = (open: boolean): void => {
  if (!open) closeAction()
}

const eventsOf = (row: BiRow | null): BiRow[] => {
  const value = row?.events
  return Array.isArray(value) ? (value as BiRow[]) : []
}

const evidenceComplete = (row: BiRow | null): boolean =>
  Boolean(row?.evidence_type && row?.evidence_reference && row?.evidence_detail)

const load = (force = false): void => {
  void store.loadCollection(
    cacheKey.value,
    () => biV2Api.refunds(listParams.value),
    force,
  )
}

watch(statusFilter, () => {
  page.value = 1
  load(true)
})

const createRefund = async (): Promise<void> => {
  if (formBusy.value) return

  formError.value = ''
  formFieldErrors.value = {}

  if (!form.value.kode_pesanan.trim() || !selectedOrder.value) {
    formError.value = 'Cari dan pilih pesanan berdasarkan Nomor Nota terlebih dahulu.'
    return
  }

  if (!orderRefundable.value) {
    formError.value =
      form.value.jenis_refund === 'pembayaran' && remainingTotal.value <= 0
        ? `Sisa batas refund Rp0. Total pembayaran Rp${appliedTotal.value}, refund aktif Rp${activeTotal.value}. Tidak dapat mengajukan refund.`
        : 'Pesanan ini belum memiliki pembayaran berhasil sehingga belum dapat direfund.'
    return
  }

  const nominal = Number(form.value.nominal || 0)

  if (!Number.isFinite(nominal) || nominal <= 0) {
    formError.value = 'Nominal refund harus lebih dari nol.'
    return
  }

  if (form.value.jenis_refund === 'pembayaran' && nominal > remainingTotal.value) {
    formError.value =
      `Nominal refund melebihi sisa batas refund. Sisa nominal refund Rp${remainingTotal.value}.`
    return
  }

  const alasan = form.value.alasan.trim()

  if (!alasan || alasan.length < 3) {
    formError.value = 'Alasan refund wajib diisi (minimal 3 karakter).'
    return
  }

  if (form.value.jenis_refund === 'expired_funds') {
    if (!form.value.id_pembayaran) {
      formError.value = 'Refund dana kedaluwarsa wajib menautkan ID pembayaran.'
      return
    }

    if (!form.value.evidence_type) {
      formError.value = 'Jenis bukti wajib diisi untuk refund dana kedaluwarsa.'
      return
    }

    if (!form.value.evidence_reference.trim()) {
      formError.value = 'Referensi bukti wajib diisi untuk refund dana kedaluwarsa.'
      return
    }

    if (!form.value.evidence_detail.trim()) {
      formError.value = 'Keterangan bukti wajib diisi untuk refund dana kedaluwarsa.'
      return
    }
  }

  formBusy.value = true
  formMessage.value = ''

  try {
    await biV2Api.createRefund({
      jenis_refund: form.value.jenis_refund,
      kode_pesanan: form.value.kode_pesanan.trim(),
      id_pembayaran:
        form.value.jenis_refund === 'expired_funds'
          ? Number(form.value.id_pembayaran)
          : undefined,
      nominal,
      metode: form.value.metode.trim(),
      alasan: form.value.alasan,
      evidence_type:
        form.value.jenis_refund === 'expired_funds'
          ? form.value.evidence_type
          : undefined,
      evidence_reference:
        form.value.jenis_refund === 'expired_funds'
          ? form.value.evidence_reference.trim()
          : undefined,
      evidence_detail:
        form.value.jenis_refund === 'expired_funds'
          ? form.value.evidence_detail.trim()
          : undefined,
    })

    resetForm()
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
    const normalized = normalizeV2ApiError(requestError)
    const fieldSummary = formatV2FieldErrors(requestError)

    formFieldErrors.value = fieldErrorsOf(requestError)
    formError.value = [normalized.message, fieldSummary]
      .filter((message) => message && message.trim().length > 0)
      .join(' ')

    if (normalized.status === 422) {
      await loadRemaining()
    }
  } finally {
    formBusy.value = false
  }
}

const openAction = (row: BiRow, next: RefundAction): void => {
  target.value = row
  action.value = next
  detail.value = null

  note.value = ''
  reference.value = ''
  actionError.value = ''
  actionFieldErrors.value = {}

  cashAccountId.value = String(
    activeCashAccounts.value.find(
      (account) => account.is_default === true || String(account.is_default) === '1',
    )?.id_cash_account ??
      activeCashAccounts.value[0]?.id_cash_account ??
      '',
  )

  verifiedAmount.value = ''
  evidenceConfirmation.value = false
}

const needsNote = computed(
  () => action.value === 'reject' || action.value === 'void',
)

const submitAction = async (): Promise<void> => {
  const current = action.value
  const currentTarget = target.value

  if (!current || !currentTarget || actionBusy.value) return

  if (needsNote.value && note.value.trim().length < 3) {
    actionError.value = 'Alasan wajib diisi (minimal 3 karakter).'
    return
  }

  if (current === 'pay' && !reference.value.trim()) {
    actionError.value = 'Nomor referensi pembayaran wajib diisi.'
    return
  }

  if (current === 'pay' && !cashAccountId.value) {
    actionError.value = 'Akun kas aktif wajib dipilih.'
    return
  }

  if (
    current === 'pay' &&
    !activeCashAccounts.value.some(
      (account) => String(account.id_cash_account) === cashAccountId.value,
    )
  ) {
    actionError.value = 'Akun kas tidak aktif atau tidak ditemukan.'
    return
  }

  if (current === 'approve' && isExpiredTarget.value) {
    const verified = Number(verifiedAmount.value || 0)

    if (!Number.isFinite(verified) || verified <= 0) {
      actionError.value = 'Nominal terverifikasi wajib diisi dan lebih dari nol.'
      return
    }

    if (Number(currentTarget.nominal ?? 0) > verified) {
      actionError.value = 'Nominal refund melebihi nominal yang terverifikasi.'
      return
    }
  }

  const id = idOf(currentTarget)

  actionBusy.value = true
  actionError.value = ''
  actionFieldErrors.value = {}

  try {
    if (current === 'approve') {
      await biV2Api.approveRefund(
        id,
        isExpiredTarget.value
          ? {
              verified_amount: Number(verifiedAmount.value || 0),
              evidence_confirmation: evidenceConfirmation.value,
            }
          : {},
      )
    }

    if (current === 'reject') {
      await biV2Api.rejectRefund(id, {
        reason: note.value.trim(),
      })
    }

    if (current === 'pay') {
      await biV2Api.payRefund(id, {
        reference_number: reference.value.trim(),
        cash_account_id: Number(cashAccountId.value),
      })
    }

    if (current === 'void') {
      await biV2Api.voidRefund(id, {
        reason: note.value.trim(),
      })
    }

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
    const normalized = normalizeV2ApiError(requestError)
    const fieldSummary = formatV2FieldErrors(requestError)

    actionFieldErrors.value = fieldErrorsOf(requestError)
    actionError.value = [normalized.message, fieldSummary]
      .filter((message) => message && message.trim().length > 0)
      .join(' ')
  } finally {
    actionBusy.value = false
  }
}

const loadCashAccounts = async (): Promise<void> => {
  if (!canPay.value) return

  cashAccountsError.value = ''

  try {
    cashAccounts.value = await biV2Api.refundCashAccounts()
  } catch (requestError) {
    cashAccounts.value = []
    cashAccountsError.value = normalizeV2ApiError(requestError).message
  }
}

const goToPage = (next: number): void => {
  if (next < 1 || next > totalPages.value || next === page.value) return

  page.value = next
  load(true)
}

onMounted(() => {
  load()
  void loadCashAccounts()
})
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Refund · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">
            Refund pembayaran
          </h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Refund dipotong pada periode <code>paid_at</code> dan F-12 boleh negatif.
            Daftar refund tidak memakai filter tanggal.
          </p>
        </div>

        <Button variant="outline" size="sm" :disabled="loading" @click="load(true)">
          Muat ulang
        </Button>
      </div>

      <BiPanel v-if="canRequest && !isOwner" title="Ajukan refund">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Jenis
            </label>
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

          <div class="sm:col-span-2 lg:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Nomor Nota
            </label>
            <div class="flex flex-col gap-2 sm:flex-row">
              <Input
                v-model="form.kode_pesanan"
                placeholder="Contoh: ORD-20261130-K8MECWRD"
                :disabled="orderLookupBusy"
                @keyup.enter="lookupOrder()"
              />
              <Button
                class="shrink-0"
                variant="outline"
                :disabled="orderLookupBusy || !form.kode_pesanan.trim()"
                @click="lookupOrder()"
              >
                {{ orderLookupBusy ? 'Mencari...' : 'Cari' }}
              </Button>
              <Button
                class="shrink-0"
                variant="outline"
                @click="qrDialogOpen = true"
              >
                Scan QR Nota
              </Button>
            </div>
            <span
              v-if="orderLookupError"
              class="mt-1 block text-sm text-red-600 dark:text-red-400"
            >
              {{ orderLookupError }}
            </span>
          </div>

          <div v-if="form.jenis_refund === 'expired_funds'">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              ID pembayaran kedaluwarsa
            </label>
            <Input
              v-model="form.id_pembayaran"
              placeholder="ID pembayaran"
              @change="loadRemaining"
            />
          </div>

          <div v-if="form.jenis_refund === 'expired_funds'" class="sm:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Jenis bukti
            </label>
            <Select v-model="form.evidence_type">
              <SelectTrigger class="w-full" aria-label="Jenis bukti">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="mutasi_rekening">Mutasi rekening</SelectItem>
                <SelectItem value="bukti_transfer">Bukti transfer</SelectItem>
                <SelectItem value="referensi_transaksi">Referensi transaksi</SelectItem>
                <SelectItem value="lainnya">Lainnya</SelectItem>
              </SelectContent>
            </Select>
          </div>

          <div v-if="form.jenis_refund === 'expired_funds'" class="sm:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Referensi bukti
            </label>
            <Input v-model="form.evidence_reference" placeholder="Referensi bukti" />
          </div>

          <div v-if="form.jenis_refund === 'expired_funds'" class="sm:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Keterangan bukti
            </label>
            <Input v-model="form.evidence_detail" placeholder="Keterangan bukti" />
          </div>

          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Nominal
            </label>
            <Input
              v-model="form.nominal"
              type="number"
              min="0.01"
              step="0.01"
              :max="form.jenis_refund === 'pembayaran' ? remainingTotal : undefined"
            />
          </div>

          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Metode
            </label>
            <Select v-model="form.metode" class="w-full">
              <SelectTrigger class="w-full" aria-label="Metode refund">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="tunai">Tunai</SelectItem>
              </SelectContent>
            </Select>
          </div>

          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Alasan
            </label>
            <Input v-model="form.alasan" placeholder="Alasan refund" />
          </div>
        </div>

        <div
          v-if="selectedOrder"
          class="mt-4 rounded-xl border border-gray-200 bg-gray-50/60 p-4 text-sm dark:border-gray-800 dark:bg-white/3"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="font-semibold text-gray-800 dark:text-white/90">
              {{ selectedOrder.kode_pesanan }}
            </p>
            <span class="text-xs text-gray-600 dark:text-gray-300">
              {{ orderStatusLabel(selectedOrder.status_pesanan) }}
            </span>
          </div>

          <dl class="mt-3 grid gap-x-6 gap-y-2 sm:grid-cols-2">
            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Nama pelanggan</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ selectedOrder.pelanggan.nama }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Tanggal pesanan</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ formatDateTime(selectedOrder.tanggal_masuk) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">
                Total pembayaran (amount_applied)
              </dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ formatCurrency(appliedTotal) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Total refund aktif</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ formatCurrency(activeTotal) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Sisa batas refund</dt>
              <dd class="font-semibold text-gray-800 dark:text-white/90">
                {{ formatCurrency(remainingTotal) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Status pesanan</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ orderStatusLabel(selectedOrder.status_pesanan) }}
              </dd>
            </div>
          </dl>

          <p
            v-if="form.jenis_refund === 'pembayaran' && remainingTotal <= 0"
            class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300"
            role="status"
          >
            Sisa batas refund Rp0. Total pembayaran
            {{ formatCurrency(appliedTotal) }}, refund aktif
            {{ formatCurrency(activeTotal) }}. Tombol pengajuan dinonaktifkan.
          </p>

          <div v-if="activeRefunds.length" class="mt-3">
            <p class="mb-2 text-xs font-semibold text-gray-600 dark:text-gray-300">
              Refund aktif yang mengurangi plafon
            </p>
            <ul class="space-y-1 text-xs text-gray-600 dark:text-gray-300">
              <li
                v-for="refund in activeRefunds"
                :key="String(refund.id_refund ?? refund.kode_refund)"
                class="rounded-lg border border-gray-200 px-2 py-1 dark:border-gray-800"
              >
                {{ refund.kode_refund ?? `#${refund.id_refund}` }} ·
                {{ refund.status }} ·
                {{ refund.jenis_refund ?? 'pembayaran' }} ·
                {{ formatCurrency(Number(refund.nominal ?? 0)) }}
                <span v-if="refund.id_pembayaran != null">
                  · pembayaran #{{ refund.id_pembayaran }}
                </span>
              </li>
            </ul>
          </div>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-3">
          <Button
            :disabled="
              formBusy ||
              orderLookupBusy ||
              !selectedOrder ||
              !orderRefundable ||
              !form.kode_pesanan.trim() ||
              !form.nominal ||
              !form.metode ||
              !form.alasan ||
              (form.jenis_refund === 'pembayaran' &&
                (Number(form.nominal) <= 0 || Number(form.nominal) > remainingTotal)) ||
              (form.jenis_refund === 'expired_funds' && !form.id_pembayaran) ||
              (form.jenis_refund === 'expired_funds' &&
                (!form.evidence_type || !form.evidence_reference || !form.evidence_detail))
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
        <template #actions>
          <Select v-model="statusFilter">
            <SelectTrigger
              class="w-full min-w-40 sm:w-auto"
              aria-label="Filter status refund"
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Semua status</SelectItem>
              <SelectItem value="diajukan">Diajukan</SelectItem>
              <SelectItem value="disetujui">Disetujui</SelectItem>
              <SelectItem value="ditolak">Ditolak</SelectItem>
              <SelectItem value="dibayarkan">Dibayarkan</SelectItem>
              <SelectItem value="void">Void</SelectItem>
            </SelectContent>
          </Select>
        </template>

        <BiStatePanel
          v-if="!result && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />

        <BiDataTable
          v-else
          :rows="result?.items ?? []"
          :columns="columns"
          :loading="loading"
        >
          <template #actions="{ row }">
            <div class="flex w-full items-center justify-end gap-2">
              <Button
                size="xs"
                variant="outline"
                class="shrink-0"
                @click="openDetail(row)"
              >
                Detail
              </Button>

              <details v-if="hasRowActions(row)" class="group relative shrink-0">
                <summary
                  class="flex h-8 cursor-pointer list-none items-center justify-center gap-2 rounded-lg border border-gray-200 bg-white px-3 text-xs font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700 [&::-webkit-details-marker]:hidden"
                  aria-label="Buka tindakan refund"
                >
                  Aksi
                  <svg
                    class="h-3.5 w-3.5 transition-transform group-open:rotate-180"
                    viewBox="0 0 20 20"
                    fill="none"
                    aria-hidden="true"
                  >
                    <path
                      d="m5 7.5 5 5 5-5"
                      stroke="currentColor"
                      stroke-width="1.5"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                    />
                  </svg>
                </summary>

                <div
                  class="absolute right-0 top-full z-50 mt-2 w-44 overflow-hidden rounded-xl border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-800"
                  role="menu"
                >
                  <button
                    v-if="canApproveRow(row)"
                    type="button"
                    role="menuitem"
                    class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-green-50 hover:text-green-700 dark:text-gray-200 dark:hover:bg-green-500/10 dark:hover:text-green-400"
                    @click="openAction(row, 'approve')"
                  >
                    <CheckCircleIcon class="h-4 w-4" />
                    Setujui
                  </button>

                  <button
                    v-if="canRejectRow(row)"
                    type="button"
                    role="menuitem"
                    class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-red-50 hover:text-red-700 dark:text-gray-200 dark:hover:bg-red-500/10 dark:hover:text-red-400"
                    @click="openAction(row, 'reject')"
                  >
                    <XIcon class="h-4 w-4" />
                    Tolak
                  </button>

                  <button
                    v-if="canPayRow(row)"
                    type="button"
                    role="menuitem"
                    class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-green-50 hover:text-green-700 dark:text-gray-200 dark:hover:bg-green-500/10 dark:hover:text-green-400"
                    @click="openAction(row, 'pay')"
                  >
                    <DollarIcon class="h-4 w-4" />
                    Bayar
                  </button>

                  <button
                    v-if="canVoidRow(row)"
                    type="button"
                    role="menuitem"
                    class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-red-50 hover:text-red-700 dark:text-gray-200 dark:hover:bg-red-500/10 dark:hover:text-red-400"
                    @click="openAction(row, 'void')"
                  >
                    <BanknoteUndoIcon class="h-4 w-4" />
                    Void
                  </button>
                </div>
              </details>
            </div>
          </template>
        </BiDataTable>

        <div
          class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-4 lg:px-6 dark:border-gray-800"
        >
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ result?.meta.total ?? 0 }} refund · halaman {{ page }} dari {{ totalPages }}
          </p>

          <div class="flex gap-2">
            <Button
              variant="outline"
              size="xs"
              :disabled="page <= 1"
              @click="goToPage(page - 1)"
            >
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

      <!-- Detail refund -->
      <Dialog :open="Boolean(detail)" @update:open="onDetailOpenChange">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-3xl">
          <DialogHeader>
            <DialogTitle>Detail refund</DialogTitle>
            <DialogDescription>
              Riwayat lengkap pengajuan dan pemrosesan.
            </DialogDescription>
          </DialogHeader>

          <template v-if="detail">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <p class="text-base font-semibold text-gray-800 dark:text-white/90">
                  {{ detail.kode_refund ?? `#${idOf(detail)}` }}
                </p>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                  {{ detail.kode_pesanan ?? '-' }} ·
                  {{ jenisLabel(detail.jenis_refund) }} ·
                  {{ statusLabel(detail.status) }}
                </p>
              </div>

              <Button variant="outline" size="sm" @click="closeDetail">
                Tutup
              </Button>
            </div>

            <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Nominal</dt>
                <dd class="font-semibold text-gray-800 dark:text-white/90">
                  {{ formatCurrency(Number(detail.nominal ?? 0)) }}
                </dd>
              </div>

              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Metode</dt>
                <dd class="font-medium text-gray-800 dark:text-white/90">
                  {{ detail.metode ?? '-' }}
                </dd>
              </div>

              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Pembayaran terkait</dt>
                <dd class="font-medium text-gray-800 dark:text-white/90">
                  {{ detail.id_pembayaran != null ? `#${detail.id_pembayaran}` : '-' }}
                  <span v-if="detail.id_percobaan != null">
                    · attempt {{ detail.id_percobaan }}
                  </span>
                </dd>
              </div>

              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Diajukan</dt>
                <dd class="font-medium text-gray-800 dark:text-white/90">
                  {{ dateTimeText(detail.created_at) }}
                  <span v-if="detail.requested_by != null">
                    · user #{{ detail.requested_by }}
                  </span>
                </dd>
              </div>

              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Disetujui</dt>
                <dd class="font-medium text-gray-800 dark:text-white/90">
                  {{ detail.approved_at ? dateTimeText(detail.approved_at) : '-' }}
                  <span v-if="detail.approved_by != null">
                    · user #{{ detail.approved_by }}
                  </span>
                </dd>
              </div>

              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Dibayar</dt>
                <dd class="font-medium text-gray-800 dark:text-white/90">
                  {{ detail.paid_at ? dateTimeText(detail.paid_at) : '-' }}
                  <span v-if="detail.paid_by != null">
                    · user #{{ detail.paid_by }}
                  </span>
                </dd>
              </div>

              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">
                  Referensi pembayaran
                </dt>
                <dd class="font-medium text-gray-800 dark:text-white/90">
                  {{ detail.reference_number ?? '-' }}
                </dd>
              </div>

              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Ditolak</dt>
                <dd class="font-medium text-gray-800 dark:text-white/90">
                  {{ detail.rejected_at ? dateTimeText(detail.rejected_at) : '-' }}
                  <span v-if="detail.rejected_by != null">
                    · user #{{ detail.rejected_by }}
                  </span>
                </dd>
              </div>

              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Void</dt>
                <dd class="font-medium text-gray-800 dark:text-white/90">
                  {{ detail.void_at ? dateTimeText(detail.void_at) : '-' }}
                  <span v-if="detail.void_by != null">
                    · user #{{ detail.void_by }}
                  </span>
                </dd>
              </div>

              <div class="sm:col-span-2 lg:col-span-3">
                <dt class="text-xs text-gray-500 dark:text-gray-400">Alasan pengajuan</dt>
                <dd class="text-gray-700 dark:text-gray-300">
                  {{ detail.alasan ?? '-' }}
                </dd>
              </div>

              <div
                v-if="detail.void_reason"
                class="sm:col-span-2 lg:col-span-3"
              >
                <dt class="text-xs text-gray-500 dark:text-gray-400">Alasan void</dt>
                <dd class="text-gray-700 dark:text-gray-300">
                  {{ detail.void_reason }}
                </dd>
              </div>
            </dl>

            <div
              v-if="detail.jenis_refund === 'expired_funds'"
              class="mt-4 rounded-xl border border-gray-200 bg-gray-50/60 p-4 text-sm dark:border-gray-800 dark:bg-white/3"
            >
              <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">
                Bukti expired funds
              </p>

              <dl class="mt-2 grid gap-x-6 gap-y-2 sm:grid-cols-2">
                <div>
                  <dt class="text-xs text-gray-500 dark:text-gray-400">Jenis bukti</dt>
                  <dd class="font-medium text-gray-800 dark:text-white/90">
                    {{ detail.evidence_type ?? '-' }}
                  </dd>
                </div>

                <div>
                  <dt class="text-xs text-gray-500 dark:text-gray-400">Referensi bukti</dt>
                  <dd class="font-medium text-gray-800 dark:text-white/90">
                    {{ detail.evidence_reference ?? '-' }}
                  </dd>
                </div>

                <div class="sm:col-span-2">
                  <dt class="text-xs text-gray-500 dark:text-gray-400">
                    Keterangan bukti
                  </dt>
                  <dd class="text-gray-700 dark:text-gray-300">
                    {{ detail.evidence_detail ?? '-' }}
                  </dd>
                </div>

                <div>
                  <dt class="text-xs text-gray-500 dark:text-gray-400">
                    Nominal terverifikasi
                  </dt>
                  <dd class="font-medium text-gray-800 dark:text-white/90">
                    {{
                      detail.verified_amount != null
                        ? formatCurrency(Number(detail.verified_amount))
                        : '-'
                    }}
                  </dd>
                </div>

                <div>
                  <dt class="text-xs text-gray-500 dark:text-gray-400">Diverifikasi</dt>
                  <dd class="font-medium text-gray-800 dark:text-white/90">
                    {{ detail.verified_at ? dateTimeText(detail.verified_at) : '-' }}
                    <span v-if="detail.verified_by != null">
                      · user #{{ detail.verified_by }}
                    </span>
                  </dd>
                </div>
              </dl>
            </div>

            <div v-if="eventsOf(detail).length" class="mt-4">
              <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">
                Riwayat status
              </p>

              <ol class="mt-2 space-y-2">
                <li
                  v-for="event in eventsOf(detail)"
                  :key="String(event.id_refund_event ?? `${event.action}-${event.occurred_at}`)"
                  class="rounded-lg border border-gray-200 px-3 py-2 text-xs text-gray-600 dark:border-gray-800 dark:text-gray-300"
                >
                  <span class="font-semibold text-gray-800 dark:text-white/90">
                    {{ statusLabel(event.status_selanjutnya ?? event.action) }}
                  </span>

                  <span v-if="event.status_sebelumnya">
                    · dari {{ statusLabel(event.status_sebelumnya) }}
                  </span>

                  <span v-if="event.actor_name">
                    · {{ event.actor_name }}
                  </span>

                  <span v-if="event.occurred_at">
                    · {{ dateTimeText(event.occurred_at) }}
                  </span>

                  <span v-if="event.reason" class="mt-1 block">
                    Alasan: {{ event.reason }}
                  </span>
                </li>
              </ol>
            </div>
          </template>
        </DialogContent>
      </Dialog>

      <!-- Dialog tindakan -->
      <Dialog :open="Boolean(action)" @update:open="onActionOpenChange">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-xl">
          <DialogHeader>
            <DialogTitle>
              Konfirmasi {{ action }}
            </DialogTitle>
            <DialogDescription>
              Persetujuan refund hanya untuk Owner.
            </DialogDescription>
          </DialogHeader>

          <dl
            v-if="target"
            class="grid gap-x-6 gap-y-2 rounded-xl border border-gray-200 bg-gray-50/60 p-4 text-sm sm:grid-cols-2 dark:border-gray-800 dark:bg-white/3"
          >
            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Kode refund</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ target.kode_refund ?? `#${idOf(target)}` }}
              </dd>
            </div>

            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Status</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ statusLabel(target.status) }}
              </dd>
            </div>

            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Nominal</dt>
              <dd class="font-semibold text-gray-800 dark:text-white/90">
                {{ formatCurrency(Number(target.nominal ?? 0)) }}
              </dd>
            </div>

            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Pesanan</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ target.kode_pesanan ?? '-' }}
              </dd>
            </div>

            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">Jenis</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ jenisLabel(target.jenis_refund) }}
              </dd>
            </div>

            <div>
              <dt class="text-xs text-gray-500 dark:text-gray-400">
                Pembayaran terkait
              </dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ target.id_pembayaran != null ? `#${target.id_pembayaran}` : '-' }}
              </dd>
            </div>

            <div
              v-if="target.jenis_refund === 'expired_funds'"
              class="sm:col-span-2"
            >
              <dt class="text-xs text-gray-500 dark:text-gray-400">Bukti</dt>
              <dd class="font-medium text-gray-800 dark:text-white/90">
                {{ target.evidence_type ?? '-' }} ·
                {{ target.evidence_reference ?? '-' }} ·
                {{ target.evidence_detail ?? '-' }}
              </dd>
            </div>

            <div class="sm:col-span-2">
              <dt class="text-xs text-gray-500 dark:text-gray-400">Alasan</dt>
              <dd class="text-gray-700 dark:text-gray-300">
                {{ target.alasan ?? '-' }}
              </dd>
            </div>
          </dl>

          <div class="mt-4 grid max-w-xl gap-4 sm:grid-cols-2">
            <div v-if="needsNote">
              <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                Alasan
              </label>
              <Input v-model="note" />
            </div>

            <div v-if="action === 'pay'">
              <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                Nomor referensi
              </label>
              <Input v-model="reference" />
            </div>

            <div v-if="action === 'pay'" class="sm:col-span-2">
              <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                Akun kas aktif
              </label>

              <Select v-model="cashAccountId">
                <SelectTrigger class="w-full" aria-label="Akun kas aktif">
                  <SelectValue placeholder="Pilih akun kas aktif" />
                </SelectTrigger>

                <SelectContent>
                  <SelectItem
                    v-for="account in activeCashAccounts"
                    :key="String(account.id_cash_account)"
                    :value="String(account.id_cash_account)"
                  >
                    {{ account.kode_akun ? `${account.kode_akun} · ` : '' }}
                    {{ account.nama_akun }}
                    ({{ account.tipe_akun ?? 'kas' }})
                  </SelectItem>
                </SelectContent>
              </Select>

              <p
                v-if="!activeCashAccounts.length"
                class="mt-1 text-xs text-red-600 dark:text-red-400"
              >
                Tidak ada akun kas aktif. Pembayaran refund tidak dapat dicatat.
                <span v-if="cashAccountsError">
                  ({{ cashAccountsError }})
                </span>
              </p>
            </div>

            <div
              v-if="action === 'approve' && isExpiredTarget"
              class="sm:col-span-2"
            >
              <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                Nominal terverifikasi (verified_amount)
              </label>

              <Input
                v-model="verifiedAmount"
                type="number"
                min="0.01"
                step="0.01"
              />

              <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Nominal refund {{ formatCurrency(Number(target?.nominal ?? 0)) }}
                tidak boleh melebihi nominal terverifikasi. Bukti wajib sudah lengkap
                saat pengajuan expired funds.
              </p>
            </div>

            <div
              v-if="action === 'approve' && isExpiredTarget"
              class="sm:col-span-2"
            >
              <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                <input v-model="evidenceConfirmation" type="checkbox" />
                Konfirmasi bukti (evidence_confirmation)
              </label>

              <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Bukti wajib: evidence_type, evidence_reference, evidence_detail.
                Verification Owner hanya pada approval.
              </p>
            </div>
          </div>

          <div class="mt-5 flex gap-2">
            <Button
              :disabled="
                actionBusy ||
                (action === 'pay' && (!cashAccountId || !activeCashAccounts.length)) ||
                (action === 'approve' && isExpiredTarget && !verifiedAmount)
              "
              @click="submitAction"
            >
              {{ actionBusy ? 'Memproses...' : 'Simpan' }}
            </Button>

            <Button
              variant="ghost"
              :disabled="actionBusy"
              @click="closeAction"
            >
              Batal
            </Button>
          </div>

          <p
            v-if="actionError"
            role="alert"
            class="mt-3 text-sm text-red-600 dark:text-red-500"
          >
            {{ actionError }}
          </p>

          <BiFieldErrors :errors="actionFieldErrors" />
        </DialogContent>
      </Dialog>

      <OrderQrScanDialog
        v-model:open="qrDialogOpen"
        @scanned="lookupOrder"
      />
    </div>
  </AdminLayout>
</template>
