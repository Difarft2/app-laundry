<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiMetricGrid from '@/components/main/bi/v2/BiMetricGrid.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button } from '@/components/ui/button'
import { biV2Api } from '@/services/bi-v2'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import type { BiMetric, BiRow } from '@/types/bi-v2'

const store = useBiV2Store()
const auth = useAuthStore()
const selected = ref('finance-dashboard')
const exporting = ref('')
const activeTab = ref<'reports' | 'service-performance' | 'summaries'>('reports')

const listKey = computed(() => `finance-p3:reports:${JSON.stringify(store.queryParams)}`)
const detailKey = computed(() => `finance-p3:report:${selected.value}:${JSON.stringify(store.queryParams)}`)
const drillKey = computed(() => `finance-p3:drilldown:${selected.value}:${JSON.stringify(store.queryParams)}`)

// A6 Service Performance integration
const a6Key = computed(() => `finance-p5:service-performance:${store.queryParams.period ?? 'monthly'}`)
const a6Payload = computed(() => store.valueFor<BiRow>(a6Key.value))
const a6Loading = computed(() => store.isLoading(a6Key.value))
const a6Rows = computed<BiRow[]>(() => (a6Payload.value?.rows as BiRow[]) ?? [])
const a6Summary = computed<any>(() => a6Payload.value?.summary ?? {})

// A7 Periodic Summaries integration
const a7Key = computed(() => `finance-p5:summaries:${JSON.stringify(store.queryParams)}`)
const a7Items = computed<BiRow[]>(() => (store.valueFor<BiRow>(a7Key.value)?.items as BiRow[]) ?? [])
const a7Loading = computed(() => store.isLoading(a7Key.value))

const loadList = (force = false) => { void store.run(listKey.value, () => biV2Api.financeP3Reports(store.queryParams), force) }
const loadDetail = (force = false) => { void store.run(detailKey.value, () => biV2Api.financeP3Report(selected.value, store.queryParams), force) }
const loadDrill = (force = false) => { void store.run(drillKey.value, () => biV2Api.financeP3ReportDrilldown(selected.value, store.queryParams), force) }
const loadAll = (force = false) => { loadList(force); loadDetail(force); loadDrill(force) }

// Load A6 and A7
const loadA6 = (force = false) => {
  void store.run(a6Key.value, () => biV2Api.financeP5ServicePerformance({ period: store.queryParams.period ?? 'monthly' }), force)
}
const loadA7 = (force = false) => {
  void store.run(a7Key.value, () => biV2Api.financeP5Summaries({ current_only: false, limit: 20 }), force)
}

onMounted(() => {
  loadAll()
  loadA6()
  loadA7()
})
watch(() => JSON.stringify(store.queryParams), () => loadAll())
watch(selected, () => { loadDetail(true); loadDrill(true) })
watch(activeTab, () => { if (activeTab.value === 'service-performance') loadA6(); if (activeTab.value === 'summaries') loadA7() })

const listPayload = computed(() => store.valueFor<BiRow>(listKey.value))
const detailPayload = computed(() => store.valueFor<BiRow>(detailKey.value))
const drillPayload = computed(() => store.valueFor<BiRow>(drillKey.value))
const loading = computed(() => store.isLoading(detailKey.value) || store.isLoading(listKey.value))
const error = computed(() => store.errorFor(detailKey.value) || store.errorFor(listKey.value))

const reports = computed<BiRow[]>(() => (listPayload.value?.reports as BiRow[]) ?? [])
const reportPayload = computed<any>(() => detailPayload.value?.report ?? detailPayload.value ?? {})
const metrics = computed<BiMetric[]>(() => (reportPayload.value?.metrics as BiMetric[]) ?? [])
const details = computed<BiRow[]>(() => (reportPayload.value?.details as BiRow[]) ?? (reportPayload.value?.mutations as BiRow[]) ?? (reportPayload.value?.accounts as BiRow[]) ?? [])
const drillRows = computed<BiRow[]>(() => (drillPayload.value?.details as BiRow[]) ?? [])
const alerts = computed<BiRow[]>(() => (reportPayload.value?.alerts as BiRow[]) ?? (listPayload.value?.alerts as BiRow[]) ?? [])
const canExport = computed(() => auth.hasPermission('bi.export'))
const canManageSummaries = computed(() => auth.hasPermission('bi.finance.summaries.manage'))

