<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const sections = [
  {
    name: 'Dashboard Owner',
    path: '/bi/v2/dashboard',
    permission: 'bi.finance.view',
    description: 'KPI keuangan, retensi pelanggan, dan ringkasan eksekutif.',
  },
  {
    name: 'Dashboard Operasional',
    path: '/bi/v2/dashboard/operational',
    permission: 'bi.reports.operational.view',
    description: 'Antrean, proses laundry, dan aktivitas tim.',
  },
  {
    name: 'Dashboard Kurir',
    path: '/bi/v2/dashboard/courier',
    permission: 'bi.logistics.view',
    description: 'Tugas antar-jemput dan status verifikasi landing.',
  },
  {
    name: 'Laporan',
    path: '/bi/v2/reports',
    permission: 'bi.reports.operational.view',
    description: 'Definisi RPT-01..RPT-14, tabel laporan, dan drill-down.',
  },
  {
    name: 'Laporan Operasional',
    path: '/bi/v2/reports/operational',
    permission: 'bi.reports.operational.view',
    description: 'Laporan operasional untuk karyawan.',
  },
  {
    name: 'Ekspor',
    path: '/bi/v2/exports',
    permission: 'bi.export',
    description: 'Unduh laporan dalam format PDF atau XLSX.',
  },
  {
    name: 'Pembayaran & Attempt',
    path: '/bi/v2/payments',
    permission: 'bi.payments.view',
    description: 'Riwayat pembayaran, percobaan, dan verifikasi.',
  },
  {
    name: 'Refund',
    path: '/bi/v2/refunds',
    permission: 'bi.refunds.view',
    description: 'Pengajuan, persetujuan, dan pembayaran refund.',
  },
  {
    name: 'Pengeluaran',
    path: '/bi/v2/expenses',
    permission: 'bi.expenses.view',
    description: 'Pengeluaran manual, otomatis, dan kategorinya.',
  },
  {
    name: 'Pelanggan',
    path: '/bi/v2/customers',
    permission: 'bi.customers.view',
    description: 'Data pelanggan dan tinjauan pemetaan nomor.',
  },
  {
    name: 'Region',
    path: '/bi/v2/regions',
    permission: 'bi.regions.view',
    description: 'Provinsi, kota/kabupaten, kecamatan, dan desa.',
  },
  {
    name: 'Audit',
    path: '/bi/v2/audit',
    permission: 'bi.audit.view',
    description: 'Jejak audit pembayaran, pengeluaran, refund, dan void.',
  },
]

const visibleSections = computed(() =>
  sections.filter((section) => auth.hasPermission(section.permission)),
)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="BI V2" />

      <div
        class="rounded-2xl border border-gray-200 bg-white px-5 py-5 lg:px-6 dark:border-gray-800 dark:bg-white/3"
      >
        <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">
          Business Intelligence V2
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          Seluruh data pada halaman ini berasal dari endpoint <code>/api/v2</code>. Akses tetap
          dibatasi oleh permission backend.
        </p>
      </div>

      <BiPanel title="Modul tersedia" subtitle="Hanya modul yang sesuai permission Anda yang ditampilkan.">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          <RouterLink
            v-for="section in visibleSections"
            :key="section.path"
            :to="section.path"
            class="rounded-xl border border-gray-200 bg-white px-4 py-4 transition-colors hover:border-brand-300 hover:bg-brand-50/40 dark:border-gray-800 dark:bg-white/3 dark:hover:border-brand-500/40 dark:hover:bg-brand-500/5"
          >
            <p class="text-sm font-semibold text-gray-800 dark:text-white/90">{{ section.name }}</p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ section.description }}</p>
          </RouterLink>
        </div>

        <p v-if="visibleSections.length === 0" class="text-sm text-gray-500 dark:text-gray-400">
          Tidak ada modul BI V2 yang dapat diakses oleh akun ini.
        </p>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
