<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { RouterLink } from 'vue-router'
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
const key = computed(() => `finance-p3:revenue:${JSON.stringify(store.queryParams)}`)
const payload = computed(() => store.valueFor<BiRow>(key.value))
const loading = computed(() => store.isLoading(key.value))
const error = computed(() => store.errorFor(key.value))
const load = (force = false) => { void store.run(key.value, () => biV2Api.financeP3Revenue(store.queryParams), force) }
onMounted(load)
watch(() => JSON.stringify(store.queryParams), () => load())

const metrics = computed<BiMetric[]>(() => (payload.value?.metrics as BiMetric[]) ?? [])
const details = computed<BiRow[]>(() => (payload.value?.details as BiRow[]) ?? [])
const refunds = computed<BiRow[]>(() => (payload.value?.refund_details as BiRow[]) ?? [])
const alerts = computed<BiRow[]>(() => (payload.value?.alerts as BiRow[]) ?? [])
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Pendapatan · BI V2" />
      <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Pendapatan</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pendapatan jasa berbasis revenue recognition, refund dibayar, pendapatan bersih, DP, dan piutang.</p>
        </div>
        <BiPeriodFilter :busy="loading" @refresh="load(true)" />
      </div>
      <div v-if="alerts.length" class="space-y-2">
        <div v-for="(a,i) in alerts" :key="i" class="rounded-lg border px-4 py-3 text-sm" :class="a.severity==='warning' ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-400' : 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-400'">{{ a.message }}</div>
      </div>
      <BiPanel title="Ringkasan Pendapatan">
        <BiStatePanel v-if="!payload && (loading || error)" :loading="loading" :error="error" @retry="load(true)" />
        <BiMetricGrid v-else :metrics="metrics" :loading="loading" />
      </BiPanel>
      <BiPanel title="Rincian Pengakuan Pendapatan" subtitle="Drilldown ke pesanan sumber.">
        <BiDataTable :rows="details" :loading="loading" :columns="[
          { key: 'kode_pesanan', label: 'Pesanan' },
          { key: 'nama_pelanggan', label: 'Pelanggan' },
          { key: 'recognized_at', label: 'Diakui Pada', type: 'date' },
          { key: 'amount', label: 'Pendapatan Jasa', type: 'money' },
          { key: 'discount_amount', label: 'Diskon', type: 'money' },
          { key: 'status', label: 'Status', type: 'badge' },
        ]">
          <template #actions="{ row }">
            <RouterLink v-if="row.id_pesanan" :to="`/orders/${row.id_pesanan}`" class="text-sm text-brand-600 hover:underline dark:text-brand-400">Buka Pesanan</RouterLink>
          </template>
        </BiDataTable>
      </BiPanel>
      <BiPanel title="Refund Dibayar" subtitle="Refund dibayar mengurangi pendapatan bersih pada periode paid_at.">
        <BiDataTable :rows="refunds" :loading="loading" :columns="[
          { key: 'kode_refund', label: 'Refund' },
          { key: 'id_pesanan', label: 'ID Pesanan' },
          { key: 'paid_at', label: 'Dibayar Pada', type: 'date' },
          { key: 'amount_paid', label: 'Nominal', type: 'money' },
          { key: 'status', label: 'Status', type: 'badge' },
        ]" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
