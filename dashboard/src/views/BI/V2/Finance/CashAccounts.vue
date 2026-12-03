<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { LoaderCircleIcon } from '@/icons/layout'
import { useAuthStore } from '@/stores/auth'
import { biV2Api } from '@/services/bi-v2'
import { formatCurrency } from '@/utils/format'
import { useBiV2Store } from '@/stores/biV2'

const auth = useAuthStore()
const store = useBiV2Store()

const cashAccounts = ref<any[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const load = async (): Promise<void> => {
  loading.value = true
  loadError.value = null

  try {
    const result: any = await biV2Api.cashAccounts()
    cashAccounts.value = result.data ?? []
  } catch (error) {
    loadError.value = 'Gagal memuat daftar akun kas'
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
  <PageBreadcrumb :pageTitle="cashAccounts.length > 0 ? 'Daftar Akun Kas' : 'Daftar Akun Kas'" :items="[{ label: 'Keuangan', to: '/bi/v2/finance/dashboard' }, { label: 'Akun Kas' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <template v-if="loading">
    <div class="text-center text-gray-500">Memuat daftar akun kas...</div>
  </template>

  <template v-if="!loading">
    <div v-if="cashAccounts.length === 0" class="p-6 text-center text-gray-500">
      Belum ada data akun kas
    </div>

    <div v-if="cashAccounts.length > 0" class="p-6">
      <table class="w-full collapse">
        <thead>
          <tr class="border-b border-gray-200">
            <th class="p-4 text-left text-sm font-medium text-gray-500">#</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Nama Akun</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Jenis</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Saldo</th>
            <th class="p-4 text-left text-sm font-medium text-gray-500">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(account, index) in cashAccounts" :key="account.id" class="border-b">
            <td class="p-4">{{ index + 1 }}</td>
            <td class="p-4">{{ account.name ?? '—' }}</td>
            <td class="p-4">{{ account.type ?? '—' }}</td>
            <td class="p-4">
              <Badge :color="account.balance >= 0 ? 'success' : 'error'">
                {{ formatCurrency(account.balance) }}
              </Badge>
            </td>
            <td class="p-4">
              <RouterLink :to="'/bi/v2/finance/cash-accounts/' + account.id" class="link-underline text-sm text-primary">Detail</RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="cashAccounts.length === 0 && !loading" class="p-6 text-center text-gray-500">
      Belum ada data akun kas
    </div>
  </template>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <RouterLink to="/bi/v2/finance/dashboard" class="link-underline">Kembali ke dashboard</RouterLink>
  </div>
</div>
</template>
