<script setup lang="ts">
import { LoaderCircleIcon } from '@/icons/layout'
import type { BiMetric } from '@/types/bi-v2'
import BiMetricCard from './BiMetricCard.vue'

withDefaults(
  defineProps<{
    metrics: BiMetric[]
    loading?: boolean
    emptyText?: string
  }>(),
  {
    loading: false,
    emptyText: 'Belum ada metrik yang tersedia untuk periode ini.',
  },
)
</script>

<template>
  <div
    v-if="loading && metrics.length === 0"
    class="flex items-center justify-center gap-2 px-6 py-12 text-sm text-gray-500 dark:text-gray-400"
  >
    <LoaderCircleIcon class="size-5 animate-spin" />
    Memuat metrik...
  </div>

  <p v-else-if="metrics.length === 0" class="px-1 py-6 text-sm text-gray-500 dark:text-gray-400">
    {{ emptyText }}
  </p>

  <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
    <BiMetricCard v-for="metric in metrics" :key="metric.code" :metric="metric" />
  </div>
</template>
