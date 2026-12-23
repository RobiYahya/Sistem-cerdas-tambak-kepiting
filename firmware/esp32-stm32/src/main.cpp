/* =====================================================================
 * esp32_stm32_bridge_monitor.ino
 *
 * ESP32 membaca data sensor yang diteruskan STM32 lewat UART (USART6)
 * dan menampilkannya di Serial Monitor Arduino IDE.
 *
 *   Sensor yang didukung : pH (PH,...)   dan   Kekeruhan (TURB,...)
 *   Sensor DO            : belum ada (disiapkan tempatnya)
 *
 * Format frame dari STM32 (satu baris, diakhiri \r\n, checksum = XOR semua
 * karakter sebelum tanda '*', ditulis 2 digit hex):
 *   PH,id=1,ph_x100=785,temp_x10=281*XX
 *   PH,id=1,error=1,code=1,rx=0*XX
 *   TURB,id=2,ntu_x100=3560,temp_x10=281*XX
 *   TURB,id=2,error=1,code=1,rx=0*XX
 *
 * KABEL (semua 3,3 V, JANGAN pakai 5 V):
 *   STM32 PC6 (USART6_TX)  --->  ESP32 GPIO16 (RX2)
 *   STM32 PC7 (USART6_RX)  <---  ESP32 GPIO17 (TX2)   (boleh tidak disambung)
 *   STM32 GND              ----  ESP32 GND            (WAJIB disambung!)
 *
 * Arduino IDE: Board "ESP32 Dev Module" (atau sesuai board Anda),
 *              Serial Monitor = 115200 baud.
 * Catatan: pada ESP32-WROVER (ada PSRAM) GPIO16/17 terpakai PSRAM, pilih pin lain.
 * ===================================================================== */
#include <Arduino.h>
#include <HardwareSerial.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

/* ----------------------------------------------------------- PENGATURAN */
static const int      STM32_RX_PIN = 16;       // ESP32 menerima dari STM32 PC6
static const int      STM32_TX_PIN = 17;       // ESP32 mengirim ke STM32 PC7 (opsional)
static const uint32_t USB_BAUD     = 115200;   // Serial Monitor
static const uint32_t LINK_BAUD    = 115200;   // harus sama dengan USART6 di STM32

#define SELF_TEST         0        // 1 = uji pin ESP32 sendiri (jumper GPIO17 ke GPIO16), lihat petunjuk di bawah
#define DEBUG_RAW         0        // 1 = tampilkan byte mentah (hex) yang masuk dari STM32
#define PRINT_EACH_FRAME  1        // 1 = cetak satu baris tiap frame valid
#define SUMMARY_MS        5000UL   // ringkasan semua sensor tiap sekian ms
#define STALE_MS          10000UL  // data dianggap mati jika tidak ada frame selama ini
#define NO_BYTES_HINT_MS  6000UL   // jika belum ada byte masuk sejauh ini, tampilkan daftar cek

/* ------------------------------------------------------------ DATA SENSOR */
enum { CH_PH = 0, CH_TURB = 1, CH_COUNT = 2 };

struct Channel {
  const char *name;        // nama untuk tampilan
  const char *unit;        // satuan nilai utama ("" untuk pH)
  bool     seen;           // pernah menerima frame (data ATAU error)
  bool     hasValue;       // pernah menerima nilai yang valid
  bool     lastError;      // frame terakhir = error pembacaan di STM32
  uint32_t lastFrameMs;    // millis() saat frame terakhir (data/error)
  uint32_t lastOkMs;       // millis() saat nilai valid terakhir
  unsigned id;             // alamat Modbus sensor (dari STM32)
  long     value_x100;     // pH x100  atau  NTU x100
  long     temp_x10;       // suhu x10 (derajat C)
  unsigned errCode;        // kode error terakhir (0 = OK, 1 = timeout, 2 = frame rusak)
  unsigned errRx;          // jumlah byte yang diterima STM32 pada kegagalan terakhir
  uint32_t okCount;
  uint32_t errCount;
};

static Channel ch[CH_COUNT];

#include "AquaCrabMqtt.h"

