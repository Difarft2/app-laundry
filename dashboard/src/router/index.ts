
  ],
})

router.beforeEach(async (to) => {
  const settings = useSettingsStore(pinia)
  document.title = to.meta.title ? `${to.meta.title} | ${settings.namaApp}` : settings.namaApp

  const auth = useAuthStore(pinia)

  if (to.meta.public) {
    // Sudah login lalu membuka halaman masuk: alihkan ke dashboard.
    if (to.name === 'Signin' && auth.token) {
      await auth.ensureLoaded()

      if (auth.isAuthenticated) {
        return { name: 'Dashboard' }
      }
    }

    return true
  }

  if (!auth.token) {
    return { name: 'Signin', query: { redirect: to.fullPath } }
  }

  await auth.ensureLoaded()

  if (!auth.isAuthenticated) {
    return { name: 'Signin', query: { redirect: to.fullPath } }
  }

  if (to.meta.adminOnly && !auth.hasRole('admin')) {
    return { name: 'Forbidden' }
  }

  if (to.meta.karyawanOnly && !auth.hasRole('karyawan')) {
    return { name: 'Forbidden' }
  }

  if (to.meta.permission && !auth.hasPermission(to.meta.permission)) {
    return { name: 'Forbidden' }
  }

  return true
})
export default router
