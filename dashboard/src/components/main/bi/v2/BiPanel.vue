<script setup lang="ts">
withDefaults(
  defineProps<{
    title: string
    subtitle?: string
    padded?: boolean
  }>(),
  {
    subtitle: '',
    padded: true,
  },
)
</script>

<template>
  <section
    class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3"
  >
    <header
      class="flex flex-col gap-3 border-b border-gray-100 px-5 py-5 sm:flex-row sm:items-center sm:justify-between lg:px-6 dark:border-gray-800"
    >
      <div>
        <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ title }}</h3>
        <p v-if="subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          {{ subtitle }}
        </p>
      </div>

      <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
        <slot name="actions" />
      </div>
    </header>

    <div :class="padded ? 'px-5 py-5 lg:px-6' : ''">
      <slot />
    </div>
  </section>
</template>
