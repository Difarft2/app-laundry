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

const tab = ref<'customers' | 'reviews'>('customers')
const page = ref(1)

const customerColumns: BiColumn[] = [
  { key: 'id_customer', label: 'ID' },
  { key: 'kode_customer', label: 'Kode' },
  { key: 'nama_customer', label: 'Nama' },
  { key: 'no_hp', label: 'No. HP' },
  { key: 'status_validasi', label: 'Validasi', type: 'badge' },
  { key: 'sumber', label: 'Sumber' },
  { key: 'created_at', label: 'Dibuat', type: 'date' },
]

const reviewColumns: BiColumn[] = [
  { key: 'id_mapping_review', label: 'ID' },
  { key: 'no_hp', label: 'No. HP' },
  { key: 'nama_sumber', label: 'Nama sumber' },
  { key: 'candidate_customer_id', label: 'Kandidat customer' },
  { key: 'status', label: 'Status', type: 'badge' },
  { key: 'alasan', label: 'Alasan' },
  { key: 'created_at', label: 'Dibuat', type: 'date' },
]

const canCreate = computed(() => auth.hasPermission('bi.customers.manage'))
const canReview = computed(() => auth.hasPermission('bi.customers.review'))

/** Daftar customer/review tidak menerima filter periode dari store BI V2. */
const listParams = computed(() => {
  const params = { ...store.queryParams }
  delete params.period
  delete params.from
  delete params.to
  return params
})

const customerKey = computed(
  () => `customers:v2:${page.value}:${JSON.stringify(listParams.value)}`,
)
const reviewKey = computed(
  () => `customer-reviews:v2:${page.value}:${JSON.stringify(listParams.value)}`,
)
const customers = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(customerKey.value) ?? null,
)
const reviews = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(reviewKey.value) ?? null,
)
const loading = computed(() =>
  tab.value === 'customers' ? store.isLoading(customerKey.value) : store.isLoading(reviewKey.value),
)
const error = computed(() =>
  tab.value === 'customers' ? store.errorFor(customerKey.value) : store.errorFor(reviewKey.value),
)

const form = ref({ nama_customer: '', no_hp: '', alamat: '' })
const formBusy = ref(false)
const formMessage = ref('')
const formError = ref('')
const formFieldErrors = ref<V2ApiFieldErrors>({})

const reviewTarget = ref<BiRow | null>(null)
const reviewStatus = ref('disetujui')
const reviewReason = ref('')
const reviewBusy = ref(false)
const reviewError = ref('')
const reviewFieldErrors = ref<V2ApiFieldErrors>({})

const idOf = (row: BiRow): string => String(row.id_mapping_review ?? '')

const load = (force = false): void => {
  void store.loadCollection(
    customerKey.value,
    () => biV2Api.customers({ ...listParams.value, page: page.value }),
    force,
  )
  void store.loadCollection(
    reviewKey.value,
    () => biV2Api.mappingReviews({ ...listParams.value, page: page.value }),
    force,
  )
}

