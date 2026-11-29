<script setup lang="ts">
import { InboxIcon, LoaderCircleIcon } from '@/icons/layout'

withDefaults(
  defineProps<{
    loading?: boolean
    error?: string | null
    empty?: boolean
    title?: string
    description?: string
  }>(),
  {
    loading: false,
    error: null,
    empty: false,
    title: 'Belum ada data.',
    description: '',
  },
)

const emit = defineEmits<{ (e: 'retry'): void }>()
</script>

<template>
  <div
    v-if="loading"
    class="flex items-center justify-center gap-2 px-6 py-16 text-sm text-gray-500 dark:text-gray-400"
  >
    <LoaderCircleIcon class="size-5 animate-spin" />
    Memuat data BI V2...
  </div>

  <div
    v-else-if="error"
    role="alert"
    class="m-5 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 lg:m-6 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-400"
  >
    {{ error }}
    <button type="button" class="ms-2 font-medium underline" @click="emit('retry')">
      Coba lagi
    </button>
  </div>

  <div v-else-if="empty" class="px-6 py-16 text-center">
    <InboxIcon class="mx-auto size-10 text-gray-300 dark:text-gray-600" />
    <p class="mt-3 text-sm font-medium text-gray-700 dark:text-gray-300">{{ title }}</p>
    <p v-if="description" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
      {{ description }}
    </p>
  </div>
</template>
