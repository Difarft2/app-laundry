<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiMetricGrid from '@/components/main/bi/v2/BiMetricGrid.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button } from '@/components/ui/button'
import { biV2Api } from '@/services/bi-v2'
import { useBiV2Store } from '@/stores/biV2'
import type { BiMetric, BiRow } from '@/types/bi-v2'

const store = useBiV2Store()
const key = computed(() => `finance-p3:dashboard:${JSON.stringify(store.queryParams)}`)
const payload = computed(() => store.valueFor<BiRow>(key.value))
const loading = computed(() => store.isLoading(key.value))
const error = computed(() => store.errorFor(key.value))

// A3 Alert Center integration – unread alerts count for finance context
const a3Key = computed(() => 'finance-p5:alerts:summary')
const a3Payload = computed(() => store.valueFor<BiRow>(a3Key.value))
const a3Alerts = computed<BiRow[]>(() => (a3Payload.value?.items as BiRow[]) ?? [])

const load = (force = false) => {
  void store.run(key.value, () => biV2Api.financeP3Dashboard(store.queryParams), force)
  void store.run(a3Key.value, () => biV2Api.financeP5Alerts({ read_state: 'unread', limit: 5 }), force)
}

onMounted(load)
watch(() => store.queryParams, () => load(), { deep: true })

const metrics = computed<BiMetric[]>(() => (payload.value?.metrics as BiMetric[]) ?? [])
const trend = computed<BiRow[]>(() => (payload.value?.trend as BiRow[]) ?? [])
const comparison = computed<BiRow | null>(() => (payload.value?.comparison as BiRow) ?? null)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Dashboard Keuangan" />
      <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Dashboard Keuangan</h1>
          <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">Ringkasan pendapatan, pengeluaran, laba, kas, piutang, dan kewajiban. Sumber perhitungan: backend P3 finance services.</p>
        </div>
        <BiPeriodFilter :busy="loading" @refresh="load(true)" />
      </div>

      <!-- Alert Keuangan Aktif -->
      <div v-if="a3Alerts.length" class="space-y-2">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-semibold text-red-600 dark:text-red-400">Alert Keuangan Aktif</h2>
        </div>
        <div v-for="(a, i) in a3Alerts" :key="i" class="rounded-lg border border-red-100 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900/30 dark:bg-red-900/10 dark:text-red-400">
          <strong>[{{ a.priority ?? a.severity }}] {{ a.title }}</strong>: {{ a.message }}
        </div>
      </div>
      <div v-else-if="store.errorFor(a3Key)" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-400">
        Alert keuangan tidak dapat dimuat saat ini.
      </div>

      <BiPanel title="Indikator Utama" subtitle="Angka dihitung backend; frontend tidak menghitung ulang.">
        <BiStatePanel v-if="!payload && (loading || error)" :loading="loading" :error="error" @retry="load(true)" />
        <BiMetricGrid v-else :metrics="metrics" :loading="loading" />
      </BiPanel>

      <div class="grid gap-4 xl:grid-cols-2">
        <BiPanel title="Tren 6 Bulan" subtitle="Pendapatan bersih, beban usaha, laba bersih.">
          <BiDataTable :rows="trend" :loading="loading" :columns="[
            { key: 'label', label: 'Periode' },
            { key: 'pendapatan_bersih', label: 'Pendapatan Bersih', type: 'money' },
            { key: 'beban_usaha', label: 'Beban Usaha', type: 'money' },
            { key: 'laba_bersih', label: 'Laba Bersih', type: 'money' },
          ]" />
        </BiPanel>
        <BiPanel title="Perbandingan Periode" subtitle="Periode saat ini vs periode sebelumnya.">
          <BiDataTable v-if="comparison" :rows="[
            { komponen: 'Pendapatan Jasa', ...(comparison.pendapatan_jasa as object) },
            { komponen: 'Pendapatan Bersih', ...(comparison.pendapatan_bersih as object) },
            { komponen: 'Beban Usaha', ...(comparison.beban_usaha as object) },
            { komponen: 'Laba Bersih', ...(comparison.laba_bersih as object) },
            { komponen: 'Saldo Kas Akhir', ...(comparison.saldo_kas_akhir as object) },
          ]" :columns="[
            { key: 'komponen', label: 'Komponen' },
            { key: 'current', label: 'Saat Ini', type: 'money' },
            { key: 'previous', label: 'Sebelumnya', type: 'money' },
            { key: 'delta', label: 'Delta', type: 'money' },
            { key: 'delta_percent', label: 'Delta %', type: 'percent' },
          ]" />
        </BiPanel>
      </div>
    </div>
  </AdminLayout>
</template>
