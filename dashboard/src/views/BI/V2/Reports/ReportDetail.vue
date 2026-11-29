<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import ReportsWorkspace from './ReportsWorkspace.vue'

const route = useRoute()
const reportId = computed(() => {
  const value = route.params.report
  return Array.isArray(value) ? (value[0] ?? '') : (value ?? '')
})
</script>

<template>
  <ReportsWorkspace title="Detail Laporan · BI V2" :initial-report="reportId" />
</template>
