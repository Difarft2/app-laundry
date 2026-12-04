<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { LoaderCircleIcon } from '@/icons/layout'
import { useAuthStore } from '@/stores/auth'
import { listOrders } from '@/services/operational'
import { formatCurrency } from '@/utils/format'

const route = useRoute()
const auth = useAuthStore()

const orders = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const statusFilter = computed(() => route.params.status || '')

const canView = computed(() => auth.hasPermission('bi.orders.view'))

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null

  try {
    const result = await listOrders()
    orders.value = Array.isArray(result) ? result : (result.data ?? [])
  } catch (error) {
    loadError.value = 'Gagal memuat daftar pesanan'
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
  <PageBreadcrumb :pageTitle="statusFilter ? 'Daftar Pesanan - ' + statusFilter : 'Daftar Pesanan'" :items="[{ label: 'Operasional', to: '/' }, { label: 'Pesanan', to: '/operations/orders' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="!loading">
    <div v-if="orders.length === 0" class="p-6 text-center text-gray-500">
      Belum ada pesanan
    </div>

    <div v-if="orders.length > 0" class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Kode Pesanan</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Pelanggan</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Status</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Metode Bayar</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Total</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(order, index) in orders" :key="order.id_pesanan" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ order.kode_pesanan || '—' }}</td>
            <td class="p-4">{{ order.nama_customer || order.nama_pelanggan || '—' }}</td>
            <td class="p-4">
              <Badge :color="order.status_pesanan === 'menunggu' ? 'warning' : order.status_pesanan === 'selesai' ? 'success' : order.status_pesanan === 'dibatalkan' ? 'error' : 'info'">
                {{ order.status_pesanan || '—' }}
              </Badge>
            </td>
            <td class="p-4">{{ order.jenis_pembayaran || '—' }}</td>
            <td class="p-4">{{ formatCurrency(order.total_harga) }}</td>
            <td class="p-4">
              <RouterLink :to="'/operations/orders/' + order.id_pesanan" class="link-underline text-sm text-primary">
                Detail
              </RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="orders.length === 0 && !loading" class="p-6 text-center text-gray-500">
      Belum ada pesanan
    </div>
  </template>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <RouterLink to="/operations/orders" class="link-underline">Kembali daftar pesanan</RouterLink>
  </div>
</div>