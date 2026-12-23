# AquaCrab · Uji ESP32 dan server MQTT

**Sudah memegang alat Elektro dengan STM32?** Gunakan [panduan langkah demi langkah di VS Code](PANDUAN-ELEKTRO.md) untuk memasang Wi-Fi dan MQTT tanpa mengetik perintah terminal.

**Untuk ESP32 dan DS18B20 di D4**, ikuti [panduan dua jendela VS Code](PANDUAN-ESP32.md) agar suhu sensor asli muncul di website.

Bagian 1 di bawah menguji simulasi di laptop. Bagian 2 memakai firmware tim Elektro yang menunggu data dari STM32 lewat UART.

Alur pengukuran dari tim Elektro

```text
Probe pH dan kekeruhan → STM32 → UART → ESP32 → Wi-Fi
                                                  ↓
Dashboard AquaCrab ← MySQL ← Laravel ← Mosquitto MQTT
```

USB dipakai untuk unggah program dan melihat log serial. Website menerima data lewat server. Semua perintah di bawah dijalankan di PowerShell Windows, dari folder proyek. Gunakan terminal Laragon jika PHP atau OpenSSL tidak dikenali.

```powershell
Set-Location 'D:\pbl\Sistem-cerdas-tambak-kepiting'
Get-Command php,openssl,pio
Test-Path 'C:\Program Files\mosquitto\mosquitto.exe'
```

Pastikan MySQL Laragon berjalan, koneksi database lokal di `.env` sudah benar, migrasi proyek sudah terpasang dan pemeriksaan Mosquitto menghasilkan `True`. Bila konfigurasi Laravel pernah di-cache, jalankan `php artisan config:clear` di proyek lokal. Gunakan basis data pengembangan. Skrip tidak mengganti `.env` atau konfigurasi Mosquitto yang sudah ada.

## 1. Uji tanpa STM32

Buka tiga terminal di folder proyek. Jalankan perintah berikut secara berurutan, masing-masing di terminal terpisah. Biarkan dua terminal pertama terbuka.

**Terminal 1 · Jalankan broker lokal**

```powershell
powershell -NoProfile -File .\scripts\mqtt-elektro.ps1 Broker
```

Tunggu sampai Mosquitto menampilkan `running`. Pada awal pemakaian OpenSSL membuat sertifikat pengujian. Broker hanya mendengarkan di `127.0.0.1:8883`.

**Terminal 2 · Jalankan penerima simulasi**

```powershell
powershell -NoProfile -File .\scripts\mqtt-elektro.ps1 Simulasi
```

Tunggu tulisan `MQTT terhubung. Mendengarkan crab-sim/+/telemetry.`

**Terminal 3 · Kirim satu pengukuran contoh dan periksa database**

```powershell
powershell -NoProfile -File .\scripts\mqtt-elektro.ps1 KirimUji
```

**Berhasil jika muncul `"ph": 7.85` dan `"kekeruhan": 35.6`.** Perintah ini mengirim satu pesan ke `crab-sim/AQ-UJI/telemetry`, lalu mencari ID pesan itu di tabel `six_sensor_frames` dengan sumber `simulation`. Empat parameter lain bernilai `null`. Data uji tidak masuk dashboard wadah fisik, tidak menyelesaikan pendaftaran, dan tidak mengaktifkan aktuator. Jika seluruh hasil hanya `null`, cek terminal 2 lalu ulangi terminal 3.

Hentikan terminal 1 dan 2 dengan **Ctrl+C** sebelum berpindah ke bagian 2.

## 2. Sambungkan firmware Elektro dengan Wi-Fi

Gunakan jaringan privat. Laptop dan ESP32 perlu saling menjangkau. ESP32 juga memerlukan akses waktu NTP untuk memvalidasi sertifikat. Jalankan `ipconfig` dan cari alamat IPv4 Wi-Fi laptop. **Ganti `192.168.1.20` di semua perintah** dengan alamat itu. Alamat loopback `127.0.0.1` pada ESP32 akan menunjuk ke ESP32 sendiri.

### Nyalakan layanan

Jalankan satu baris per terminal. Tunggu setiap layanan siap sebelum lanjut.

```powershell
powershell -NoProfile -File .\scripts\mqtt-elektro.ps1 Broker -IP 192.168.1.20
powershell -NoProfile -File .\scripts\mqtt-elektro.ps1 Terima -IP 192.168.1.20
powershell -NoProfile -File .\scripts\mqtt-elektro.ps1 Web -IP 192.168.1.20
```

Skrip memakai broker Mosquitto dengan sertifikat klien (mTLS). Mode **Terima** menjalankan `php artisan mqtt:subscribe --six-sensor`, nama penerima untuk format enam parameter AquaCrab. Penerima juga memproses pesan dengan sebagian parameter kosong. Mode **Web** menggunakan port **8011** supaya server biasa di 8010 tetap seperti semula.

### Daftarkan wadah dan siapkan sertifikat

