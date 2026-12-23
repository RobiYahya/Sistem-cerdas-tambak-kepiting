#pragma once

#include "AquaCrabSafety.h"

#include <Preferences.h>

namespace aquacrab {

// Keep one instance per commissioned unit and call from a single owner task.
class NvsJournal {
public:
    static constexpr size_t payloadCapacity = 480;
    static constexpr size_t frameCapacity = 6;

    bool begin();
    bool loadSafety(SafetyState& state);
    bool saveSafety(const SafetyState& state);
    bool enqueue(const char* payload);
    bool peek(char (&payload)[payloadCapacity], uint32_t& id) const;
    bool acknowledge(uint32_t id);

private:
    struct Frame {
        uint32_t id;
        char payload[payloadCapacity];
    };
    struct Queue {
        uint32_t version;
        uint32_t nextId;
        unsigned head;
        unsigned count;
        Frame frames[frameCapacity];
    };

    Preferences nvs_;
    Queue queue_{};
    bool usable_ = false;
};
}
