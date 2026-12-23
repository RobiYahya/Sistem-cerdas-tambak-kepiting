#include "AquaCrabFuzzy.h"
#include "AquaCrabSafety.h"

#ifdef NDEBUG
#undef NDEBUG
#endif
#include <cassert>
#include <iostream>
#include <limits>

using namespace aquacrab;

static Decisions withQuality(const Readings& readings, Quality quality, bool previousLowDo = false)
{
    auto inference = evaluate(readings);
    inference.status = quality;
    return decide(inference, readings, previousLowDo);
}

static void verifySafety()
{
    const Readings normal{{8, 6, 27, 30, 20, 80}};
    assert(evaluate(normal).status == Quality::VeryGood);
    const Readings bad{{5, 1, 0, 20, 200, 92}};
    assert(evaluate(bad).status == Quality::Poor);
    auto fault = normal;
    fault[Ph] = std::numeric_limits<double>::quiet_NaN();
    assert(evaluate(fault).status == Quality::Invalid);
    const auto dosing = Readings{{6.2, 6, 27, 30, 20, 80}};
    const auto dosingDecision = decide(evaluate(dosing), dosing, false);
    assert(dosingDecision.includes(5));

    SafetySettings config;
    config.dosingDeadlineSeconds = 4;
    SafetyState state;
    state.initialized = true;
    assert(!schedule(state, config, dosingDecision, dosing, 100, 100, 300).dose.active(100));
    config.commissioned = true;
    assert(schedule(state, config, dosingDecision, dosing, 100, 100, 300).dose.maxMillilitres == 2);
    assert(!schedule(state, config, dosingDecision, dosing, 1899, 1899, 300).dose.active(1899));
    assert(schedule(state, config, dosingDecision, dosing, 1900, 1900, 300).dose.active(1900));
    assert(schedule(state, config, dosingDecision, dosing, 3700, 3700, 300).dose.active(3700));
    assert(!schedule(state, config, dosingDecision, dosing, 5500, 5500, 300).dose.active(5500));
    auto restartedDose = state;
    assert(restoreSafety(restartedDose, 5501));
    assert(!schedule(restartedDose, config, dosingDecision, dosing, 5502, 5502, 300).dose.active(5502));
    assert(schedule(restartedDose, config, dosingDecision, dosing, 86500, 86500, 300).dose.active(86500));

    const Readings hypoxia{{8, 2, 27, 30, 20, 80}};
    const auto lowDecision = decide(evaluate(hypoxia), hypoxia, true);
    assert(lowDecision.includes(6) && lowDecision.includes(7));
    assert(schedule(state, config, lowDecision, hypoxia, 6000, 6000, 300).aerator.active(6000));
    const auto ended = schedule(state, config, lowDecision, hypoxia, 9600, 9600, 300);
    assert(ended.escalateLowDo && !ended.aerator.active(9600));
    assert(!schedule(state, config, lowDecision, hypoxia, 9900, 9600, 300).circulation.active(9900));

    const Readings oversalt{{8, 6, 37, 30, 20, 80}};
    const auto saltDecision = decide(evaluate(oversalt), oversalt, false);
    assert(saltDecision.includes(9));
    config.valvePulseSeconds = 10;
    config.valveMaxMlPerSecond = 26;
    assert(!schedule(state, config, saltDecision, oversalt, 10000, 10000, 300).water.active(10000));
    config.valveMaxMlPerSecond = 25;
    assert(!schedule(state, config, saltDecision, oversalt, 10000, 10000, 300).water.active(10000));
    assert(schedule(state, config, saltDecision, oversalt, 10001, 10001, 300).water.maxMillilitres == 250);
    const Readings full{{8, 6, 37, 30, 20, 100}};
    assert(!schedule(state, config, decide(evaluate(full), full, false), full, 10002, 10002, 300).water.active(10002));
    assert(!schedule(state, config, saltDecision, oversalt, 10301, 10301, 300).water.active(10301));
    assert(schedule(state, config, saltDecision, oversalt, 10302, 10302, 300).water.active(10302));
    auto diluted = oversalt;
    diluted[Salinity] = 33;
    const auto atTarget = decide(evaluate(diluted), diluted, false);
    assert(!schedule(state, config, atTarget, diluted, 10303, 10303, 300).water.active(10303));

    SafetyState circulation;
    circulation.initialized = true;
    const Readings turbid{{8, 6, 27, 30, 100, 80}};
    const auto turbidDecision = decide(evaluate(turbid), turbid, false);
    for (unsigned cycle = 0; cycle < 6; ++cycle) {
        const uint64_t now = 1000 + cycle * 1800;
        assert(schedule(circulation, config, turbidDecision, turbid, now, now, 300).circulation.active(now));
        assert(!schedule(circulation, config, turbidDecision, turbid, now + 300, now + 300, 300).circulation.active(now + 300));
    }
    assert(!schedule(circulation, config, turbidDecision, turbid, 11800, 11800, 300).circulation.active(11800));

    auto emergency = turbid;
    emergency[Do] = 2;
    const auto emergencyDecision = decide(evaluate(emergency), emergency, true);
    assert(emergencyDecision.includes(7) && emergencyDecision.includes(11));
    assert(schedule(circulation, config, emergencyDecision, emergency, 11801, 11801, 300).circulation.active(11801));
    assert(circulation.circulationCount == 6);
    assert(!schedule(circulation, config, turbidDecision, turbid, 11802, 11802, 300).circulation.active(11802));
}

