<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import UpdateOrderStatusDialog from '@/components/main/orders/UpdateOrderStatusDialog.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import {
  finishingLabel,
  nextProcessStatus,
  orderStatusColor,
  orderStatusLabel,
  processStatusColor,
  processStatusLabel,
  PROCESS_STATUS_FLOW,
} from '@/constants/orders'
import { normalizeApiError } from '@/services/http'
import { ordersApi } from '@/services/orders'
import type {
  Order,
  ProcessStatus,
  ProcessStatusHistory,
} from '@/types/order'
import { formatCurrency, formatDateTime } from '@/utils/format'

const props = defineProps<{
  open: boolean
  orderId: number | null
  canUpdateStatus?: boolean
}>()

const emit = defineEmits<{
  (e: 'update:open', open: boolean): void
  (e: 'updated', message: string): void
}>()

const order = ref<Order | null>(null)
const loading = ref(false)
const loadError = ref<string | null>(null)
const actionOpen = ref(false)

const currentProcess = computed<ProcessStatus | null>(
  () => order.value?.detail_pesanan?.find((detail) => detail.proses_laundry)?.proses_laundry?.status_proses ?? null,
)

const nextProcess = computed(() => (currentProcess.value ? nextProcessStatus(currentProcess.value) : null))

const canContinue = computed(
  () =>
    Boolean(props.canUpdateStatus && nextProcess.value)
    && order.value?.status_pesanan !== 'selesai'
    && order.value?.status_pesanan !== 'dibatalkan',
)

const actionLabel = computed(() => {
  const next = nextProcess.value
  if (!next) return ''
  if (next === 'pencucian') return 'Mulai pekerjaan'
  if (next === 'pengeringan') return 'Lanjutkan ke pengeringan'
  if (next === 'finishing') return 'Lanjutkan ke finishing'

  const finishing = order.value?.detail_pesanan?.find((detail) => detail.jenis_finishing)?.jenis_finishing
  return `Selesaikan finishing · ${finishingLabel(finishing)}`
})

const processHistory = computed<ProcessStatusHistory[]>(() => {
  const rows = (order.value?.detail_pesanan ?? []).flatMap(
    (detail) => detail.proses_laundry?.riwayat_proses ?? [],
  )
  return rows.slice().sort((a, b) => b.tanggal_perubahan.localeCompare(a.tanggal_perubahan))
})

const statusHistory = computed(() =>
  (order.value?.riwayat_status ?? []).slice().reverse(),
)

const load = async () => {
  if (!props.orderId || !Number.isInteger(props.orderId)) {
    loadError.value = 'Nomor pesanan tidak valid.'
    return
  }

  loading.value = true
  loadError.value = null
  order.value = null

  try {
    order.value = await ordersApi.show(props.orderId)
  } catch (error) {
    loadError.value = normalizeApiError(error).message
  } finally {
    loading.value = false
  }
}

watch(
  () => [props.open, props.orderId] as const,
  ([open, id]) => {
    if (open && id) void load()
    else {
      order.value = null
      loadError.value = null
      actionOpen.value = false
    }
  },
  { immediate: true },
)

