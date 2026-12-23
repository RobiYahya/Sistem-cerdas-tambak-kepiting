# AquaCrab | ESP32 dan sensor suhu

Panduan praktik Windows untuk ESP32 DOIT DevKit V1 dan DS18B20 tiga kabel. Mulai dengan ESP32 baru dan proyek AquaCrab yang sudah berjalan di laptop.

[Versi PDF](output/pdf/Panduan-ESP32-AquaCrab.pdf) · [Workspace web](AquaCrab-Web.code-workspace) · Di VS Code, tekan **Ctrl+Shift+V** untuk membaca panduan ini dengan tampilan rapi.

## 01 | Buka dua jendela VS Code

Gunakan ESP32 DOIT DevKit V1 dan DS18B20 tiga kabel. Saat ujung sensor dihangatkan, angka suhu di dashboard AquaCrab akan ikut berubah.

| Jendela kiri | Jendela kanan |
| --- | --- |
| **1 · AquaCrab Web** | **2 · PlatformIO** |
| Menjalankan server dan membuat sertifikat. | Mengisi Wi-Fi dan mengunggah program ke ESP32. |

### Kiri · Buka workspace website

1. Di VS Code pilih **File > Open Workspace from File...**. Pilih berkas berikut dari folder proyek. Menu tugas AquaCrab akan ikut dimuat.
```text
D:\pbl\Sistem-cerdas-tambak-kepiting\AquaCrab-Web.code-workspace
```
2. Tekan **Win + panah kiri**. Biarkan jendela ini terbuka. Nanti gunakan satu tab browser untuk formulir dan dashboard. Pindah ke sana dengan **Alt+Tab**.

### Kanan · Buka firmware sensor suhu

1. Tekan **Ctrl+Shift+N** untuk membuka jendela VS Code kedua. Pilih **File > Open Folder...**, pilih folder berikut, lalu klik **Select Folder**.
```text
D:\pbl\Sistem-cerdas-tambak-kepiting\firmware\esp32-ds18b20
```
2. Tekan **Win + panah kanan**. Buka **Extensions** dengan **Ctrl+Shift+X**. Cari **PlatformIO IDE** dari PlatformIO. Klik **Install** jika belum terpasang.
3. Tunggu PlatformIO selesai menyiapkan proyek. Gunakan proyek yang sudah ada. Biarkan `main.cpp` dan `platformio.ini` seperti semula.

