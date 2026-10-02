# Input Data Cepat

Aplikasi untuk menyalin kuesioner kertas ke komputer dengan keyboard, lalu menganalisisnya.
Dibangun dengan Laravel, Livewire, dan SQLite.

## Membuka aplikasi

Buka <http://127.0.0.1:8000>. Server dijalankan otomatis oleh macOS (lihat bagian Server),
jadi tidak perlu perintah apa pun.

Semua halaman meminta login. Akun dibuat lewat tautan "Buat akun" di halaman Masuk.

## Akun dan tim

Tiap akun hanya melihat survei miliknya dan survei yang dibagikan kepadanya. Pemilik
menambahkan akun lain lewat tab **Tim** dengan salah satu peran:

| Peran | Yang bisa dibuka |
|---|---|
| Pemilik | Semua tab, termasuk Tim; mengganti nama dan menghapus survei. |
| Pengelola | Semua tab kecuali Tim. |
| Penginput | Hanya layar Input. Tidak bisa melihat hasil atau mengunduh data. |

Saat beberapa orang menginput survei yang sama, daftar nama menunjukkan responden yang
sedang diisi orang lain, progres tim diperbarui tiap beberapa detik, dan jawaban yang
sudah disimpan orang lain tidak tertimpa tanpa konfirmasi.

## Alur kerja

| Tab | Kegunaan |
|---|---|
| Soal | Menyusun pertanyaan: pilihan, isian angka, atau isian teks. Skor opsi ditulis `Label \| 4`. |
| Skala | Mengelompokkan soal berskor menjadi skor total dan kategori. |
| Responden | Menempel daftar nama dari Excel; kolom tambahan dibuat dari judul kolomnya. |
| Input | Mengisi jawaban dengan keyboard. |
| Hasil | Rekap, skor skala, validitas, reliabilitas, tabel silang, korelasi, dan unduhan. |
| Tim | Menambahkan akun lain sebagai penginput atau pengelola (hanya pemilik). |

Tombol di layar Input: angka = pilih opsi, `+` = Lainnya, `0` = kosong, `Backspace` = soal
sebelumnya, `Esc` dua kali = batal, `Ctrl+Z` di kolom nama = buka lagi responden terakhir.

## Data dan cadangan

- Database: `database/database.sqlite`. Berisi data responden; tidak ikut ke git.
- Cadangan otomatis: `~/Backup-InputDataCepat/`. Dibuat paling sering sejam sekali, setiap
  ada responden yang disimpan dan lewat tugas per jam. Seratus cadangan terakhir disimpan.
- Cadangan manual: `php artisan backup:database --force`.

Memulihkan dari cadangan (server dihentikan dulu supaya berkasnya tidak sedang dipakai):

```bash
launchctl bootout gui/$(id -u)/com.inputdatacepat.server
cp ~/Backup-InputDataCepat/database-TANGGAL-JAM.sqlite database/database.sqlite
launchctl bootstrap gui/$(id -u) ~/Library/LaunchAgents/com.inputdatacepat.server.plist
```

## Server

Dua tugas macOS (launchd) di `~/Library/LaunchAgents/`:

| Berkas | Tugas |
|---|---|
| `com.inputdatacepat.server.plist` | Menjalankan server di port 8000 saat login, dan menyalakannya lagi kalau mati. |
| `com.inputdatacepat.backup.plist` | Menjalankan cadangan tiap jam. |

```bash
# Menyalakan ulang server
launchctl kickstart -k gui/$(id -u)/com.inputdatacepat.server

# Mematikan server atau cadangan per jam
launchctl bootout gui/$(id -u)/com.inputdatacepat.server
launchctl bootout gui/$(id -u)/com.inputdatacepat.backup
```

Log: `~/Library/Logs/inputdatacepat-server.log` dan `~/Library/Logs/inputdatacepat-backup.log`.

Server hanya menerima koneksi dari komputer ini sendiri (127.0.0.1).

## Lupa kata sandi

```bash
php artisan tinker --execute="App\Models\User::first()->update(['password' => 'kata-sandi-baru']);"
```

## Pengembangan

```bash
composer install
npm install && npm run build
php artisan migrate
php artisan test
```

Setelah mengubah tampilan atau JavaScript, jalankan `npm run build`.

Perhitungan statistik ada di `app/Analysis/` dan diuji terhadap nilai acuan di
`tests/Feature/AnalysisTest.php`. Pengodean khusus kuesioner TB untuk unduhan SPSS ada di
`app/Spss/Profiles/TbSurveyProfile.php`.
