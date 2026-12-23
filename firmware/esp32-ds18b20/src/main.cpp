#include <Arduino.h>
#include <DallasTemperature.h>
#include <OneWire.h>
#include <atomic>
#include <mqtt_client.h>
#include <WiFi.h>

#if __has_include("aquacrab_local.h")
#include "aquacrab_local.h"
#else
#include "aquacrab_local.example.h"
#endif

#if AQUACRAB_MQTT_TLS
#include <time.h>
#if __has_include("aquacrab_tls_local.h")
#include "aquacrab_tls_local.h"
#else
#include "aquacrab_tls_local.example.h"
#endif
#endif

namespace {
constexpr uint8_t SENSOR_PIN = 4;
#if AQUACRAB_MANAGED_DEVICE
constexpr uint32_t SAMPLE_INTERVAL_MS = ACQUISITION_INTERVAL_MS;
static_assert(sizeof(DEVICE_CODE) > 1 && sizeof(DEVICE_CODE) <= 33, "Invalid AquaCrab device code");
#else
constexpr uint32_t SAMPLE_INTERVAL_MS = 5000;
constexpr char LEGACY_TELEMETRY_TOPIC[] = "crab/test-01/telemetry";
#endif
constexpr uint32_t CONVERSION_MS = 750;
constexpr uint32_t WIFI_RETRY_MS = 20000;
constexpr uint32_t MQTT_RETRY_MS = 5000;
#if AQUACRAB_MQTT_TLS
constexpr time_t MINIMUM_TLS_TIME = 1704067200;
#endif
constexpr uint32_t NETWORK_STACK_BYTES = 6144;
constexpr uint32_t MQTT_ACK_TIMEOUT_MS = 45000;

struct Reading {
    float temperature;
    uint32_t sequence;
    bool valid;
};

OneWire wire(SENSOR_PIN);
DallasTemperature sensor(&wire);
QueueHandle_t latestReading;
uint32_t bootId;

struct MqttState {
    std::atomic<bool> connected{false};
    std::atomic<int> acknowledged{-1};
};

void mqttEvent(void *context, esp_event_base_t, int32_t id, void *data) {
    auto &state = *static_cast<MqttState *>(context);
    if (id == MQTT_EVENT_CONNECTED || id == MQTT_EVENT_DISCONNECTED) {
        state.connected.store(id == MQTT_EVENT_CONNECTED);
    } else if (id == MQTT_EVENT_PUBLISHED) {
        state.acknowledged.store(static_cast<esp_mqtt_event_handle_t>(data)->msg_id);
    }
}

esp_mqtt_client_handle_t startMqtt(MqttState &state) {
    esp_mqtt_client_config_t config{};
    config.host = BROKER_HOST;
    config.port = BROKER_PORT;
    config.protocol_ver = MQTT_PROTOCOL_V_3_1_1;
    config.keepalive = 15;
    config.network_timeout_ms = 5000;
    config.reconnect_timeout_ms = MQTT_RETRY_MS;
#if AQUACRAB_MQTT_TLS
    config.transport = MQTT_TRANSPORT_OVER_SSL;
    config.cert_pem = BROKER_CA_PEM;
    config.client_cert_pem = DEVICE_CERT_PEM;
    config.client_key_pem = DEVICE_KEY_PEM;
#else
    config.transport = MQTT_TRANSPORT_OVER_TCP;
    config.username = BROKER_USER[0] ? BROKER_USER : nullptr;
    config.password = BROKER_KEY[0] ? BROKER_KEY : nullptr;
#endif
    auto client = esp_mqtt_client_init(&config);
    if (!client) {
        return nullptr;
    }
    if (esp_mqtt_client_register_event(client, MQTT_EVENT_ANY, mqttEvent, &state) != ESP_OK ||
        esp_mqtt_client_start(client) != ESP_OK) {
        esp_mqtt_client_destroy(client);
        return nullptr;
    }

    return client;
}

void networkTask(void *) {
    if (!WIFI_NETWORK[0] || !BROKER_HOST[0]) {
        Serial.println("[NET] Isi konfigurasi lokal; sensor tetap berjalan.");
        vTaskDelete(nullptr);
        return;
    }
#if AQUACRAB_MQTT_TLS
    if (!BROKER_CA_PEM[0] || !DEVICE_CERT_PEM[0] || !DEVICE_KEY_PEM[0]) {
        Serial.println("[MQTT] Sertifikat TLS klien dan CA belum diisi.");
        vTaskDelete(nullptr);
        return;
    }
#endif

    WiFi.persistent(false);
    WiFi.mode(WIFI_STA);
    WiFi.setAutoReconnect(false);

#if AQUACRAB_MANAGED_DEVICE
    char telemetryTopic[55];
    snprintf(telemetryTopic, sizeof(telemetryTopic), "crab-proto/%s/telemetry", DEVICE_CODE);
#else
    const char *telemetryTopic = LEGACY_TELEMETRY_TOPIC;
#endif
    MqttState state;
    esp_mqtt_client_handle_t mqtt = nullptr;
    uint32_t nextWifi = millis();
    uint32_t nextMqtt = nextWifi;
    uint32_t queuedAt = 0;
    uint32_t pendingSequence = 0;
    uint32_t sentSequence = 0;
    int pendingMessage = -1;
    bool wifiWasConnected = false;

    for (;;) {
        const uint32_t now = millis();
        const bool wifiConnected = WiFi.status() == WL_CONNECTED;
        if (wifiConnected && !wifiWasConnected) {
            Serial.printf("[WiFi] IP %s, RSSI %d dBm\n", WiFi.localIP().toString().c_str(), WiFi.RSSI());
#if AQUACRAB_MQTT_TLS
            configTime(0, 0, "pool.ntp.org", "time.google.com");
#endif
            nextMqtt = now;
        }
        if (!wifiConnected && wifiWasConnected) {
            nextWifi = now;
            Serial.println("[WiFi] Koneksi terputus.");
        }
        wifiWasConnected = wifiConnected;

        if (!wifiConnected && static_cast<int32_t>(now - nextWifi) >= 0) {
            WiFi.begin(WIFI_NETWORK, WIFI_KEY);
            nextWifi = now + WIFI_RETRY_MS;
        }

        bool clockReady = true;
#if AQUACRAB_MQTT_TLS
        clockReady = time(nullptr) >= MINIMUM_TLS_TIME;
#endif
        if (wifiConnected && clockReady && !mqtt && static_cast<int32_t>(now - nextMqtt) >= 0) {
            mqtt = startMqtt(state);
            nextMqtt = now + MQTT_RETRY_MS;
        }

        const int acknowledged = state.acknowledged.exchange(-1);
        if (pendingMessage >= 0 && acknowledged == pendingMessage) {
            sentSequence = pendingSequence;
            pendingMessage = -1;
            Serial.printf("[MQTT] PUBACK telemetri #%lu.\n", static_cast<unsigned long>(sentSequence));
        }

        if (mqtt && pendingMessage >= 0 && now - queuedAt >= MQTT_ACK_TIMEOUT_MS) {
            esp_mqtt_client_stop(mqtt);
            esp_mqtt_client_destroy(mqtt);
            mqtt = nullptr;
            state.connected.store(false);
            state.acknowledged.store(-1);
            pendingMessage = -1;
            nextMqtt = now + MQTT_RETRY_MS;
        }

        Reading reading{};
        if (mqtt && state.connected.load() && pendingMessage < 0 &&
            xQueuePeek(latestReading, &reading, 0) == pdTRUE && reading.sequence != sentSequence) {
            char value[16] = "null";
            if (reading.valid) {
                snprintf(value, sizeof(value), "%.2f", reading.temperature);
            }
            char payload[176];
            snprintf(payload, sizeof(payload),
                     "{\"id\":\"%012llx-%08lx-%lu\",\"suhu\":%s,\"rssi\":%d,\"status\":\"%s\"}",
                     static_cast<unsigned long long>(ESP.getEfuseMac()),
                     static_cast<unsigned long>(bootId), static_cast<unsigned long>(reading.sequence),
                     value, WiFi.RSSI(), reading.valid ? "ok" : "sensor_fault");
            pendingMessage = esp_mqtt_client_enqueue(mqtt, telemetryTopic, payload, 0, 1, 0, true);
            if (pendingMessage >= 0) {
                pendingSequence = reading.sequence;
                queuedAt = now;
            }
        }

        vTaskDelay(pdMS_TO_TICKS(50));
    }
}
}

