# AquaCrab | Memasang Wi-Fi dan MQTT pada alat Elektro

[Unduh panduan PDF](output/pdf/AquaCrab-Elektro.pdf) · [Buka workspace web](AquaCrab-Web.code-workspace) · [Buka kode ESP32](firmware/esp32-stm32/src/main.cpp)

## 01 | Buka proyek yang sudah siap

**Upload cukup sekali setelah Wi-Fi dan sertifikat diisi.** Ikuti halaman 1 sampai 4 untuk praktik. Halaman 5 menunjukkan tiga tambahan kode jika kamu ingin mempelajarinya.

### Kanan · Dari tampilan Explorer bertuliskan iot

1. Simpan pekerjaanmu. Di VS Code yang menampilkan folder `iot`, klik **File > Open Folder...**. Tempel alamat ini lalu klik **Select Folder**.
```text
D:\pbl\Sistem-cerdas-tambak-kepiting\firmware\esp32-stm32
```
2. Judul Explorer sekarang **esp32-stm32**. Folder `iot` lama tetap ada di laptop. Proyek ini sudah memuat program Elektro dan tambahan MQTT. Tunggu PlatformIO selesai memuatnya.
```text
esp32-stm32
  include/           tempat dua file yang akan kamu simpan
  src/
    main.cpp         program Elektro yang sudah ditambah MQTT
  platformio.ini     pengaturan board ESP32 DOIT DevKit V1
```
3. Jika ikon PlatformIO belum ada, buka **Extensions** dengan **Ctrl+Shift+X**, cari **PlatformIO IDE** dari PlatformIO dan klik **Install**. Tekan **Win + panah kanan**.

### Kiri · Buka website dan menu server

1. Tekan **Ctrl+Shift+N** untuk jendela kedua. Pilih **File > Open Workspace from File...**, lalu buka berkas ini. Tekan **Win + panah kiri**.
```text
D:\pbl\Sistem-cerdas-tambak-kepiting\AquaCrab-Web.code-workspace
```
2. Pastikan MySQL di Laragon menyala. Panduan ini memakai website dan database AquaCrab yang sudah tersedia di laptop. Biarkan program STM32 dari Elektro tetap terpasang.

> **Sebelum lanjut** · Kiri menampilkan AquaCrab. Kanan menampilkan `include`, `src` dan `platformio.ini`. Biarkan `main.cpp` seperti semula.

## 02 | Siapkan website dan daftar alat

Gunakan Wi-Fi privat yang bisa dipakai ESP32 pada 2,4 GHz. Laptop dan ESP32 perlu saling terhubung. Internet diperlukan agar jam ESP32 bisa disesuaikan.

### Kiri · Jalankan tiga tugas

1. Di Windows buka **Settings > Network & internet > Wi-Fi**. Klik jaringan aktif. Salin **IPv4 address** laptop. `192.168.100.101` di panduan ini hanya contoh.
2. Di VS Code kiri klik **Terminal > Run Task...**. Cari tugas pertama di bawah, pilih, tempel IP dan tekan **Enter**. Tunggu tanda siap. Ulangi untuk tugas kedua dan ketiga memakai IP yang sama.
```text
AquaCrab 1 - Broker    tunggu tulisan running
AquaCrab 2 - Elektro   tunggu MQTT terhubung
AquaCrab 3 - Web       tunggu alamat website dengan port 8011
```
Pilih **Elektro** untuk tugas nomor 2. Pilihan **Suhu** dipakai pada proyek DS18B20. Biarkan tiga terminal berjalan selama pengujian.

### Browser · Isi formulir satu kali

