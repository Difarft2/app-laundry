<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { formatCurrency } from '@/utils/format'
import { useAuthStore } from '@/stores/auth'
import { getOrder } from '@/services/operational'

const route = useRoute()
const auth = useAuthStore()

const order = ref<any>(null)
const loading = ref(false)
const loadError = ref<string | null>(null)

const orderId = computed(() => Number(route.params.id))

const canView = computed(() => auth.hasPermission('bi.orders.view'))

const statusOpen = ref(false)
const deleteOpen = ref(false)
const paymentOpen = ref(false)

const processStatusLabels: Record<string, string> = {
  menunggu: 'Menunggu pengerjaan',
  pencucian: 'Sedang dicuci',
  pengeringan: 'Sedang dikeringkan',
  finishing: 'Finishing',
  selesai: 'Proses selesai',
}

const load = async (): Promise<void> => {
  if (!Number.isInteger(orderId.value) || orderId.value <= 0) {
    loadError.value = 'ID pesanan tidak valid.'
    return
  }

  loading.value = true
  loadError.value = null

  try {
    const { data } = await getOrder(orderId.value)
    order.value = data
  } catch (error) {
    loadError.value = 'Gagal memuat detail pesanan'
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
  <PageBreadcrumb :pageTitle="order.value?.kode_pesanan ? 'Detail Pesanan ' + order.value.kode_pesanan : 'Detail Pesanan'" :items="[{ label: 'Operasional', to: '/' }, { label: 'Pesanan', to: '/operations/orders' }, { label: order.value?.kode_pesanan ? String(order.value.kode_pesanan) : 'Detail' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="order.value">
    <h1 class="text-2xl font-bold mb-4">Detail Pesanan {{ order.value.kode_pesanan }}</h1>

    <div class="grid grid-cols-2 gap-6 mb-6">
      <div>
        <p class="text-sm text-gray-500">Kode Pesanan</p>
        <p class="font-medium">{{ order.value.kode_pesanan || '—' }}</p>
      </div>
      <div>
        <p class="text-sm text-gray-500">Pelanggan</p>
        <p class="font-medium">{{ order.value.nama_customer || order.value.nama_pelanggan || '—' }}</p>
      </div>
    </div>

    <div class="grid grid-cols-3 gap-6 mb-6">
      <div>
        <p class="text-sm text-gray-500">Status</p>
        <p class="font-medium">
          <Badge :color="order.value.status_pesanan === 'menunggu' ? 'warning' : order.value.status_pesanan === 'selesai' ? 'success' : order.value.status_pesanan === 'dibatalkan' ? 'error' : 'info'">
            {{ order.value.status_pesanan || '—' }}
          </Badge>
        </p>
      </div>
      <div>
        <p class="text-sm text-gray-500">Tanggal Masuk</p>
        <p class="font-medium">{{ order.value.created_at ? new Date(order.value.created_at).toLocaleDateString('id-ID') : '—' }}</p>
      </div>
      <div>
        <p class="text-sm text-gray-500">Total Harga</p>
        <p class="font-medium">{{ formatCurrency(order.value.total_harga) }}</p>
      </div>
    </div>

    <div v-if="!canView" class="alert alert-error mb-6">
      Anda tidak memiliki izin untuk melihat detail pesanan ini.
    </div>

    <h2 class="text-font-semibold mb-4">Detail Layanan</h2>
    <table class="w-full collapse">
      <thead>
        <tr class="border-b border-gray-200">
          <th class="p-4 text-left text-sm font-medium text-gray-500">Layanan</th>
          <th class="p-4 text-left text-sm font-medium text-gray-500">Harga Satuan</th>
          <th class="p-4 text-left text-sm font-medium text-gray-500">Jumlah</th>
          <th class="p-4 text-left text-sm font-medium text-gray-500">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(detail, idx) in order.value.detail_pesanan" :key="idx" class="border-b">
          <td class="p-4">{{ detail.nama_layanan || '—' }}</td>
          <td class="p-4">{{ formatCurrency(detail.harga_satuan) }}</td>
          <td class="p-4">{{ detail.satuan || '—' }} {{ detail.jumlah || '—' }}</td>
          <td class="p-4">{{ formatCurrency(detail.subtotal) }}</td>
        </tr>
        <tr v-if="order.value.detail_pesanan.length === 0">
          <td colspan="4" class="p-4 text-center text-gray-500">Tidak ada detail layanan</td>
        </tr>
      </tbody>
    </table>

    <h2 class="text-font-semibold mb-4 mt-6">Informasi Pembayaran</h2>
    <table class="w-full collapse">
      <thead>
        <tr class="border-b border-gray-200">
          <th class="p-4 text-left text-sm font-medium text-gray-500">ID Pembayaran</th>
          <th class="p-4 text-left text-sm font-medium text-gray-500">Metode</th>
          <th class="p-4 text-left text-sm font-medium text-gray-500">Status</th>
          <th class="p-4 text-left text-sm font-medium text-gray-500">Jumlah</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(payment, idx) in order.value.pembayaran" :key="idx" class="border-b">
          <td class="p-4">{{ payment.id_pembayaran || '—' }}</td>
          <td class="p-4">{{ payment.jenis_pembayaran || '—' }}</td>
          <td class="p-4">
            <Badge :color="payment.status_pembayaran === 'berhasil' ? 'success' : payment.status_pembayaran === 'menunggu' ? 'warning' : payment.status_pembayaran === 'dibatalkan' ? 'error' : 'info'">
              {{ payment.status_pembayaran || '—' }}
            </Badge>
          </td>
          <td class="p-4">{{ formatCurrency(payment.jumlah_bayar) }}</td>
        </tr>
        <tr v-if="order.value.pembayaran.length === 0">
          <td colspan="4" class="p-4 text-center text-gray-500">Tidak ada riwayat pembayaran</td>
        </tr>
      </tbody>
    </table>

    <h2 class="text-font-semibold mb-4 mt-6">Riwayat Status & Proses</h2>
    <div class="bg-gray-50 rounded p-4">
      <p class="text-sm text-gray-500">Status saat ini: <strong>{{ order.value.status_pesanan || '—' }}</strong></p>
      <p v-if="order.value.status_pesanan === 'siap_diambil'" class="text-sm text-green-600">Pesanan siap diambil</p>
      <p v-if="order.value.status_pesanan === 'selesai'" class="text-sm text-green-600">Proses selesai (terima bukti)</p>
      <p v-if="order.value.status_pesanan === 'dibatalkan'" class="text-sm text-red-600">Pesanan dibatalkan</p>
      <p v-if="order.value.status_pesanan === 'menunggu'" class="text-sm text-yellow-600">Menunggu pengerjaan</p>
      <p v-if="order.value.status_pesanan === 'diproses'" class="text-sm text-yellow-600">Sedang diproses</p>
      <p v-if="order.value.status_pesanan === 'finishing'" class="text-sm text-yellow-600">Finishing</p>
    </div>

    <div v-if="order.value.status_pesanan === 'siap_diambil'" class="mt-4">
      <p class="text-sm text-gray-500">Informasi Pengantaran:</p>
      <p class="text-sm">{{ order.value.informasi_antar_jemput ? order.value.informasi_antar_jemput : '—' }}</p>
    </div>
  </template>

  <div v-if="!order.value && !loading" class="alert alert-error mb-6">
    Data pesanan tidak ditemukan
  </div>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div v-if="loading" class="pt-8">
    <span>Memuat detail pesanan...</span>
  </div>

  <div class="mt-6">
    <RouterLink to="/operations/orders" class="link-underline">Kembali daftar pesanan</RouterLink>
  </div>
</div>