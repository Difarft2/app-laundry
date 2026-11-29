<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiMetricGrid from '@/components/main/bi/v2/BiMetricGrid.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { buttonVariants } from '@/components/ui/button'
import { useBiV2Store } from '@/stores/biV2'
import type { BiDrilldownPayload, BiFilters } from '@/types/bi-v2'

const store = useBiV2Store()
const route = useRoute()

const reportId = computed(() => {
  const value = route.params.report
  return Array.isArray(value) ? (value[0] ?? '') : (value ?? '')
})

const extraFilters = computed<BiFilters>(() =>
  Object.fromEntries(
    Object.entries(route.query)
      .filter(([key]) => key !== 'report')
      .map(([key, value]) => [
        key,
        Array.isArray(value) ? (value[0] ?? undefined) : (value ?? undefined),
      ]),
  ),
)

const cacheKey = computed(() => store.drilldownKey(reportId.value, extraFilters.value))
const payload = computed<BiDrilldownPayload | null>(
  () => store.valueFor<BiDrilldownPayload>(cacheKey.value) ?? null,
)
const loading = computed(() => store.isLoading(cacheKey.value))
const error = computed(() => store.errorFor(cacheKey.value))

const load = (force = false): void => {
  if (!reportId.value) return
  void store.loadDrilldown(reportId.value, extraFilters.value, force)
}

const isOperational = computed(() => route.path.startsWith('/bi/v2/reports/operational/'))

const backUrl = computed(() => ({
  path: isOperational.value ? '/bi/v2/reports/operational' : '/bi/v2/reports',
  query: { report: reportId.value },
}))

onMounted(() => load())
watch([reportId, extraFilters], () => load())
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Drill-down Laporan · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">
            Detail laporan {{ reportId }}
          </h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Drill-down memakai filter dan periode yang sama dengan laporan induk.
          </p>
        </div>
        <BiPeriodFilter :busy="loading" @refresh="load(true)" />
      </div>

      <RouterLink :to="backUrl" :class="buttonVariants({ variant: 'outline', size: 'sm' })">
        Kembali ke laporan
      </RouterLink>

      <BiPanel title="Ringkasan drill-down">
        <BiStatePanel
          v-if="!payload && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />
        <BiMetricGrid v-else :metrics="payload?.summary ?? []" :loading="loading" />
      </BiPanel>

      <BiPanel title="Baris detail" :padded="false">
        <BiDataTable
          :rows="payload?.rows ?? []"
          :columns="payload?.columns ?? []"
          :loading="loading"
        />
        <BiStatePanel
          v-if="error"
          :error="error"
          @retry="load(true)"
        />
      </BiPanel>
    </div>
  </AdminLayout>
</template>
