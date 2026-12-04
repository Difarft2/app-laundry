<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

/**
 * Tipe untuk aksi pembayaran di domain Operational.
 * Didefinisikan secara lokal karena tidak ada di @/types/operational.
 * Sumber: @/views/BI/V2/Payments/Index.vue#type-paymentaction
 */
type PaymentAction = 'verify' | 'expire' | 'reject' | 'reopen'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { listPayments } from '@/services/operational'

import { formatCurrency } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const payments = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const statusFilter = computed(() => route.params.status || '')

const canView = computed(() => auth.hasPermission('bi.payments.view'))
const canVerify = computed(() => auth.hasPermission('bi.payments.verify'))
const canReject = computed(() => auth.hasPermission('bi.payments.reject'))
const canExpire = computed(() => auth.hasPermission('bi.payments.expire'))
const canReopen = computed(() => auth.hasPermission('bi.payments.reopen'))

const action = ref<PaymentAction | null>(null)

// Computed property for better type inference than inline template function
const actionTitle = computed<string>(() => {
  const a = action.value!
  return a === 'verify' ? 'Verifikasi' : a === 'reopen' ? 'Buka kembali' : a === 'reject' ? 'Tolak' : 'Expire'
})

const reason = ref<string>()
// Helper function for template usage
function getActionValue() {
  // The BiPanel v-if ensures action.value is truthy when this is called
  return action.value!
}

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null

  try {
    const result = await listPayments()
    payments.value = Array.isArray(result) ? result : (result?.data ?? [])
  } catch (error) {
    loadError.value = 'Gagal memuat daftar pembayaran'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
<div class="pace-space px-4 py-6">
  <PageBreadcrumb :pageTitle="statusFilter ? 'Daftar Pembayaran - ' + statusFilter : 'Daftar Pembayaran'" :items="[{ label: 'Operasional', to: '/' }, { label: 'Pembayaran', to: '/operations/payments' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="!loading">
    <div v-if="payments.length === 0" class="p-6 text-center text-gray-500">
      Belum ada pembayaran
    </div>

    <div v-if="payments.length > 0" class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">ID Pembayaran</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Order ID</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Metode</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Status</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Jumlah</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(pay, index) in payments" :key="pay.id_pembayaran" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ pay.id_pembayaran || '—' }}</td>
            <td class="p-4">{{ pay.id_pesanan || '—' }}</td>
            <td class="p-4">{{ pay.jenis_pembayaran || '—' }}</td>
            <td class="p-4">
              <Badge :color="pay.status_pembayaran === 'berhasil' ? 'success' : pay.status_pembayaran === 'menunggu' ? 'warning' : pay.status_pembayaran === 'dibatalkan' ? 'error' : 'info'">
                {{ pay.status_pembayaran || '—' }}
              </Badge>
            </td>
            <td class="p-4">{{ formatCurrency(pay.jumlah_bayar) }}</td>
            <td class="p-4">
              <BiPanel
                v-if="action !== null"
                :title="actionTitle"
                :padded="false"
              >
                <template #title>
                  {{ actionTitle }}
                </template>

                <template v-if="getActionValue() === 'reopen' || getActionValue() === 'reject'">
                  <Input
                    v-model="reason"
                    placeholder="Alasan..."
                    aria-label="Alasan"
                  />
                </template>
              </BiPanel>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="payments.length === 0 && !loading" class="p-6 text-center text-gray-500">
      Belum ada pembayaran
    </div>
  </template>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <RouterLink to="/operations/payments" class="link-underline">Kembali daftar pembayaran</RouterLink>
  </div>
</div>
</template>
