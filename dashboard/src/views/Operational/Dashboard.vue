<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { MetricCard } from '@/components/main/dashboard/laundry/MetricCard'
import { CartIcon, DollarIcon, CheckIcon } from '@/icons/layout'
import { useDashboardStore } from '@/stores/dashboard'

const store = useDashboardStore()
const data = computed<any>(() => store.data)
const loading = computed(() => store.loading)
const error = computed(() => store.error)

const load = async (): Promise<void> => {
  await store.load('7d')
}

onMounted(load)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <div class="flex flex-col gap-1">
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Dashboard Operasional</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400">Ringkasan aktivitas laundry.</p>
      </div>

      <div v-if="loading" class="text-center py-12">
        <p class="text-gray-500 dark:text-gray-400">Memuat data...</p>
      </div>

      <div v-else-if="error" class="text-center py-12 text-red-600 dark:text-red-400">
        {{ error }}
      </div>

      <div v-else-if="data" class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <MetricCard
          :metric="{
            id: 'total-orders',
            label: 'Total Pesanan',
            value: String(data.data?.metrics?.total_orders ?? 0),
            hint: 'Pesanan tercatat',
            icon: CartIcon,
            tone: 'brand',
          }"
        />
        <MetricCard
          :metric="{
            id: 'revenue',
            label: 'Total Pendapatan',
            value: String(data.data?.metrics?.total_revenue ?? 0),
            hint: 'Pendapatan terkumpul',
            icon: DollarIcon,
            tone: 'success',
          }"
        />
        <MetricCard
          :metric="{
            id: 'done',
            label: 'Pesanan Selesai',
            value: String(data.data?.metrics?.total_orders_done ?? 0),
            hint: 'Pesanan selesai',
            icon: CheckIcon,
            tone: 'info',
          }"
        />
      </div>

      <div v-else class="text-center py-12 text-gray-500 dark:text-gray-400">
        Tidak ada data operasional tersedia.
      </div>
    </div>
  </AdminLayout>
</template>