1. Masuk sebagai **Teknisi** di [AquaCrab untuk uji MQTT](http://127.0.0.1:8011/perangkat). Klik **Tambah Perangkat Baru**.
2. Di formulir yang muncul, isi nama dan lokasi. Pilih **pH** dan **Kekeruhan** bila kedua probe tersedia. Jika hanya satu probe terpasang, pilih yang tersedia. Suhu internal probe berbeda dari sensor DS18B20. Klik **Lanjut ke koneksi**.
3. Pada langkah **Koneksi**, periksa IP broker dan port 8883. Salin kode perangkat `AQ-...`. Jika perlu, pilih **Lanjut nanti**, lalu buka **Lanjutkan pendaftaran** dari daftar perangkat dan pilih kode yang sama. Selesaikan dalam waktu 24 jam.
4. Di terminal keempat, ganti kode contoh berikut dengan kode yang disalin dari website.

```powershell
powershell -NoProfile -File .\scripts\mqtt-elektro.ps1 Sertifikat -IP 192.168.1.20 -Kode AQ-1234567890ABCDEF1234
```

5. Skrip menampilkan lokasi dua berkas. Di website klik **Unduh konfigurasi firmware**. Di kolom **Sertifikat publik perangkat**, pilih berkas publik `AQ-....crt`, centang konfirmasi ACL untuk broker uji ini dan klik **Catat dan uji koneksi**. Aturan broker mengizinkan tiap perangkat menerbitkan pesan ke topik berkode miliknya.
6. Letakkan berkas berikut di folder `firmware/esp32-stm32/include/`. Pastikan nama akhirnya tepat dan tidak mempunyai tambahan `.txt`.

| Sumber | Nama akhir | Isi |
| --- | --- | --- |
| Unduhan website | `aquacrab_local.h` | Isi `WIFI_NETWORK` dan `WIFI_KEY`. Biarkan host, port, kode dan interval dari website. |
| Berkas `AQ-....h` dari skrip | `aquacrab_tls_local.h` | Salin dan ganti namanya. Berkas ini berisi kunci privat. |

Jangan unggah berkas `.h` berisi rahasia ke website, Git, atau grup tim. Sertifikat lab disimpan di `%LOCALAPPDATA%\AquaCrab\mqtt-lab\<IP>`. Sertifikat klien dan broker berlaku 90 hari dan hanya untuk uji lokal. Gunakan sertifikat dan ACL dari pengelola broker bila beralih ke server kampus.

### Unggah ke board saat siap

Perintah upload akan mengganti firmware di board, termasuk program DS18B20 jika masih terpasang. Periksa port lewat `pio device list` dan ganti `COM8` bila perlu. Tutup Serial Monitor lain yang sedang memakai port itu.

```powershell
pio device list
pio run -d firmware/esp32-stm32
pio run -d firmware/esp32-stm32 -t upload --upload-port COM8
pio device monitor -p COM8 -b 115200
```

Sketch mempertahankan jalur STM32 PC6 (TX) ke ESP32 GPIO16 (RX2), GND bersama dan UART 115200 8N1 sesuai kode Elektro. Data berasal dari frame `PH` dan `TURB` yang lolos pemeriksaan checksum. Pastikan `SELF_TEST` tetap 0 untuk MQTT.

### Cek hasil

| Yang terlihat | Artinya |
| --- | --- |
| `[WiFi] Terhubung` | ESP32 bergabung ke Wi-Fi dan menunggu sinkronisasi waktu. |
| `[MQTT] Terhubung ke crab/AQ-.../telemetry` | ESP32 tersambung ke broker. |
| `[MQTT] PUBACK diterima.` | Broker mengakui pesan QoS 1. Periksa penerimaan Laravel di halaman **Uji koneksi**. |
| Telemetri diterima, sensor aktif 0 | Jalur MQTT berfungsi tetapi belum ada pembacaan valid. Ini wajar jika STM32 belum tersambung. |
| Status **Online** dan semua sensor pilihan aktif | Klik **Selesaikan Pendaftaran**, lalu pilih **Buka dashboard** di tahap **Selesai**. |

Pengiriman pertama berlangsung setelah MQTT siap. Berikutnya mengikuti interval unduhan website, biasanya 60 detik. Nilai pH dan NTU dibagi 100 sesuai kode Elektro. Jika kanal melaporkan error, di luar rentang, atau tidak mengirim nilai valid selama 10 detik, nilainya dikirim sebagai `null`. Pesan diberi status protokol `sensor_fault` karena empat parameter lain memang tidak tersedia. Halaman uji mengecek hanya sensor yang dipilih. Dua probe dapat ditampilkan di dashboard, sedangkan riwayat analisis lengkap dan skor fuzzy membutuhkan enam parameter valid.

## Jika belum tersambung

- **MQTT nonaktif** — cek kedua nama berkas konfigurasi, isi Wi-Fi, kode perangkat, dan sertifikat. Kompilasi lalu unggah ulang setelah perubahan.
- **Berhenti di NTP** — periksa internet dan akses NTP dari Wi-Fi. Jika MQTT terus terputus, pastikan IP dan sertifikat sesuai serta port TCP 8883 dapat dijangkau ESP32 di jaringan privat.
- **PUBACK ada, namun web menunggu** — pastikan terminal **Terima** mendengarkan `crab/+/telemetry`, kode perangkat cocok, sertifikat sudah dicatat dan pengujian dibuka di port 8011. Tunggu satu interval berikutnya.
- **`frame_ok=0` di Serial Monitor** — periksa sambungan dan pengiriman UART dari STM32 bersama tim Elektro. DS18B20 di D4 tidak menghasilkan frame ini. Firmware terpisah untuk suhu saja ada di `firmware/esp32-ds18b20`.

Setelah selesai, tekan **Ctrl+C** di setiap terminal uji. Layanan lokal di port 8010 tidak perlu dihentikan.
