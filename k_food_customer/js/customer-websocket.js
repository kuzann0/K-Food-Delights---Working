// Fixed customer-websocket.js
class CustomerWebSocket {
  constructor(config = {}) {
    this.config = {
      url: config.url || "ws://127.0.0.1:8080",
      reconnectDelay: 1000,
      maxRetries: 5,
      ...config,
    };

    this.messageQueue = {
      order: [],
      payment: [],
    };

    this.socket = null;
    this.isConnected = false;
    this.retryCount = 0;
    this.authToken = null;

    // Bind methods
    this.connect = this.connect.bind(this);
    this.handleMessage = this.handleMessage.bind(this);
    this.handleError = this.handleError.bind(this);
  }

  async connect(token) {
    if (!token) {
      throw new Error("Authentication token required");
    }
    this.authToken = token;

    try {
      this.socket = new WebSocket(this.config.url);

      this.socket.onopen = () => {
        this.isConnected = true;
        this.retryCount = 0;
        this.authenticate();
      };

      this.socket.onmessage = this.handleMessage;
      this.socket.onerror = this.handleError;
      this.socket.onclose = () => {
        this.isConnected = false;
        this.handleReconnect();
      };
    } catch (error) {
      console.error("WebSocket connection error:", error);
      this.handleError(error);
    }
  }

  authenticate() {
    if (!this.isConnected || !this.authToken) return;

    this.send({
      type: "authenticate",
      token: this.authToken,
      role: "customer",
    });
  }

  send(data) {
    if (!this.isConnected) {
      this.messageQueue.order.push(data);
      return;
    }

    try {
      this.socket.send(JSON.stringify(data));
    } catch (error) {
      console.error("Send error:", error);
      this.messageQueue.order.push(data);
    }
  }

  handleMessage(event) {
    try {
      const data = JSON.parse(event.data);
      switch (data.type) {
        case "auth_success":
          this.flushMessageQueue();
          break;
        case "order_update":
          this.handleOrderUpdate(data);
          break;
        case "error":
          this.handleError(new Error(data.message));
          break;
      }
    } catch (error) {
      console.error("Message handling error:", error);
    }
  }

  handleOrderUpdate(data) {
    const event = new CustomEvent("orderUpdate", { detail: data });
    window.dispatchEvent(event);
  }

  handleError(error) {
    console.error("WebSocket error:", error);
    const event = new CustomEvent("wsError", { detail: error });
    window.dispatchEvent(event);
  }

  handleReconnect() {
    if (this.retryCount >= this.config.maxRetries) {
      console.error("Max reconnection attempts reached");
      return;
    }

    setTimeout(() => {
      this.retryCount++;
      this.connect(this.authToken);
    }, this.config.reconnectDelay * Math.pow(2, this.retryCount));
  }

  flushMessageQueue() {
    while (this.messageQueue.order.length > 0) {
      const message = this.messageQueue.order.shift();
      this.send(message);
    }
  }

  disconnect() {
    if (this.socket) {
      this.socket.close();
      this.socket = null;
    }
    this.isConnected = false;
  }
}
