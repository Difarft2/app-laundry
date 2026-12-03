<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button } from '@/components/ui/button'
import { biV2Api } from '@/services/bi-v2'
import { useAuthStore } from '@/stores/auth'
import type { BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const loading = ref(false)
const error = ref<string | null>(null)
const items = ref<BiRow[]>([])
const form = reactive({ cash_account_id: '', scope: 'ad_hoc', period_start: '', period_end: '', actual_balance: 0, reason: '', notes: '', evidence_ref: '' })
const canManage = computed(() => auth.hasPermission('bi.finance.reconciliation.manage'))

const load = async () => {
  loading.value = true; error.value = null
  try { const res = await biV2Api.financeP4Reconciliations({}); items.value = (res.items as BiRow[]) ?? [] }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat rekonsiliasi.' }
  finally { loading.value = false }
}
const create = async () => {
  try {
    const payload: any = { ...form, actual_balance: Number(form.actual_balance) }
    if (!payload.cash_account_id) delete payload.cash_account_id
    await biV2Api.financeP4CreateReconciliation(payload); await load()
  } catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal membuat rekonsiliasi.' }
}
const setStatus = async (row: BiRow, status: string) => {
  const reason = window.prompt('Alasan/catatan status:', '') ?? ''
  try { await biV2Api.financeP4UpdateReconciliationStatus(String(row.id_finance_reconciliation), { status, reason }); await load() }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memperbarui status.' }
}
onMounted(load)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Rekonsiliasi · BI V2" />
      <BiPanel title="Rekonsiliasi Kas/Bank/E-wallet (A4)" subtitle="Sistem tidak melakukan penyesuaian saldo otomatis saat ada selisih. Koreksi harus lewat tindakan sah tercatat.">
        <BiStatePanel v-if="error" :error="error" @retry="load" />
        <div v-if="canManage" class="mb-4 grid gap-2 rounded-lg border p-4 md:grid-cols-4 dark:border-gray-800">
          <input v-model="form.cash_account_id" placeholder="ID Akun Kas (kosong=keseluruhan)" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <select v-model="form.scope" class="rounded border px-2 py-1 dark:bg-gray-900">
            <option value="cash_daily">Tunai Harian</option><option value="bank_weekly">Bank Mingguan</option><option value="ewallet_weekly">E-wallet Mingguan</option><option value="overall_monthly">Keseluruhan Bulanan</option><option value="ad_hoc">Ad Hoc</option>
          </select>
          <input v-model="form.period_start" type="date" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="form.period_end" type="date" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model.number="form.actual_balance" type="number" placeholder="Saldo Aktual" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="form.evidence_ref" placeholder="Bukti/Referensi" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="form.reason" placeholder="Alasan" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <Button size="sm" @click="create">Buat Rekonsiliasi</Button>
        </div>
        <BiDataTable :rows="items" :loading="loading" :columns="[
          { key:'period_end', label:'Periode Akhir', type:'date' }, { key:'scope', label:'Scope', type:'badge' },
          { key:'cash_account_name', label:'Akun' }, { key:'system_balance', label:'Saldo Sistem', type:'money' },
          { key:'actual_balance', label:'Saldo Aktual', type:'money' }, { key:'difference_amount', label:'Selisih', type:'money' },
          { key:'status', label:'Status', type:'badge' }, { key:'evidence_ref', label:'Bukti' },
        ]">
          <template #actions="{ row }">
            <div v-if="canManage" class="flex gap-2">
              <button class="text-xs text-blue-600 hover:underline" @click="setStatus(row,'investigated')">Investigasi</button>
              <button class="text-xs text-green-600 hover:underline" @click="setStatus(row,'resolved')">Selesaikan</button>
            </div>
          </template>
        </BiDataTable>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
