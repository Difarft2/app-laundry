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
const form = reactive({ period_month: periodMonth.value, target_pendapatan_jasa: 0, target_pendapatan_bersih: 0, target_laba_bersih: 0, notes: '', reason: '' })
const canManage = computed(() => auth.hasPermission('bi.finance.target.manage'))

const load = async () => {
  loading.value = true; error.value = null
  try { const res = await biV2Api.financeP4Targets({ period_month: periodMonth.value }); items.value = (res.items as BiRow[]) ?? [] }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat target.' }
  finally { loading.value = false }
}
const save = async () => {
  try { form.period_month = periodMonth.value; await biV2Api.financeP4UpsertTarget({ ...form }); await load() }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal menyimpan target.' }
}
onMounted(load)
const rows = computed(() => items.value.flatMap((t: any) => (t.targets || []).map((r: any) => ({ period_month: t.period_month, ...r, updated_by_name: t.updated_by_name }))))
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Target Keuangan · BI V2" />
      <BiPanel title="Target Bulanan (A2)" subtitle="Target tidak mengubah harga/transaksi/anggaran. Aktual dihitung otomatis dari domain finansial P2.">
        <div class="mb-4 flex flex-wrap items-end gap-3">
          <label class="text-sm">Periode <input v-model="periodMonth" type="month" class="ml-2 rounded border px-2 py-1 dark:bg-gray-900" @change="load" /></label>
          <Button size="sm" variant="outline" @click="load">Muat</Button>
        </div>
        <BiStatePanel v-if="error" :error="error" @retry="load" />
        <div v-if="canManage" class="mb-4 grid gap-2 rounded-lg border p-4 md:grid-cols-6 dark:border-gray-800">
          <input v-model.number="form.target_pendapatan_jasa" type="number" placeholder="Target Pendapatan Jasa" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model.number="form.target_pendapatan_bersih" type="number" placeholder="Target Pendapatan Bersih" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model.number="form.target_laba_bersih" type="number" placeholder="Target Laba Bersih" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="form.notes" placeholder="Catatan" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="form.reason" placeholder="Alasan perubahan" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <Button size="sm" @click="save">Simpan</Button>
        </div>
        <BiDataTable :rows="rows" :loading="loading" :columns="[
          { key:'period_month', label:'Periode' }, { key:'label', label:'Metrik' },
          { key:'target', label:'Target', type:'money' }, { key:'actual', label:'Aktual', type:'money' },
          { key:'remaining', label:'Sisa', type:'money' }, { key:'achievement_percent', label:'Capaian %', type:'percent' },
          { key:'updated_by_name', label:'Diubah Oleh' },
        ]" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
