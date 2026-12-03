<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { formatCurrency } from '@/utils/format'
import { useAuthStore } from '@/stores/auth'
import { getTask } from '@/services/operational'

const route = useRoute()
const auth = useAuthStore()

const task = ref<any>(null)
const loading = ref(false)
const loadError = ref<string | null>(null)

const taskId = computed(() => Number(route.params.id))

const canView = computed(() => auth.hasPermission('bi.logistics.view'))

const load = async (): Promise<void> => {
  if (!Number.isInteger(taskId.value) || taskId.value <= 0) {
    loadError.value = 'ID tugas tidak valid.'
    return
  }

  loading.value = true
  loadError.value = null

  try {
    const { data } = await getTask(taskId.value)
    task.value = data
  } catch (error) {
    loadError.value = 'Gagal memuat data tugas'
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
  <PageBreadcrumb :pageTitle="task.value?.id ? 'Detail Tugas ' + task.value.id : 'Detail Tugas'" :items="[{ label: 'Operasional', to: '/' }, { label: 'Antar-Jemput', to: '/operations/logistics' }, { label: task.value?.id ? String(task.value.id) : 'Detail' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <div v-if="task.value" class="p-6">
    <h1 class="text-2xl font-bold mb-4">
      Detail Tugas Antar-Jemput {{ task.value.id }}
    </h1>

    <div class="grid grid-cols-2 gap-6 mb-6">
      <div>
        <p class="text-sm text-gray-500">Order ID</p>
        <p class="font-medium">{{ task.value.order_id || '—' }}</p>
      </div>
      <div>
        <p class="text-sm text-gray-500">Status</p>
        <p class="font-medium">
          <Badge :type="task.value.status === 'menunggu' ? 'warning' : task.value.status === 'selesai' ? 'success' : 'info'">
            {{ task.value.status || '—' }}
          </Badge>
        </p>
      </div>
    </div>

    <div v-if="!canView" class="alert alert-error mb-6">
      Anda tidak memiliki izin untuk melihat detail tugas ini.
    </div>
  </div>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <a href="/operations/logistics" class="link-underline">Kembali daftar tugas</a>
  </div>
</div>
</template>