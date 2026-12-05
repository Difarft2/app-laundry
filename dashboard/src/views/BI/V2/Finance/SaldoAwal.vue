<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { biV2Api } from '@/services/bi-v2'
import { useAuthStore } from '@/stores/auth'
import { formatCurrency } from '@/utils/format'

interface SaldoRow {
  id_opening_balance?: number
  account_name?: string
  cash_account_id?: number
  amount?: number
  effective_date?: string
  status?: string
  reason?: string | null
}

interface CashAccountRow {
  id_cash_account?: number
  nama_akun?: string
  tipe_akun?: string
  is_active?: boolean
}

const auth = useAuthStore()
const saldos = ref<SaldoRow[]>([])
const accounts = ref<CashAccountRow[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)
const submitError = ref<string | null>(null)
const submitSuccess = ref<string | null>(null)
const submitting = ref(false)

const selectedAccountId = ref<number | ''>('')
const amount = ref<number>(0)
const effectiveDate = ref<string>(new Date().toISOString().slice(0, 10))
const reason = ref('')

const canCreate = computed(() => auth.hasPermission('bi.finance.opening_balance.create'))
const canCorrect = computed(() => auth.hasPermission('bi.finance.opening_balance.correct'))

const activeByAccount = computed(() => {
  const map = new Map<number, SaldoRow>()
  for (const s of saldos.value) {
    if (s.status === 'active' && typeof s.cash_account_id === 'number') map.set(s.cash_account_id, s)
  }
  return map
})

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null
  try {
    const [saldoRes, accountRes] = await Promise.all([
      biV2Api.saldoAwalList() as Promise<{ items?: SaldoRow[] }>,
      biV2Api.cashAccounts(),
    ])
    saldos.value = (saldoRes as { items?: SaldoRow[] }).items ?? []
    accounts.value = ((accountRes as { items?: CashAccountRow[] }).items ?? []) as CashAccountRow[]
  } catch {
    loadError.value = 'Gagal memuat data saldo awal/akun kas.'
  } finally {
    loading.value = false
  }
}

const resetForm = () => {
  amount.value = 0
  effectiveDate.value = new Date().toISOString().slice(0, 10)
  reason.value = ''
}

const recordOpeningBalance = async (): Promise<void> => {
  if (!selectedAccountId.value) {
    submitError.value = 'Pilih akun kas terlebih dahulu.'
    return
  }
  submitError.value = null
  submitSuccess.value = null
  submitting.value = true
  try {
    const existing = activeByAccount.value.get(Number(selectedAccountId.value))
    if (existing?.id_opening_balance && canCorrect.value) {
      await biV2Api.correctOpeningBalance(existing.id_opening_balance, {
        amount: amount.value,
        effective_date: effectiveDate.value,
        reason: reason.value || 'Koreksi saldo awal',
      })
      submitSuccess.value = 'Saldo awal berhasil dikoreksi.'
    } else {
      await biV2Api.createOpeningBalance(Number(selectedAccountId.value), {
        amount: amount.value,
        effective_date: effectiveDate.value,
        reason: reason.value || null,
      })
      submitSuccess.value = 'Saldo awal berhasil dicatat.'
    }
    resetForm()
    await load()
  } catch (e: unknown) {
    const msg = (e as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } })?.response?.data
    const firstError = msg?.errors ? Object.values(msg.errors).flat()[0] : null
    submitError.value = firstError || msg?.message || 'Gagal menyimpan saldo awal.'
  } finally {
    submitting.value = false
  }
}

const startCorrection = (row: SaldoRow) => {
  if (row.cash_account_id) selectedAccountId.value = row.cash_account_id
  amount.value = Number(row.amount ?? 0)
  effectiveDate.value = row.effective_date ?? new Date().toISOString().slice(0, 10)
  reason.value = ''
  submitError.value = null
  submitSuccess.value = null
}

onMounted(() => { void load() })
</script>

