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
const submitForm = reactive({ expense_id: '', reason: '', evidence_ref: '' })
const canRequest = computed(() => auth.hasPermission('bi.finance.expense_approval.request'))
const canDecide = computed(() => auth.hasPermission('bi.finance.expense_approval.decide'))

const load = async () => {
  loading.value = true; error.value = null
  try { const res = await biV2Api.financeP4ExpenseApprovals({}); items.value = (res.items as BiRow[]) ?? [] }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat persetujuan pengeluaran.' }
  finally { loading.value = false }
}
const submit = async () => {
  try { await biV2Api.financeP4SubmitExpenseApproval(submitForm.expense_id, { reason: submitForm.reason, evidence_ref: submitForm.evidence_ref }); submitForm.expense_id=''; submitForm.reason=''; submitForm.evidence_ref=''; await load() }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal mengajukan persetujuan.' }
}
const decide = async (row: BiRow, decision: string) => {
  const reason = window.prompt(`Alasan ${decision}:`, '') ?? ''
  try { await biV2Api.financeP4DecideExpenseApproval(String(row.id_finance_expense_approval), { decision, reason }); await load() }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal menyimpan keputusan.' }
}
onMounted(load)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Persetujuan Pengeluaran · BI V2" />
      <BiPanel title="Persetujuan Pengeluaran (A5)" subtitle="Persetujuan berbeda dari pembayaran. Kas keluar hanya saat pembayaran benar-benar dilakukan. Admin tidak boleh menyetujui pengajuannya sendiri.">
        <BiStatePanel v-if="error" :error="error" @retry="load" />
        <div v-if="canRequest" class="mb-4 grid gap-2 rounded-lg border p-4 md:grid-cols-4 dark:border-gray-800">
          <input v-model="submitForm.expense_id" placeholder="ID Pengeluaran" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="submitForm.evidence_ref" placeholder="Bukti/Referensi" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="submitForm.reason" placeholder="Alasan pengajuan" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <Button size="sm" @click="submit">Ajukan Persetujuan</Button>
        </div>
        <BiDataTable :rows="items" :loading="loading" :columns="[
          { key:'kode_pengeluaran', label:'Kode' }, { key:'kategori', label:'Kategori' }, { key:'amount', label:'Nominal', type:'money' },
          { key:'status', label:'Status', type:'badge' }, { key:'threshold_reason', label:'Pemicu' },
          { key:'requested_by_name', label:'Pengaju' }, { key:'decided_by_name', label:'Pemutus' }, { key:'decision_reason', label:'Alasan Keputusan' },
        ]">
          <template #actions="{ row }">
            <div v-if="canDecide && row.status === 'pending'" class="flex gap-2">
              <button class="text-xs text-green-600 hover:underline" @click="decide(row,'approved')">Setujui</button>
              <button class="text-xs text-amber-600 hover:underline" @click="decide(row,'revision_requested')">Revisi</button>
              <button class="text-xs text-red-600 hover:underline" @click="decide(row,'rejected')">Tolak</button>
            </div>
          </template>
        </BiDataTable>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
