<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiPeriodFilter from '@/components/main/bi/v2/BiPeriodFilter.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button } from '@/components/ui/button'
import { biV2Api } from '@/services/bi-v2'
import { useBiV2Store } from '@/stores/biV2'
import type { BiPaged, BiRow } from '@/types/bi-v2'

type AuditSection = 'all' | 'payment-attempts' | 'expense-status' | 'refunds' | 'void'

const store = useBiV2Store()

const sections: Array<{ value: AuditSection; label: string; description: string }> = [
  { value: 'all', label: 'Semua', description: 'Seluruh jejak audit BI V2.' },
  {
    value: 'payment-attempts',
    label: 'Payment attempts',
    description: 'Percobaan pembayaran, verifikasi, reject, dan reopen.',
  },
  {
    value: 'expense-status',
    label: 'Status pengeluaran',
    description: 'Perubahan status pengeluaran beserta bukti.',
  },
  { value: 'refunds', label: 'Refund', description: 'Pengajuan dan persetujuan refund.' },
  { value: 'void', label: 'Void', description: 'Pembatalan entitas BI V2.' },
]

const section = ref<AuditSection>('all')
const page = ref(1)

const params = computed(() => ({ ...store.queryParams, page: page.value }))
const key = computed(() => `audit:v2:${section.value}:${JSON.stringify(params.value)}`)
const result = computed<BiPaged<BiRow> | null>(
  () => store.valueFor<BiPaged<BiRow>>(key.value) ?? null,
)
const loading = computed(() => store.isLoading(key.value))
const error = computed(() => store.errorFor(key.value))
const description = computed(
  () => sections.find((item) => item.value === section.value)?.description ?? '',
)

const load = (force = false): void => {
  void store.loadCollection(key.value, () => biV2Api.audit(section.value, params.value), force)
}

const selectSection = (next: AuditSection): void => {
  section.value = next
  page.value = 1
  load(true)
}

onMounted(() => load())
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Audit · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Jejak Audit BI V2</h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ description }}</p>
        </div>
        <BiPeriodFilter :busy="loading" @refresh="load(true)" />
      </div>

      <div class="flex flex-wrap gap-2">
        <Button
          v-for="item in sections"
          :key="item.value"
          :variant="section === item.value ? 'default' : 'outline'"
          size="sm"
          @click="selectSection(item.value)"
        >
          {{ item.label }}
        </Button>
      </div>

      <BiPanel title="Catatan audit" :padded="false">
        <BiStatePanel
          v-if="!result && (loading || error)"
          :loading="loading"
          :error="error"
          @retry="load(true)"
        />
        <BiDataTable v-else :rows="result?.items ?? []" :loading="loading" />

        <div
          class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-4 lg:px-6 dark:border-gray-800"
        >
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ result?.meta.total ?? 0 }} catatan · halaman {{ page }} dari
            {{ Math.max(1, result?.meta.last_page ?? 1) }}
          </p>
          <div class="flex gap-2">
            <Button
              variant="outline"
              size="xs"
              :disabled="page <= 1"
              @click="page -= 1; load(true)"
            >
              Sebelumnya
            </Button>
            <Button
              variant="outline"
              size="xs"
              :disabled="page >= Math.max(1, result?.meta.last_page ?? 1)"
              @click="page += 1; load(true)"
            >
              Berikutnya
            </Button>
          </div>
        </div>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