/* -------------------------------------------------------- STATUS LINK UART */
HardwareSerial STM32Link(2);
static char     rxLine[160];
static size_t   rxIndex = 0;
static uint32_t totalBytes = 0;
static uint32_t framesOk = 0;
static uint32_t framesBadChecksum = 0;
static uint32_t framesUnknown = 0;
static uint32_t lineOverflow = 0;
static uint32_t lastSummaryMs = 0;

/* --------------------------------------------------------------- UTILITAS */
static const char *fmtX100(long v, char *buf, size_t n)
{
  long a = labs(v);
  snprintf(buf, n, "%s%ld.%02ld", (v < 0) ? "-" : "", a / 100L, a % 100L);
  return buf;
}

static const char *fmtX10(long v, char *buf, size_t n)
{
  long a = labs(v);
  snprintf(buf, n, "%s%ld.%01ld", (v < 0) ? "-" : "", a / 10L, a % 10L);
  return buf;
}

#if DEBUG_RAW
static void printHex(uint8_t c)
{
  static uint8_t col = 0;
  Serial.printf("%02X ", c);
  if (++col >= 16 || c == '\n') {
    col = 0;
    Serial.println();
  }
}
#endif

/* ------------------------------------------------- CHECKSUM + PARSE FRAME */
// line = "PAYLOAD*XX". Jika checksum benar, '*' diganti '\0' dan *payload = line.
static bool verifyChecksum(char *line, char **payload)
{
  char *star = strrchr(line, '*');
  if (star == nullptr || strlen(star + 1) != 2) return false;

  char *endPtr = nullptr;
  long received = strtol(star + 1, &endPtr, 16);
  if (endPtr == star + 1 || *endPtr != '\0' || received < 0 || received > 255) return false;

  uint8_t calculated = 0;
  *star = '\0';
  for (const char *p = line; *p != '\0'; ++p) calculated ^= (uint8_t)(*p);

  if (calculated != (uint8_t)received) return false;
  *payload = line;
  return true;
}

static void storeValue(int c, unsigned id, long v_x100, long t_x10)
{
  Channel &s = ch[c];
  uint32_t now = millis();
  s.seen = true;
  s.hasValue = true;
  s.lastError = false;
  s.lastFrameMs = now;
  s.lastOkMs = now;
  s.id = id;
  s.value_x100 = v_x100;
  s.temp_x10 = t_x10;
  s.okCount++;

#if PRINT_EACH_FRAME
  char vb[24], tb[24];
  if (c == CH_PH) {
    Serial.printf("[pH        ] id=%u | pH %s | suhu %s C\n",
                  id, fmtX100(v_x100, vb, sizeof(vb)), fmtX10(t_x10, tb, sizeof(tb)));
  } else {
    Serial.printf("[Kekeruhan ] id=%u | %s NTU | suhu %s C\n",
                  id, fmtX100(v_x100, vb, sizeof(vb)), fmtX10(t_x10, tb, sizeof(tb)));
  }
#endif
}

static void storeError(int c, unsigned id, unsigned code, unsigned rx)
{
  Channel &s = ch[c];
  s.seen = true;
  s.lastError = true;
  s.lastFrameMs = millis();
  s.id = id;
  s.errCode = code;
  s.errRx = rx;
  s.errCount++;

#if PRINT_EACH_FRAME
  Serial.printf("[%-10s] id=%u | GAGAL dibaca STM32 (kode %u, %u byte diterima)\n",
                s.name, id, code, rx);
#endif
}

