<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { getRegion } from '@/services/operational'

const route = useRoute()
const auth = useAuthStore()

const region = ref<any>(null)
const loading = ref(false)
const loadError = ref<string | null>(null)

const regionId = computed(() => Number(route.params.id))

const canView = computed(() => auth.hasPermission('bi.regions.view'))

const load = async (): Promise<void> => {
  if (!Number.isInteger(regionId.value) || regionId.value <= 0) {
    loadError.value = 'ID wilayah tidak valid.'
    return
  }

  loading.value = true
  loadError.value = null

  try {
    const { data } = await getRegion(regionId.value)
    region.value = data
  } catch (error) {
    loadError.value = 'Gagal memuat data wilayah'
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
  <PageBreadcrumb :pageTitle="region.value?.id ? 'Detail Wilayah ' + region.value.id : 'Detail Wilayah'" :items="[{ label: 'Operasional', to: '/' }, { label: 'Wilayah', to: '/operations/regions' }, { label: region.value?.id ? String(region.value.id) : 'Detail' }]"/>

  <div v-loading="loading" class="flex min-h-[600px] items-center justify-center">
    <span>Memuat...</span>
  </div>

  <div v-if="region.value" class="p-6">
    <h1 class="text-2xl font-bold mb-4">
      Detail Wilayah {{ region.value.id }}
    </h1>

    <div class="grid grid-cols-2 gap-6 mb-6">
      <div>
        <p class="text-sm text-gray-500">Nama Wilayah</p>
        <p class="font-medium">{{ region.value.nama || '—' }}</p>
      </div>
      <div>
        <p class="text-sm text-gray-500">Level</p>
        <p class="font-medium">{{ region.value.level || '—' }}</p>
      </div>
    </div>

    <div v-if="!canView" class="alert alert-error mb-6">
      Anda tidak memiliki izin untuk melihat detail wilayah ini.
    </div>
  </div>

  <div v-if="loadError" class="alert alert-error mb-6">{{ loadError }}</div>

  <div class="mt-6">
    <a href="/operations/regions" class="link-underline">Kembali daftar wilayah</a>
  </div>
</div>
</template>