1. Buka [Perangkat Saya](http://127.0.0.1:8011/perangkat) di browser laptop. Masuk dengan akun **Teknisi**.
```text
http://127.0.0.1:8011/perangkat
```
2. Untuk alat baru, klik **Tambah Perangkat Baru**. Isi nama, lokasi dan pemilik. Jika pendaftarannya masih menunggu, pilih **Lanjutkan pendaftaran** dan buka kode alat yang sama.
3. Untuk alat baru, pilih **pH** dan **Kekeruhan** jika kedua probe terpasang. Kode Elektro ini membaca dua sensor tersebut. Klik **Lanjut ke koneksi**.
4. Pada **Koneksi**, periksa alamat broker sesuai IPv4 laptop dengan port `8883`. Klik **Unduh konfigurasi firmware**. Salin kode `AQ-` beserta 20 karakter setelahnya di samping nama perangkat.

> **Sebelum lanjut** · Ada `aquacrab_local.h` di Downloads dan kode perangkat di formulir. Biarkan tab Koneksi terbuka.

## 03 | Simpan dua file dan isi Wi-Fi

Kedua file akan disimpan di folder `include` di jendela kanan. Jika sudah ada konfigurasi alat lain, simpan cadangannya di luar proyek sebelum mengganti file.

### Kiri · Buat sertifikat untuk kode tadi

1. Klik **Terminal > Run Task... > AquaCrab 4 - Sertifikat**. Masukkan IP laptop dan kode `AQ-...` saat diminta. Tugas ini selesai sendiri dan menampilkan dua lokasi file.
2. Tekan **Win+E**, lalu **Ctrl+L**. Tempel alamat berikut. Ganti IP dengan IP laptopmu dan tekan **Enter**. Aktifkan **View > Show > File name extensions** agar akhiran file terlihat.
```text
%LOCALAPPDATA%\AquaCrab\mqtt-lab\192.168.100.101
```
3. Di browser pada **Sertifikat publik perangkat**, pilih file yang namanya sama dengan kode alat dan berakhir `.crt`. Broker di langkah 02 sudah mengatur izin topik. Centang izin **ACL** untuk broker itu lalu klik **Catat dan uji koneksi**. Biarkan status **Menunggu**.

### Kanan · Gunakan Save As dua kali

Tekan **Ctrl+O**, pilih file asal, lalu tekan **Ctrl+Shift+S**. Masuk ke `esp32-stm32\include` dan simpan dengan nama tujuan. Ulangi untuk file kedua.

```text
Asal                              Nama di dalam include
Downloads\aquacrab_local.h        aquacrab_local.h
Folder sertifikat\AQ-<kode>.h     aquacrab_tls_local.h
```

### Kanan · Buka include/aquacrab_local.h

Ganti isi tanda petik pada dua baris berikut dengan Wi-Fi milikmu. Tekan **Ctrl+S**. Pertahankan IP, kode alat, port dan baris lain hasil unduhan.

```cpp
constexpr char WIFI_NETWORK[] = "NAMA_WIFI";
constexpr char WIFI_KEY[] = "KATA_SANDI_WIFI";
```

> **Sebelum lanjut** · Hanya file publik `.crt` yang masuk ke web. Jangan bagikan file `.key` atau dua file lokal di `include`. Bila sertifikat sudah tercatat, gunakan kembali file `.h` aslinya.

## 04 | Upload ke ESP32 dan cek hasil

Colokkan kabel USB data ke ESP32 pada alat Elektro. Pastikan STM32 juga menyala. Pilih port milik ESP32 jika diminta. Di laptop ini port CH340 pernah terdeteksi sebagai COM8.

### Kanan · Klik tiga tombol secara berurutan

Klik ikon **PlatformIO** di sisi kiri VS Code kanan. Buka **PROJECT TASKS > esp32doit-devkit-v1 > General**. Tutup Serial Monitor lama jika masih terbuka.

Jika panel ini sulit ditemukan, klik **Terminal > Run Task...** di kanan. Cari **PlatformIO** lalu pilih nama tugas di bawah satu per satu.

1. **Build** · Tunggu tulisan `SUCCESS`. Ini memeriksa program sebelum dikirim.
2. **Upload** · Klik sekali dan tunggu `SUCCESS`. Program di ESP32 akan diganti. Jangan lepas kabel selama proses ini.
3. **Monitor** · Gunakan kecepatan `115200`. Tekan tombol **EN** di ESP32 sekali jika ingin melihat pesan sejak awal.

### Kanan · Baca hasil di Monitor

```text
[WiFi] Terhubung. Menunggu waktu NTP.
[MQTT] Terhubung ke crab/AQ-.../telemetry
[MQTT] PUBACK diterima.
```
**PUBACK** berarti server MQTT menerima pesan. Cari juga angka pH dan kekeruhan dalam NTU. Pesan MQTT tetap bisa sampai walaupun sensor belum mengirim angka.

### Browser · Buktikan datanya masuk

1. Pada **Uji**, tunggu satu atau dua kali pengiriman, biasanya sekitar 1-2 menit. Untuk dua probe, tunggu **Data sensor** valid dan **Sensor aktif 2 dari 2**.
2. Klik **Selesaikan Pendaftaran > Buka dashboard**. Cocokkan pH dan kekeruhan dengan bacaan Monitor pada waktu yang sama.

> **Besok saat alat dinyalakan** · Jika pengaturan sama, nyalakan MySQL, tiga tugas di halaman 2 dan alat. ESP32 menyimpan program. Data dikirim lewat Wi-Fi dan MQTT.

## 05 | Di mana kode ditambahkan?

**Untuk dipelajari.** Ketiga baris ini sudah ada di `esp32-stm32/src/main.cpp`. Gunakan **Ctrl+F** untuk mencarinya. Jangan tempel dua kali. Nomor baris mengikuti versi panduan ini.

### A · Baris 67, setelah deklarasi ch

Baris `#include` memanggil file tambahan setelah data sensor didefinisikan.
```cpp
static Channel ch[CH_COUNT];

#include "AquaCrabMqtt.h"
```

### B · Baris 345, di akhir setup()

Tambahkan `begin()` setelah pengaturan awal, tepat sebelum kurung penutup `setup()`. Fungsi ini mulai menyambungkan Wi-Fi.
```cpp
  lastSummaryMs = millis();
  AquaCrabMqtt::begin();
}
```

### C · Baris 381, di dalam loop()

Letakkan `poll()` setelah blok `while` pembacaan STM32 selesai, sebelum pemeriksaan `SUMMARY_MS`. Fungsi ini memeriksa koneksi dan jadwal pengiriman.
```cpp
  AquaCrabMqtt::poll();

  if ((millis() - lastSummaryMs) >= SUMMARY_MS)
```

### Dua file yang menjalankan tambahan ini

- `include/AquaCrabMqtt.h` mengatur Wi-Fi, sertifikat, koneksi MQTT dan pengiriman ke topik `crab/AQ-.../telemetry`.
- `include/AquaCrabFrame.h` menyusun pH dan kekeruhan dari STM32 menjadi pesan yang dibaca website. Empat parameter lain tetap kosong.

> **Jika membuka kode asli Elektro** · Tiga baris di atas memerlukan kedua file tambahan dan dua file konfigurasi halaman 3. Biarkan `SELF_TEST` bernilai `0`.

## 06 | Kalau belum berhasil

Cari gejala pertama yang sesuai. Cukup periksa bagian tersebut sebelum mengulang Upload atau pendaftaran.

### Website dan PlatformIO

- **Menu AquaCrab 2 - Elektro hilang** · Buka berkas `AquaCrab-Web.code-workspace` lewat menu di halaman 1 pada jendela kiri. Gunakan **Terminal > Run Task...**.
- **Broker belum dikonfigurasi** · Buka web melalui port `8011` dari tugas Web. Pastikan ketiga tugas memakai IP Wi-Fi laptop yang sama.
- **Upload berhenti di Connecting** · Tutup Monitor. Periksa kabel data dan port USB ESP32. Jika perlu, tahan **BOOT** saat Connecting lalu lepas saat muncul Writing.

### Ada pesan di Monitor, tetapi sensor belum tampil

- **MQTT Nonaktif** · Cek nama kedua file di `include`. Hindari akhiran `(1)`, `.txt` atau `.example.h` pada file lokal. Cek Wi-Fi, lalu Build dan Upload setelah mengedit.
- **Menunggu waktu NTP** · Periksa internet agar jam ESP32 dapat disesuaikan. Jika MQTT belum terhubung, cek IP broker, port 8883 dan pasangan sertifikat alat.
- **frame_ok=0** · ESP32 belum menerima data yang dikenali dari STM32. Minta tim Elektro memeriksa pengiriman STM32 dan jalur PC6 ke GPIO16, GND bersama serta kecepatan 115200 sesuai kode asli.
- **PUBACK ada, web tetap menunggu** · Di kiri cek tugas Elektro mendengarkan `crab/+/telemetry`. Cocokkan kode perangkat dan klik **Uji ulang** setelah satu interval.
- **Sensor aktif 0 dari 2** · Lihat apakah Monitor menampilkan angka atau pesan gagal baca. Data probe yang sudah lebih dari 10 detik tanpa pembaruan valid akan dikirim sebagai nilai kosong.

### Kenapa folder iot saya tidak punya include?

Folder `iot` di gambarmu adalah proyek lain. Di Explorer kanan, periksa judul folder. Kalau masih tertulis `iot`, ulangi **File > Open Folder...** di halaman 1. Di dalam `esp32-stm32` sudah ada folder `include` dan kode tambahan.

> **Setelah selesai** · Hentikan tiap tugas server dengan **Ctrl+C** bila sudah tidak dipakai. Simpan folder sertifikat. Pergantian IP laptop bisa memerlukan penyesuaian konfigurasi dan sertifikat.

### Berkas kode lengkap di proyek

[Buka main.cpp](firmware/esp32-stm32/src/main.cpp) · [Buka AquaCrabMqtt.h](firmware/esp32-stm32/include/AquaCrabMqtt.h) · [Buka AquaCrabFrame.h](firmware/esp32-stm32/include/AquaCrabFrame.h) · [Buka platformio.ini](firmware/esp32-stm32/platformio.ini)
