#pragma once
#include <WiFi.h>
#include <mqtt_client.h>
#include <atomic>
#include "AquaCrabFrame.h"
#if __has_include("aquacrab_local.h")
#include "aquacrab_local.h"
#else
#include "aquacrab_local.example.h"
#endif
#if __has_include("aquacrab_tls_local.h")
#include "aquacrab_tls_local.h"
#else
#include "aquacrab_tls_local.example.h"
#endif

namespace AquaCrabMqtt {
static esp_mqtt_client_handle_t client = nullptr;
static std::atomic<bool> connected{false};
static char topic[55];
static uint32_t boot, sequence, lastSend, lastAttempt;
static bool enabled, wifiUp;

static void onEvent(void *, esp_event_base_t, int32_t event, void *) {
    if (event == MQTT_EVENT_CONNECTED) {
        connected = true;
        Serial.printf("[MQTT] Terhubung ke %s\n", topic);
    } else if (event == MQTT_EVENT_DISCONNECTED) {
        connected = false;
        Serial.println("[MQTT] Terputus, mencoba kembali.");
    } else if (event == MQTT_EVENT_PUBLISHED) {
        Serial.println("[MQTT] PUBACK diterima.");
    }
}

static void begin() {
    if (SELF_TEST || !WIFI_NETWORK[0] || !BROKER_HOST[0] || !DEVICE_CODE[0] ||
        !BROKER_CA_PEM[0] || !DEVICE_CERT_PEM[0] || !DEVICE_KEY_PEM[0]) {
        Serial.println("[MQTT] Nonaktif. Periksa konfigurasi Wi-Fi dan sertifikat mTLS.");
        return;
    }
    static_assert(sizeof(DEVICE_CODE) <= 33, "Kode perangkat terlalu panjang");
    snprintf(topic, sizeof(topic), "crab/%s/telemetry", DEVICE_CODE);
    WiFi.persistent(false);
    WiFi.mode(WIFI_STA);
    WiFi.setAutoReconnect(true);
    WiFi.begin(WIFI_NETWORK, WIFI_KEY);
    boot = esp_random();
    lastAttempt = millis();
    enabled = true;
}

static void startClient() {
    esp_mqtt_client_config_t cfg{};
    cfg.host = BROKER_HOST;
    cfg.port = BROKER_PORT;
    cfg.client_id = DEVICE_CODE;
    cfg.transport = MQTT_TRANSPORT_OVER_SSL;
    cfg.cert_pem = BROKER_CA_PEM;
    cfg.client_cert_pem = DEVICE_CERT_PEM;
    cfg.client_key_pem = DEVICE_KEY_PEM;
    cfg.reconnect_timeout_ms = 5000;
    client = esp_mqtt_client_init(&cfg);
    if (!client) return;
    if (esp_mqtt_client_register_event(client, MQTT_EVENT_ANY, onEvent, nullptr) != ESP_OK ||
        esp_mqtt_client_start(client) != ESP_OK) {
        esp_mqtt_client_destroy(client);
        client = nullptr;
        Serial.println("[MQTT] Gagal memulai klien.");
    }
}

// Tidak menunggu jaringan dalam loop UART. ESP-MQTT mengirim di task terpisah.
static void poll() {
    if (!enabled) return;
    const uint32_t now = millis();
    if (WiFi.status() != WL_CONNECTED) {
        wifiUp = false;
        if (now - lastAttempt >= 20000) {
            lastAttempt = now;
            WiFi.reconnect();
        }
        return;
    }
    if (!wifiUp) {
        wifiUp = true;
        Serial.println("[WiFi] Terhubung. Menunggu waktu NTP.");
        configTime(0, 0, "pool.ntp.org", "time.google.com");
        lastAttempt = now - 5000;
    }
    const time_t utc = time(nullptr);
    if (utc < 1704067200) return;
    if (!client && now - lastAttempt >= 5000) {
        lastAttempt = now;
        startClient();
    }
    if (!client || !connected || (sequence && now - lastSend < ACQUISITION_INTERVAL_MS)
            || esp_mqtt_client_get_outbox_size(client) > 0) return;

    char payload[384];
    lastSend = now;
    if (formatFrame(payload, sizeof(payload), ch[CH_PH], ch[CH_TURB], now, utc, boot, ++sequence, WiFi.RSSI())
            && esp_mqtt_client_enqueue(client, topic, payload, 0, 1, 0, true) >= 0) {
        Serial.printf("[MQTT] Antrean #%lu\n", (unsigned long)sequence);
    } else {
        Serial.println("[MQTT] Gagal memasukkan telemetri ke antrean.");
    }
}
}