void setup() {
    Serial.begin(115200);
    Serial.println("[AquaCrab] Mode monitoring DS18B20 pada GPIO4.");
    bootId = esp_random();
    sensor.begin();
    sensor.setWaitForConversion(false);
    latestReading = xQueueCreate(1, sizeof(Reading));
    if (latestReading == nullptr ||
        xTaskCreate(networkTask, "aquacrab-net", NETWORK_STACK_BYTES, nullptr, 1, nullptr) != pdPASS) {
        Serial.println("[NET] Gagal memulai tugas jaringan.");
    }
}

void loop() {
    static uint32_t startedAt = 0;
    static uint32_t sequence = 0;
    static bool converting = false;
    const uint32_t now = millis();

    if (!converting && (sequence == 0 || now - startedAt >= SAMPLE_INTERVAL_MS)) {
        sensor.requestTemperatures();
        startedAt = now;
        converting = true;
    }

    if (converting && now - startedAt >= CONVERSION_MS) {
        const float value = sensor.getTempCByIndex(0);
        const bool valid = isfinite(value) && value >= -55.0f && value <= 125.0f &&
                           value != DEVICE_DISCONNECTED_C && value != 85.0f;
        const Reading reading{value, ++sequence, valid};
        if (valid) {
            Serial.printf("[DS18B20] %.2f C\n", value);
        } else {
            Serial.println("[DS18B20] Sensor fault atau terputus.");
            // DallasTemperature menyimpan jumlah sensor yang ditemukan saat begin().
            sensor.begin();
        }
        if (latestReading != nullptr) {
            xQueueOverwrite(latestReading, &reading);
        }
        converting = false;
    }

    delay(5);
}