// true = payload dikenali
static bool handlePayload(char *payload)
{
  unsigned id = 0, error = 0, code = 0, rx = 0;
  long v = 0, t = 0;

  if (strncmp(payload, "PH,", 3) == 0) {
    if (sscanf(payload, "PH,id=%u,ph_x100=%ld,temp_x10=%ld", &id, &v, &t) == 3) {
      storeValue(CH_PH, id, v, t);
      return true;
    }
    if (sscanf(payload, "PH,id=%u,error=%u,code=%u,rx=%u", &id, &error, &code, &rx) == 4) {
      storeError(CH_PH, id, code, rx);
      return true;
    }
    return false;
  }

  if (strncmp(payload, "TURB,", 5) == 0) {
    if (strstr(payload, "ready=") != nullptr) {          // pesan awal firmware lama
      Serial.println("[STM32] Bridge siap. Menunggu data sensor...");
      return true;
    }
    if (sscanf(payload, "TURB,id=%u,ntu_x100=%ld,temp_x10=%ld", &id, &v, &t) == 3) {
      storeValue(CH_TURB, id, v, t);
      return true;
    }
    if (sscanf(payload, "TURB,id=%u,error=%u,code=%u,rx=%u", &id, &error, &code, &rx) == 4) {
      storeError(CH_TURB, id, code, rx);
      return true;
    }
    return false;
  }

  /* >>> TEMPAT SENSOR DO nanti: tambahkan blok  if (strncmp(payload, "DO,", 3) == 0) { ... } <<< */

  return false;
}

static void handleLine(char *line)
{
  if (line[0] == '\0') return;

  char *payload = nullptr;
  if (!verifyChecksum(line, &payload)) {
    framesBadChecksum++;
    Serial.print("[CHECKSUM SALAH / FRAME RUSAK] ");
    Serial.println(line);
    return;
  }

  if (handlePayload(payload)) {
    framesOk++;
  } else {
    framesUnknown++;
    Serial.print("[PAYLOAD TIDAK DIKENAL] ");
    Serial.println(payload);
  }
}

/* ------------------------------------------------------------- RINGKASAN */
static void printChannelSummary(int c)
{
  Channel &s = ch[c];
  char vb[24], tb[24];

  Serial.printf("  %-10s : ", s.name);

  if (!s.seen) {
    Serial.println("belum ada data dari STM32");
    return;
  }

  uint32_t age = millis() - s.lastFrameMs;
  if (s.hasValue) {
    Serial.printf("%s %s | suhu %s C | ",
                  fmtX100(s.value_x100, vb, sizeof(vb)), s.unit,
                  fmtX10(s.temp_x10, tb, sizeof(tb)));
  } else {
    Serial.print("(belum ada nilai valid) | ");
  }

  if (age > STALE_MS) {
    Serial.printf("TIDAK ADA DATA %lu detik (STM32 berhenti kirim?)\n", (unsigned long)(age / 1000UL));
  } else if (s.lastError) {
    Serial.printf("GAGAL BACA di STM32 (kode %u, %u byte). Cek RS485/alamat %u\n",
                  s.errCode, s.errRx, s.id);
  } else {
    Serial.printf("OK (%lu.%01lu detik lalu), id=%u\n",
                  (unsigned long)(age / 1000UL), (unsigned long)((age % 1000UL) / 100UL), s.id);
  }
}

static void printSummary()
{
  Serial.println();
  Serial.println("======== RINGKASAN SENSOR ========");
  printChannelSummary(CH_PH);
  printChannelSummary(CH_TURB);
  Serial.println("  DO         : sensor belum tersedia");
  Serial.printf("  [LINK] byte=%lu  frame_ok=%lu  checksum_salah=%lu  tak_dikenal=%lu  baris_kepanjangan=%lu\n",
                (unsigned long)totalBytes, (unsigned long)framesOk, (unsigned long)framesBadChecksum,
                (unsigned long)framesUnknown, (unsigned long)lineOverflow);

  /* Bantuan diagnosis otomatis */
  if (totalBytes == 0 && millis() > NO_BYTES_HINT_MS) {
    Serial.println("  !! BELUM ADA BYTE MASUK dari STM32. Periksa berurutan:");
    Serial.println("     1) GND STM32 dan GND ESP32 sudah disambung?");
    Serial.println("     2) STM32 PC6 (TX) -> ESP32 GPIO16 (RX), tidak tertukar dengan TX/RX lain?");
    Serial.println("     3) Di PuTTY STM32 muncul '[ESP32] USART6 transmit gagal'? Artinya USART6 belum aktif di .ioc.");
    Serial.println("     4) Board ESP32-WROVER? GPIO16/17 terpakai PSRAM, ganti pin.");
    Serial.println("     5) Uji pin ESP32: set SELF_TEST 1, jumper GPIO17 ke GPIO16, upload ulang.");
  } else if (totalBytes > 0 && framesOk == 0 && (framesBadChecksum + framesUnknown + lineOverflow) > 0) {
    Serial.println("  !! Byte masuk tetapi tidak ada frame valid: baud tidak sama (STM32 USART6 harus 115200 8N1),");
    Serial.println("     GND belum sama, atau kabel terlalu panjang/noise. Set DEBUG_RAW 1 untuk melihat byte mentahnya.");
  }
  Serial.println("==================================");
}

