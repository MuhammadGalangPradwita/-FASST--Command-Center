# Google Sheets Data Relawan (Jenderal)

Spreadsheet ini menampilkan data relawan FASST (sheet **Ringkasan**, **PIC**, **MC**, **Anggota**,
dibuka lewat tombol "Google Sheets" di dashboard Jenderal) dan diperbarui otomatis dari
`https://quickcountfast.site/api/sheets/relawan`.

## 1. Buat token di server (sekali saja)

```bash
ssh -i ~/.ssh/hostinger_fasst -p 65002 u790315519@46.202.138.65
cd ~/domains/quickcountfast.site/backend
php artisan sheets:token          # buat/ganti token (token lama langsung tidak berlaku)
php artisan sheets:token --show   # lihat token yang aktif
```

Token disimpan di `backend/storage/app/sheets_token` (bukan `.env`). Simpan token ini baik-baik:
siapa pun yang memegangnya bisa membaca seluruh data relawan.

Link spreadsheet untuk tombol "Google Sheets" juga disimpan di server, bukan di repo (repo ini publik):

```bash
printf %s 'https://docs.google.com/spreadsheets/d/<ID>/edit' > storage/app/sheet_url && chmod 600 storage/app/sheet_url
```

Tanpa file ini tombol "Google Sheets" tidak muncul.

## 2. Pasang script di Google Sheets

1. Buat spreadsheet baru di Google Drive akun yang akan memegang data.
2. Menu **Extensions > Apps Script**. Hapus isi `Code.gs`, tempel seluruh isi `FasstRelawan.gs`, lalu simpan.
3. Kembali ke spreadsheet dan muat ulang halaman. Menu **FASST** akan muncul.
4. **FASST > Atur Koneksi (Token)**: tempel token dari langkah 1. Saat diminta, izinkan akses
   (Google akan menampilkan peringatan "app isn't verified": pilih *Advanced > Go to ...*).
5. **FASST > Aktifkan Auto-Refresh**: data diperbarui setiap 5 menit, walaupun sheet tidak dibuka.
   Untuk update instan, pakai **FASST > Refresh Sekarang**.

## Catatan

- Sheet dilindungi dengan peringatan. Jangan edit manual karena setiap refresh menimpa isi sheet.
  Untuk catatan sendiri, buat sheet terpisah dengan nama lain.
- Bagikan spreadsheet hanya ke email tertentu, jangan "siapa saja yang memiliki link".
- Ganti token bila bocor: jalankan `php artisan sheets:token` lalu masukkan token baru lewat
  **FASST > Atur Koneksi**.
- Interval 5 menit dipilih karena akun Google gratis dibatasi total 90 menit/hari untuk trigger
  otomatis. Kalau datanya tidak berubah, refresh hanya memperbarui jam di sheet Ringkasan.