static void verifyPulsesAndInterlocks()
{
    const Readings alkaline{{9.2, 6, 22, 30, 20, 80}};
    const auto a3 = withQuality(alkaline, Quality::Fair);
    assert(a3.includes(3));
    SafetySettings config;
    config.commissioned = true;
    config.valvePulseSeconds = 9;
    config.valveMaxMlPerSecond = 75;
    SafetyState state;
    state.initialized = true;
    assert(!schedule(state, config, a3, alkaline, 999, 999, 300).water.active(999));
    config.valvePulseSeconds = 10;
    config.valveMaxMlPerSecond = 76;
    assert(!schedule(state, config, a3, alkaline, 1000, 1000, 300).water.active(1000));
    config.valveMaxMlPerSecond = 75;
    assert(schedule(state, config, a3, alkaline, 1001, 1001, 300).water.deadline == 1011);
    assert(!schedule(state, config, a3, alkaline, 1310, 1310, 300).water.active(1310));
    assert(schedule(state, config, a3, alkaline, 1311, 1311, 300).water.deadline == 1321);
    assert(schedule(state, config, a3, alkaline, 1621, 1621, 300).water.maxMillilitres == 750);
    assert(!schedule(state, config, a3, alkaline, 1931, 1931, 300).water.active(1931));
    assert(schedule(state, config, a3, alkaline, 4601, 4601, 300).water.active(4601));

    auto lowSalinity = alkaline;
    lowSalinity[Salinity] = 10;
    auto a4 = withQuality(lowSalinity, Quality::Fair);
    assert(a4.includes(4) && a4.includes(10));
    assert(!schedule(state, config, a4, lowSalinity, 4602, 4602, 300).water.active(4602));
    config.dosingDeadlineSeconds = 4;
    config.a4DoseMillilitres = 1.5;
    assert(schedule(state, config, a4, lowSalinity, 4603, 4603, 300).dose.maxMillilitres == 1.5);
    lowSalinity[Level] = 100;
    a4 = withQuality(lowSalinity, Quality::Fair);
    assert(a4.includes(4) && a4.includes(10) && a4.includes(13));
    assert(!schedule(state, config, a4, lowSalinity, 4604, 4604, 300).dose.active(4604));
}

