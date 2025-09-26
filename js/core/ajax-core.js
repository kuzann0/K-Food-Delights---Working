/**
 * KFoodDelights AJAX Core
 * Standardized AJAX handling for all modules
 */
class AjaxCore {
  constructor(config = {}) {
    this.config = {
      baseUrl: "",
      defaultPollingInterval: 5000,
      maxRetries: 3,
      retryDelay: 2000,
      timeout: 10000,
      ...config,
    };

    this.activePolls = new Map();
    this.eventHandlers = new Map();
    this.retryCount = new Map();
    this.lastSuccess = new Map();
  }

  /**
   * Make an AJAX request with retry logic
   */
  async request(endpoint, options = {}) {
    const requestKey = `${options.method || "GET"}_${endpoint}`;
    let attempts = 0;

    while (attempts <= this.config.maxRetries) {
      try {
        const controller = new AbortController();
        const timeoutId = setTimeout(
          () => controller.abort(),
          this.config.timeout
        );

        const response = await fetch(this.config.baseUrl + endpoint, {
          method: options.method || "GET",
          headers: {
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
            ...options.headers,
          },
          body: options.body ? JSON.stringify(options.body) : undefined,
          signal: controller.signal,
        });

        clearTimeout(timeoutId);

        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }

        const data = await response.json();

        // Reset retry count on success
        this.retryCount.set(requestKey, 0);
        this.lastSuccess.set(requestKey, Date.now());

        return data;
      } catch (error) {
        attempts++;

        // Update retry metrics
        const currentRetries = this.retryCount.get(requestKey) || 0;
        this.retryCount.set(requestKey, currentRetries + 1);

        if (attempts > this.config.maxRetries) {
          this.handleError(requestKey, error);
          throw error;
        }

        // Wait before retrying with exponential backoff
        await new Promise((resolve) =>
          setTimeout(
            resolve,
            this.config.retryDelay * Math.pow(2, attempts - 1)
          )
        );
      }
    }
  }

  /**
   * Start polling an endpoint
   */
  startPolling(key, endpoint, options = {}) {
    if (this.activePolls.has(key)) {
      console.warn(`Polling already active for key: ${key}`);
      return;
    }

    const interval = options.interval || this.config.defaultPollingInterval;
    const pollFunction = async () => {
      try {
        const data = await this.request(endpoint, options);
        this.emit(`${key}_update`, data);
      } catch (error) {
        this.emit(`${key}_error`, error);
      }
    };

    // Initial poll
    pollFunction();

    // Set up interval
    const timerId = setInterval(pollFunction, interval);
    this.activePolls.set(key, timerId);

    // Return control object
    return {
      stop: () => this.stopPolling(key),
      updateInterval: (newInterval) =>
        this.updatePollingInterval(key, newInterval),
    };
  }

  /**
   * Stop polling for a specific key
   */
  stopPolling(key) {
    const timerId = this.activePolls.get(key);
    if (timerId) {
      clearInterval(timerId);
      this.activePolls.delete(key);
    }
  }

  /**
   * Update polling interval
   */
  updatePollingInterval(key, newInterval) {
    if (this.activePolls.has(key)) {
      this.stopPolling(key);
      this.startPolling(key, endpoint, { ...options, interval: newInterval });
    }
  }

  /**
   * Register event handler
   */
  on(event, handler) {
    if (!this.eventHandlers.has(event)) {
      this.eventHandlers.set(event, new Set());
    }
    this.eventHandlers.get(event).add(handler);
  }

  /**
   * Remove event handler
   */
  off(event, handler) {
    const handlers = this.eventHandlers.get(event);
    if (handlers) {
      handlers.delete(handler);
    }
  }

  /**
   * Emit event to handlers
   */
  emit(event, data) {
    const handlers = this.eventHandlers.get(event);
    if (handlers) {
      handlers.forEach((handler) => {
        try {
          handler(data);
        } catch (error) {
          console.error(`Error in ${event} handler:`, error);
        }
      });
    }
  }

  /**
   * Handle request errors
   */
  handleError(requestKey, error) {
    console.error(`Request error for ${requestKey}:`, error);
    this.emit("error", { requestKey, error });

    // Log to server if enabled
    if (this.config.errorLogging) {
      this.request("/api/log/error", {
        method: "POST",
        body: {
          requestKey,
          error: error.message,
          timestamp: new Date().toISOString(),
        },
      }).catch(console.error);
    }
  }

  /**
   * Get metrics for monitoring
   */
  getMetrics() {
    return {
      activePolls: Array.from(this.activePolls.keys()),
      retryMetrics: Object.fromEntries(this.retryCount),
      lastSuccess: Object.fromEntries(this.lastSuccess),
    };
  }
}
