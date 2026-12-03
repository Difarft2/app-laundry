<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { LoaderCircleIcon } from '@/icons/layout'
import { useAuthStore } from '@/stores/auth'
import { listPaymentAttempts } from '@/services/operational'

const route = useRoute()
const auth = useAuthStore()

const attempts = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const orderId = computed(() => route.params.order ? String(route.params.order) : '')

const canView = computed(() => auth.hasPermission('bi.payments.view'))

const load = async (): Promise<void> => {
  const id = orderId.value

  if (id && (isNaN(Number(id)) || Number(id) <= 0)) {
    loadError.value = 'ID pesanan tidak valid.'
    return
  }

  loading.value = true
  loadError.value = null

  try {
    const data = await listPaymentAttempts(id || '')
    attempts.value = data
  } catch (error) {
    loadError.value = 'Gagal memuat riwayat percobaan pembayaran'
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
  <PageBreadcrumb :pageTitle="orderId ? 'Riwayat Percobaan Pembayaran' : 'Riwayat Pembayaran'" :items="[{ label: 'Operasional', to: '/' }, { label: 'Pembayaran', to: '/operations/payments' }, { label: orderId ? 'Riwayat per Order' : 'Riwayat Percobaan' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <div v-if="attempts.length > 0" class="p-6">
    <h1 class="text-2xl font-bold mb-4">
      Riwayat Percobaan Pembayaran
    </h1>

    <table class="w-full collapse">
      <thead>
        <tr class="border-b">
          <th class="p-4 text-left">#</th>
          <th class="p-4 text-left">Order ID</th>
          <th class="p-4 text-left">Metode</th>
          <th class="p-4 text-left">Status</th>
          <th class="p-4 text-left">Waktu</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(attempt, index) in attempts" :key="index" class="border-b">
          <td class="p-4">{{ index + 1 }}</td>
          <td class="p-4">{{ attempt.order_id || '—' }}</td>
          <td class="p-4">{{ attempt.method || '—' }}</td>
          <td class="p-4">
            <Badge :color="attempt.status === 'berhasil' ? 'success' : attempt.status === 'gagal' ? 'error' : 'warning'">
              {{ attempt.status || '—' }}
            </Badge>
          </td>
          <td class="p-4">{{ attempt.created_at ? new Date(attempt.created_at).toLocaleDateString('id-ID') : '—' }}</td>
        </tr>
        <tr v-if="attempts.length === 0">
          <td colspan="5" class="p-4 text-center">Belum ada riwayat percobaan pembayaran</td>
        </tr>
      </tbody>
    </table>
  </div>

  <div v-if="!attempts.length && !loading" class="p-6">
    <p class="text-center text-gray-500">Belum ada riwayat percobaan pembayaran</p>
  </div>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <a href="/operations/payments" class="link-underline">Kembali daftar pembayaran</a>
  </div>
</div>
</template>