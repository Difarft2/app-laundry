<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { formatCurrency } from '@/utils/format'
import { useAuthStore } from '@/stores/auth'
import { getPayment } from '@/services/operational'

const route = useRoute()
const auth = useAuthStore()

const payment = ref<any>(null)
const loading = ref(false)
const loadError = ref<string | null>(null)

const paymentId = computed(() => Number(route.params.id))

const canView = computed(() => auth.hasPermission('bi.payments.view'))
const canVerify = computed(() => auth.hasPermission('bi.payments.verify'))
const canReject = computed(() => auth.hasPermission('bi.payments.reject'))
const canExpire = computed(() => auth.hasPermission('bi.payments.expire'))
const canReopen = computed(() => auth.hasPermission('bi.payments.reopen'))

const load = async (): Promise<void> => {
  if (!Number.isInteger(paymentId.value) || paymentId.value <= 0) {
    loadError.value = 'ID pembayaran tidak valid.'
    return
  }

  loading.value = true
  loadError.value = null

  try {
    const { data } = await getPayment(paymentId.value)
    payment.value = data
  } catch (error) {
    loadError.value = 'Gagal memuat data pembayaran'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void load()
})

const handleVerify = async () => {
  if (!canVerify.value) return
  if (!window.confirm('Verifikasi pembayaran ini?')) return
  // TODO: call V2 verify endpoint
}

const handleReject = async () => {
  if (!canReject.value) return
  if (!window.confirm('Tolak pembayaran ini?')) return
  // TODO: call V2 reject endpoint
}

const handleExpire = async () => {
  if (!canExpire.value) return
  if (!window.confirm('Berlaku habis waktu pembayaran?')) return
  // TODO: call V2 expire endpoint
}

const handleReopen = async () => {
  if (!canReopen.value) return
  if (!window.confirm('Buka kembali pembayaran ini?')) return
  // TODO: call V2 reopen endpoint
}
</script>

<template>
<div class="pace-space px-4 py-6">
  <PageBreadcrumb :pageTitle="payment.value?.id ? 'Detail Pembayaran ' + payment.value.id : 'Detail Pembayaran'" :items="[{ label: 'Operasional', to: '/' }, { label: 'Pembayaran', to: '/operations/payments' }, { label: payment.value?.id ? String(payment.value.id) : 'Detail' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <div v-if="payment.value" class="p-6">
    <h1 class="text-2xl font-bold mb-4">
      Detail Pembayaran {{ payment.value.id }}
    </h1>

    <div class="grid grid-cols-2 gap-6 mb-6">
      <div>
        <p class="text-sm text-gray-500">ID Pembayaran</p>
        <p class="font-medium">{{ payment.value.id }}</p>
      </div>
      <div>
        <p class="text-sm text-gray-500">Metode Pembayaran</p>
        <p class="font-medium">{{ payment.value.method || '—' }}</p>
      </div>
    </div>

    <div v-if="!canView" class="alert alert-error mb-6">
      Anda tidak memiliki izin untuk melihat detail pembayaran ini.
    </div>

    <div v-if="canView">
      <div v-if="canVerify" class="mb-4">
        <button @click="handleVerify" class="btn btn-primary">
          Verifikasi
        </button>
      </div>
      <div v-if="canReject" class="mb-4">
        <button @click="handleReject" class="btn btn-error">
          Tolak
        </button>
      </div>
      <div v-if="canExpire" class="mb-4">
        <button @click="handleExpire" class="btn btn-warning">
          Berlaku Habis
        </button>
      </div>
      <div v-if="canReopen" class="mb-4">
        <button @click="handleReopen" class="btn btn-success">
          Buka Kembali
        </button>
      </div>
    </div>
  </div>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <a href="/operations/payments" class="link-underline">Kembali daftar pembayaran</a>
  </div>
</div>
</template>