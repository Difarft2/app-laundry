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
import type { BiFilters, BiRow } from '@/types/bi-v2'

const auth = useAuthStore()
const loading = ref(false)
const error = ref<string | null>(null)
const items = ref<BiRow[]>([])
const summary = ref<BiRow>({})
const selected = ref<BiRow | null>(null)
const detailLoading = ref(false)
const filters = ref<BiFilters>({ condition_status: '', read_state: '', priority: '' })
const canAck = computed(() => auth.hasPermission('bi.finance.alerts.acknowledge'))
const canDismiss = computed(() => auth.hasPermission('bi.finance.alerts.dismiss'))

const load = async () => {
  loading.value = true; error.value = null
  try {
    const params: BiFilters = {}
    for (const [k, v] of Object.entries(filters.value)) if (v) params[k] = v
    const res = await biV2Api.financeP5Alerts(params)
    items.value = (res.items as BiRow[]) ?? []
    summary.value = (res.meta as unknown as BiRow) ?? {}
  } catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat alert.' }
  finally { loading.value = false }
}
const openDetail = async (row: BiRow) => {
  detailLoading.value = true
  try {
    const id = row.id as number
    await biV2Api.financeP5AlertRead(id)
    selected.value = await biV2Api.financeP5Alert(id)
    await load()
  } catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal memuat detail alert.' }
  finally { detailLoading.value = false }
}
const ack = async () => {
  if (!selected.value) return
  const reason = window.prompt('Alasan acknowledge (opsional):') ?? ''
  try { selected.value = await biV2Api.financeP5AlertAcknowledge(selected.value.id as number, { reason }); await load() }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal acknowledge.' }
}
const dismiss = async () => {
  if (!selected.value) return
  const reason = window.prompt('Alasan dismiss (wajib untuk alert kritis):') ?? ''
  try { selected.value = await biV2Api.financeP5AlertDismiss(selected.value.id as number, { reason }); await load() }
  catch (e: any) { error.value = e?.response?.data?.message ?? e?.message ?? 'Gagal dismiss.' }
}
onMounted(load)
</script>

<template>
  <AdminLayout>
    <div class="space-y-4 md:space-y-6">
      <PageBreadcrumb page-title="Pusat Alert · BI V2" />
      <BiPanel title="Pusat Alert (A3)" :subtitle="`Unread aktif: ${summary.unread_active_count ?? 0}. Status baca per user, kondisi global per episode.`">
        <div class="mb-4 flex flex-wrap items-end gap-3">
          <label class="text-sm">Status
            <select v-model="filters.condition_status" class="ml-2 rounded border px-2 py-1 dark:bg-gray-900">
              <option value="">Semua</option><option value="active">active</option><option value="acknowledged">acknowledged</option><option value="resolved">resolved</option><option value="dismissed">dismissed</option>
            </select>
          </label>
          <label class="text-sm">Baca
            <select v-model="filters.read_state" class="ml-2 rounded border px-2 py-1 dark:bg-gray-900">
              <option value="">Semua</option><option value="unread">unread</option><option value="read">read</option>
            </select>
          </label>
          <label class="text-sm">Prioritas
            <select v-model="filters.priority" class="ml-2 rounded border px-2 py-1 dark:bg-gray-900">
              <option value="">Semua</option><option value="high">high</option><option value="medium">medium</option><option value="low">low</option><option value="critical">critical</option>
            </select>
          </label>
          <Button size="sm" variant="outline" @click="load">Muat</Button>
        </div>
        <BiStatePanel v-if="error" :error="error" @retry="load" />
        <BiDataTable :rows="items" :loading="loading" :columns="[
          { key:'detected_at', label:'Terdeteksi' }, { key:'category', label:'Kategori' }, { key:'priority', label:'Prioritas', type:'badge' },
          { key:'condition_status', label:'Status', type:'badge' }, { key:'my_read_state', label:'Baca', type:'badge' },
          { key:'title', label:'Judul' }, { key:'entity_type', label:'Entitas' }, { key:'period_key', label:'Periode' },
        ]" @row-click="openDetail" />
      </BiPanel>

      <BiPanel v-if="selected" title="Detail Alert" :subtitle="`Alert #${selected.id} · ${selected.rule_key}`">
        <div v-if="detailLoading" class="text-sm text-gray-500">Memuat...</div>
        <div v-else class="space-y-3 text-sm">
          <div class="flex flex-wrap gap-2">
            <Button v-if="canAck && selected.condition_status === 'active'" size="sm" @click="ack">Acknowledge</Button>
            <Button v-if="canDismiss && ['active','acknowledged'].includes(String(selected.condition_status))" size="sm" variant="outline" @click="dismiss">Dismiss</Button>
            <a v-if="selected.source_url" :href="String(selected.source_url)" class="text-blue-600 underline" target="_self">Buka Sumber</a>
          </div>
          <div><strong>Pesan:</strong> {{ selected.message }}</div>
          <div><strong>Nilai aktual:</strong> <pre class="mt-1 overflow-auto rounded bg-gray-50 p-2 text-xs dark:bg-gray-900">{{ JSON.stringify(selected.current_values, null, 2) }}</pre></div>
          <div><strong>Intended recipient:</strong> {{ JSON.stringify(selected.intended_recipient) }}</div>
          <div><strong>Riwayat kondisi:</strong>
            <ul class="mt-1 list-disc pl-5">
              <li v-for="(ev, i) in (selected.condition_history as any[] || [])" :key="i">{{ ev.occurred_at }} — {{ ev.action }} {{ ev.from_status }}→{{ ev.to_status }} ({{ ev.actor_name }}) {{ ev.reason ? `- ${ev.reason}` : '' }}</li>
            </ul>
          </div>
        </div>
      </BiPanel>
    </div>
  </AdminLayout>
</template>