[Membuka workspace VS Code](https://code.visualstudio.com/docs/editing/workspaces/multi-root-workspaces) · [Memasang PlatformIO di VS Code](https://docs.platformio.org/en/latest/integration/ide/vscode.html)

> **Cek sebelum lanjut** · Di kiri terlihat folder `scripts`. Di kanan terlihat `platformio.ini`, `include` dan `src` langsung di Explorer.

## 02 | Pasang sensor di D4

Lepaskan kabel USB dari ESP32 sebelum memasang atau mengubah kabel. Siapkan sensor tiga kabel, resistor 4,7 kΩ dan kabel USB yang mendukung transfer data.

### Cocokkan fungsi kabel dengan pin

| Kabel DS18B20 | Pin ESP32 | Fungsi |
| --- | --- | --- |
| VDD / VCC | 3V3 | Daya untuk sensor |
| DATA / DQ | D4 / GPIO4 | Mengirim suhu |
| GND | GND | Jalur ground |

**Resistor 4,7 kΩ** menghubungkan jalur DATA dengan 3V3. Pasang satu kaki pada jalur D4 dan kaki lainnya pada jalur 3V3. Jika sudah terpasang seperti ini, cukup periksa sambungannya.

```text
DS18B20                         ESP32
VDD  -----------------+-------- 3V3
                      |
                   [4,7 kΩ]
                      |
DATA -----------------+-------- D4
GND  -------------------------- GND
```

Ikuti label atau diagram dari penjual sensor untuk mengenali kabel. Warna bisa berbeda. Pastikan 3V3 dan GND tidak tersambung langsung.

### Sambungkan ESP32 ke laptop

1. Colokkan USB. Klik kanan tombol Start Windows, pilih **Device Manager > Ports (COM & LPT)**. Catat port yang muncul, misalnya **USB-SERIAL CH340 (COM8)**.
2. USB memberi daya dan dipakai untuk memasukkan program. Setelah program berjalan, ESP32 mengirim suhu melalui Wi-Fi ke server MQTT di laptop.

[Skema DS18B20 dari Analog Devices](https://www.analog.com/media/en/technical-documentation/data-sheets/ds18b20.pdf) · [Board DOIT di PlatformIO](https://docs.platformio.org/en/latest/boards/espressif32/esp32doit-devkit-v1.html)

> **Cek sebelum lanjut** · Ketiga kabel sudah cocok dan port USB muncul. Jika port belum terlihat, coba kabel data lain sebelum mengatur website.

## 03 | Nyalakan server di kiri

Gunakan laptop yang sudah memiliki PHP, OpenSSL, Mosquitto dan database AquaCrab. Buka Laragon dan pastikan MySQL berjalan. Pertahankan data yang sudah ada.

### Catat satu alamat IP

1. Hubungkan laptop ke jaringan rumah yang bisa diakses ESP32 melalui Wi-Fi **2,4 GHz**. Gunakan jaringan yang memiliki internet agar ESP32 bisa menyesuaikan jam.
2. Buka **Settings > Network & internet > Wi-Fi**, pilih jaringan aktif, lalu cari **IPv4 address**. Salin angkanya. `192.168.100.101` hanya contoh dari laptop ini.
3. Pakai IPv4 laptop yang sama setiap kali tugas meminta IP. Alamat `127.0.0.1` hanya dipakai untuk membuka website dari laptop.

### Jalankan tiga tugas satu per satu

Di jendela kiri, pilih **Terminal > Run Task...**. Ketik **AquaCrab**, pilih tugas pertama, tempel IP lalu tekan **Enter**. Tunggu tanda siap. Ulangi dari menu yang sama untuk tugas kedua dan ketiga. Biarkan ketiga terminal berjalan.

| Urutan tugas | Apa yang muncul di terminal |
| --- | --- |
| **AquaCrab 1 - Broker** | Mosquitto menampilkan `running` di port `8883`. |
| **AquaCrab 2 - Suhu** | `MQTT terhubung.` Penerima menunggu suhu dari ESP32. |
| **AquaCrab 3 - Web** | Alamat website lokal dengan port `8011`. |

### Buka website di browser

[Buka Perangkat Saya](http://127.0.0.1:8011/perangkat) atau ketik alamat di bawah. Masuk sebagai **Teknisi** menggunakan `teknisi@gmail.com` dan kata sandi akun lokalmu.

```text
http://127.0.0.1:8011/perangkat
```

> **Cek sebelum lanjut** · Halaman Perangkat Saya terbuka di port 8011. Jika salah satu tugas sudah aktif dengan IP yang benar, lanjutkan tanpa menjalankannya dua kali.

## 04 | Daftarkan perangkat di web

Ikuti formulir **Data > Koneksi > Uji > Selesai**. Pada tahap ini cukup sampai Koneksi. Biarkan tab browser tetap terbuka.

### Pilih titik mulai

- **ESP32 baru** · Di halaman **Perangkat Saya**, klik **Tambah Perangkat Baru**.
- **Sudah memiliki kode AQ-** · Buka **Lanjutkan pendaftaran** dan pilih perangkat yang sama jika masih tersedia. Langsung periksa Koneksi. Jika sudah berada di Uji, lihat bagian sertifikat tercatat pada langkah 05.
- **Sudah selesai didaftarkan** · Untuk alat yang sama, buka **Informasi Perangkat > Koneksi MQTT**. Gunakan konfigurasi yang sesuai dengan kode alat tersebut.

### Data · Isi satu contoh perangkat

| Kolom | Contoh isian |
| --- | --- |
| Nama perangkat atau wadah | Wadah Uji 01 |
| Lokasi | Meja praktik |
| Pemilik perangkat | Klik pilihan pemilik, cari **Penambak**, lalu klik nama yang sesuai. |
| Deskripsi | Boleh dikosongkan. |
| Sensor | Centang hanya **Suhu DS18B20**. |

Klik **Lanjut ke koneksi**. Periksa alamat broker. Angkanya harus cocok dengan IP laptop diikuti `:8883`. Interval bawaan pengiriman suhu adalah 5 detik.

### Koneksi · Simpan dua hal

1. Klik **Unduh konfigurasi firmware**. Simpan `aquacrab_local.h` di Downloads. Berkas ini akan dipakai pada langkah 06.
2. Salin **kode perangkat** di samping nama wadah. Bisa juga diambil dari tengah topik berikut. Pilih bagian `AQ-` dan 20 karakter sesudahnya, tanpa garis miring.
```text
crab-proto/AQ-0123456789ABCDEF0123/telemetry
```

> **Cek sebelum lanjut** · Simpan kode milikmu sendiri. Kode di atas hanya contoh. Tombol **Salin konfigurasi** menyalin seluruh konfigurasi, sedangkan tugas berikut hanya meminta kode.

## 05 | Pasangkan sertifikat

Sertifikat mengenalkan ESP32 ke server. Gunakan kode perangkat yang sama di website, pada nama berkas, dan di firmware.

### Kiri · Buat berkas untuk satu ESP32

1. Pilih **Terminal > Run Task... > AquaCrab 4 - Sertifikat**. Saat diminta IP, masukkan IPv4 laptop tadi. Saat diminta kode, tempel kode `AQ-...` dari web.
2. Tunggu dua lokasi berkas muncul. Tugas keempat selesai sendiri. Tiga tugas pertama tetap berjalan.
3. Tekan **Win+E**, lalu **Ctrl+L**. Tempel alamat berikut, ganti seluruh `192.168.100.101` dengan IPv4 laptopmu, lalu tekan **Enter**.
```text
%LOCALAPPDATA%\AquaCrab\mqtt-lab\192.168.100.101
```
4. Di File Explorer, tampilkan ekstensi lewat **View > Show > File name extensions**. Cari berkas yang namanya diawali kode perangkatmu.

| Nama berkas | Tujuan |
| --- | --- |
| `AQ-<kode>.crt` | **Website** · Sertifikat publik untuk formulir Koneksi. |
| `AQ-<kode>.h` | **ESP32** · Salin ke folder `include` pada langkah 06. |
| `AQ-<kode>.key` | **Tetap di laptop** · Ini kunci privat. Jangan unggah atau bagikan. |

### Browser · Catat sertifikat publik

1. Pada **Koneksi**, gulir ke **Sertifikat publik perangkat**. Pilih berkas `.crt` dengan kode alatmu. Biarkan `ca.crt` dan `broker.crt` di folder asal.
2. Tugas **Broker** pada langkah 03 mengatur izin topik perangkat. Jika broker itu aktif dengan IP yang sama, centang **Izin akses topik (ACL) sudah aktif untuk perangkat ini.**
3. Klik **Catat dan uji koneksi**. Tulisan **Menunggu** wajar sampai program masuk ke ESP32.

> **Sertifikat sudah tercatat?** · Lewati unggah sertifikat dan buka **Uji**. Pakai berkas `.h` asli dengan kode yang sama. Jika hilang, periksa cadangan sebelum mengganti sertifikat.

## 06 | Isi Wi-Fi di jendela kanan

Siapkan dua berkas di folder `include`. Jika nama berkas sudah ada untuk alat lain, cadangkan dulu di folder pribadi di luar proyek agar konfigurasi lama tetap tersedia.

### Salin dua berkas ke folder include

1. Di Downloads, pilih `aquacrab_local.h` dari website. Tekan **Ctrl+C**. Di Explorer VS Code kanan, klik folder `include` lalu **Ctrl+V**.
2. Di VS Code kanan, tekan **Ctrl+O** dan buka `AQ-<kode>.h` dari folder sertifikat langkah 05. Tekan **Ctrl+Shift+S** (Save As). Pilih folder `esp32-ds18b20\include`, isi nama `aquacrab_tls_local.h`, lalu klik **Save**. Biarkan isinya tetap utuh.
3. Cocokkan kedua nama dengan daftar berikut. Hapus tambahan seperti `(1)` atau `.txt` dari nama salinan. Biarkan semua berkas `.example.h` tetap ada.

```text
esp32-ds18b20/
  include/
    aquacrab_local.h
    aquacrab_tls_local.h
  platformio.ini
```

### Ubah dua baris di aquacrab_local.h

Cari `WIFI_NETWORK` dan `WIFI_KEY`. Ganti hanya teks di antara tanda petik dengan nama dan kata sandi Wi-Fi 2,4 GHz milikmu. Perhatikan huruf besar dan kecil. Tekan **Ctrl+S**.

```cpp
constexpr char WIFI_NETWORK[] = "NAMA_WIFI";
constexpr char WIFI_KEY[] = "KATA_SANDI_WIFI";
```

Periksa `BROKER_HOST` berisi IPv4 laptop dan `BROKER_PORT` bernilai `8883`. Pastikan `DEVICE_CODE` sama dengan kode di web. `BROKER_KEY` kosong itu normal karena perangkat memakai sertifikat.

**Simpan kedua berkas secara pribadi.** Keduanya memuat kata sandi atau kunci perangkat. Hindari membagikan isi berkas lewat chat, tangkapan layar, atau Git.

> **Cek sebelum lanjut** · Dua berkas berada langsung di `include`. Wi-Fi sudah diisi di `aquacrab_local.h`. Tidak ada kode yang perlu ditempel ke `main.cpp`.

## 07 | Unggah dan lihat suhu

Di jendela kanan, klik ikon PlatformIO di sisi kiri. Buka **PROJECT TASKS > esp32doit-devkit-v1 > General**. Jalankan tombol berikut secara berurutan.

| Tombol | Yang perlu dilakukan |
| --- | --- |
| **1 · Build** | Tunggu sampai `SUCCESS`. Ini memeriksa dan menyusun program. |
| **2 · Upload** | Pastikan ESP32 tersambung. Tutup monitor serial dahulu. Upload mengganti program di board. Tunggu `SUCCESS`. |
| **3 · Monitor** | Buka monitor serial pada `115200`. Jika perlu, tekan **EN** sekali untuk melihat pesan awal. |

Jika panel tersembunyi, buka **Terminal > Run Task...** di kanan dan cari tugas PlatformIO yang sesuai. [Petunjuk tombol PlatformIO](https://docs.platformio.org/en/latest/integration/ide/vscode.html)

### Kanan · Cari tiga tanda ini di Monitor

```text
[DS18B20] 28.56 C
[WiFi] IP 192.168.100.112, RSSI -55 dBm
[MQTT] PUBACK telemetri #1.
```

Angka dan urutannya bisa berbeda. Baris pertama menunjukkan sensor terbaca. IP di Monitor adalah alamat ESP32. **PUBACK** berarti broker menerima kiriman. Periksa website untuk memastikan data juga sampai ke aplikasi.

### Browser · Selesaikan pendaftaran

1. Buka **Uji** dan tunggu sekitar 30-60 detik. Web memeriksa data setiap 8 detik. Cari **Telemetri MQTT** diterima, **Data sensor** valid dan **Sensor aktif 1 dari 1**.
2. Klik **Selesaikan Pendaftaran**, lalu **Buka dashboard** untuk wadah tadi. Cari kartu **Suhu Air Wadah**.
3. Genggam ujung logam sensor yang kering selama 20-30 detik. Lepaskan dan bandingkan angka di Monitor dan web. Muat ulang dashboard jika perlu. Lihat juga **Riwayat & Laporan**.

> **Uji berhasil** · Waktu pembacaan bertambah dan arah perubahan suhu di dashboard mengikuti Monitor. Selisih beberapa detik antarbacaan wajar.

## 08 | Saat mencoba lagi

Jika IP laptop, Wi-Fi dan sertifikat masih sama, cukup hidupkan MySQL, jalankan tugas **1, 2, 3** di kiri, lalu nyalakan ESP32. Buka website port **8011**. Pendaftaran dan Upload cukup dilakukan sekali untuk konfigurasi yang sama.

### Jika ada yang macet

| Gejala | Coba ini dahulu |
| --- | --- |
| Tugas AquaCrab hilang | Buka berkas `.code-workspace` lewat **Open Workspace from File...** di kiri. Pastikan VS Code mengenali proyek tepercaya. |
| Broker belum dikonfigurasi | Masuk melalui port `8011` dari tugas Web. Cek IP ketiga tugas. Jika diminta membersihkan cache konfigurasi, jalankan `php artisan config:clear` dari folder proyek lalu ulangi tugas. |
| Upload terus di Connecting | Tutup Monitor dan cek COM milik CH340. Tahan **BOOT** saat Connecting, lepaskan saat mulai Writing. |
| Sensor fault atau terputus | Cabut USB. Cocokkan D4, GND, 3V3 dan resistor dengan langkah 02. |
| Suhu ada, IP belum ada | Periksa nama Wi-Fi dan sandi. Setelah mengubah berkas, simpan dan Upload ulang. |
| IP ada, PUBACK belum ada | Cek internet untuk jam ESP32, IP broker, berkas TLS dan jaringan yang mengizinkan antarperangkat. Periksa izin Mosquitto TCP 8883 di jaringan privat. |
| PUBACK ada, web menunggu | Cek tugas **Suhu**, MySQL, kode AQ dan sertifikat di web. Klik **Uji ulang**. Pastikan hanya sensor suhu yang dipilih. |

### Setelah selesai

Hentikan masing-masing terminal kiri dengan **Ctrl+C** saat selesai menguji. Simpan folder sertifikat. Jika IPv4 berubah, coba gunakan kembali IP lama lewat reservasi DHCP di router. Alamat broker dan sertifikat terkait dengan IP tersebut.

**Tentang Telegram** · Mode uji lokal ini menonaktifkan pengiriman peringatan otomatis. Suhu yang masuk ke web belum menguji notifikasi Telegram.

> **Jika perlu bantuan** · Catat langkah terakhir yang berhasil dan pesan error pertama. Sensor, Wi-Fi, broker, dan website bisa diperiksa satu per satu tanpa menghapus database.

