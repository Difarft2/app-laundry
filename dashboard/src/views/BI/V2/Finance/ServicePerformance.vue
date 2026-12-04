<script setup lang="ts">
import { onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button } from '@/components/ui/button'
import { biV2Api } from '@/services/bi-v2'
import type { BiRow } from '@/types/bi-v2'

const loading = ref(false)
const error = ref<string | null>(null)
const report = ref<BiRow>({})
const rows = ref<BiRow[]>([])
const period = ref('monthly')

const load = async () => {
  loading.value = true; error.value = null
  try {
    const res = await biV2Api.financeP5ServicePerformance({ period: period.value })
    report.value = { rows: res.items, meta: res.meta }
    rows.value = (res.items as BiRow[]) ?? []
  } catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat performa layanan.' }
  finally { loading.value = false }
}
onMounted(load)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Performa Layanan · BI V2" />
      <BiPanel title="Performa Layanan (A6)" subtitle="Alokasi proporsional berdasarkan detail_pesanan.netto terhadap revenue recognition P2 yang eligible. Laba per layanan belum tersedia.">
        <div class="mb-4 flex flex-wrap items-end gap-3">
          <label class="text-sm">Periode
            <select v-model="period" class="ml-2 rounded border px-2 py-1 dark:bg-gray-900"><option value="daily">Harian</option><option value="weekly">Mingguan</option><option value="monthly">Bulanan</option><option value="yearly">Tahunan</option></select>
          </label>
          <Button size="sm" variant="outline" @click="load">Muat</Button>
        </div>
        <div class="mb-4 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
          Laba/margin per layanan belum ditampilkan. PD-P5-09: adjustment revenue tanpa dasar atribusi deterministik diblokir dan dilaporkan sebagai unallocated_adjustment.
        </div>
        <BiStatePanel v-if="error" :error="error" @retry="load" />
        <div class="mb-4 grid gap-3 md:grid-cols-4 text-sm">
          <div class="rounded border p-3 dark:border-gray-800"><div class="text-gray-500">RR Posted</div><div class="font-semibold">{{ (report.summary as any)?.recognized_revenue_posted }}</div></div>
          <div class="rounded border p-3 dark:border-gray-800"><div class="text-gray-500">Allocated</div><div class="font-semibold">{{ (report.summary as any)?.allocated_to_services }}</div></div>
          <div class="rounded border p-3 dark:border-gray-800"><div class="text-gray-500">Excluded DQ</div><div class="font-semibold">{{ (report.summary as any)?.excluded_data_quality }}</div></div>
          <div class="rounded border p-3 dark:border-gray-800"><div class="text-gray-500">Unallocated Adj (PD-P5-09)</div><div class="font-semibold">{{ (report.summary as any)?.unallocated_adjustment_pd_p5_09 }}</div></div>
        </div>
        <BiDataTable :rows="rows" :loading="loading" :columns="[
          { key:'service_name', label:'Layanan' }, { key:'orders_count', label:'Pesanan' }, { key:'allocated_revenue', label:'Pendapatan Dialokasikan', type:'money' },
          { key:'aov', label:'AOV', type:'money' }, { key:'kg_volume', label:'Volume Kg' }, { key:'cancelled_orders', label:'Batal' }, { key:'void_orders', label:'Void' },
          { key:'previous_allocated_revenue', label:'Prev Rev', type:'money' }, { key:'delta_percent', label:'Delta %', type:'percent' },
        ]" />
        <div class="mt-4">
          <h4 class="mb-2 text-sm font-medium">Data Quality</h4>
          <ul class="list-disc pl-5 text-sm text-gray-600 dark:text-gray-300">
            <li v-for="(a, i) in ((report.data_quality as any)?.alerts || [])" :key="i">{{ a.message }}</li>
          </ul>
        </div>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
