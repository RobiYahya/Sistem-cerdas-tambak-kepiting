# AquaCrab

Proyek PBL Politeknik Negeri Batam (PBLIF3-PC02) untuk pemantauan kualitas air budidaya kepiting bakau. ESP32 mengirim telemetri melalui MQTT ke aplikasi Laravel.

- **ESP32 baru + sensor suhu DS18B20 di D4** — ikuti [panduan dua jendela VS Code](PANDUAN-ESP32.md) atau [buka versi PDF](output/pdf/Panduan-ESP32-AquaCrab.pdf).
- **Alat tim Elektro (ESP32 + STM32)** — ikuti [panduan PlatformIO dan letak kode MQTT](PANDUAN-ELEKTRO.md) atau [buka versi PDF](output/pdf/AquaCrab-Elektro.pdf).
- **Simulasi dan perintah PowerShell** — buka [panduan uji MQTT](PANDUAN-MQTT.md).

- `firmware/esp32-stm32` menerima pH dan kekeruhan dari STM32 melalui UART dan mengirimkan telemetri ke server MQTT.
- `firmware/esp32-ds18b20` adalah proyek terpisah untuk pengukuran suhu melalui GPIO4.

## Akun dan sesi lokal

Gunakan database MySQL proyek yang sudah ada. Di `.env`, atur `APP_ENV=local`, tambahkan `teknisi@gmail.com` ke `AQUACRAB_TECHNICIAN_EMAILS` dan isi `AQUACRAB_LOCAL_SEED_PASSWORD`. Jangan simpan kata sandi di Git.

Jalankan `php artisan migrate --seed` untuk memasang migrasi yang tertunda dan membuat akun yang belum ada. Jika tabel sudah lengkap, cukup jalankan `php artisan db:seed`. Seeder lokal membuat akun Teknisi (`teknisi@gmail.com`) dan Nelayan (`penambak@gmail.com`) tanpa mengganti kata sandi lama, memindahkan perangkat, atau menambahkan data sensor contoh.

**Perhatian.** `php artisan migrate:fresh --seed` menghapus semua tabel sebelum membuatnya kembali. Data perangkat, riwayat sensor, akun lama, serta sesi akan hilang. Gunakan hanya jika memang ingin mengosongkan database.

Skema AquaCrab untuk instalasi baru sudah digabung ke `2026_11_01_000003_create_aquacrab_tables`. Jika database lama sudah menjalankan `complete_aquacrab_schema`, tidak perlu reset. Jika baru menjalankan migrasi awal, Laravel tidak akan mengulang file yang sudah tercatat. Lengkapi skema dari versi sebelumnya sebelum memperbarui aplikasi. Riwayat rollback migrasi lama tetap membutuhkan file dari versi tersebut.

Dengan `SESSION_DRIVER=database`, `SESSION_LIFETIME=10080` dan `SESSION_EXPIRE_ON_CLOSE=false`, sesi web dan PWA bertahan selama tujuh hari sejak aktivitas terakhir. Gunakan alamat situs yang sama saat membuka web dan memasang PWA. Jika browser dan PWA menyimpan cookie secara terpisah, masuk sekali di masing-masing aplikasi. Tekan **Keluar** setelah memakai perangkat bersama.
