<script setup lang="ts">
import { computed } from 'vue'
import { Badge } from '@/components/ui/badge'
import type { BiMetric } from '@/types/bi-v2'
import { formatBiComparison, formatBiMetric, hasComparableMetric, statusTone } from './format'

const props = defineProps<{ metric: BiMetric }>()

const displayed = computed(() => formatBiMetric(props.metric))
</script>

<template>
  <div
    class="rounded-2xl border border-gray-200 bg-white px-5 py-4 dark:border-gray-800 dark:bg-white/3"
  >
    <div class="flex items-start justify-between gap-3">
      <p class="text-xs font-medium text-gray-500 dark:text-gray-400">
        {{ metric.label }}
      </p>
      <div class="flex shrink-0 flex-wrap justify-end gap-1">
        <Badge v-if="metric.status" size="sm" variant="light" :color="statusTone(metric.status)">
          {{ metric.status }}
        </Badge>
        <Badge v-if="metric.readiness" size="sm" variant="light" :color="statusTone(metric.readiness)">
          {{ metric.readiness }}
        </Badge>
      </div>
    </div>

    <p class="mt-2 text-xl font-bold text-gray-800 dark:text-white/90">
      {{ displayed }}
    </p>

    <p class="mt-1 text-[11px] text-gray-400 dark:text-gray-500">
      <span class="font-medium">Perbandingan:</span>
      {{ hasComparableMetric(metric) ? formatBiComparison(metric) : '—' }}
      <span v-if="!hasComparableMetric(metric)" class="ms-1 italic">
        (periode sebelumnya tidak sejenis)
      </span>
    </p>

    <p v-if="metric.denominator" class="mt-1 text-[11px] text-gray-400 dark:text-gray-500">
      {{ metric.numerator ?? '—' }} / {{ metric.denominator }}
    </p>
    <p v-else class="mt-1 text-[11px] text-gray-400 dark:text-gray-500">
      {{ metric.code }}
    </p>
  </div>
</template>
