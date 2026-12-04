<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import AdminLayout from '@/components/layout/AdminLayout.vue'
import BiDataTable from '@/components/main/bi/v2/BiDataTable.vue'
import BiPanel from '@/components/main/bi/v2/BiPanel.vue'
import BiStatePanel from '@/components/main/bi/v2/BiStatePanel.vue'
import { Button } from '@/components/ui/button'
import { biV2Api } from '@/services/bi-v2'
import { useAuthStore } from '@/stores/auth'
import type { BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const loading = ref(false)
const error = ref<string | null>(null)
const items = ref<BiRow[]>([])
const selected = ref<BiRow | null>(null)
const canManage = computed(() => auth.hasPermission('bi.finance.summaries.manage'))
const gen = ref<BiRow>({ summary_type: 'monthly', period_start: '', period_end: '', reason: '' })

const load = async () => {
  loading.value = true; error.value = null
  try { const res = await biV2Api.financeP5Summaries({ current_only: false, limit: 100 }); items.value = (res.items as BiRow[]) ?? [] }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat ringkasan.' }
  finally { loading.value = false }
}
const openDetail = async (row: BiRow) => {
  try { selected.value = await biV2Api.financeP5Summary(row.snapshot_id as number) }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat detail snapshot.' }
}
const generate = async () => {
  try {
    const payload: BiRow = { summary_type: gen.value.summary_type, reason: gen.value.reason }
    if (gen.value.summary_type === 'custom') { payload.period_start = gen.value.period_start; payload.period_end = gen.value.period_end }
    await biV2Api.financeP5GenerateSummary(payload)
    await load()
  } catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal generate ringkasan.' }
}
const regenerate = async () => {
  if (!selected.value) return
  const reason = window.prompt('Alasan regenerate (wajib):') ?? ''
  if (!reason.trim()) return
  try { selected.value = await biV2Api.financeP5RegenerateSummary(selected.value.snapshot_id as number, { reason }); await load() }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal regenerate.' }
}
onMounted(load)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Ringkasan Berkala · BI V2" />
      <BiPanel title="Ringkasan Berkala (A7)" subtitle="Snapshot immutable, versioned. Run biasa idempotent; regenerate membuat snapshot_version baru dengan audit.">
        <BiStatePanel v-if="error" :error="error" @retry="load" />
        <div v-if="canManage" class="mb-4 grid gap-2 rounded-lg border p-4 md:grid-cols-5 dark:border-gray-800">
          <select v-model="gen.summary_type" class="rounded border px-2 py-1 dark:bg-gray-900"><option value="daily">Harian</option><option value="weekly">Mingguan</option><option value="monthly">Bulanan</option><option value="custom">Custom</option></select>
          <input v-if="gen.summary_type==='custom'" v-model="gen.period_start" type="date" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-if="gen.summary_type==='custom'" v-model="gen.period_end" type="date" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <input v-model="gen.reason" placeholder="Alasan (opsional)" class="rounded border px-2 py-1 dark:bg-gray-900" />
          <Button size="sm" @click="generate">Generate</Button>
        </div>
        <BiDataTable :rows="items" :loading="loading" :columns="[
          { key:'generated_at', label:'Generated' }, { key:'summary_type', label:'Tipe' }, { key:'snapshot_version', label:'Versi' },
          { key:'is_current', label:'Current', type:'badge' }, { key:'status', label:'Status', type:'badge' }, { key:'trigger_type', label:'Trigger' },
        ]" @row-click="openDetail" />
      </BiPanel>

      <BiPanel v-if="selected" :title="`Snapshot #${selected.snapshot_id}`" :subtitle="`v${selected.snapshot_version} · ${selected.summary_type} · ${selected.status}`">
        <div class="mb-3 flex gap-2">
          <Button v-if="canManage && selected.is_current" size="sm" variant="outline" @click="regenerate">Regenerate</Button>
        </div>
        <div class="text-sm"><strong>Checksum:</strong> {{ selected.checksum }}</div>
        <div class="text-sm"><strong>Supersedes:</strong> {{ selected.supersedes_snapshot_id ?? '-' }}</div>
        <pre class="mt-3 max-h-96 overflow-auto rounded bg-gray-50 p-3 text-xs dark:bg-gray-900">{{ JSON.stringify(selected.payload, null, 2) }}</pre>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
