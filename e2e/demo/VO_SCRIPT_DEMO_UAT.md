# Naskah Voice-Over (VO) — Video Demo UAT Peminjaman Ruangan Lab GWM Lantai 8

- **Sinkron dengan video**: `e2e/videos/demo-uat/demo-uat-lab-booking.webm`
- **Total durasi video**: `02:01` (121 detik)
- **Target audiens**: Responden UAT (Mahasiswa, Dosen, Staf Lab, Kaprodi, dan Kepala Lab)
- **Gaya penyampaian**: Ramah, jelas, informatif, tidak terburu-buru (~130–140 kata/menit), dengan penekanan lembut pada manfaat tiap fitur.

---

## 1. Naskah VO Sinkron Timecode (Untuk Rekaman Langsung)

| Timecode | Tampilan di Layar | Naskah Voice-Over (VO) | Arahan Nada & Tempo |
| :--- | :--- | :--- | :--- |
| **00:00 – 00:08** | Halaman utama `/`, header periode aktif & Denah Lab GWM Lantai 8 | *"Halo Bapak, Ibu, dan rekan-rekan mahasiswa. Selamat datang di demo Sistem Peminjaman Ruangan Laboratorium Komputer GWM Lantai 8."* | Hangat, menyapa, senyum di suara |
| **00:08 – 00:15** | Filter Periode, Kalender Mingguan (UTS/UAS/Libur), & Legenda warna prodi | *"Tanpa perlu login terlebih dahulu, siapa pun bisa langsung mengecek periode aktif, kalender kuliah hingga pekan UTS, UAS, dan hari libur, lengkap dengan pembeda warna tiap program studi."* | Jelas, informatif, beri jeda 0,3 detik di *"hari libur"* |
| **00:15 – 00:22** | Scroll tabel 13 lab (`ADV1`–`INT2`), kapasitas & slot kosong/terisi | *"Seluruh tiga belas ruang lab beserta kapasitasnya tampil transparan dalam satu grid. Slot kuliah yang terisi maupun slot kosong terlihat jelas secara real-time."* | Mantap, tekankan *"tiga belas ruang lab"* & *"real-time"* |
| **00:22 – 00:35** | Login Visitor → pilih hari → drag slot `PROG1 (40)` `13:00–15:00` → popup biru | *"Sekarang, mari kita lihat alur pengajuan satu pintu. Setelah login sebagai peminjam, kita cukup klik dan geser langsung pada slot kosong yang tersedia—misalnya di Lab PROG1 jam satu sampai tiga siang—lalu klik Konfirmasi."* | Sedikit lebih dinamis saat drag slot |
| **00:35 – 00:46** | Form `/bookings/create`, unggah PDF, pratinjau `Siap Diajukan`, submit → status `Menunggu Kaprodi` | *"Ruangan dan jam sudah terisi otomatis. Kita tinggal melengkapi tujuan kegiatan, mengunggah surat permohonan dalam format PDF, lalu memeriksa pratinjau yang langsung memvalidasi ketersediaan slot. Begitu dikirim, statusnya langsung tercatat sebagai Menunggu Kaprodi."* | Terstruktur, tekankan *"validasi ketersediaan slot"* & *"Menunggu Kaprodi"* |
| **00:46 – 01:04** | Login Kaprodi → `/approvals` → `Detail & Proses` → pratinjau surat PDF → isi catatan → Setujui | *"Masuk ke persetujuan berjenjang tahap pertama. Kepala Program Studi melihat daftar antrean, membuka detail pengajuan, dan meninjau langsung berkas surat permohonan sebelum menyetujuinya. Dengan satu klik simpan, pengajuan otomatis diteruskan ke Kepala Lab."* | Profesional, tenang, tekankan *"otomatis diteruskan ke Kepala Lab"* |
| **01:04 – 01:17** | Login Kalab → `/approvals` → `Detail & Proses` → isi catatan teknis → Setujui | *"Pada tahap kedua, Kepala Laboratorium menerima antrean tersebut lengkap dengan catatan Kaprodi. Kepala Lab dapat menambahkan catatan koordinasi teknis, lalu mengesahkan peminjaman."* | Tegas, meyakinkan |
| **01:17 – 01:25** | Kembali ke `/` → blok biru muda `Valentino Hose - HMIF` tampil di `PROG1 (40)` | *"Hasilnya instan: jadwal yang baru disetujui langsung muncul sebagai blok biru muda di tabel utama, sehingga otomatis mencegah terjadinya jadwal bentrok."* | Antusias ringan, tekankan *"langsung muncul"* & *"mencegah terjadinya jadwal bentrok"* |
| **01:25 – 01:35** | Inbox Notifikasi Email Otomatis → klik email `Hasil Pengajuan Peminjaman Lab #1 - Diterima` | *"Di setiap tahap, sistem juga mengirim notifikasi email otomatis ke peminjam, Kaprodi, dan Kepala Lab. Isi email memuat status terbaru, detail ruangan, beserta catatan keputusan—jadi tidak perlu lagi bolak-balik menanyakan status."* | Hangat, menekankan kemudahan bagi pengguna |
| **01:35 – 01:49** | Login Visitor → `/bookings` (filter periode aktif) → Detail → `Ubah Jadwal` ke `INT2 (48)` → status `Menunggu Kalab` | *"Peminjam juga bisa memantau seluruh riwayat pada periode aktif, lengkap dengan tanggal pengajuan dan catatan keputusan. Jika ada perubahan rencana, tersedia fitur ubah jadwal atau pindah ruangan—yang langsung menuju persetujuan Kepala Lab tanpa mengulang dari awal."* | Mengalir lancar, tekankan *"tanpa mengulang dari awal"* |
| **01:49 – 02:01** | Login Kalab → `/logs` (`Log Audit & Riwayat Aktivitas`) | *"Terakhir, seluruh rangkaian aksi—mulai dari pengajuan, persetujuan Kaprodi dan Kepala Lab, hingga perubahan jadwal—terekam rapi di Log Audit untuk transparansi dan akuntabilitas penuh. Terima kasih, dan selamat mengisi kuesioner evaluasi!"* | Penutup ramah, tenang, sedikit melambat di kalimat terakhir |

