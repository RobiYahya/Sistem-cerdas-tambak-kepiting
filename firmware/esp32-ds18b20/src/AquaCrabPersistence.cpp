#include "AquaCrabPersistence.h"

#include <cstring>
#include <type_traits>

namespace aquacrab {
namespace {

constexpr uint32_t layoutVersion = 1;
constexpr char storageNamespace[] = "aquacrab-edge";
constexpr char queueKey[] = "telemetry-v1";
constexpr char safetyKey[] = "safety-v1";

struct SafetyRecord {
    uint32_t version;
    SafetyState state;
};

static_assert(std::is_trivially_copyable<SafetyState>::value, "Safety state must be serializable");

}

bool NvsJournal::begin()
{
    if (usable_) {
        return true;
    }
    if (!nvs_.begin(storageNamespace, false)) {
        return false;
    }

    const size_t length = nvs_.getBytesLength(queueKey);
    if (length == 0 && !nvs_.isKey(queueKey)) {
        queue_ = {};
        queue_.version = layoutVersion;
        queue_.nextId = 1;
        usable_ = true;
        return true;
    }

    if (length != sizeof(queue_) ||
        nvs_.getBytes(queueKey, &queue_, sizeof(queue_)) != sizeof(queue_) ||
        queue_.version != layoutVersion || queue_.head >= frameCapacity ||
        queue_.count > frameCapacity || queue_.nextId == 0) {
        nvs_.end();
        return false;
    }

    for (size_t i = 0; i < queue_.count; ++i) {
        const auto& frame = queue_.frames[(queue_.head + i) % frameCapacity];
        if (frame.id == 0 || frame.payload[0] == 0 ||
            !std::memchr(frame.payload, 0, sizeof(frame.payload))) {
            nvs_.end();
            return false;
        }
    }
    usable_ = true;
    return true;
}

bool NvsJournal::loadSafety(SafetyState& state)
{
    SafetyRecord record{};
    if (!usable_ || nvs_.getBytesLength(safetyKey) != sizeof(record) ||
        nvs_.getBytes(safetyKey, &record, sizeof(record)) != sizeof(record) ||
        record.version != layoutVersion) {
        return false;
    }
    state = record.state;
    return true;
}

bool NvsJournal::saveSafety(const SafetyState& state)
{
    if (!usable_) {
        return false;
    }
    const SafetyRecord record{layoutVersion, state};
    return nvs_.putBytes(safetyKey, &record, sizeof(record)) == sizeof(record);
}

bool NvsJournal::enqueue(const char* payload)
{
    if (!usable_ || queue_.count >= frameCapacity || !payload) {
        return false;
    }
    const size_t length = strnlen(payload, payloadCapacity);
    if (length == 0 || length >= payloadCapacity) {
        return false;
    }

    Queue next = queue_;
    auto& frame = next.frames[(next.head + next.count) % frameCapacity];
    frame = {};
    frame.id = next.nextId++;
    if (next.nextId == 0) {
        next.nextId = 1;
    }
    std::memcpy(frame.payload, payload, length);
    ++next.count;

    if (nvs_.putBytes(queueKey, &next, sizeof(next)) != sizeof(next)) {
        return false;
    }
    queue_ = next;
    return true;
}

bool NvsJournal::peek(char (&payload)[payloadCapacity], uint32_t& id) const
{
    if (!usable_ || queue_.count == 0) {
        return false;
    }

    const auto& frame = queue_.frames[queue_.head];
    std::memcpy(payload, frame.payload, sizeof(frame.payload));
    id = frame.id;
    return true;
}

bool NvsJournal::acknowledge(uint32_t id)
{
    if (!usable_ || queue_.count == 0 || queue_.frames[queue_.head].id != id) {
        return false;
    }

    Queue next = queue_;
    next.frames[next.head] = {};
    next.head = (next.head + 1) % frameCapacity;
    --next.count;
    if (nvs_.putBytes(queueKey, &next, sizeof(next)) != sizeof(next)) {
        return false;
    }
    queue_ = next;
    return true;
}

}
