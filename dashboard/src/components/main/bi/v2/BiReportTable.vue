<script setup lang="ts">
import { computed } from 'vue'
import { Badge } from '@/components/ui/badge'
import type { BiReportPayload } from '@/types/bi-v2'
import BiDataTable from './BiDataTable.vue'
import BiMetricGrid from './BiMetricGrid.vue'
import BiPanel from './BiPanel.vue'
import BiStatePanel from './BiStatePanel.vue'
import { formatBiValue } from './format'

const props = withDefaults(
  defineProps<{
    payload: BiReportPayload | null
    loading?: boolean
    error?: string | null
  }>(),
  {
    loading: false,
    error: null,
  },
)

const emit = defineEmits<{ (e: 'retry'): void }>()

const drilldownTargets = computed<unknown[]>(() => {
  const meta = props.payload?.drilldownMeta ?? {}
  const fromMetadata = props.payload?.metadata?.drilldown as Record<string, unknown> | undefined
  const targets = meta.targets ?? fromMetadata?.targets ?? []
  return Array.isArray(targets) ? targets : []
})
</script>

<template>
  <BiPanel title="Hasil laporan" subtitle="Ringkasan dan detail mengikuti filter yang sama.">
    <template #actions>
      <slot name="actions" />
    </template>

    <BiStatePanel
      v-if="!payload || props.loading || props.error"
      :loading="props.loading"
      :error="props.error"
      @retry="emit('retry')"
    />

    <template v-else>
      <BiMetricGrid :metrics="payload.summary" />

      <div
        v-if="Object.keys(payload.filters).length > 0"
        class="mt-5 flex flex-wrap items-center gap-2"
      >
        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Filter aktif:</span>
        <Badge v-for="(value, key) in payload.filters" :key="key" size="sm" variant="light" color="gray">
          {{ key }}: {{ formatBiValue(value) }}
        </Badge>
      </div>

      <div class="mt-6">
        <h4 class="mb-3 text-sm font-semibold text-gray-800 dark:text-white/90">Detail laporan</h4>
        <BiDataTable :rows="payload.details" :columns="payload.columns" />
      </div>

      <div v-if="payload.drilldownRows.length > 0 || drilldownTargets.length > 0" class="mt-6">
        <h4 class="mb-3 text-sm font-semibold text-gray-800 dark:text-white/90">
          Baris drill-down
        </h4>
        <div v-if="drilldownTargets.length > 0" class="mb-3 flex flex-wrap items-center gap-2">
          <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Target:</span>
          <Badge
            v-for="(target, index) in drilldownTargets"
            :key="index"
            size="sm"
            variant="light"
            color="gray"
          >
            {{ formatBiValue(target) }}
          </Badge>
        </div>
        <BiDataTable
          v-if="payload.drilldownRows.length > 0"
          :rows="payload.drilldownRows"
          dense
          empty-text="Tidak ada baris drill-down."
        />
        <p v-else class="text-xs text-gray-500 dark:text-gray-400">
          Baris tersedia melalui halaman drill-down memakai filter yang sama.
        </p>
      </div>

      <div
        v-if="Object.keys(payload.metadata).length > 0"
        class="mt-5 grid gap-2 rounded-xl bg-gray-50 px-4 py-3 text-xs text-gray-600 sm:grid-cols-2 lg:grid-cols-3 dark:bg-white/5 dark:text-gray-300"
      >
        <p v-for="(value, key) in payload.metadata" :key="key">
          <span class="font-medium">{{ key }}:</span> {{ formatBiValue(value) }}
        </p>
      </div>
    </template>
  </BiPanel>
</template>
