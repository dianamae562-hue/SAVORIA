'use strict';

// =============================================================
// OBSERVER / NOTIFICATION CENTER PATTERN (Publish–Subscribe)
// Publishers do not need to know which subscribers are listening.
// =============================================================
window.NotificationCenter = (() => {
    const events = Object.create(null);

    return {
        subscribe(eventName, callback) {
            if (!events[eventName]) events[eventName] = [];
            events[eventName].push(callback);
            return () => {
                events[eventName] = events[eventName].filter((listener) => listener !== callback);
            };
        },

        publish(eventName, data = {}) {
            (events[eventName] || []).forEach((callback) => callback(data));
        }
    };
})();
