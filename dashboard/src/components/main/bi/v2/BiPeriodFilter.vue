<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { LoaderCircleIcon } from '@/icons/layout'
import { useBiV2Store } from '@/stores/biV2'
import type { BiPeriod } from '@/types/bi-v2'

const props = withDefaults(defineProps<{ busy?: boolean }>(), { busy: false })

const emit = defineEmits<{ (e: 'refresh'): void }>()
const store = useBiV2Store()

const periods: Array<{ value: BiPeriod; label: string }> = [
  { value: 'daily', label: 'Harian' },
  { value: 'weekly', label: 'Mingguan' },
  { value: 'monthly', label: 'Bulanan' },
  { value: 'yearly', label: 'Tahunan' },
  { value: 'custom', label: 'Rentang khusus' },
]

const onPeriodChange = (value: unknown): void => {
  store.setPeriod(value as BiPeriod)
  if (store.canRefresh) emit('refresh')
}

const onFromChange = (event: Event): void => {
  store.setRange((event.target as HTMLInputElement).value, store.to)
  if (store.canRefresh) emit('refresh')
}

const onToChange = (event: Event): void => {
  store.setRange(store.from, (event.target as HTMLInputElement).value)
  if (store.canRefresh) emit('refresh')
}
</script>

<template>
  <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
    <Select :model-value="store.period" @update:model-value="onPeriodChange">
      <SelectTrigger class="w-full min-w-40 sm:w-auto" aria-label="Periode BI V2">
        <SelectValue placeholder="Pilih periode" />
      </SelectTrigger>
      <SelectContent>
        <SelectItem v-for="option in periods" :key="option.value" :value="option.value">
          {{ option.label }}
        </SelectItem>
      </SelectContent>
    </Select>

    <template v-if="store.period === 'custom'">
      <Input
        type="date"
        :value="store.from"
        aria-label="Tanggal mulai"
        class="w-full sm:w-40"
        @change="onFromChange"
      />
      <Input
        type="date"
        :value="store.to"
        aria-label="Tanggal akhir"
        class="w-full sm:w-40"
        @change="onToChange"
      />
    </template>

    <p
      v-if="store.customPeriodError"
      role="alert"
      class="w-full text-xs text-amber-600 dark:text-amber-500"
    >
      {{ store.customPeriodError }} Segarkan menunggu rentang lengkap.
    </p>

    <Button
      variant="outline"
      size="sm"
      :disabled="props.busy || !store.canRefresh"
      @click="emit('refresh')"
    >
      <LoaderCircleIcon v-if="props.busy" class="size-4 animate-spin" />
      Segarkan
    </Button>
  </div>
</template>
