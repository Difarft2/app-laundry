<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBiV2Store } from '@/stores/biV2'
import { operationalDashboard } from '@/services/operational'
import type { BiDashboardScope } from '@/types/bi-v2'

const props = defineProps<{
  scope?: BiDashboardScope
  title: string
  description: string
}>()

const auth = useAuthStore()
const store = useBiV2Store()
const route = useRoute()

const defaultScope = ref<BiDashboardScope>('operational')
if (props.scope) {
  defaultScope.value = props.scope
} else {
  // Ambil dari route param atau fallback ke operational
  const routeScope = route.params.scope as BiDashboardScope | undefined
  if (routeScope && ['owner', 'operational', 'courier'].includes(routeScope)) {
    defaultScope.value = routeScope
  }
}

const cacheKey = `operational-dashboard:${defaultScope.value}`
const payload = (): any => store.valueFor(cacheKey) ?? null
const loading = (): boolean => store.isLoading(cacheKey)
const error = (): string | null => store.errorFor(cacheKey)

const load = (force = false): void => {
  void store.loadDashboard(defaultScope.value, force)
}

// Auto-refresh berdasarkan scope
watch(() => defaultScope.value, () => {
  load(true)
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
          <p v-if="description" class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">
            {{ description }}
          </p>
        </div>
        <BiPeriodFilter :busy="loading()" @refresh="load(true)" />
      </div>

      <nav class="flex flex-wrap gap-2" aria-label="Cakupan dashboard operasional">
        <RouterLink
          v-for="scope in ['owner', 'operational', 'courier']"
          :key="scope"
          :to="{ name: 'OperationalDashboard', params: { scope } }"
          class="rounded-lg border px-3 py-2 text-sm font-medium transition-colors"
          :class="
            route.path.includes(scope)
              ? 'border-brand-200 bg-brand-50 text-brand-600 dark:border-brand-500/30 dark:bg-brand-500/15 dark:text-brand-400'
              : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50 dark:border-gray-800 dark:bg-white/3 dark:text-gray-300 dark:hover:bg-white/5'
          "
        >
          {{ scope === 'owner' ? 'Owner' : scope === 'operational' ? 'Operasional' : 'Kurir' }}
        </RouterLink>
      </nav>

      <BiPanel title="Indikator utama" subtitle="Data operasional terbaru.">
        <BiStatePanel
          v-if="!payload() && (loading() || error())"
          :loading="loading()"
          :error="error()"
          @retry="load(true)"
        />
        <BiMetricGrid v-else :metrics="payload()?.metrics ?? []" :loading="loading()" />
      </BiPanel>

      <div v-if="payload()?.groups?.length || payload()?.metrics?.length" class="grid gap-4 xl:grid-cols-3">
        <BiSectionPanel
          v-for="section in payload()?.sections ?? []"
          :key="section.key"
          :section="section"
        />
      </div>

      <p v-if="!payload()" class="text-center py-12 text-gray-500 dark:text-gray-400">
        Memuat data operasional...
      </p>
    </div>
  </AdminLayout>
</template>