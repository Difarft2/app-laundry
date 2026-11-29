<script setup lang="ts">
import ScopedDashboard from './ScopedDashboard.vue'
</script>

<template>
  <ScopedDashboard
    scope="owner"
    title="Dashboard Owner · BI V2"
    description="Pendapatan aktual sudah termasuk penyesuaian refund; nilai refund dihitung pada paid_at. Selisih Pendapatan dan Pengeluaran = pendapatan aktual − pengeluaran berlaku."
  />
</template>
