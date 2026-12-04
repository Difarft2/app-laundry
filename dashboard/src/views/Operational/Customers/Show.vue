<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { formatCurrency } from '@/utils/format'
import { useAuthStore } from '@/stores/auth'
import { getCustomer } from '@/services/operational'

const route = useRoute()
const auth = useAuthStore()

const customer = ref<any>(null)
const loading = ref(false)
const loadError = ref<string | null>(null)

const customerId = computed(() => Number(route.params.id))

const canView = computed(() => auth.hasPermission('bi.customers.view'))

const load = async (): Promise<void> => {
  if (!Number.isInteger(customerId.value) || customerId.value <= 0) {
    loadError.value = 'ID pelanggan tidak valid.'
    return
  }

  loading.value = true
  loadError.value = null

  try {
    const { data } = await getCustomer(customerId.value)
    customer.value = data
  } catch (error) {
    loadError.value = 'Gagal memuat data pelanggan'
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
  <PageBreadcrumb :pageTitle="customer.value?.id ? 'Detail Pelanggan ' + customer.value.id : 'Detail Pelanggan'" :items="[{ label: 'Operasional', to: '/' }, { label: 'Pelanggan', to: '/operations/customers' }, { label: customer.value?.id ? String(customer.value.id) : 'Detail' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <div v-if="customer.value" class="p-6">
    <h1 class="text-2xl font-bold mb-4">
      Detail Pelanggan {{ customer.value.id }}
    </h1>

    <div class="grid grid-cols-2 gap-6 mb-6">
      <div>
        <p class="text-sm text-gray-500">Nama</p>
        <p class="font-medium">{{ customer.value.nama || '—' }}</p>
      </div>
      <div>
        <p class="text-sm text-gray-500">Email</p>
        <p class="font-medium">{{ customer.value.email || '—' }}</p>
    </div>
    </div>

    <div v-if="!canView" class="alert alert-error mb-6">
      Anda tidak memiliki izin untuk melihat detail pelanggan ini.
    </div>
  </div>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <a href="/operations/customers" class="link-underline">Kembali daftar pelanggan</a>
  </div>
</div>
</template>