const createCustomer = async (): Promise<void> => {
  formBusy.value = true
  formMessage.value = ''
  formError.value = ''
  formFieldErrors.value = {}

  try {
    await biV2Api.createCustomer({
      nama_customer: form.value.nama_customer,
      no_hp: form.value.no_hp,
      alamat: form.value.alamat || undefined,
    })
    form.value = { nama_customer: '', no_hp: '', alamat: '' }
    formMessage.value = 'Pelanggan berhasil disimpan.'
    store.invalidatePrefixes([
      'customers:',
      'customer-reviews:',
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

const openReview = (row: BiRow): void => {
  reviewTarget.value = row
  reviewStatus.value = 'disetujui'
  reviewReason.value = ''
  reviewError.value = ''
  reviewFieldErrors.value = {}
}

const submitReview = async (): Promise<void> => {
  if (!reviewTarget.value || reviewBusy.value) return
  if (reviewReason.value.trim().length < 3) {
    reviewError.value = 'Alasan tinjauan wajib diisi (minimal 3 karakter).'
    return
  }

  reviewBusy.value = true
  reviewError.value = ''
  reviewFieldErrors.value = {}

  try {
    await biV2Api.reviewMapping(idOf(reviewTarget.value), {
      status: reviewStatus.value,
      alasan: reviewReason.value.trim(),
      ...(reviewTarget.value.nama_sumber
        ? { nama_sumber: String(reviewTarget.value.nama_sumber) }
        : {}),
      ...(reviewTarget.value.no_hp ? { no_hp: String(reviewTarget.value.no_hp) } : {}),
    })
    reviewTarget.value = null
    store.invalidatePrefixes([
      'customers:',
      'customer-reviews:',
      'dashboard:',
      'kpi:all',
      'report:',
      'drilldown:',
      'audit:',
    ])
    load(true)
  } catch (requestError) {
    reviewError.value = normalizeV2ApiError(requestError).message
    reviewFieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    reviewBusy.value = false
  }
}

onMounted(() => load())
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Pelanggan · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Pelanggan & pemetaan</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Nomor HP yang ambigu masuk tinjauan; tidak ada penggabungan otomatis. Daftar ini tidak
            memakai filter tanggal.
          </p>
        </div>
        <Button variant="outline" size="sm" :disabled="loading" @click="load(true)">
          Muat ulang
        </Button>
      </div>

      <BiPanel v-if="canCreate" title="Tambah pelanggan">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Nama</label>
            <Input v-model="form.nama_customer" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">No. HP</label>
            <Input v-model="form.no_hp" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Alamat</label>
            <Input v-model="form.alamat" />
          </div>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-3">
          <Button :disabled="formBusy || !form.nama_customer || !form.no_hp" @click="createCustomer">
            {{ formBusy ? 'Menyimpan...' : 'Simpan' }}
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

      <div class="flex gap-2">
        <Button
          :variant="tab === 'customers' ? 'default' : 'outline'"
          size="sm"
          @click="tab = 'customers'"
        >
          Pelanggan
        </Button>
        <Button
          :variant="tab === 'reviews' ? 'default' : 'outline'"
          size="sm"
          @click="tab = 'reviews'"
        >
          Tinjauan pemetaan
        </Button>
      </div>

      <BiPanel :title="tab === 'customers' ? 'Daftar pelanggan' : 'Tinjauan pemetaan'" :padded="false">
        <BiStatePanel
          v-if="(tab === 'customers' ? !customers : !reviews) && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />
        <BiDataTable
          v-else
          :rows="(tab === 'customers' ? customers?.items : reviews?.items) ?? []"
          :columns="tab === 'customers' ? customerColumns : reviewColumns"
          :loading="loading"
        >
          <template v-if="tab === 'reviews'" #actions="{ row }">
            <Button v-if="canReview" size="xs" variant="link" @click="openReview(row)">
              Tinjau
            </Button>
            <span v-else class="text-xs text-gray-400">-</span>
          </template>
        </BiDataTable>
      </BiPanel>

      <BiPanel v-if="reviewTarget" title="Tinjau pemetaan">
        <p class="text-sm text-gray-700 dark:text-gray-300">Review #{{ idOf(reviewTarget) }}</p>
        <div class="mt-4 max-w-lg space-y-4">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Status
            </label>
            <Select v-model="reviewStatus">
              <SelectTrigger class="w-full" aria-label="Status tinjauan">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="disetujui">Disetujui</SelectItem>
                <SelectItem value="ditolak">Ditolak</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Alasan
            </label>
            <Input v-model="reviewReason" />
          </div>
          <div class="flex gap-2">
            <Button :disabled="reviewBusy" @click="submitReview">
              {{ reviewBusy ? 'Memproses...' : 'Simpan' }}
            </Button>
            <Button
              variant="ghost"
              :disabled="reviewBusy"
              @click="reviewTarget = null; reviewFieldErrors = {}"
            >
              Batal
            </Button>
          </div>
          <p v-if="reviewError" role="alert" class="text-sm text-red-600 dark:text-red-500">
            {{ reviewError }}
          </p>
          <BiFieldErrors :errors="reviewFieldErrors" />
        </div>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
