<script setup lang="ts">
import { onMounted, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useAutoRefresh } from '@/composables/useAutoRefresh'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiMetricGrid from '@/components/main/bi/v2/BiMetricGrid.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
import BiSectionPanel from '@/components/main/bi/v2/BiSectionPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { useBiV2Store } from '@/stores/biV2'
import type { BiDashboardPayload, BiDashboardScope } from '@/types/bi-v2'

const props = defineProps<{
  scope: BiDashboardScope
  title: string
  description: string
}>()

const store = useBiV2Store()
const route = useRoute()

const cacheKey = `dashboard:${props.scope}`
const payload = (): BiDashboardPayload | null =>
  store.valueFor<BiDashboardPayload>(cacheKey) ?? null
const loading = (): boolean => store.isLoading(cacheKey)
const error = (): string | null => store.errorFor(cacheKey)

const tabs: Array<{ scope: BiDashboardScope; label: string; path: string }> = [
  { scope: 'owner', label: 'Owner', path: '/bi/v2/dashboard' },
  { scope: 'operational', label: 'Operasional', path: '/bi/v2/dashboard/operational' },
  { scope: 'courier', label: 'Kurir', path: '/bi/v2/dashboard/courier' },
]

const load = (force = false): void => {
  void store.loadDashboard(props.scope, force)
}

onMounted(() => load())
watch(() => props.scope, () => load())

useAutoRefresh({
  intervalMs: 30_000,
  refresh: async () => {
    await store.loadDashboard(props.scope, true)
  },
})
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb :page-title="title" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ title }}</h1>
          <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">
            {{ description }}
          </p>
        </div>
        <BiPeriodFilter :busy="loading()" @refresh="load(true)" />
      </div>

      <nav class="flex flex-wrap gap-2" aria-label="Cakupan dashboard BI V2">
        <RouterLink
          v-for="tab in tabs"
          :key="tab.scope"
          :to="tab.path"
          class="rounded-lg border px-3 py-2 text-sm font-medium transition-colors"
          :class="
            route.path === tab.path
              ? 'border-brand-200 bg-brand-50 text-brand-600 dark:border-brand-500/30 dark:bg-brand-500/15 dark:text-brand-400'
              : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50 dark:border-gray-800 dark:bg-white/3 dark:text-gray-300 dark:hover:bg-white/5'
          "
        >
          {{ tab.label }}
        </RouterLink>
      </nav>

      <BiPanel title="Indikator utama" subtitle="Seluruh angka memakai basis amount_applied dan Asia/Jakarta.">
        <BiStatePanel
          v-if="!payload() && (loading() || error())"
          :loading="loading()"
          :error="error()"
          @retry="load(true)"
        />
        <BiMetricGrid v-else :metrics="payload()?.metrics ?? []" :loading="loading()" />
      </BiPanel>

      <div v-if="payload()?.sections.length" class="grid gap-4 xl:grid-cols-2">
        <BiSectionPanel
          v-for="section in payload()?.sections ?? []"
          :key="section.key"
          :section="section"
        />
      </div>
    </div>
  </AdminLayout>
</template>