---

## 2. Teks Bersih (Siap Baca Teleprompter / Copy-Paste TTS)

Halo Bapak, Ibu, dan rekan-rekan mahasiswa. Selamat datang di demo Sistem Peminjaman Ruangan Laboratorium Komputer GWM Lantai 8.

Tanpa perlu login terlebih dahulu, siapa pun bisa langsung mengecek periode aktif, kalender kuliah hingga pekan UTS, UAS, dan hari libur, lengkap dengan pembeda warna tiap program studi. Seluruh tiga belas ruang lab beserta kapasitasnya tampil transparan dalam satu grid. Slot kuliah yang terisi maupun slot kosong terlihat jelas secara real-time.

Sekarang, mari kita lihat alur pengajuan satu pintu. Setelah login sebagai peminjam, kita cukup klik dan geser langsung pada slot kosong yang tersedia—misalnya di Lab PROG1 jam satu sampai tiga siang—lalu klik Konfirmasi. Ruangan dan jam sudah terisi otomatis. Kita tinggal melengkapi tujuan kegiatan, mengunggah surat permohonan dalam format PDF, lalu memeriksa pratinjau yang langsung memvalidasi ketersediaan slot. Begitu dikirim, statusnya langsung tercatat sebagai Menunggu Kaprodi.

Masuk ke persetujuan berjenjang tahap pertama. Kepala Program Studi melihat daftar antrean, membuka detail pengajuan, dan meninjau langsung berkas surat permohonan sebelum menyetujuinya. Dengan satu klik simpan, pengajuan otomatis diteruskan ke Kepala Lab.

Pada tahap kedua, Kepala Laboratorium menerima antrean tersebut lengkap dengan catatan Kaprodi. Kepala Lab dapat menambahkan catatan koordinasi teknis, lalu mengesahkan peminjaman. Hasilnya instan: jadwal yang baru disetujui langsung muncul sebagai blok biru muda di tabel utama, sehingga otomatis mencegah terjadinya jadwal bentrok.

Di setiap tahap, sistem juga mengirim notifikasi email otomatis ke peminjam, Kaprodi, dan Kepala Lab. Isi email memuat status terbaru, detail ruangan, beserta catatan keputusan—jadi tidak perlu lagi bolak-balik menanyakan status.

Peminjam juga bisa memantau seluruh riwayat pada periode aktif, lengkap dengan tanggal pengajuan dan catatan keputusan. Jika ada perubahan rencana, tersedia fitur ubah jadwal atau pindah ruangan—yang langsung menuju persetujuan Kepala Lab tanpa mengulang dari awal.

Terakhir, seluruh rangkaian aksi—mulai dari pengajuan, persetujuan Kaprodi dan Kepala Lab, hingga perubahan jadwal—terekam rapi di Log Audit untuk transparansi dan akuntabilitas penuh. Terima kasih, dan selamat mengisi kuesioner evaluasi!

---

## 3. Menggabungkan Video + Audio VO (+ Opsional BGM) dengan `ffmpeg`

### A. Gabungkan Video `.webm` + File VO (`.mp3` / `.wav` / `.m4a`) ke `.mp4` YouTube-Ready
Loudness VO dinormalisasi ke `-14 LUFS` (standar YouTube) agar suara jernih dan nyaman didengar:

```powershell
ffmpeg -y `
  -i "e2e\videos\demo-uat\demo-uat-lab-booking.webm" `
  -i "e2e\videos\demo-uat\vo-demo-uat.mp3" `
  -map 0:v:0 -map 1:a:0 `
  -c:v libx264 -profile:v high -level 4.0 -pix_fmt yuv420p -crf 18 -preset slow -r 30 `
  -af "loudnorm=I=-14:TP=-1.5:LRA=9" `
  -c:a aac -b:a 192k -ar 48000 `
  -movflags +faststart -shortest `
  "e2e\videos\demo-uat\demo-uat-lab-booking-vo.mp4"
```

### B. Gabungkan Video + VO + Musik Latar (BGM) Lembut Auto-Ducking
Jika ingin menambahkan musik latar (misalnya lo-fi/corporate ringan bebas hak cipta), perintah ini mengecilkan BGM ke `-24 dB` dan otomatis menurunkan volumenya lagi saat suara VO berbicara:

```powershell
ffmpeg -y `
  -i "e2e\videos\demo-uat\demo-uat-lab-booking.webm" `
  -i "e2e\videos\demo-uat\vo-demo-uat.mp3" `
  -stream_loop -1 -i "e2e\videos\demo-uat\bgm.mp3" `
  -filter_complex "[1:a]loudnorm=I=-14:TP=-1.5:LRA=9,asplit=2[vo][vo_sc];[2:a]volume=0.08[bgm_low];[bgm_low][vo_sc]sidechaincompress=threshold=0.02:ratio=6:attack=25:release=300[bgm_duck];[vo][bgm_duck]amix=inputs=2:duration=first:dropout_transition=2,alimiter=limit=0.87[aout]" `
  -map 0:v:0 -map "[aout]" `
  -c:v libx264 -profile:v high -level 4.0 -pix_fmt yuv420p -crf 18 -preset slow -r 30 `
  -c:a aac -b:a 192k -ar 48000 `
  -movflags +faststart -shortest `
  "e2e\videos\demo-uat\demo-uat-lab-booking-final.mp4"
```
