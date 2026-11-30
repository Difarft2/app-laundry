<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Sidebar, SidebarContent, useSidebar } from '@/components/ui/sidebar'
import { navItems, othersItems } from './data'
import AppSidebarHeader from './SidebarHeader.vue'
import SidebarNavGroup from './SidebarNavGroup.vue'
import SidebarWidget from './SidebarWidget.vue'
import type { MenuType, NavItem, SubItem } from './types'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const isReadOnlyRole = computed(() => auth.role === 'owner' || auth.role === 'admin')
const isKaryawan = computed(() => auth.role === 'karyawan')
const isAdmin = computed(() => auth.role === 'admin')
const isOwner = computed(() => auth.role === 'owner')

/** Menu master data yang tidak ditampilkan pada dashboard karyawan. */
const hiddenForKaryawan = new Set(['/services', '/service-times', '/payment-methods'])

const isSubItemVisible = (subItem: SubItem) =>
  !subItem.permission || auth.hasPermission(subItem.permission)

const visibleItems = (items: NavItem[]) =>
  items
    .filter((item) => {
      if (isKaryawan.value && item.path && hiddenForKaryawan.has(item.path)) {
        return false
      }

      if (item.adminOnly && !auth.hasRole('admin')) {
        return false
      }

      if (item.hiddenForRoles?.some((role) => auth.hasRole(role))) {
        return false
      }

      const subItems = item.subItemGroups?.flatMap((group) => group.items) ?? item.subItems

      if (subItems?.length && subItems.every((subItem) => !isSubItemVisible(subItem))) {
        return false
      }

      return !item.permission || auth.hasPermission(item.permission)
    })
    .map((item) => {
      // Modul operasional tetap tampil sebagai "Segera" bagi Owner/Admin,
      // sehingga tampilan mereka tidak berubah dari kondisi sebelumnya.
      if (item.karyawanOnly && isReadOnlyRole.value) {
        return {
          ...item,
          subItems: undefined,
          subItemGroups: undefined,
          disabled: true,
        }
      }

      const visibleSubItems = item.subItems?.filter(isSubItemVisible)

      // Admin dan Owner memakai submenu BI V2 berkelompok.
      const visibleGroups =
        (isAdmin.value || isOwner.value) && item.subItemGroups?.length
          ? item.subItemGroups
              .map((group) => ({ ...group, items: group.items.filter(isSubItemVisible) }))
              .filter((group) => group.items.length > 0)
          : undefined

      const filtered: NavItem = {
        ...item,
        // Badge NEW disembunyikan untuk Owner dan Admin.
        new: isReadOnlyRole.value ? undefined : item.new,
        subItems: visibleGroups
          ? undefined
          : visibleSubItems?.length
            ? visibleSubItems
            : undefined,
        subItemGroups: visibleGroups?.length ? visibleGroups : undefined,
        // Owner & Admin: klik menu induk membuka Ringkasan, tombol panah terpisah untuk submenu.
        splitNavigation:
          (isOwner.value || isAdmin.value) && item.path === '/bi/v2' ? true : undefined,
      }

      return isReadOnlyRole.value && filtered.readOnlyName
        ? { ...filtered, name: filtered.readOnlyName }
        : filtered
    })

/** Urutan kelompok fungsi sidebar Admin. Item tanpa section jatuh ke Lainnya. */
const ADMIN_SECTIONS = [
  'Operasional',
  'Master Data',
  'Keuangan',
  'Pengguna & Akses',
  'Analitik',
  'Pengaturan',
]

/** Urutan kelompok fungsi sidebar Owner. Label tampil uppercase via CSS. */
const OWNER_SECTIONS = [
  'Operasional',
  'Master Data',
  'Keuangan',
  'Pengguna & Akses',
  'Laporan & Analitik',
  'Sistem',
]

