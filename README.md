# BAHASAQU - Sistem Informasi Manajemen Kelas Bahasa Asrama

PHP Native + MySQL (PDO) + Bootstrap 5. Berjalan di XAMPP/Laragon (PHP 8.1 atau lebih baru).

## Cara memasang
1. Salin folder `BAHASAQU` ke `htdocs` (XAMPP) atau `www` (Laragon).
2. Buka phpMyAdmin, impor **`database/bahasaqu.sql`** (otomatis membuat database `bahasaqu`).
3. Cek `config/database.php` (bawaan XAMPP: user `root`, password kosong).
4. Buka `http://localhost/BAHASAQU/setup.php` untuk membuat akun admin pertama. Setelah itu halaman ini terkunci sendiri; hapus filenya.
5. Login di `http://localhost/BAHASAQU/login.php`.

Akun mahasiswa dan ustazah dibuat oleh admin (menu Data Mahasiswa / Data Ustazah). Pendaftaran mandiri dinonaktifkan.

## Data contoh (opsional)
Jalankan dari terminal di folder proyek: `php database/seed.php --fresh`, lalu `php database/reset_admin.php`
(admin / `Admin#2026`). Seeder mengisi 1 admin, 2 ustazah (`pengurus_eng`, `pengurus_arb`), dan 57 mahasiswa (`mhs001` dst.).
Hapus `seed.php` dan `reset_admin.php` jika dipasang di server online.

## Database lama
- Dari v2: impor `bahasaqu.sql`, lalu jalankan `database/migrasi_v3.sql` sekali.
- Dari v3 ke versi ini (v4): jalankan `database/migrasi_v4.sql` sekali (menambah kolom tautan tugas dan pengaturan asrama).

## Yang berubah di versi ini
- **Admin** disederhanakan jadi 6 menu: Dashboard, Pengguna (tab Mahasiswa/Ustazah), Kelas & Jadwal (tab Kelas/Jadwal/Pertemuan), Laporan (tab Per kelas/Per mahasiswa), Pengaturan, Pengumuman.
- **Dasbor ustazah** dirapikan (sapaan Arab rata kanan dengan font Arab) dan **absensi langsung diisi dari dasbor**: pilih pertemuan, tandai H/I/S/A, simpan. Kelas yang belum punya pertemuan hari ini bisa dimulai dengan satu tombol.
- **Dasbor mahasiswa** diringkas; bagian Tugas punya **unggah file** dan **tautan** (Drive, YouTube, dsb.) langsung di dasbor.
- **Perizinan** menyatu dengan pembayaran QRIS. Setiap izin punya **surat izin otomatis untuk asrama putri** (`surat.php`), terisi dari data mahasiswa, dengan pratinjau langsung saat mengisi form dan tombol cetak/simpan PDF. Nama asrama dan penerima surat diatur di menu Pengaturan.
- Dibuang: berkas dasbor ganda (`dasbor.php`), folder `ustazah/`, 5 grafik dan panel yang jarang dipakai di dasbor ustazah/mahasiswa, menu Pembayaran/Pengumpulan/Rekap/Manajemen Pengguna/Notifikasi dari sidebar (fungsinya pindah ke halaman induk atau ikon lonceng).
