<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiFieldErrors from '@/components/main/bi/v2/BiFieldErrors.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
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
import { biV2Api, type BiExpenseHistory } from '@/services/bi-v2'
import { fieldErrorsOf, normalizeV2ApiError, type V2ApiFieldErrors } from '@/services/http-v2'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import type { BiColumn, BiPaged, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const store = useBiV2Store()

const page = ref(1)
const columns: BiColumn[] = [
  { key: 'kode_pengeluaran', label: 'Kode' },
  { key: 'deskripsi', label: 'Deskripsi' },
  { key: 'kategori', label: 'Kategori' },
  { key: 'jumlah', label: 'Jumlah', type: 'money' },
  { key: 'status_pengeluaran', label: 'Status', type: 'badge' },
  { key: 'is_automatic', label: 'Otomatis', type: 'badge' },
  { key: 'biaya_benar_dikeluarkan', label: 'Biaya benar dikeluarkan', type: 'badge' },
  { key: 'tidak_dapat_dikembalikan', label: 'Tidak dapat dikembalikan', type: 'badge' },
  { key: 'tanggal', label: 'Tanggal', type: 'date' },
]

/** Endpoint pengeluaran menerima from/to (Y-m-d), bukan period. */
const listParams = computed(() => {
  const params = { ...store.queryParams }
  delete params.period
  delete params.from
  delete params.to

  const range = store.customRange
  if (range) {
    params.from = range.from
    params.to = range.to
  }

  return params
})

const cacheKey = computed(
  () => `expenses:v2:${page.value}:${JSON.stringify(listParams.value)}`,
)
const result = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(cacheKey.value) ?? null,
)
const categories = computed<BiRow[]>(() => store.valueFor<BiRow[]>('expense-categories') ?? [])
const loading = computed(() => store.isLoading(cacheKey.value))
const error = computed(() => store.errorFor(cacheKey.value))
const totalPages = computed(() => Math.max(1, result.value?.meta.last_page ?? 1))

const canCreate = computed(() => auth.hasPermission('bi.expenses.create'))
const canManage = computed(() => auth.hasPermission('bi.expenses.manage'))
const canManageCategories = computed(() => auth.hasPermission('bi.expense-categories.manage'))
/** Koreksi status mengikuti ownerOnly() di ExpenseService backend. */
const canCorrect = computed(() => canManage.value && auth.hasRole('owner'))

const form = ref({ kategori_id: '', deskripsi: '', jumlah: '', tanggal: '', bukti_biaya: '' })
const formBusy = ref(false)
const formMessage = ref('')
const formError = ref('')
const formFieldErrors = ref<V2ApiFieldErrors>({})

const categoryForm = ref({ kode_kategori: '', nama_kategori: '' })
const categoryBusy = ref(false)
const categoryMessage = ref('')
const categoryFieldErrors = ref<V2ApiFieldErrors>({})

const historyId = ref('')
const historyKey = computed(() => `expense:history:${historyId.value}`)
const history = computed<BiExpenseHistory | null>(
  () => store.valueFor<BiExpenseHistory>(historyKey.value) ?? null,
)
const historyLoading = computed(() => store.isLoading(historyKey.value))

const actionId = ref('')
const action = ref<'berlaku' | 'dibatalkan' | 'void' | null>(null)
const proof = ref('')
const reason = ref('')
const actionBusy = ref(false)
const actionError = ref('')
const actionFieldErrors = ref<V2ApiFieldErrors>({})

const correctionId = ref('')
const correctionForm = ref({
  status: 'berlaku',
  biaya_benar_dikeluarkan: '1',
  tidak_dapat_dikembalikan: '1',
  bukti_biaya: '',
  reason: '',
})
const correctionBusy = ref(false)
const correctionError = ref('')
const correctionFieldErrors = ref<V2ApiFieldErrors>({})

const idOf = (row: BiRow): string => String(row.id_pengeluaran ?? row.id ?? '')

const load = (force = false): void => {
  void store.loadCollection(
    cacheKey.value,
    () => biV2Api.expenses({ ...listParams.value, page: page.value }),
    force,
  )
  void store.loadCollection('expense-categories', () => biV2Api.expenseCategories(), force)
}

