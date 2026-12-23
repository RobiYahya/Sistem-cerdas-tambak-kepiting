#pragma once

#include "AquaCrabFuzzy.h"

namespace aquacrab {

struct SafetySettings {
    bool commissioned = false;
    unsigned valvePulseSeconds = 0;
    unsigned valveMaxMlPerSecond = 0;
    unsigned dosingDeadlineSeconds = 0;
    double a4DoseMillilitres = 0;
};

struct Lease {
    uint64_t deadline = 0;
    double maxMillilitres = 0;

    bool active(uint64_t now) const { return now < deadline; }
};

// Persist reservations and the low-DO episode before energizing any actuator.
struct SafetyState {
    bool initialized = false;
    uint64_t lastEvaluation = 0;
    bool hasFrame = false;
    uint64_t latestFrame = 0;
    bool requireNewFrame = false;
    uint64_t lowDoSince = 0;
    bool trackingLowDo = false;
    bool valveOpened = false;
    uint64_t valveCompleted = 0;
    bool fillingLowLevel = false;
    bool dilutingSalinity = false;
    std::array<uint64_t, 3> valveStarts{};
    unsigned valveCount = 0;
    std::array<uint64_t, 3> doseStarts{};
    unsigned doseCount = 0;
    std::array<uint64_t, 6> circulationStarts{};
    unsigned circulationCount = 0;
    Lease water;
    Lease dose;
    Lease circulation;
    WaterRule waterRule = WaterRule::None;
    DoseRule doseRule = DoseRule::None;
};

struct Outputs {
    Lease water;
    Lease dose;
    Lease circulation;
    Lease aerator;
    bool escalateLowDo = false;
};

// Restore only from an authenticated local journal on a trusted clock that survives reboot.
// Resume takes a newer frame and never resumes a previous relay lease.
bool restoreSafety(SafetyState& state, uint64_t now);

Outputs schedule(
    SafetyState& state, const SafetySettings& settings, const Decisions& decisions,
    const Readings& readings, uint64_t now, uint64_t sampledAt, unsigned maxFrameAge
);

}
