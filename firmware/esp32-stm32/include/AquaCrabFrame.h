#pragma once
#include <stdio.h>
#include <time.h>

// Hanya pH dan NTU berasal dari frame STM32. Suhu internal tiap probe
// bukan pembacaan sensor suhu air DS18B20.
namespace AquaCrabMqtt {
inline bool formatFrame(char *out, size_t size, const Channel &ph, const Channel &turb,
                        uint32_t now, time_t utc, uint32_t boot, uint32_t seq, int rssi) {
    auto usable = [now](const Channel &s, long maximum) {
        return s.hasValue && !s.lastError && now - s.lastOkMs < STALE_MS
            && s.value_x100 >= 0 && s.value_x100 <= maximum;
    };
    const bool phOk = usable(ph, 1400);
    const bool turbOk = usable(turb, 300000);
    char a[16] = "null", b[16] = "null";
    if (phOk) snprintf(a, sizeof(a), "%.2f", ph.value_x100 / 100.0);
    if (turbOk) snprintf(b, sizeof(b), "%.2f", turb.value_x100 / 100.0);
    struct tm stamp{};
    char iso[21];
    if (!gmtime_r(&utc, &stamp) || !strftime(iso, sizeof(iso), "%Y-%m-%dT%H:%M:%SZ", &stamp)) return false;

    // Format AquaCrab memerlukan enam parameter. Sensor yang tidak ada tetap null.
    const int length = snprintf(out, size,
        "{\"schema_version\":1,\"id\":\"%08lx-%08lx\",\"sampled_at\":\"%s\","
        "\"status\":\"sensor_fault\",\"readings\":{\"ph\":%s,\"kekeruhan\":%s,"
        "\"salinitas\":null,\"do\":null,\"suhu\":null,\"level_air\":null},"
        "\"faults\":[\"salinitas\",\"do\",\"suhu\",\"level_air\"%s%s],\"rssi\":%d}",
        (unsigned long)boot, (unsigned long)seq, iso, a, b,
        phOk ? "" : ",\"ph\"", turbOk ? "" : ",\"kekeruhan\"", rssi);
    return length > 0 && (size_t)length < size;
}
}
