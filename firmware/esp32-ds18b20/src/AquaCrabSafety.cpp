#include "AquaCrabSafety.h"

#include <algorithm>
#include <cmath>
#include <limits>

namespace aquacrab {
namespace {

constexpr double NormalLevelPercent = 65;
constexpr double DilutionTargetPpt = 33;
constexpr unsigned LowDoLimitSeconds = 3600;

template<size_t Limit>
bool validStarts(const std::array<uint64_t, Limit>& starts, unsigned count, uint64_t lastEvaluation)
{
    return count <= Limit && (!count || (starts[count - 1] <= lastEvaluation &&
        std::is_sorted(starts.begin(), starts.begin() + count)));
}

template<size_t Limit>
bool reserve(std::array<uint64_t, Limit>& starts, unsigned& count, uint64_t now,
             unsigned window, unsigned minGap = 0)
{
    if (count > Limit || (count && (now < starts[count - 1] || now - starts[count - 1] < minGap))) {
        return false;
    }
    unsigned expired = 0;
    while (expired < count && now - starts[expired] >= window) {
        ++expired;
    }
    for (unsigned index = expired; index < count; ++index) {
        starts[index - expired] = starts[index];
    }
    count -= expired;
    if (count == Limit) {
        return false;
    }
    starts[count++] = now;
    return true;
}

void finishWater(SafetyState& state, uint64_t now)
{
    if (state.water.deadline != 0) {
        state.valveOpened = true;
        state.valveCompleted = std::min(now, state.water.deadline);
        state.water = {};
    }
}

void cancelLeases(SafetyState& state, uint64_t waterClosedAt)
{
    finishWater(state, waterClosedAt);
    state.dose = {};
    state.circulation = {};
    state.fillingLowLevel = false;
    state.dilutingSalinity = false;
    state.requireNewFrame = state.hasFrame;
}

}

bool restoreSafety(SafetyState& state, uint64_t now)
{
    cancelLeases(state, state.water.deadline);
    if (!state.initialized || now < state.lastEvaluation ||
        (state.hasFrame && state.latestFrame > state.lastEvaluation) ||
        (state.trackingLowDo && state.lowDoSince > state.lastEvaluation) ||
        !validStarts(state.valveStarts, state.valveCount, state.lastEvaluation) ||
        !validStarts(state.doseStarts, state.doseCount, state.lastEvaluation) ||
        !validStarts(state.circulationStarts, state.circulationCount, state.lastEvaluation)) {
        state.initialized = false;
        return false;
    }
    state.lastEvaluation = now;
    state.hasFrame = true;
    state.latestFrame = now;
    state.requireNewFrame = true;
    return true;
}

Outputs schedule(
    SafetyState& state, const SafetySettings& settings, const Decisions& decisions,
    const Readings& readings, uint64_t now, uint64_t sampledAt, unsigned maxFrameAge
)
{
    Outputs outputs;
    if (now < state.lastEvaluation || now > std::numeric_limits<uint64_t>::max() - LowDoLimitSeconds) {
        cancelLeases(state, state.water.deadline);
        state.initialized = false;
        return outputs;
    }
    state.lastEvaluation = now;
    if (!settings.commissioned || !state.initialized || now < sampledAt || !maxFrameAge ||
        now - sampledAt >= maxFrameAge || sampledAt > std::numeric_limits<uint64_t>::max() - maxFrameAge ||
        (state.hasFrame && sampledAt < state.latestFrame)) {
        cancelLeases(state, now);
        return outputs;
    }
    const bool freshFrame = !state.hasFrame || sampledAt > state.latestFrame;
    if (freshFrame) {
        state.hasFrame = true;
        state.latestFrame = sampledAt;
        state.requireNewFrame = false;
    }
    if (state.requireNewFrame || !decisions.valid ||
        !std::all_of(readings.begin(), readings.end(), [](double value) { return std::isfinite(value); })) {
        cancelLeases(state, now);
        return outputs;
    }

    const uint64_t frameExpiry = sampledAt + maxFrameAge;
    if (readings[Do] >= 5) {
        state.trackingLowDo = false;
    } else if (decisions.includes(6) && !state.trackingLowDo) {
        state.trackingLowDo = true;
        state.lowDoSince = now;
    }

    if (state.trackingLowDo) {
        const auto limit = state.lowDoSince + LowDoLimitSeconds;
        outputs.escalateLowDo = now >= limit;
        if (!outputs.escalateLowDo) {
            outputs.aerator.deadline = std::min(frameExpiry, limit);
        }
    } else if (decisions.includes(7) || decisions.includes(8) || decisions.includes(14)) {
        outputs.aerator.deadline = frameExpiry;
    } else if (decisions.includes(1) || decisions.includes(2)) {
        const unsigned period = decisions.includes(1) ? 7200 : 3600;
        const unsigned duration = decisions.includes(1) ? 600 : 900;
        const uint64_t endOfWindow = (now / period) * period + duration;
        if (now < endOfWindow) {
            outputs.aerator.deadline = std::min(frameExpiry, endOfWindow);
        }
    }

    if (decisions.circulationDemand) {
        state.circulation = {};
        outputs.circulation.deadline = frameExpiry;
    } else if (decisions.includes(11)) {
        if (!state.circulation.active(now) && freshFrame &&
            reserve(state.circulationStarts, state.circulationCount, now, 86400, 1800)) {
            state.circulation.deadline = now + 300;
        }
        if (state.circulation.active(now)) {
            outputs.circulation.deadline = std::min(frameExpiry, state.circulation.deadline);
        }
    } else {
        state.circulation = {};
    }

    const bool waterLocked = decisions.waterLocked || readings[Salinity] < 22 ||
        readings[Level] < 0 || readings[Level] >= 90;
    if (waterLocked || readings[Level] >= NormalLevelPercent) {
        state.fillingLowLevel = false;
    }
    if (waterLocked || readings[Salinity] <= DilutionTargetPpt) {
        state.dilutingSalinity = false;
    }
    WaterRule water = decisions.water;
    if (!waterLocked && state.dilutingSalinity) {
        water = WaterRule::A9;
    } else if (!waterLocked && water == WaterRule::None && state.fillingLowLevel) {
        water = WaterRule::A12;
    }
    if ((water == WaterRule::A9 && readings[Salinity] <= DilutionTargetPpt) ||
        (water == WaterRule::A12 && readings[Level] >= NormalLevelPercent)) {
        water = WaterRule::None;
    }
    if (!state.water.active(now) || waterLocked || water != state.waterRule || state.water.deadline > frameExpiry) {
        finishWater(state, now);
    }

    const auto volumeLimit = water == WaterRule::A9 ? 250u : 750u;
    const unsigned flow = settings.valveMaxMlPerSecond;
    const unsigned duration = settings.valvePulseSeconds;
    const bool volumeSafe = flow && duration && duration <= volumeLimit / flow;
    const bool validA3Duration = water != WaterRule::A3 || (duration >= 10 && duration <= 15);
    const bool recovered = !state.valveOpened ||
        (sampledAt >= state.valveCompleted && sampledAt - state.valveCompleted >= 300);
    if (!state.water.active(now) && freshFrame && !waterLocked && water != WaterRule::None
        && volumeSafe && validA3Duration && recovered
        && duration <= frameExpiry - now
        && reserve(state.valveStarts, state.valveCount, now, 3600)) {
        state.water.deadline = now + duration;
        state.water.maxMillilitres = volumeLimit;
        state.waterRule = water;
        state.fillingLowLevel |= water == WaterRule::A12;
        state.dilutingSalinity |= water == WaterRule::A9;
    }
    outputs.water = state.water;

    const double doseAmount = decisions.dose == DoseRule::A4 ? settings.a4DoseMillilitres : 2;
    const bool dosePermitted = !decisions.includes(13) && !(decisions.includes(4) && decisions.includes(5));
    if (!dosePermitted || doseAmount <= 0 || !std::isfinite(doseAmount) || decisions.dose != state.doseRule ||
        !state.dose.active(now) || state.dose.deadline > frameExpiry || state.dose.maxMillilitres != doseAmount) {
        state.dose = {};
    }
    if (freshFrame && dosePermitted && std::isfinite(doseAmount) && doseAmount > 0 && settings.dosingDeadlineSeconds &&
        decisions.dose != DoseRule::None && !state.dose.active(now) && settings.dosingDeadlineSeconds <= frameExpiry - now
        && reserve(state.doseStarts, state.doseCount, now, 86400, 1800)) {
        state.dose.deadline = now + settings.dosingDeadlineSeconds;
        state.dose.maxMillilitres = doseAmount;
        state.doseRule = decisions.dose;
    }
    outputs.dose = state.dose;
    return outputs;
}

}
