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
const periodMonth = ref(new Date().toISOString().slice(0, 7))
const form = reactive({ period_month: periodMonth.value, category_name: '', amount: 0, warning_threshold_percent: 80, notes: '', reason: '' })
const canManage = computed(() => auth.hasPermission('bi.finance.budget.manage'))

const load = async () => {
  loading.value = true; error.value = null
  try { const res = await biV2Api.financeP4Budgets({ period_month: periodMonth.value }); items.value = (res.items as BiRow[]) ?? [] }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat anggaran.' }
  finally { loading.value = false }
}
const save = async () => {
  try { form.period_month = periodMonth.value; await biV2Api.financeP4UpsertBudget({ ...form }); await load() }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal menyimpan anggaran.' }
}
onMounted(load)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Anggaran · BI V2" />
      <BiPanel title="Anggaran Bulanan (A1)" subtitle="Anggaran tidak memblokir transaksi. Aktual dihitung otomatis dari pengeluaran valid.">
        <div class="mb-4 flex flex-wrap items-end gap-3">
          <label class="text-sm">Periode <input v-model="periodMonth" type="month" class="ml-2 rounded border px-2 py-1 dark:bg-gray-900" @change="load" /></label>
          <Button size="sm" variant="outline" @click="load">Muat</Button>
        </div>
        <BiStatePanel v-if="error" :error="error" @retry="load" />
        <div v-if="canManage" class="mb-4 grid gap-2 rounded-lg border p-4 md:grid-cols-6 dark:border-gray-800">
          <input v-model="form.category_name" placeholder="Kategori" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model.number="form.amount" type="number" placeholder="Anggaran" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model.number="form.warning_threshold_percent" type="number" placeholder="Ambang %" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="form.notes" placeholder="Catatan" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="form.reason" placeholder="Alasan perubahan" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <Button size="sm" @click="save">Simpan</Button>
        </div>
        <BiDataTable :rows="items" :loading="loading" :columns="[
          { key:'period_month', label:'Periode' }, { key:'category_name', label:'Kategori' },
          { key:'amount', label:'Anggaran', type:'money' }, { key:'actual', label:'Aktual', type:'money' },
          { key:'remaining', label:'Sisa', type:'money' }, { key:'usage_percent', label:'Penggunaan %', type:'percent' },
          { key:'alert', label:'Peringatan', type:'badge' }, { key:'updated_by_name', label:'Diubah Oleh' },
        ]" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
