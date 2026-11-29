<script setup lang="ts">
import type { BiDashboardSection } from '@/types/bi-v2'
import BiDataTable from './BiDataTable.vue'
import BiPanel from './BiPanel.vue'

defineProps<{ section: BiDashboardSection }>()
</script>

<template>
  <BiPanel :title="section.title" padded>
    <BiDataTable :rows="section.rows" dense />
  </BiPanel>
</template>