/* ------------------------------------------------------------- SELF TEST */
// Hubungkan GPIO17 ke GPIO16 dengan kabel jumper, set SELF_TEST 1, upload.
// Menguji bahwa UART2 ESP32 dan pin 16/17 bekerja (tanpa STM32).
#if SELF_TEST
static void runSelfTest()
{
  static const char *msg = "LOOPBACK-OK\n";
  char buf[32];
  size_t n = 0;

  Serial.println("[SELF-TEST] Pastikan jumper GPIO17 -> GPIO16 terpasang, STM32 dilepas dari GPIO16.");
  while (STM32Link.available() > 0) STM32Link.read();
  STM32Link.print(msg);

  uint32_t t0 = millis();
  while ((millis() - t0) < 500UL && n < sizeof(buf) - 1) {
    while (STM32Link.available() > 0 && n < sizeof(buf) - 1) {
      buf[n++] = (char)STM32Link.read();
    }
  }
  buf[n] = '\0';

  if (strstr(buf, "LOOPBACK-OK") != nullptr) {
    Serial.println("[SELF-TEST] LULUS: UART2 dan pin 16/17 ESP32 berfungsi. Masalah ada di kabel/STM32.");
  } else {
    Serial.println("[SELF-TEST] GAGAL: tidak ada data kembali. Cek jumper, atau ganti pin RX/TX di PENGATURAN.");
  }
  while (STM32Link.available() > 0) STM32Link.read();
}
#endif

/* -------------------------------------------------------------- ARDUINO */
void setup()
{
  Serial.begin(USB_BAUD);
  delay(500);

  ch[CH_PH].name   = "pH";         ch[CH_PH].unit   = "";
  ch[CH_TURB].name = "Kekeruhan";  ch[CH_TURB].unit = "NTU";

  Serial.println();
  Serial.println("==================================================");
  Serial.println(" ESP32 - MONITOR DATA SENSOR DARI STM32");
  Serial.println(" Sensor: pH, Kekeruhan (DO menyusul)");
  Serial.printf(" UART link: %lu 8N1, RX=GPIO%d, TX=GPIO%d\n",
                (unsigned long)LINK_BAUD, STM32_RX_PIN, STM32_TX_PIN);
  Serial.println(" Serial Monitor harus 115200 baud");
  Serial.println("==================================================");

  STM32Link.begin(LINK_BAUD, SERIAL_8N1, STM32_RX_PIN, STM32_TX_PIN);

#if SELF_TEST
  runSelfTest();
#endif

  lastSummaryMs = millis();
  AquaCrabMqtt::begin();
}

void loop()
{
  while (STM32Link.available() > 0)
  {
    int r = STM32Link.read();
    if (r < 0) break;
    char c = (char)r;
    totalBytes++;

#if DEBUG_RAW
    printHex((uint8_t)c);
#endif

    if (c == '\r') continue;

    if (c == '\n')
    {
      rxLine[rxIndex] = '\0';
      handleLine(rxLine);
      rxIndex = 0;
    }
    else if (rxIndex < sizeof(rxLine) - 1)
    {
      rxLine[rxIndex++] = c;
    }
    else
    {
      rxIndex = 0;
      lineOverflow++;
      Serial.println("[ERROR] Baris UART terlalu panjang; buffer direset.");
    }
  }

  AquaCrabMqtt::poll();

  if ((millis() - lastSummaryMs) >= SUMMARY_MS)
  {
    lastSummaryMs = millis();
    printSummary();
  }
}