const createExpense = async (): Promise<void> => {
  formBusy.value = true
  formMessage.value = ''
  formError.value = ''
  formFieldErrors.value = {}

  try {
    await biV2Api.createExpense({
      kategori_id: Number(form.value.kategori_id),
      deskripsi: form.value.deskripsi || undefined,
      jumlah: Number(form.value.jumlah),
      tanggal: form.value.tanggal,
      bukti_biaya: form.value.bukti_biaya || undefined,
    })
    form.value = { kategori_id: '', deskripsi: '', jumlah: '', tanggal: '', bukti_biaya: '' }
    formMessage.value = 'Pengeluaran berhasil dicatat.'
    store.invalidatePrefixes([
      'expenses:',
      'expense:history:',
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

const createCategory = async (): Promise<void> => {
  if (!categoryForm.value.kode_kategori.trim() || !categoryForm.value.nama_kategori.trim()) return
  categoryBusy.value = true
  categoryMessage.value = ''
  categoryFieldErrors.value = {}

  try {
    await biV2Api.createExpenseCategory({
      kode_kategori: categoryForm.value.kode_kategori.trim(),
      nama_kategori: categoryForm.value.nama_kategori.trim(),
    })
    categoryForm.value = { kode_kategori: '', nama_kategori: '' }
    categoryMessage.value = 'Kategori ditambahkan.'
    void store.loadCollection('expense-categories', () => biV2Api.expenseCategories(), true)
  } catch (requestError) {
    categoryMessage.value = normalizeV2ApiError(requestError).message
    categoryFieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    categoryBusy.value = false
  }
}

const openHistory = (id: string): void => {
  historyId.value = id
  void store.loadCollection(historyKey.value, () => biV2Api.expenseHistory(id), true)
}

const openAction = (id: string, next: 'berlaku' | 'dibatalkan' | 'void'): void => {
  actionId.value = id
  action.value = next
  proof.value = ''
  reason.value = ''
  actionError.value = ''
  actionFieldErrors.value = {}
}

const submitAction = async (): Promise<void> => {
  if (!actionId.value || !action.value || actionBusy.value) return
  const currentId = actionId.value

  if (action.value === 'berlaku' && !proof.value.trim()) {
    actionError.value = 'Bukti biaya wajib diisi.'
    return
  }
  if (action.value === 'dibatalkan' && !reason.value.trim()) {
    actionError.value = 'Alasan pembatalan wajib diisi.'
    return
  }
  if (action.value === 'void' && !reason.value.trim()) {
    actionError.value = 'Alasan void wajib diisi.'
    return
  }

  actionBusy.value = true
  actionError.value = ''
  actionFieldErrors.value = {}

  try {
    if (action.value === 'void') {
      await biV2Api.voidExpense(currentId, { alasan: reason.value.trim() })
    } else {
      await biV2Api.changeExpenseStatus(currentId, {
        status: action.value,
        bukti_biaya: proof.value || undefined,
        alasan: reason.value || undefined,
      })
    }
    action.value = null
    actionId.value = ''
    store.invalidatePrefixes([
      'expenses:',
      'expense:history:',
      'dashboard:',
      'kpi:all',
      'report:',
      'drilldown:',
      'audit:',
    ])
    load(true)
    if (historyId.value === currentId) {
      void store.loadCollection(historyKey.value, () => biV2Api.expenseHistory(currentId), true)
    }
  } catch (requestError) {
    actionError.value = normalizeV2ApiError(requestError).message
    actionFieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    actionBusy.value = false
  }
}

const openCorrection = (id: string): void => {
  correctionId.value = id
  correctionForm.value = {
    status: 'berlaku',
    biaya_benar_dikeluarkan: '1',
    tidak_dapat_dikembalikan: '1',
    bukti_biaya: '',
    reason: '',
  }
  correctionError.value = ''
  correctionFieldErrors.value = {}
}

const closeCorrection = (): void => {
  correctionId.value = ''
  correctionError.value = ''
  correctionFieldErrors.value = {}
}

const submitCorrection = async (): Promise<void> => {
  if (!correctionId.value || correctionBusy.value) return
  const currentId = correctionId.value
  const form = correctionForm.value

  if (!form.bukti_biaya.trim() || !form.reason.trim()) {
    correctionError.value = 'Bukti biaya dan alasan koreksi wajib diisi.'
    return
  }

  correctionBusy.value = true
  correctionError.value = ''
  correctionFieldErrors.value = {}

  try {
    await biV2Api.correctExpense(currentId, {
      status: form.status,
      biaya_benar_dikeluarkan: form.biaya_benar_dikeluarkan === '1',
      tidak_dapat_dikembalikan: form.tidak_dapat_dikembalikan === '1',
      bukti_biaya: form.bukti_biaya.trim(),
      reason: form.reason.trim(),
    })

    closeCorrection()
    store.invalidatePrefixes([
      'expenses:',
      'expense:history:',
      'dashboard:',
      'kpi:all',
      'report:',
      'drilldown:',
      'audit:',
    ])
    load(true)
    if (historyId.value === currentId) {
      void store.loadCollection(historyKey.value, () => biV2Api.expenseHistory(currentId), true)
    }
  } catch (requestError) {
    correctionError.value = normalizeV2ApiError(requestError).message
    correctionFieldErrors.value = fieldErrorsOf(requestError)
  } finally {
    correctionBusy.value = false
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
      <PageBreadcrumb page-title="Pengeluaran · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Pengeluaran BI V2</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Hanya pengeluaran berlaku yang masuk perhitungan net income.
          </p>
        </div>
        <BiPeriodFilter :busy="loading" @refresh="load(true)" />
      </div>

      <BiPanel v-if="canCreate" title="Catat pengeluaran">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Kategori</label>
            <Select v-model="form.kategori_id">
              <SelectTrigger class="w-full" aria-label="Kategori pengeluaran">
                <SelectValue placeholder="Pilih kategori" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="category in categories"
                  :key="String(category.id_kategori)"
                  :value="String(category.id_kategori)"
                >
                  {{ String(category.nama_kategori ?? '-') }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Jumlah</label>
            <Input v-model="form.jumlah" type="number" min="0" step="0.01" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal</label>
            <Input v-model="form.tanggal" type="date" />
          </div>
          <div class="sm:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Deskripsi</label>
            <Input v-model="form.deskripsi" placeholder="Deskripsi pengeluaran" />
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Bukti biaya</label>
            <Input v-model="form.bukti_biaya" placeholder="Nomor referensi / bukti" />
          </div>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-3">
          <Button
            :disabled="formBusy || !form.kategori_id || !form.jumlah || !form.tanggal"
            @click="createExpense"
          >
            {{ formBusy ? 'Menyimpan...' : 'Simpan pengeluaran' }}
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

      <BiPanel v-if="canManageCategories" title="Kategori pengeluaran">
        <form class="flex flex-wrap gap-2" @submit.prevent="createCategory">
          <Input
            v-model="categoryForm.kode_kategori"
            placeholder="Kode kategori"
            class="w-full sm:w-48"
          />
          <Input
            v-model="categoryForm.nama_kategori"
            placeholder="Nama kategori baru"
            class="w-full sm:w-64"
          />
          <Button type="submit" :disabled="categoryBusy">Tambah</Button>
        </form>
        <p v-if="categoryMessage" class="mt-3 text-sm text-gray-500 dark:text-gray-400">
          {{ categoryMessage }}
        </p>
        <BiFieldErrors :errors="categoryFieldErrors" />
        <div class="mt-3 flex flex-wrap gap-2">
          <span
            v-for="category in categories"
            :key="String(category.id_kategori ?? category.kode_kategori)"
            class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700 dark:bg-white/5 dark:text-gray-300"
          >
            {{ String(category.nama_kategori ?? category.nama ?? '-') }}
          </span>
        </div>
      </BiPanel>

      <BiPanel title="Daftar pengeluaran" :padded="false">
        <BiStatePanel
          v-if="!result && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />
        <BiDataTable v-else :rows="result?.items ?? []" :columns="columns" :loading="loading">
          <template #actions="{ row }">
            <div class="flex flex-wrap gap-1">
              <Button size="xs" variant="link" @click="openHistory(idOf(row))">Riwayat</Button>
              <template v-if="canManage">
                <Button size="xs" variant="link" @click="openAction(idOf(row), 'berlaku')">
                  Berlaku
                </Button>
                <Button size="xs" variant="link" @click="openAction(idOf(row), 'dibatalkan')">
                  Batalkan
                </Button>
                <Button size="xs" variant="link" @click="openAction(idOf(row), 'void')">Void</Button>
                <Button
                  v-if="canCorrect"
                  size="xs"
                  variant="link"
                  @click="openCorrection(idOf(row))"
                >
                  Koreksi
                </Button>
              </template>
            </div>
          </template>
        </BiDataTable>
        <div
          class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-4 lg:px-6 dark:border-gray-800"
        >
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ result?.meta.total ?? 0 }} pengeluaran · halaman {{ page }} dari {{ totalPages }}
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

      <BiPanel v-if="historyId" title="Riwayat status pengeluaran" :padded="false">
        <BiDataTable
          :rows="history?.status_histories ?? []"
          :loading="historyLoading"
          empty-text="Belum ada perubahan status."
        />
      </BiPanel>

      <BiPanel v-if="historyId" title="Audit trail pengeluaran" :padded="false">
        <BiDataTable
          :rows="history?.audit_trails ?? []"
          :loading="historyLoading"
          empty-text="Belum ada audit trail."
        />
      </BiPanel>

      <BiPanel v-if="action" :title="`Ubah status: ${action}`">
        <p class="text-sm text-gray-700 dark:text-gray-300">Pengeluaran #{{ actionId }}</p>
        <div class="mt-4 max-w-lg space-y-4">
          <div v-if="action !== 'berlaku'">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              {{ action === 'void' ? 'Alasan void' : 'Alasan pembatalan' }}
            </label>
            <Input v-model="reason" />
          </div>
          <div v-if="action === 'berlaku'">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Bukti biaya
            </label>
            <Input v-model="proof" placeholder="Wajib saat menandai biaya benar terjadi" />
          </div>
          <div class="flex gap-2">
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
          <p v-if="actionError" role="alert" class="text-sm text-red-600 dark:text-red-500">
            {{ actionError }}
          </p>
          <BiFieldErrors :errors="actionFieldErrors" />
        </div>
      </BiPanel>

      <BiPanel
        v-if="correctionId"
        title="Koreksi pengeluaran"
        subtitle="Hanya Owner; bukti dan alasan dicatat pada audit trail."
      >
        <p class="text-sm text-gray-700 dark:text-gray-300">Pengeluaran #{{ correctionId }}</p>
        <div class="mt-4 grid max-w-2xl gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Status
            </label>
            <Select v-model="correctionForm.status">
              <SelectTrigger class="w-full" aria-label="Status koreksi">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="berlaku">Berlaku</SelectItem>
                <SelectItem value="dibatalkan">Dibatalkan</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Biaya benar dikeluarkan
            </label>
            <Select v-model="correctionForm.biaya_benar_dikeluarkan">
              <SelectTrigger class="w-full" aria-label="Biaya benar dikeluarkan">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="1">Ya</SelectItem>
                <SelectItem value="0">Tidak</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Tidak dapat dikembalikan
            </label>
            <Select v-model="correctionForm.tidak_dapat_dikembalikan">
              <SelectTrigger class="w-full" aria-label="Tidak dapat dikembalikan">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="1">Ya</SelectItem>
                <SelectItem value="0">Tidak</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Bukti biaya
            </label>
            <Input v-model="correctionForm.bukti_biaya" placeholder="Wajib" />
          </div>
          <div class="sm:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
              Alasan koreksi
            </label>
            <Input v-model="correctionForm.reason" placeholder="Wajib" />
          </div>
        </div>
        <div class="mt-5 flex gap-2">
          <Button :disabled="correctionBusy" @click="submitCorrection">
            {{ correctionBusy ? 'Memproses...' : 'Simpan koreksi' }}
          </Button>
          <Button variant="ghost" :disabled="correctionBusy" @click="closeCorrection">
            Batal
          </Button>
        </div>
        <p v-if="correctionError" role="alert" class="mt-3 text-sm text-red-600 dark:text-red-500">
          {{ correctionError }}
        </p>
        <BiFieldErrors :errors="correctionFieldErrors" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
