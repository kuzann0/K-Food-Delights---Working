/**
 * Centralized AJAX handler for consistent request/response handling
 */
class AjaxHandler {
  constructor() {
    this.defaultOptions = {
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "X-Requested-With": "XMLHttpRequest",
      },
    };
    this.retryAttempts = 3;
    this.retryDelay = 1000;
  }

  /**
   * Send an AJAX request
   * @param {string} url - The endpoint URL
   * @param {Object} options - Request options
   * @returns {Promise} - Response promise
   */
  async request(url, options = {}) {
    const finalOptions = {
      ...this.defaultOptions,
      ...options,
      headers: {
        ...this.defaultOptions.headers,
        ...options.headers,
      },
    };

    let attempt = 0;
    while (attempt < this.retryAttempts) {
      try {
        const response = await fetch(url, finalOptions);

        // Parse JSON response
        let data;
        const contentType = response.headers.get("content-type");
        if (contentType && contentType.includes("application/json")) {
          try {
            data = await response.json();
          } catch (e) {
            throw new Error("Invalid JSON response");
          }
        } else {
          data = await response.text();
        }

        // Handle HTTP errors
        if (!response.ok) {
          throw {
            status: response.status,
            statusText: response.statusText,
            data,
          };
        }

        return data;
      } catch (error) {
        attempt++;

        // Don't retry on 401/403 errors
        if (error.status === 401 || error.status === 403) {
          this.handleAuthError(error);
          throw error;
        }

        // Don't retry on last attempt
        if (attempt === this.retryAttempts) {
          this.handleError(error);
          throw error;
        }

        // Wait before retrying
        await new Promise((resolve) =>
          setTimeout(resolve, this.retryDelay * attempt)
        );
      }
    }
  }

  /**
   * Handle authentication errors
   */
  handleAuthError(error) {
    console.error("Authentication error:", error);
    // Redirect to login page if needed
    if (window.location.pathname !== "/login.php") {
      window.location.href = "/login.php";
    }
  }

  /**
   * Handle general errors
   */
  handleError(error) {
    console.error("AJAX error:", error);
    // Show user-friendly error message
    if (typeof showNotification === "function") {
      showNotification("An error occurred. Please try again later.", "error");
    }
  }

  /**
   * GET request helper
   */
  get(url, options = {}) {
    return this.request(url, { ...options, method: "GET" });
  }

  /**
   * POST request helper
   */
  post(url, data, options = {}) {
    return this.request(url, {
      ...options,
      method: "POST",
      body: JSON.stringify(data),
    });
  }

  /**
   * PUT request helper
   */
  put(url, data, options = {}) {
    return this.request(url, {
      ...options,
      method: "PUT",
      body: JSON.stringify(data),
    });
  }

  /**
   * DELETE request helper
   */
  delete(url, options = {}) {
    return this.request(url, { ...options, method: "DELETE" });
  }
}

// Create singleton instance
const ajax = new AjaxHandler();

// Export for module usage
if (typeof module !== "undefined" && module.exports) {
  module.exports = ajax;
} else {
  window.ajax = ajax;
}
