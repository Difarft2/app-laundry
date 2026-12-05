
<script setup lang="ts">
import { computed, useSlots } from 'vue'

import { Badge } from '@/components/ui/badge'
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from '@/components/ui/table'

import { InboxIcon, LoaderCircleIcon } from '@/icons/layout'

import type { BiColumn, BiRow } from '@/types/bi-v2'

import {
  formatBiValue,
  isBooleanColumnKey,
  rowValue,
  statusTone,
} from './format'

const props = withDefaults(
  defineProps<{
    rows: BiRow[]
    columns?: BiColumn[]
    loading?: boolean
    dense?: boolean
    emptyText?: string
  }>(),
  {
    columns: () => [],
    loading: false,
    dense: false,
    emptyText: 'Tidak ada data untuk ditampilkan.',
  },
)

const slots = useSlots()

const showActions = computed(() => Boolean(slots.actions))

defineSlots<{
  actions?: (props: { row: BiRow }) => unknown
}>()

const resolvedColumns = computed<BiColumn[]>(() => {
  if (props.columns.length > 0) {
    return props.columns
  }

  const keys = Array.from(
    new Set(props.rows.flatMap((row) => Object.keys(row))),
  ).slice(0, 12)

  return keys.map((key) => ({
    key,
    label: key
      .replace(/[_-]+/g, ' ')
      .replace(/\b\w/g, (letter) => letter.toUpperCase()),
    type: isBooleanColumnKey(key) ? 'badge' : undefined,
  }))
})

const emptyColspan = computed(() =>
  Math.max(
    resolvedColumns.value.length + (showActions.value ? 1 : 0),
    1,
  ),
)
</script>

<template>
  <div class="w-full max-w-full overflow-x-auto">
    <div :class="dense ? 'min-w-160' : 'min-w-200'">
      <Table>
        <!-- Table Header -->
        <TableHeader
          class="border-y border-gray-100 bg-gray-50 dark:border-gray-800 dark:bg-gray-900"
        >
          <TableRow>
            <TableCell
              v-for="column in resolvedColumns"
              :key="column.key"
              isHeader
              class="px-5 py-3 text-start text-xs font-medium text-gray-500 lg:px-6 dark:text-gray-400"
            >
              {{ column.label }}
            </TableCell>

            <!-- Actions Header -->
            <TableCell
              v-if="showActions"
              isHeader
              class="w-[128px] min-w-[128px] px-3 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400"
            >
              Aksi
            </TableCell>
          </TableRow>
        </TableHeader>

        <!-- Table Body -->
        <TableBody class="divide-y divide-gray-100 dark:divide-gray-800">
          <TableRow
            v-for="(row, index) in rows"
            :key="index"
            class="transition-colors hover:bg-gray-50/70 dark:hover:bg-gray-800/30"
          >
            <!-- Dynamic Columns -->
            <TableCell
              v-for="column in resolvedColumns"
              :key="column.key"
              class="px-5 py-3 align-middle text-sm text-gray-700 lg:px-6 dark:text-gray-300"
            >
              <Badge
                v-if="column.type === 'badge'"
                size="sm"
                variant="light"
                :color="statusTone(rowValue(row, column.key))"
              >
                {{ formatBiValue(rowValue(row, column.key)) }}
              </Badge>

              <span v-else>
                {{ formatBiValue(rowValue(row, column.key), column.type) }}
              </span>
            </TableCell>

            <!-- Actions Column -->
            <TableCell
              v-if="showActions"
              class="w-[128px] min-w-[128px] px-3 py-3 align-middle"
            >
              <div
                class="flex min-h-9 w-full flex-nowrap items-center justify-end gap-2 whitespace-nowrap [&>*]:shrink-0"
              >
                <slot name="actions" :row="row" />
              </div>
            </TableCell>
          </TableRow>

          <!-- Empty State -->
          <TableRow v-if="rows.length === 0">
            <TableCell
              :colspan="emptyColspan"
              class="px-6 py-12 text-center"
            >
              <span
                class="inline-flex items-center justify-center gap-2 text-sm text-gray-500 dark:text-gray-400"
              >
                <LoaderCircleIcon
                  v-if="loading"
                  class="size-5 animate-spin"
                />

                <InboxIcon
                  v-else
                  class="size-6 text-gray-300 dark:text-gray-600"
                />

                {{ loading ? 'Memuat data...' : emptyText }}
              </span>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>
  </div>
</template>
