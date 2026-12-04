# OPENING BALANCES UI ASSESSMENT

**Project:** Pemuda Laundry Management System  
**Phase:** Tahap 3B — Opening Balances UI Assessment  
**Date:** 3 December 2026  
**Purpose:** Audit endpoint saldo awal yang tersedia, kesesuaian service frontend, dan penilaian UI.

---

## 1. BACKEND ENDPOINTS AUDIT

Hasil pemeriksaan pada `backend/routes/api/v2/finance.php` dan `OpeningBalanceController.php`:

| Method | Endpoint | Controller Action | Status |
|--------|----------|-------------------|--------|
| **POST** | `/cash-accounts/{cashAccount}/opening-balance` | `OpeningBalanceController@store` | ✅ Tersedia |
| **POST** | `/opening-balances/{openingBalance}/correct` | `OpeningBalanceController@correct` | ✅ Tersedia |
| **GET** | `/saldo-awal` | *Tidak ada* | ❌ **TIDAK ADA** |
| **GET** | `/opening-balances` | *Tidak ada* | ❌ **TIDAK ADA** |

**Kesimpulan Endpoint:**
Backend **hanya menyediakan** endpoint pencatatan (*store*) dan koreksi (*correction*) saldo awal yang terikat pada akun kas tertentu. Backend **tidak memiliki** endpoint untuk menampilkan daftar (*listing*) seluruh saldo awal secara global.

---

## 2. FRONTEND SERVICE ASSESSMENT

Pada `dashboard/src/services/bi-v2.ts`:

```typescript
/** Saldo Awal – listing tidak tersedia di backend, hanya create/correction via POST. */
saldoAwal: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
  pagedOf<BiRow>([]),
```

### Penilaian:
- Service mengembalikan array kosong `[]` yang dibungkus dengan format paged.
- Hal ini dilakukan karena tidak adanya endpoint `GET /saldo-awal` di backend.
- **Risiko:** Pengguna yang membuka halaman Saldo Awal akan melihat tabel kosong ("Belum ada data saldo awal"), yang dapat disalahartikan bahwa **belum ada saldo awal yang dicatat di sistem**, padahal data tersebut mungkin ada di database namun tidak dapat dibaca melalui endpoint listing tersebut.

---

## 3. UI ASSESSMENT (`SaldoAwal.vue`)

- **Daftar/Listing:** Mengandalkan pemanggilan `biV2Api.saldoAwal()` yang mengembalikan data kosong. Akibatnya, tabel daftar saldo awal selalu kosong.
- **Form Create/Correction:** 
  - Backend memiliki endpoint `POST /cash-accounts/{cashAccount}/opening-balance` dan koreksi.
  - Namun, form interaktif di UI belum diimplementasikan secara penuh.
- **Kepatuhan Batasan:** Sesuai instruksi Owner, **tidak ada** endpoint baru yang dibuat, **tidak ada** backfill, dan **tidak ada** pengisian saldo asumsi.

---

## 4. REKOMENDASI UI

1. **Pemberitahuan Informasi (Banner/Alert):**
   Tambahkan catatan informatif di halaman `SaldoAwal.vue` yang menyatakan:
   > *"Catatan: Daftar saldo awal tidak tersedia melalui API listing. Pencatatan dan koreksi saldo awal dilakukan langsung melalui detail akun kas masing-masing."*
2. **Integrasi Form Melalui Detail Akun:**
   Alih-alih membuat halaman listing global untuk saldo awal yang tidak didukung endpoint, arahkan interaksi saldo awal ke halaman detail masing-masing akun kas (`/bi/v2/finance/cash-accounts/{id}`) di mana endpoint POST create/correction tersedia.
3. **Hindari Saldo Asumsi:**
   Jangan pernah melakukan backfill atau membuat data dummy untuk mengisi tabel.

---

**Report prepared for Owner evaluation.**