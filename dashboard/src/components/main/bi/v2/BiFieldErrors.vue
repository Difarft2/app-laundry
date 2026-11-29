<script setup lang="ts">
import type { V2ApiFieldErrors } from '@/services/http-v2'

withDefaults(
  defineProps<{
    errors?: V2ApiFieldErrors
    label?: string
  }>(),
  {
    errors: () => ({}),
    label: 'Periksa kembali:',
  },
)
</script>

<template>
  <ul
    v-if="Object.keys(errors).length > 0"
    class="mt-3 space-y-1 rounded-xl bg-red-50 px-4 py-3 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-400"
    role="alert"
  >
    <li class="font-semibold">{{ label }}</li>
    <li v-for="(messages, field) in errors" :key="field">
      <span class="font-semibold">{{ field }}</span>: {{ messages.join(', ') }}
    </li>
  </ul>
</template>