const doExport = async (format: 'pdf' | 'xlsx') => {
  exporting.value = format
  try {
    await biV2Api.exportFinanceP3Report(selected.value, format, store.queryParams)
  } finally {
    exporting.value = ''
  }
}
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Laporan · BI V2" />
      <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Laporan Keuangan</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Rekap laporan keuangan, drilldown sumber data, dan ekspor (permission bi.export).</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <div class="mr-2 flex rounded-lg border p-1 dark:border-gray-800">
            <button v-for="t in (['reports', 'service-performance', 'summaries'] as const)" :key="t"
              class="rounded-md px-3 py-1.5 text-xs font-medium capitalize"
              :class="activeTab === t ? 'bg-brand-500 text-white' : 'text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800'"
              @click="activeTab = t">
              {{ t.replace('-', ' ') }}
            </button>
          </div>
          <BiPeriodFilter v-if="activeTab !== 'summaries'" :busy="loading || a6Loading" @refresh="loadAll(true); loadA6(true)" />
          <Button v-if="canExport && activeTab === 'reports'" variant="outline" size="sm" :disabled="!!exporting" @click="doExport('xlsx')">{{ exporting==='xlsx' ? 'Mengekspor...' : 'Ekspor XLSX' }}</Button>
          <Button v-if="canExport && activeTab === 'reports'" variant="outline" size="sm" :disabled="!!exporting" @click="doExport('pdf')">{{ exporting==='pdf' ? 'Mengekspor...' : 'Ekspor PDF' }}</Button>
        </div>
      </div>

      <template v-if="activeTab === 'reports'">
        <div v-if="alerts.length" class="space-y-2">
          <div v-for="(a,i) in alerts" :key="i" class="rounded-lg border px-4 py-3 text-sm" :class="a.severity==='warning' ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-400' : 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-400'">{{ a.message }}</div>
        </div>

        <BiPanel title="Pilih Laporan">
          <div class="flex flex-wrap gap-2">
            <button v-for="r in reports" :key="String(r.id)" type="button" class="rounded-lg border px-3 py-2 text-sm"
              :class="selected===r.id ? 'border-brand-200 bg-brand-50 text-brand-600 dark:border-brand-500/30 dark:bg-brand-500/15 dark:text-brand-400' : 'border-gray-200 bg-white text-gray-600 dark:border-gray-800 dark:bg-white/3 dark:text-gray-300'"
              @click="selected = String(r.id)">
              {{ r.name }}
            </button>
          </div>
        </BiPanel>

        <BiPanel title="Ringkasan Laporan">
          <BiStatePanel v-if="!detailPayload && (loading || error)" :loading="loading" :error="error" @retry="loadAll(true)" />
          <BiMetricGrid v-else-if="metrics.length" :metrics="metrics" :loading="loading" />
          <BiDataTable v-else :rows="details.slice(0, 20)" :loading="loading" />
        </BiPanel>

        <BiPanel title="Rincian / Drilldown" subtitle="Rincian sumber data untuk laporan terpilih.">
          <BiDataTable :rows="drillRows.length ? drillRows : details" :loading="store.isLoading(drillKey) || loading" />
        </BiPanel>
      </template>

      <template v-else-if="activeTab === 'service-performance'">
        <BiPanel title="Performa Layanan (A6)" subtitle="Alokasi proporsional berdasarkan detail_pesanan.netto terhadap revenue recognition P2 yang eligible.">
          <div class="mb-4 rounded border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
            Laba/margin per layanan belum ditampilkan. PD-P5-09: adjustment revenue tanpa dasar atribusi deterministik diblokir.
          </div>
          <div class="mb-4 grid gap-3 md:grid-cols-4 text-sm">
            <div class="rounded border p-3 dark:border-gray-800"><div class="text-gray-500">RR Posted</div><div class="font-semibold">{{ a6Summary.recognized_revenue_posted }}</div></div>
            <div class="rounded border p-3 dark:border-gray-800"><div class="text-gray-500">Allocated</div><div class="font-semibold">{{ a6Summary.allocated_to_services }}</div></div>
            <div class="rounded border p-3 dark:border-gray-800"><div class="text-gray-500">Excluded DQ</div><div class="font-semibold">{{ a6Summary.excluded_data_quality }}</div></div>
            <div class="rounded border p-3 dark:border-gray-800"><div class="text-gray-500">Unallocated Adj</div><div class="font-semibold">{{ a6Summary.unallocated_adjustment_pd_p5_09 }}</div></div>
          </div>
          <BiDataTable :rows="a6Rows" :loading="a6Loading" :columns="[
            { key:'service_name', label:'Layanan' }, { key:'orders_count', label:'Pesanan' }, { key:'allocated_revenue', label:'Pendapatan Dialokasikan', type:'money' },
            { key:'aov', label:'AOV', type:'money' }, { key:'kg_volume', label:'Volume Kg' }, { key:'cancelled_orders', label:'Batal' }, { key:'void_orders', label:'Void' },
            { key:'previous_allocated_revenue', label:'Prev Rev', type:'money' }, { key:'delta_percent', label:'Delta %', type:'percent' },
          ]" />
        </BiPanel>
      </template>

      <template v-else-if="activeTab === 'summaries'">
        <BiPanel title="Ringkasan Berkala (A7)" subtitle="Snapshot immutable, versioned. Hanya 20 ringkasan terakhir.">
          <template #header-right>
            <router-link v-if="canManageSummaries" to="/bi/v2/finance/summaries" class="text-xs text-blue-600 underline">Manajemen Ringkasan</router-link>
          </template>
          <BiDataTable :rows="a7Items" :loading="a7Loading" :columns="[
            { key: 'summary_type', label: 'Tipe', type: 'badge' },
            { key: 'period.label', label: 'Periode' },
            { key: 'snapshot_version', label: 'Versi' },
            { key: 'is_current', label: 'Current', type: 'badge' },
            { key: 'status', label: 'Status', type: 'badge' },
            { key: 'generated_at', label: 'Dihasilkan' },
          ]" @row-click="(row) => $router.push({ name: 'BiV2FinanceSummaries', query: { id: row.snapshot_id }})" />
        </BiPanel>
      </template>
    </div>
  </AdminLayout>
</template>
