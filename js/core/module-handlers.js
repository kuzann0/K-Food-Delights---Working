/**
 * Customer Module AJAX Handler
 * Handles customer-specific AJAX operations
 */
class CustomerAjaxHandler extends AjaxCore {
  constructor(config = {}) {
    super({
      ...config,
      defaultPollingInterval: 5000, // 5 seconds for order status
    });

    // Bind methods
    this.submitOrder = this.submitOrder.bind(this);
    this.checkOrderStatus = this.checkOrderStatus.bind(this);
    this.updateCart = this.updateCart.bind(this);
  }

  /**
   * Submit a new order
   */
  async submitOrder(orderData) {
    return this.request("/api/customer/submit-order", {
      method: "POST",
      body: orderData,
    });
  }

  /**
   * Start polling order status
   */
  startOrderStatusPolling(orderId) {
    return this.startPolling(
      `order_${orderId}`,
      `/api/customer/order-status?id=${orderId}`,
      {
        interval: 5000,
        method: "GET",
      }
    );
  }

  /**
   * Update shopping cart
   */
  async updateCart(cartData) {
    return this.request("/api/customer/update-cart", {
      method: "POST",
      body: cartData,
    });
  }
}

/**
 * Crew Module AJAX Handler
 * Handles kitchen and order management operations
 */
class CrewAjaxHandler extends AjaxCore {
  constructor(config = {}) {
    super({
      ...config,
      defaultPollingInterval: 3000, // 3 seconds for order queue
    });

    // Bind methods
    this.updateOrderStatus = this.updateOrderStatus.bind(this);
    this.fetchOrderQueue = this.fetchOrderQueue.bind(this);
  }

  /**
   * Start polling order queue
   */
  startOrderQueuePolling() {
    return this.startPolling("order_queue", "/api/crew/order-queue", {
      interval: 3000,
      method: "GET",
    });
  }

  /**
   * Update order status
   */
  async updateOrderStatus(orderId, status) {
    return this.request("/api/crew/update-order-status", {
      method: "POST",
      body: { orderId, status },
    });
  }
}

/**
 * Admin Module AJAX Handler
 * Handles system monitoring and management operations
 */
class AdminAjaxHandler extends AjaxCore {
  constructor(config = {}) {
    super({
      ...config,
      defaultPollingInterval: 30000, // 30 seconds for system metrics
    });

    // Bind methods
    this.fetchMetrics = this.fetchMetrics.bind(this);
    this.fetchSystemStatus = this.fetchSystemStatus.bind(this);
  }

  /**
   * Start polling system metrics
   */
  startMetricsPolling() {
    return this.startPolling("system_metrics", "/api/admin/metrics", {
      interval: 30000,
      method: "GET",
    });
  }

  /**
   * Fetch system status
   */
  async fetchSystemStatus() {
    return this.request("/api/admin/system-status", {
      method: "GET",
    });
  }
}
