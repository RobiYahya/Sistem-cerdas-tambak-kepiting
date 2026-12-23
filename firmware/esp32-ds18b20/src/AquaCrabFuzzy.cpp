#include "AquaCrabFuzzy.h"

#include <algorithm>
#include <cmath>

namespace aquacrab {
namespace {

constexpr InputSets inputs = {{
    {{{5, 5, 6.8, 7.5}, {7.2, 7.6, 8.4, 8.7}, {8.4, 9, 11, 11}}},
    {{{0, 0, 3, 5}, {4, 5, 8, 9}, {8, 9, 12, 12}}},
    {{{0, 0, 10, 20}, {15, 22, 30, 33}, {30, 35, 40, 40}}},
    {{{20, 20, 25, 28}, {26, 28, 32, 33}, {32, 34, 40, 40}}},
    {{{0, 0, 30, 60}, {40, 80, 150, 180}, {150, 200, 300, 300}}},
    {{{0, 0, 40, 60}, {50, 65, 90, 95}, {90, 95, 100, 100}}},
}};

constexpr std::array<Trapezoid, 3> indexSets = {{
    {0, 0, 25, 45}, {30, 48, 62, 80}, {65, 80, 100, 100},
}};
constexpr std::array<Trapezoid, 4> qualitySets = {{
    {0, 0, 15, 30}, {20, 35, 45, 55}, {45, 58, 72, 82}, {75, 88, 100, 100},
}};

constexpr uint8_t indexConsequents[3][9] = {
    {0, 0, 1, 1, 2, 2, 0, 1, 1},
    {0, 0, 0, 1, 2, 1, 0, 1, 0},
    {1, 2, 2, 0, 1, 1, 0, 0, 0},
};

constexpr std::array<uint8_t, 27> qualityConsequences = {{
    0, 0, 0, 0, 0, 1, 1, 1, 1,
    0, 0, 1, 1, 1, 1, 1, 2, 2,
    1, 1, 1, 1, 2, 2, 2, 2, 3,
}};

constexpr std::array<uint8_t, 27> consequenceScores = {{
    0, 1, 2, 2, 3, 4, 4, 5, 6,
    2, 3, 4, 4, 5, 6, 6, 7, 8,
    4, 5, 6, 6, 7, 8, 8, 9, 10,
}};

constexpr Readings minimum = {{5, 0, 0, 20, 0, 0}};
constexpr Readings maximum = {{11, 12, 40, 40, 300, 100}};

double roundPositive(double value, double scale)
{
    return std::floor(value * scale + 0.5 + 1e-12) / scale;
}

bool validSet(Trapezoid set)
{
    return std::isfinite(set.a) && std::isfinite(set.b) && std::isfinite(set.c)
        && std::isfinite(set.d) && set.a <= set.b && set.b <= set.c && set.c <= set.d;
}

template<size_t Count>
bool centroid(const std::array<Trapezoid, Count>& sets, const std::array<double, Count>& clip, double& result)
{
    double numerator = 0;
    double denominator = 0;
    for (int step = 0; step <= 200; ++step) {
        const double z = step * 0.5;
        double degree = 0;
        for (size_t term = 0; term < Count; ++term) {
            degree = std::max(degree, std::min(clip[term], membership(z, sets[term])));
        }
        numerator += z * degree;
        denominator += degree;
    }
    if (denominator <= 0) {
        return false;
    }
    result = roundPositive(numerator / denominator, 10);
    return true;
}

Quality classify(double score)
{
    if (score < 30) {
        return Quality::Poor;
    }
    if (score < 55) {
        return Quality::Fair;
    }
    return score < 82 ? Quality::Good : Quality::VeryGood;
}

void mark(Decisions& decisions, unsigned rule, bool fires)
{
    if (fires) {
        decisions.rules |= static_cast<uint16_t>(1u << (rule - 1));
    }
}

}

const InputSets& defaultInputSets()
{
    return inputs;
}

const std::array<uint8_t, 27>& fis4ConsequenceScores()
{
    return consequenceScores;
}

double membership(double value, Trapezoid set)
{
    if ((set.a == set.b && value <= set.c) || (set.c == set.d && value >= set.b)) {
        return 1;
    }
    if (value <= set.a || value >= set.d) {
        return 0;
    }
    if (value < set.b) {
        return (value - set.a) / (set.b - set.a);
    }
    if (value > set.c) {
        return (set.d - value) / (set.d - set.c);
    }
    return 1;
}

Inference evaluate(const Readings& readings, const InputSets& sets)
{
    Inference result;
    for (size_t sensor = 0; sensor < SensorCount; ++sensor) {
        if (!std::isfinite(readings[sensor])) {
            return result;
        }
        const double value = std::max(minimum[sensor], std::min(maximum[sensor], readings[sensor]));
        for (size_t term = 0; term < 3; ++term) {
            if (!validSet(sets[sensor][term])) {
                return result;
            }
            result.membership[sensor][term] = membership(value, sets[sensor][term]);
        }
    }

    std::array<std::array<double, 3>, 3> indicesMembership{};
    for (size_t index = 0; index < 3; ++index) {
        std::array<double, 3> clip{};
        for (size_t left = 0; left < 3; ++left) {
            for (size_t right = 0; right < 3; ++right) {
                const size_t rule = 3 * left + right;
                const double alpha = std::min(result.membership[2 * index][left],
                                              result.membership[2 * index + 1][right]);
                result.strengths[9 * index + rule] = alpha;
                const auto output = indexConsequents[index][rule];
                clip[output] = std::max(clip[output], alpha);
            }
        }
        if (!centroid(indexSets, clip, result.indices[index])) {
            return result;
        }
        for (size_t term = 0; term < 3; ++term) {
            indicesMembership[index][term] = roundPositive(
                membership(result.indices[index], indexSets[term]), 1000);
        }
    }

    const auto poorDominates = [](const std::array<double, 3>& terms) {
        return terms[0] > 0 && terms[0] >= terms[1] && terms[0] >= terms[2];
    };
    const bool bothPoor = poorDominates(indicesMembership[0]) && poorDominates(indicesMembership[1]);

    std::array<double, 4> clip{};
    for (size_t chemical = 0; chemical < 3; ++chemical) {
        for (size_t osmotic = 0; osmotic < 3; ++osmotic) {
            if (bothPoor && (chemical != 0 || osmotic != 0)) {
                continue;
            }
            for (size_t physical = 0; physical < 3; ++physical) {
                const size_t rule = 9 * chemical + 3 * osmotic + physical;
                const double alpha = std::min({indicesMembership[0][chemical],
                    indicesMembership[1][osmotic], indicesMembership[2][physical]});
                result.strengths[27 + rule] = alpha;
                const auto output = qualityConsequences[rule];
                clip[output] = std::max(clip[output], alpha);
            }
        }
    }

    if (centroid(qualitySets, clip, result.score)) {
        result.status = classify(result.score);
    }
    return result;
}

bool Decisions::includes(unsigned rule) const
{
    return rule >= 1 && rule <= 14 && (rules & (1u << (rule - 1))) != 0;
}

Decisions decide(const Inference& inference, const Readings& readings, bool previousLowDo)
{
    Decisions result;
    if (inference.status == Quality::Invalid) {
        return result;
    }
    result.valid = true;
    const auto& degree = inference.membership;
    const bool alkalineFair = inference.status == Quality::Fair && degree[Ph][2] > 0.5;
    const bool lowSalinity = readings[Salinity] < 22;

    mark(result, 1, inference.status == Quality::VeryGood);
    mark(result, 2, inference.status == Quality::Good);
    mark(result, 3, alkalineFair && !lowSalinity);
    mark(result, 4, alkalineFair && lowSalinity);
    mark(result, 5, degree[Ph][0] > 0.5);
    mark(result, 6, degree[Do][0] > 0.4);
    mark(result, 7, previousLowDo && degree[Do][0] > 0.8);
    mark(result, 8, degree[Temperature][2] > 0.5);
    mark(result, 9, degree[Salinity][2] > 0.6 && readings[Salinity] > 33);
    mark(result, 10, degree[Salinity][0] > 0.6);
    mark(result, 11, degree[Turbidity][1] > 0.5);
    mark(result, 12, degree[Level][0] > 0.5 && !lowSalinity);
    mark(result, 13, degree[Level][2] > 0.8);
    mark(result, 14, inference.status == Quality::Poor);

    result.waterLocked = result.includes(4) || result.includes(8)
        || result.includes(10) || result.includes(13);
    if (!result.waterLocked) {
        if (result.includes(9)) {
            result.water = WaterRule::A9;
        } else if (result.includes(3)) {
            result.water = WaterRule::A3;
        } else if (result.includes(12)) {
            result.water = WaterRule::A12;
        }
    }
    result.dose = result.includes(4) ? DoseRule::A4 :
        (result.includes(5) ? DoseRule::A5 : DoseRule::None);
    result.aerationDemand = result.includes(6) || result.includes(7) || result.includes(8) || result.includes(14);
    result.circulationDemand = result.includes(7) || result.includes(8) || result.includes(14);
    return result;
}

}
