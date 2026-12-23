#pragma once

#include <array>
#include <cstdint>

namespace aquacrab {

enum Sensor : uint8_t { Ph, Do, Salinity, Temperature, Turbidity, Level, SensorCount };
enum class Quality : uint8_t { Invalid, Poor, Fair, Good, VeryGood };

struct Trapezoid {
    double a, b, c, d;
};

using Readings = std::array<double, SensorCount>;
using Memberships = std::array<std::array<double, 3>, SensorCount>;
using InputSets = std::array<std::array<Trapezoid, 3>, SensorCount>;

struct Inference {
    Quality status = Quality::Invalid;
    Memberships membership{};
    std::array<double, 3> indices{};
    double score = 0;
    std::array<double, 54> strengths{};
};

const InputSets& defaultInputSets();
const std::array<uint8_t, 27>& fis4ConsequenceScores();
double membership(double value, Trapezoid set);
Inference evaluate(const Readings& readings, const InputSets& sets = defaultInputSets());

enum class WaterRule : uint8_t { None, A3 = 3, A9 = 9, A12 = 12 };
enum class DoseRule : uint8_t { None, A4 = 4, A5 = 5 };

struct Decisions {
    uint16_t rules = 0;
    bool valid = false;
    bool waterLocked = true;
    bool aerationDemand = false;
    bool circulationDemand = false;
    WaterRule water = WaterRule::None;
    DoseRule dose = DoseRule::None;

    bool includes(unsigned rule) const;
};

Decisions decide(const Inference& inference, const Readings& readings, bool previousLowDo);

}