<template>
  <AdminLayout>
  <div class="pace-space px-4 py-6">
    <PageBreadcrumb
      pageTitle="Saldo Awal"
      :items="[{ label: 'Keuangan', to: '/keuangan/dashboard' }, { label: 'Saldo Awal' }]"
    />

    <div v-if="loading" class="p-6 text-center text-gray-500">Memuat data saldo awal...</div>
    <div v-else-if="loadError" class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ loadError }}</div>

    <template v-else>
      <div class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
        <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Status Saldo Awal per Akun Kas</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saldo awal dicatat per akun kas. Tanggal efektif adalah cutover saldo awal. Koreksi saldo awal membutuhkan alasan dan tercatat di audit trail.</p>

        <div v-if="accounts.length === 0" class="mt-4 text-sm text-gray-500">Belum ada akun kas. Buat/kelola akun kas terlebih dahulu.</div>
        <div v-else class="mt-4 overflow-x-auto">
          <table class="w-full collapse">
            <thead>
              <tr class="border-b border-gray-200">
                <th class="p-3 text-left text-sm font-medium text-gray-500">Akun</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Status</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Saldo Awal</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Tanggal Efektif (Cutover)</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="account in accounts" :key="account.id_cash_account" class="border-b">
                <td class="p-3">{{ account.nama_akun ?? '—' }}</td>
                <td class="p-3">
                  <Badge :color="activeByAccount.get(Number(account.id_cash_account)) ? 'success' : 'warning'">
                    {{ activeByAccount.get(Number(account.id_cash_account)) ? 'Sudah dicatat' : 'Belum ada saldo awal' }}
                  </Badge>
                </td>
                <td class="p-3">{{ formatCurrency(activeByAccount.get(Number(account.id_cash_account))?.amount ?? 0) }}</td>
                <td class="p-3">{{ activeByAccount.get(Number(account.id_cash_account))?.effective_date ?? '—' }}</td>
                <td class="p-3">
                  <Button v-if="canCorrect && activeByAccount.get(Number(account.id_cash_account))" size="sm" variant="outline" @click="startCorrection(activeByAccount.get(Number(account.id_cash_account))!)">Koreksi</Button>
                  <Button v-else-if="canCreate && !activeByAccount.get(Number(account.id_cash_account))" size="sm" variant="outline" @click="selectedAccountId = Number(account.id_cash_account); submitError=null; submitSuccess=null">Catat</Button>
                  <span v-else class="text-sm text-gray-400">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-if="canCreate || canCorrect" class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
        <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ selectedAccountId && activeByAccount.get(Number(selectedAccountId)) ? 'Koreksi Saldo Awal' : 'Catat Saldo Awal' }}</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pencatatan saldo awal hanya sekali per akun (jika sudah ada, gunakan koreksi). Nominal tidak boleh negatif.</p>

        <div v-if="submitError" class="mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ submitError }}</div>
        <div v-if="submitSuccess" class="mt-3 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">{{ submitSuccess }}</div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
          <label class="text-sm">
            <span class="mb-1 block text-gray-600">Akun Kas</span>
            <select v-model="selectedAccountId" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900">
              <option value="">Pilih akun kas</option>
              <option v-for="a in accounts" :key="a.id_cash_account" :value="a.id_cash_account">{{ a.nama_akun }}</option>
            </select>
          </label>
          <label class="text-sm">
            <span class="mb-1 block text-gray-600">Nominal Saldo Awal</span>
            <input v-model.number="amount" type="number" min="0" step="0.01" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900" />
          </label>
          <label class="text-sm">
            <span class="mb-1 block text-gray-600">Tanggal Efektif (Cutover)</span>
            <input v-model="effectiveDate" type="date" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900" />
          </label>
          <label class="text-sm">
            <span class="mb-1 block text-gray-600">Alasan (wajib untuk koreksi)</span>
            <input v-model="reason" type="text" maxlength="500" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900" placeholder="Contoh: saldo awal aktual dari kas fisik" />
          </label>
        </div>
        <div class="mt-4 flex gap-2">
          <Button :disabled="submitting || !selectedAccountId" @click="recordOpeningBalance">
            {{ submitting ? 'Menyimpan...' : (selectedAccountId && activeByAccount.get(Number(selectedAccountId)) ? 'Simpan Koreksi' : 'Catat Saldo Awal') }}
          </Button>
          <Button variant="outline" :disabled="submitting" @click="resetForm">Reset</Button>
        </div>
      </div>

      <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
        <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Riwayat Saldo Awal</h2>
        <div v-if="saldos.length === 0" class="mt-3 text-sm text-gray-500">Belum ada data saldo awal. Catat saldo awal per akun kas di atas (jika Anda memiliki izin).</div>
        <div v-else class="mt-4 overflow-x-auto">
          <table class="w-full collapse">
            <thead>
              <tr class="border-b border-gray-200">
                <th class="p-3 text-left text-sm font-medium text-gray-500">#</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Akun</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Saldo Awal</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Tanggal Efektif</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Status</th>
                <th class="p-3 text-left text-sm font-medium text-gray-500">Alasan</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(saldo, index) in saldos" :key="saldo.id_opening_balance ?? index" class="border-b">
                <td class="p-3">{{ index + 1 }}</td>
                <td class="p-3">{{ saldo.account_name ?? '—' }}</td>
                <td class="p-3">{{ formatCurrency(saldo.amount ?? 0) }}</td>
                <td class="p-3">{{ saldo.effective_date ?? '—' }}</td>
                <td class="p-3">
                  <Badge :color="saldo.status === 'active' ? 'success' : saldo.status === 'corrected' ? 'info' : 'error'">
                    {{ saldo.status ?? '—' }}
                  </Badge>
                </td>
                <td class="p-3 text-sm text-gray-500">{{ saldo.reason ?? '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <div class="mt-6">
      <RouterLink to="/keuangan/akun-kas" class="link-underline">Kelola akun kas</RouterLink>
    </div>
  </div>
  </AdminLayout>
</template>
