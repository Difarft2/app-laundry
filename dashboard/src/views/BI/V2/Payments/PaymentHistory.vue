<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { buttonVariants } from '@/components/ui/button'
import { biV2Api, type BiPaymentHistory } from '@/services/bi-v2'
import { useBiV2Store } from '@/stores/biV2'
import type { BiColumn } from '@/types/bi-v2'

const store = useBiV2Store()
const route = useRoute()

const paymentId = computed(() => {
  const value = route.params.payment
  return Array.isArray(value) ? (value[0] ?? '') : (value ?? '')
})

const key = computed(() => `payments:history:${paymentId.value}`)
const history = computed<BiPaymentHistory | null>(
  () => store.valueFor<BiPaymentHistory>(key.value) ?? null,
)
const loading = computed(() => store.isLoading(key.value))
const error = computed(() => store.errorFor(key.value))

const attemptColumns: BiColumn[] = [
  { key: 'attempt_no', label: 'Attempt', type: 'number' },
  { key: 'status_pembayaran', label: 'Status', type: 'badge' },
  { key: 'amount_received', label: 'Diterima', type: 'money' },
  { key: 'amount_applied', label: 'Amount applied', type: 'money' },
  { key: 'verified_at', label: 'Diverifikasi', type: 'date' },
  { key: 'expired_at', label: 'Kedaluwarsa', type: 'date' },
]

const eventColumns: BiColumn[] = [
  { key: 'action', label: 'Event' },
  { key: 'status_sebelumnya', label: 'Dari' },
  { key: 'status_selanjutnya', label: 'Ke' },
  { key: 'actor_name', label: 'Actor' },
  { key: 'reason', label: 'Alasan' },
  { key: 'occurred_at', label: 'Waktu', type: 'date' },
]

const load = (force = true): void => {
  if (!paymentId.value) return
  void store.loadCollection(key.value, () => biV2Api.paymentHistory(paymentId.value), force)
}

onMounted(() => load(false))
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Riwayat Pembayaran · BI V2" />

      <div
        class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:flex-row lg:items-center lg:justify-between lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <div>
          <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">
            Riwayat pembayaran #{{ paymentId }}
          </h1>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Semua attempt dan event ditampilkan, termasuk yang kedaluwarsa.
          </p>
        </div>
        <RouterLink
          to="/bi/v2/payments"
          :class="buttonVariants({ variant: 'outline', size: 'sm' })"
        >
          Kembali
        </RouterLink>
      </div>

      <BiStatePanel
        v-if="!history && (loading || error)"
        :loading="loading"
        :error="error"
        @retry="load(true)"
      />

      <template v-else>
        <BiPanel title="Attempt" :padded="false">
          <BiDataTable
            :rows="history?.attempts ?? []"
            :columns="attemptColumns"
            :loading="loading"
          />
        </BiPanel>

        <BiPanel title="Event" :padded="false">
          <BiDataTable :rows="history?.events ?? []" :columns="eventColumns" :loading="loading" />
        </BiPanel>
      </template>
    </div>
  </AdminLayout>
</template>
