<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiMetricGrid from '@/components/main/bi/v2/BiMetricGrid.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { biV2Api } from '@/services/bi-v2'
import { useBiV2Store } from '@/stores/biV2'
import type { BiMetric, BiRow } from '@/types/bi-v2'

const store = useBiV2Store()
const key = computed(() => `finance-p3:profit-loss:${JSON.stringify(store.queryParams)}`)
const payload = computed(() => store.valueFor<BiRow>(key.value))
const loading = computed(() => store.isLoading(key.value))
const error = computed(() => store.errorFor(key.value))
const load = (force = false) => { void store.run(key.value, () => biV2Api.financeP3ProfitLoss(store.queryParams), force) }
onMounted(load)
watch(() => JSON.stringify(store.queryParams), () => load())
const metrics = computed<BiMetric[]>(() => (payload.value?.metrics as BiMetric[]) ?? [])
const adjustments = computed<BiRow[]>(() => (payload.value?.adjustments as BiRow[]) ?? [])
const comparison = computed<any>(() => payload.value?.comparison ?? null)
const alerts = computed<BiRow[]>(() => (payload.value?.alerts as BiRow[]) ?? [])
const summary = computed<any>(() => payload.value?.summary ?? {})
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Laporan Laba Rugi" />
      <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Laporan Laba Rugi</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Laba Bersih = Pendapatan Bersih - Beban Usaha. Adjustment diterapkan pada periode koreksi.</p>
        </div>
        <BiPeriodFilter :busy="loading" @refresh="load(true)" />
      </div>
      <div v-if="alerts.length" class="space-y-2">
        <div v-for="(a,i) in alerts" :key="i" class="rounded-lg border px-4 py-3 text-sm" :class="a.severity==='warning' ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-400' : 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-400'">{{ a.message }}</div>
      </div>
      <BiPanel title="Ringkasan Laba Rugi">
        <BiStatePanel v-if="!payload && (loading || error)" :loading="loading" :error="error" @retry="load(true)" />
        <BiMetricGrid v-else :metrics="metrics" :loading="loading" />
        <div v-if="summary.margin_label" class="mt-4 text-sm text-gray-500 dark:text-gray-400">Margin: {{ summary.margin_label }}</div>
        <div v-else-if="summary.margin_persen !== undefined && summary.margin_persen !== null" class="mt-4 text-sm text-gray-500 dark:text-gray-400">Margin: {{ summary.margin_persen }}%</div>
      </BiPanel>
      <BiPanel title="Perbandingan Periode" v-if="comparison">
        <BiDataTable :rows="[
          { komponen: 'Pendapatan Jasa', ...(comparison.delta?.pendapatan_jasa || {}) },
          { komponen: 'Pendapatan Bersih', ...(comparison.delta?.pendapatan_bersih || {}) },
          { komponen: 'Beban Usaha', ...(comparison.delta?.beban_usaha || {}) },
          { komponen: 'Laba Bersih', ...(comparison.delta?.laba_bersih || {}) },
        ]" :columns="[
          { key: 'komponen', label: 'Komponen' },
          { key: 'current', label: 'Saat Ini', type: 'money' },
          { key: 'previous', label: 'Sebelumnya', type: 'money' },
          { key: 'delta', label: 'Delta', type: 'money' },
          { key: 'delta_percent', label: 'Delta %', type: 'percent' },
        ]" />
      </BiPanel>
      <BiPanel title="Adjustment Periode Koreksi" subtitle="Adjustment diterapkan pada periode koreksi, bukan menulis ulang periode sumber.">
        <BiDataTable :rows="adjustments" :loading="loading" :columns="[
          { key: 'kode_adjustment', label: 'Kode' },
          { key: 'id_pesanan', label: 'ID Pesanan' },
          { key: 'source_period_date', label: 'Periode Sumber', type: 'date' },
          { key: 'correction_period_date', label: 'Periode Koreksi', type: 'date' },
          { key: 'delta_value', label: 'Delta', type: 'money' },
          { key: 'adjustment_type', label: 'Tipe', type: 'badge' },
          { key: 'reason', label: 'Alasan' },
        ]" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
