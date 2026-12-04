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
const key = computed(() => `finance-p3:cash-flow:${JSON.stringify(store.queryParams)}`)
const payload = computed(() => store.valueFor<BiRow>(key.value))
const loading = computed(() => store.isLoading(key.value))
const error = computed(() => store.errorFor(key.value))
const load = (force = false) => { void store.run(key.value, () => biV2Api.financeP3CashFlow(store.queryParams), force) }
onMounted(load)
watch(() => JSON.stringify(store.queryParams), () => load())

const metrics = computed<BiMetric[]>(() => (payload.value?.metrics as BiMetric[]) ?? [])
const accounts = computed<BiRow[]>(() => (payload.value?.accounts as BiRow[]) ?? [])
const mutations = computed<BiRow[]>(() => (payload.value?.mutations as BiRow[]) ?? [])
const alerts = computed<BiRow[]>(() => (payload.value?.alerts as BiRow[]) ?? [])

const onAccountChange = (e: Event) => {
  const val = (e.target as HTMLSelectElement).value
  store.setFilter('cash_account_id', val || undefined)
  load(true)
}
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Arus Kas · BI V2" />
      <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3">
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Arus Kas</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saldo Akhir = Saldo Awal + Kas Masuk - Kas Keluar + Transfer Masuk - Transfer Keluar. Transfer netral terhadap total kas.</p>
        </div>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
          <select class="h-10 rounded-lg border border-gray-200 bg-white px-3 text-sm dark:border-gray-800 dark:bg-gray-900" :value="store.filters.cash_account_id ?? ''" @change="onAccountChange">
            <option value="">Semua Akun Kas</option>
            <option v-for="a in accounts" :key="String(a.cash_account_id)" :value="String(a.cash_account_id)">{{ a.nama_akun }}</option>
          </select>
          <BiPeriodFilter :busy="loading" @refresh="load(true)" />
        </div>
      </div>
      <div v-if="alerts.length" class="space-y-2">
        <div v-for="(a,i) in alerts" :key="i" class="rounded-lg border px-4 py-3 text-sm" :class="a.severity==='warning' ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-400' : 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-400'">{{ a.message }}</div>
      </div>
      <BiPanel title="Ringkasan Arus Kas">
        <BiStatePanel v-if="!payload && (loading || error)" :loading="loading" :error="error" @retry="load(true)" />
        <BiMetricGrid v-else :metrics="metrics" :loading="loading" />
      </BiPanel>
      <BiPanel title="Per Akun Kas">
        <BiDataTable :rows="accounts" :loading="loading" :columns="[
          { key: 'nama_akun', label: 'Akun' },
          { key: 'opening_balance', label: 'Saldo Awal', type: 'money' },
          { key: 'cash_in', label: 'Kas Masuk', type: 'money' },
          { key: 'cash_out', label: 'Kas Keluar', type: 'money' },
          { key: 'transfer_in', label: 'Transfer Masuk', type: 'money' },
          { key: 'transfer_out', label: 'Transfer Keluar', type: 'money' },
          { key: 'ending_balance', label: 'Saldo Akhir', type: 'money' },
        ]" />
      </BiPanel>
      <BiPanel title="Mutasi Kas" subtitle="Drilldown mutasi ledger periode terpilih.">
        <BiDataTable :rows="mutations" :loading="loading" :columns="[
          { key: 'occurred_at', label: 'Waktu', type: 'date' },
          { key: 'cash_account', label: 'Akun' },
          { key: 'direction', label: 'Arah', type: 'badge' },
          { key: 'entry_type', label: 'Tipe', type: 'badge' },
          { key: 'amount', label: 'Nominal', type: 'money' },
          { key: 'source_type', label: 'Sumber' },
          { key: 'description', label: 'Deskripsi' },
        ]" />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
