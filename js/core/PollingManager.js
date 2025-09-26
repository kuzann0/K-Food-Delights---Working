/**
 * PollingManager Module
 * Handles fallback polling when WebSocket is unavailable
 */

class PollingManager {
  constructor(config) {
    this.config = config;
    this.intervals = new Map();
    this.lastPoll = new Map();
    this.errorCounts = new Map();
    this.active = false;
  }

  start(endpoint, callback, interval = null) {
    if (this.intervals.has(endpoint)) {
      console.warn(`Polling already active for ${endpoint}`);
      return false;
    }

    this.lastPoll.set(endpoint, 0);
    this.errorCounts.set(endpoint, 0);

    const pollInterval = interval || this.config.polling.interval;

    const poll = async () => {
      if (!this.active) return;

      try {
        const now = Date.now();
        const lastPollTime = this.lastPoll.get(endpoint);

        // Prevent polling too frequently
        if (now - lastPollTime < pollInterval * 0.9) {
          return;
        }

        this.lastPoll.set(endpoint, now);
        const response = await fetch(endpoint, {
          credentials: "include",
          headers: {
            "X-Requested-With": "XMLHttpRequest",
          },
        });

        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }

        const data = await response.json();
        this.errorCounts.set(endpoint, 0);
        callback(data);
      } catch (error) {
        console.error(`Polling error for ${endpoint}:`, error);
        const errorCount = this.errorCounts.get(endpoint) + 1;
        this.errorCounts.set(endpoint, errorCount);

        if (errorCount >= this.config.polling.maxAttempts) {
          this.stop(endpoint);
          this.emit("maxErrorsReached", { endpoint, error });
        }
      }
    };

    // Initial poll
    poll();

    // Set up interval
    const intervalId = setInterval(poll, pollInterval);
    this.intervals.set(endpoint, intervalId);
    this.active = true;

    return true;
  }

  stop(endpoint) {
    if (this.intervals.has(endpoint)) {
      clearInterval(this.intervals.get(endpoint));
      this.intervals.delete(endpoint);
      this.lastPoll.delete(endpoint);
      this.errorCounts.delete(endpoint);
    }

    if (this.intervals.size === 0) {
      this.active = false;
    }
  }

  stopAll() {
    for (const endpoint of this.intervals.keys()) {
      this.stop(endpoint);
    }
    this.active = false;
  }

  isPolling(endpoint) {
    return this.intervals.has(endpoint);
  }

  getStatus(endpoint) {
    return {
      active: this.isPolling(endpoint),
      lastPoll: this.lastPoll.get(endpoint),
      errorCount: this.errorCounts.get(endpoint) || 0,
    };
  }
}

// Export as module or attach to window
if (typeof module !== "undefined" && module.exports) {
  module.exports = PollingManager;
} else {
  window.PollingManager = PollingManager;
}
