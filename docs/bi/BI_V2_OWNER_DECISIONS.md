# Keputusan Owner Tambahan Implementasi V2

Tanggal: 2026-11-29. Keputusan ini melengkapi `BI_AUDIT_DECISION_LOG.md` dan tidak mengubah PRD resmi.

| ID | Konteks | Keputusan Owner |
|---|---|---|
| Q-31 | Dana diterima pada attempt pembayaran kedaluwarsa bertentangan dengan plafon refund `amount_applied`. | Refund dicatat sebagai kelas khusus `jenis_refund = expired_funds`, dikecualikan dari plafon, tetap memerlukan approval Owner karena `paid_at`, tetap masuk F-11/R-02 dan mengurangi F-12, dengan penanda jenis refund. |
| Q-32 | C-05 retention belum memiliki grain dan observation window. | Kohort bulanan berdasarkan `customer_id` dan first valid order; observation window bulan berikutnya (M+1); returning = minimal satu order valid pada M+1. Kohort yang window-nya belum lengkap diberi status `Belum final`. |
| Q-33 | F-12 lintas periode dan perlakuan refund. | Refund dipotong pada periode `paid_at`; F-12 boleh negatif; UI menyebut "sudah termasuk penyesuaian refund"; F-04 periode asal tidak direstate. |
| Q-34 | Bukti serah terima dan actor completion belum didefinisikan. | Wajib bukti file/nomor referensi handover dan nama penerima. Kurir mengonfirmasi `delivery`; kasir/outlet mengonfirmasi `dropoff`/`pickup_outlet`. |
| Q-35 | Kedalaman master region. | Provinsi → kota/kabupaten → kecamatan wajib; desa/kelurahan opsional dan tidak menjadi syarat KPI. |
| Q-36 | Status legacy dan `proses_laundry`. | V2 hanya memakai status baru untuk transaksi baru. Status lama dan `proses_laundry` dibiarkan read-only tanpa backfill atau auto-mapping. |

Keputusan ini sudah dimasukkan ke `docs/bi/BI_V2_INTERNAL_CONTRACT.md` sebagai kontrak implementasi.