static void verifyFillAndRecovery()
{
    SafetySettings config;
    config.commissioned = true;
    config.valvePulseSeconds = 10;
    config.valveMaxMlPerSecond = 20;
    SafetyState state;
    state.initialized = true;
    Readings lowLevel{{8, 6, 27, 30, 20, 30}};
    auto decision = decide(evaluate(lowLevel), lowLevel, false);
    assert(decision.includes(12));
    assert(schedule(state, config, decision, lowLevel, 20000, 20000, 300).water.active(20000));
    lowLevel[Level] = 55;
    decision = decide(evaluate(lowLevel), lowLevel, false);
    assert(!decision.includes(12));
    assert(schedule(state, config, decision, lowLevel, 20310, 20310, 300).water.active(20310));
    lowLevel[Level] = 65;
    decision = decide(evaluate(lowLevel), lowLevel, false);
    assert(!schedule(state, config, decision, lowLevel, 20312, 20312, 300).water.active(20312));
    lowLevel[Level] = 55;
    decision = decide(evaluate(lowLevel), lowLevel, false);
    assert(!schedule(state, config, decision, lowLevel, 20620, 20620, 300).water.active(20620));

    lowLevel[Level] = 30;
    decision = decide(evaluate(lowLevel), lowLevel, false);
    assert(schedule(state, config, decision, lowLevel, 23620, 23620, 300).water.active(23620));
    // Simulate a reboot after admission and before the nominal physical deadline.
    auto restored = state;
    assert(restoreSafety(restored, 23621));
    assert(!schedule(restored, config, decision, lowLevel, 23621, 23620, 300).water.active(23621));
    assert(!schedule(restored, config, decision, lowLevel, 23622, 23621, 300).water.active(23622));
    assert(!schedule(restored, config, decision, lowLevel, 23929, 23929, 300).water.active(23929));
    assert(schedule(restored, config, decision, lowLevel, 23930, 23930, 300).water.active(23930));
    assert(!schedule(restored, config, decision, lowLevel, 23931, 23929, 300).water.active(23931));
    assert(!schedule(restored, config, decision, lowLevel, 23931, 23930, 300).water.active(23931));

    restored.valveCount = restored.valveStarts.size() + 1;
    assert(!restoreSafety(restored, 23932));
    assert(!restored.initialized);
}

static void verifyAerationWindowsAndRestart()
{
    SafetySettings config;
    config.commissioned = true;
    SafetyState state;
    state.initialized = true;
    Readings readings{{8, 6, 27, 30, 20, 80}};
    const auto a1 = withQuality(readings, Quality::VeryGood);
    const auto a2 = withQuality(readings, Quality::Good);
    assert(schedule(state, config, a1, readings, 599, 599, 300).aerator.deadline == 600);
    assert(!schedule(state, config, a1, readings, 600, 600, 300).aerator.active(600));
    assert(schedule(state, config, a2, readings, 4499, 4499, 300).aerator.deadline == 4500);
    assert(!schedule(state, config, a2, readings, 4500, 4500, 300).aerator.active(4500));
    assert(schedule(state, config, a1, readings, 7200, 7200, 300).aerator.active(7200));

    readings[Do] = 2;
    const auto a6 = withQuality(readings, Quality::Fair);
    assert(schedule(state, config, a6, readings, 7300, 7300, 300).aerator.active(7300));
    auto restored = state;
    assert(restoreSafety(restored, 10799));
    assert(!schedule(restored, config, a6, readings, 10799, 7300, 300).aerator.active(10799));
    const auto a7 = withQuality(readings, Quality::Poor, true);
    assert(a7.includes(7) && a7.includes(14));
    assert(schedule(restored, config, a7, readings, 10899, 10899, 300).aerator.deadline == 10900);
    const auto limit = schedule(restored, config, a7, readings, 10900, 10900, 300);
    assert(limit.escalateLowDo && !limit.aerator.active(10900));
    readings[Do] = 5;
    const auto recovered = withQuality(readings, Quality::Fair);
    assert(!schedule(restored, config, recovered, readings, 10901, 10901, 300).escalateLowDo);

    assert(!schedule(restored, config, a1, readings, 10900, 10900, 300).aerator.active(10900));
    assert(!restored.initialized);
}

int main()
{
    verifySafety();
    verifyPulsesAndInterlocks();
    verifyFillAndRecovery();
    verifyAerationWindowsAndRestart();
    Readings numbers{};
    while (std::cin >> numbers[0] >> numbers[1] >> numbers[2] >> numbers[3] >> numbers[4] >> numbers[5]) {
        const auto result = evaluate(numbers);
        std::cout << static_cast<unsigned>(result.status) << ' ' << result.score;
        for (auto value : result.indices) {
            std::cout << ' ' << value;
        }
        for (auto strength : result.strengths) {
            std::cout << ' ' << strength;
        }
        std::cout << '\n';
    }
    return 0;
}
