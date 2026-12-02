# MineKomik 🎮📖

Website komik **tema Minecraft**. Admin bisa menambah komik, **menempelkan komik/foto sendiri** (upload file, **tempel gambar dari clipboard Ctrl+V**, atau paste URL gambar), dan mengelola chapter.

Dibuat dengan **PHP 8 + CSS pixel murni** (tanpa framework, tanpa database, tanpa internet). Cocok untuk Laragon.

Pemilik / pencipta: **Panca Satya Nugraha** (konstanta `SITE_OWNER` di `lib.php`).

## Cara menjalankan (Laragon)

1. Letakkan folder ini di `C:\laragon\www\komik-minecraft`.
2. Pastikan Laragon Apache + PHP aktif.
3. Buka **http://localhost/komik-minecraft** (halaman publik komik).
4. Admin: **http://localhost/komik-minecraft/admin.php**

## Login admin

- Password default: `admin`
- **Segera ganti** di *Admin → Pengaturan → Ganti password admin*.
- Password disimpan sebagai hash bcrypt di `data/admin.json`.

## Cara menempelkan komik/foto sendiri

**Cover komik:**
- *Admin → Tambah Komik* → isi judul → pilih salah satu:
  - **Upload file** gambar (JPG/PNG/GIF/WEBP/BMP),
  - **Tempel Ctrl+V** gambar dari clipboard ke kotak "Tempel di sini",
  - **Paste URL** gambar (`https://...`).

**Halaman chapter komik:**
- *Admin → Kelola komik → Tambah Chapter* → nomor & judul → pilih salah satu/lebih cara:
  1. **Upload banyak file** sekaligus,
  2. **Tempel Ctrl+V** (screenshot/gambar) ke kotak paste — bisa berkali-kali, hapus kalau keliru,
  3. **Paste URL** gambar, satu per baris.
- Kalau ada halaman yang sudah ada, centang **hapus** untuk membuangnya.

Gambar hasil tempel/upload disimpan di `uploads/` dengan nama acak. Tipe diamankan (hanya gambar sungguhan; **SVG tidak diizinkan** untuk upload admin). Eksekusi PHP di `uploads/` & `data/` diblokir via `.htaccess`.

## Struktur

```
komik-minecraft/
├── index.php            # halaman publik: beranda, detail komik, reader chapter
├── admin.php            # panel admin (login, komik, chapter, pengaturan)
├── api.php              # AJAX upload gambar clipboard (butuh login + CSRF)
├── lib.php              # fungsi bersama (data JSON, upload, auth, template)
├── assets/
│   ├── css/style.css    # tema Minecraft pixel
│   ├── js/admin.js      # paste Ctrl+V + upload + preview
│   └── sample/          # komik contoh SVG (Petualangan Steve & Creeper)
├── data/                # comics.json, admin.json  (dibuat otomatis)
└── uploads/             # gambar yang ditempel admin (dibuat otomatis)
```

## Menyimpan ke GitHub

`.gitignore` sudah mengecualikan `data/` & `uploads/`. Folder `data/` & `uploads/` dibuat otomatis oleh app. Kode siap di-push; **hosting PHP** dibutuhkan (GitHub Pages tidak menjalankan PHP).

## Catatan

- Data komik disimpan di `data/comics.json`. Backup file ini + `uploads/`.
- Belum multi-user; satu akun admin.
- Tema "Minecraft" untuk gaya visual; **tidak berafiliasi dengan Mojang/Microsoft**.
# komikpanca