const handleSaved = (updated: Order) => {
  order.value = updated
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="max-h-[90vh] max-w-[calc(100%-2rem)] overflow-y-auto sm:max-w-4xl">
      <DialogHeader class="gap-2 pe-10 text-start">
        <DialogTitle class="text-xl font-semibold text-gray-800 dark:text-white/90">
          Detail proses laundry
        </DialogTitle>
        <DialogDescription class="text-sm text-gray-500 dark:text-gray-400">
          Kondisi terkini, tahapan, dan riwayat perubahan pesanan.
        </DialogDescription>
      </DialogHeader>

      <div
        v-if="loadError"
        role="alert"
        class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-400"
      >
        {{ loadError }}
        <button type="button" class="ms-2 font-medium underline" @click="load()">Coba lagi</button>
      </div>

      <p v-else-if="loading" class="py-12 text-center text-sm text-gray-500 dark:text-gray-400">
        Memuat detail proses…
      </p>

      <template v-else-if="order">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <p class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ order.kode_pesanan }}
              </p>
              <Badge :color="orderStatusColor(order.status_pesanan)" size="sm">
                {{ orderStatusLabel(order.status_pesanan) }}
              </Badge>
              <Badge v-if="currentProcess" :color="processStatusColor(currentProcess)" size="sm">
                {{ processStatusLabel(currentProcess) }}
              </Badge>
            </div>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
              Masuk {{ formatDateTime(order.tanggal_masuk) }} · Estimasi
              {{ formatDateTime(order.estimasi_selesai) }}
            </p>
          </div>
          <div class="flex flex-wrap gap-2">
            <Button v-if="canContinue" size="sm" @click="actionOpen = true">
              {{ actionLabel }}
            </Button>
            <Button as-child variant="outline" size="sm">
              <RouterLink :to="`/orders/${order.id_pesanan}`">Detail pesanan</RouterLink>
            </Button>
          </div>
        </div>

        <dl class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <dt class="text-xs text-gray-500 dark:text-gray-400">Pelanggan</dt>
            <dd class="mt-1 text-sm font-medium text-gray-800 dark:text-white/90">
              {{ order.pelanggan.nama }}
            </dd>
            <dd class="text-xs text-gray-500 dark:text-gray-400">{{ order.pelanggan.no_hp }}</dd>
          </div>
          <div>
            <dt class="text-xs text-gray-500 dark:text-gray-400">Alamat</dt>
            <dd class="mt-1 text-sm text-gray-800 dark:text-white/90">
              {{ order.pelanggan.alamat || '—' }}
            </dd>
          </div>
          <div>
            <dt class="text-xs text-gray-500 dark:text-gray-400">Proses dimulai</dt>
            <dd class="mt-1 text-sm text-gray-800 dark:text-white/90">
              {{ formatDateTime(order.detail_pesanan?.[0]?.proses_laundry?.mulai_proses) }}
            </dd>
          </div>
          <div>
            <dt class="text-xs text-gray-500 dark:text-gray-400">Proses selesai</dt>
            <dd class="mt-1 text-sm text-gray-800 dark:text-white/90">
              {{ formatDateTime(order.detail_pesanan?.[0]?.proses_laundry?.selesai_proses) }}
            </dd>
          </div>
        </dl>

        <div class="mt-5 flex flex-wrap gap-2">
          <span
            v-for="(stage, index) in PROCESS_STATUS_FLOW"
            :key="stage"
            class="rounded-full px-3 py-1 text-xs font-medium"
            :class="
              currentProcess && PROCESS_STATUS_FLOW.indexOf(currentProcess) >= index
                ? 'bg-brand-500 text-white'
                : 'bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400'
            "
          >
            {{ index + 1 }}. {{ processStatusLabel(stage) }}
          </span>
        </div>

        <div class="mt-5 overflow-hidden rounded-xl border border-gray-200 dark:border-gray-800">
          <p class="border-b border-gray-100 px-4 py-3 text-sm font-semibold text-gray-800 dark:border-gray-800 dark:text-white/90">
            Layanan & item
          </p>
          <div class="max-w-full overflow-x-auto">
            <table class="w-full min-w-150 text-sm">
              <thead class="bg-gray-50 dark:bg-gray-900">
                <tr class="text-start text-xs text-gray-500 dark:text-gray-400">
                  <th class="px-4 py-2 text-start">Layanan</th>
                  <th class="px-4 py-2 text-start">Jumlah</th>
                  <th class="px-4 py-2 text-start">Finishing</th>
                  <th class="px-4 py-2 text-start">Tahap</th>
                  <th class="px-4 py-2 text-start">Petugas</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                <tr v-for="detail in order.detail_pesanan" :key="detail.id_detail_pesanan">
                  <td class="px-4 py-3">
                    <p class="font-medium text-gray-800 dark:text-white/90">{{ detail.nama_layanan }}</p>
                    <p v-if="detail.catatan" class="text-xs text-gray-500 dark:text-gray-400">
                      {{ detail.catatan }}
                    </p>
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap text-gray-600 dark:text-gray-300">
                    {{ detail.jumlah }} {{ detail.satuan }}
                  </td>
                  <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                    {{ finishingLabel(detail.jenis_finishing) }}
                  </td>
                  <td class="px-4 py-3">
                    <Badge
                      v-if="detail.proses_laundry"
                      :color="processStatusColor(detail.proses_laundry.status_proses)"
                      size="sm"
                    >
                      {{ processStatusLabel(detail.proses_laundry.status_proses) }}
                    </Badge>
                    <span v-else class="text-xs text-gray-400">—</span>
                  </td>
                  <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                    {{ detail.proses_laundry?.petugas ?? '—' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="mt-5 grid gap-4 lg:grid-cols-2">
          <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
            <h4 class="text-sm font-semibold text-gray-800 dark:text-white/90">Riwayat proses</h4>
            <ol v-if="processHistory.length" class="mt-3 space-y-3 border-s border-gray-200 ps-4 dark:border-gray-800">
              <li v-for="(item, index) in processHistory" :key="`proses-${index}`" class="relative">
                <span class="absolute -inset-s-5.25 top-1.5 size-2.5 rounded-full bg-brand-500" />
                <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                  {{ processStatusLabel(item.status_sebelumnya ?? '') }} →
                  {{ processStatusLabel(item.status_selanjutnya) }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                  {{ formatDateTime(item.tanggal_perubahan) }}
                  <template v-if="item.user"> · {{ item.user }}</template>
                </p>
                <p v-if="item.keterangan" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  {{ item.keterangan }}
                </p>
              </li>
            </ol>
            <p v-else class="mt-3 text-sm text-gray-500 dark:text-gray-400">
              Belum ada perubahan tahap proses pada pesanan ini.
            </p>
          </div>

          <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
            <h4 class="text-sm font-semibold text-gray-800 dark:text-white/90">Riwayat status pesanan</h4>
            <ol v-if="statusHistory.length" class="mt-3 space-y-3 border-s border-gray-200 ps-4 dark:border-gray-800">
              <li v-for="(item, index) in statusHistory" :key="`status-${index}`" class="relative">
                <span class="absolute -inset-s-5.25 top-1.5 size-2.5 rounded-full bg-brand-500" />
                <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                  {{ orderStatusLabel(item.status_sebelumnya) }} →
                  {{ orderStatusLabel(item.status_selanjutnya) }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                  {{ formatDateTime(item.tanggal_perubahan) }}
                  <template v-if="item.user"> · {{ item.user }}</template>
                </p>
                <p v-if="item.keterangan" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  {{ item.keterangan }}
                </p>
              </li>
            </ol>
            <p v-else class="mt-3 text-sm text-gray-500 dark:text-gray-400">
              Belum ada perubahan status pesanan.
            </p>
          </div>
        </div>
      </template>

      <DialogFooter v-else class="justify-end">
        <Button variant="outline" @click="emit('update:open', false)">Tutup</Button>
      </DialogFooter>

      <UpdateOrderStatusDialog
        v-model:open="actionOpen"
        mode="process"
        :order="order"
        :initial-status="nextProcess"
        :allowed-statuses="nextProcess ? [nextProcess] : []"
        @updated="emit('updated', $event)"
        @saved="handleSaved"
      />
    </DialogContent>
  </Dialog>
</template>