const sectionForOwner = (item: NavItem): string => {
  const name = item.name ?? ''
  const path = item.path ?? ''

  // OPERASIONAL
  if (
    name === 'Dashboard' ||
    name === 'Pesanan' ||
    name === 'Antar-Jemput' ||
    path === '/orders' ||
    path === '/pickup-delivery'
  ) {
    return 'Operasional'
  }

  // MASTER DATA
  if (name === 'Layanan' || name === 'Waktu Layanan' || name === 'Metode Pembayaran') {
    return 'Master Data'
  }

  // KEUANGAN
  if (name === 'Riwayat Pembayaran') {
    return 'Keuangan'
  }

  // PENGGUNA & AKSES
  if (name === 'Pengguna') {
    return 'Pengguna & Akses'
  }
  // Manajemen Akses hanya untuk admin, namun tetap tampil di Owner section jika terlihat
  if (name === 'Manajemen Akses' && !item.adminOnly) {
    return 'Pengguna & Akses'
  }

  // LAPORAN & ANALITIK
  if (name === 'Laporan & Histori' || name === 'BI V2') {
    return 'Laporan & Analitik'
  }

  // SISTEM
  if (name === 'Pengaturan') {
    return 'Sistem'
  }

  return 'Lainnya'
}

const menuSections = computed<{ type: MenuType; label: string; items: NavItem[] }[]>(() => {
  const main = visibleItems(navItems)
  const others = visibleItems(othersItems)

  // Admin memakai kelompok fungsi. Role lain tetap dua bagian seperti semula.
  if (isAdmin.value) {
    const grouped = new Map<string, NavItem[]>()
    for (const item of [...main, ...others]) {
      const label = item.section ?? 'Lainnya'
      grouped.set(label, [...(grouped.get(label) ?? []), item])
    }

    return [...ADMIN_SECTIONS, 'Lainnya']
      .filter((label) => grouped.has(label))
      .map((label) => ({ type: label, label, items: grouped.get(label)! }))
  }

  // Owner memakai kelompok fungsi berdasarkan kategori.
  if (isOwner.value) {
    const grouped = new Map<string, NavItem[]>()
    for (const item of [...main, ...others]) {
      const section = sectionForOwner(item)
      grouped.set(section, [...(grouped.get(section) ?? []), item])
    }

    return OWNER_SECTIONS
      .filter((label) => grouped.has(label))
      .map((label) => ({ type: label, label, items: grouped.get(label)! }))
  }

  return [
    { type: 'main', label: 'Menu', items: main },
    { type: 'others', label: isKaryawan.value ? 'Histori' : 'Lainnya', items: others },
  ]
})

const findMatchingSubmenu = (path: string) => {
  for (const section of menuSections.value) {
    for (let index = 0; index < section.items.length; index++) {
      const nav = section.items[index]
      const hasMatchingSubItem =
        nav.subItems?.some((subItem) => subItem.path === path) ||
        nav.subItemGroups?.some((group) => group.items.some((subItem) => subItem.path === path)) ||
        (nav.splitNavigation && nav.path === path)

      if (hasMatchingSubItem) {
        return { type: section.type, index }
      }
    }
  }
  return null
}

const route = useRoute()
const { open, isMobile, isHovered } = useSidebar()

const pathname = computed(() => route.path)

const showContent = computed(() => open.value || isHovered.value || isMobile.value)

const openSubmenu = ref<{ type: MenuType; index: number } | null>(
  findMatchingSubmenu(pathname.value),
)

watch(pathname, (path) => {
  openSubmenu.value = findMatchingSubmenu(path)
})

const handleSubmenuToggle = (index: number, menuType: MenuType) => {
  const prevOpenSubmenu = openSubmenu.value
  if (prevOpenSubmenu && prevOpenSubmenu.type === menuType && prevOpenSubmenu.index === index) {
    openSubmenu.value = null
    return
  }
  openSubmenu.value = { type: menuType, index }
}
</script>

<template>
  <Sidebar side="left" collapsible="icon">
    <AppSidebarHeader :show-content="showContent" />

    <SidebarContent class="overflow-y-auto px-5 duration-300 ease-linear">
      <nav class="mb-6">
        <div class="flex flex-col gap-4">
          <SidebarNavGroup
            v-for="section in menuSections"
            :key="section.type"
            :label="section.label"
            :menu-type="section.type"
            :items="section.items"
            :open-submenu="openSubmenu"
            :show-content="showContent"
            :pathname="pathname"
            @toggle-submenu="handleSubmenuToggle"
          />
        </div>
      </nav>
      <SidebarWidget v-if="showContent" />
    </SidebarContent>
  </Sidebar>
</template>
