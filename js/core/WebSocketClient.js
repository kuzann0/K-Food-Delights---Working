class WebSocketClient {
  constructor(config) {
    this.config = {
      protocol: window.location.protocol === "https:" ? "wss:" : "ws:",
      host: config.host || window.location.hostname,
      port: config.port || "8080",
      reconnect: {
        attempts: config.reconnect?.attempts || 5,
        initialDelay: config.reconnect?.initialDelay || 1000,
        maxDelay: config.reconnect?.maxDelay || 30000,
        backoff: config.reconnect?.backoff || 1.5,
      },
      heartbeat: {
        interval: config.heartbeat?.interval || 30000,
        timeout: config.heartbeat?.timeout || 5000,
      },
    };

    this.ws = null;
    this.reconnectAttempts = 0;
    this.reconnectTimeout = null;
    this.heartbeatInterval = null;
    this.heartbeatTimeout = null;
    this.messageQueue = [];
    this.subscriptions = new Map();
    this.connectionStatus = new BehaviorSubject("disconnected");
    this.authToken = null;
  }

  connect() {
    if (this.ws?.readyState === WebSocket.CONNECTING) return;

    const url = `${this.config.protocol}//${this.config.host}:${this.config.port}`;
    this.ws = new WebSocket(url);

    this.ws.onopen = () => this.handleOpen();
    this.ws.onclose = () => this.handleClose();
    this.ws.onerror = (error) => this.handleError(error);
    this.ws.onmessage = (event) => this.handleMessage(event);

    this.startHeartbeat();
  }

  handleOpen() {
    console.log("WebSocket connection established");
    this.connectionStatus.next("connected");
    this.reconnectAttempts = 0;
    this.flushMessageQueue();

    if (this.authToken) {
      this.authenticate(this.authToken);
    }
  }

  handleClose() {
    this.connectionStatus.next("disconnected");
    this.clearHeartbeat();

    if (this.reconnectAttempts < this.config.reconnect.attempts) {
      const delay = Math.min(
        this.config.reconnect.initialDelay *
          Math.pow(this.config.reconnect.backoff, this.reconnectAttempts),
        this.config.reconnect.maxDelay
      );

      this.reconnectTimeout = setTimeout(() => {
        this.reconnectAttempts++;
        this.connect();
      }, delay);
    } else {
      console.error("Maximum reconnection attempts reached");
      this.connectionStatus.next("failed");
    }
  }

  handleError(error) {
    console.error("WebSocket error:", error);
    this.connectionStatus.next("error");
  }

  handleMessage(event) {
    try {
      const message = JSON.parse(event.data);

      switch (message.type) {
        case "heartbeat":
          this.handleHeartbeatResponse();
          break;
        case "auth_success":
          this.handleAuthSuccess(message);
          break;
        case "auth_error":
          this.handleAuthError(message);
          break;
        default:
          this.notifySubscribers(message);
      }
    } catch (error) {
      console.error("Error parsing message:", error);
    }
  }

  send(message) {
    if (this.ws?.readyState === WebSocket.OPEN) {
      this.ws.send(JSON.stringify(message));
    } else {
      this.messageQueue.push(message);
    }
  }

  authenticate(token) {
    this.authToken = token;
    this.send({
      type: "auth",
      token: token,
    });
  }

  subscribe(channel, callback) {
    if (!this.subscriptions.has(channel)) {
      this.subscriptions.set(channel, new Set());
      this.send({
        type: "subscribe",
        channel: channel,
      });
    }
    this.subscriptions.get(channel).add(callback);
  }

  unsubscribe(channel, callback) {
    const callbacks = this.subscriptions.get(channel);
    if (callbacks) {
      callbacks.delete(callback);
      if (callbacks.size === 0) {
        this.subscriptions.delete(channel);
      }
    }
  }

  notifySubscribers(message) {
    if (message.channel && this.subscriptions.has(message.channel)) {
      this.subscriptions.get(message.channel).forEach((callback) => {
        try {
          callback(message);
        } catch (error) {
          console.error("Error in subscriber callback:", error);
        }
      });
    }
  }

  startHeartbeat() {
    this.heartbeatInterval = setInterval(() => {
      if (this.ws?.readyState === WebSocket.OPEN) {
        this.send({ type: "heartbeat" });
        this.heartbeatTimeout = setTimeout(() => {
          console.warn("Heartbeat timeout, reconnecting...");
          this.ws.close();
        }, this.config.heartbeat.timeout);
      }
    }, this.config.heartbeat.interval);
  }

  handleHeartbeatResponse() {
    if (this.heartbeatTimeout) {
      clearTimeout(this.heartbeatTimeout);
      this.heartbeatTimeout = null;
    }
  }

  clearHeartbeat() {
    if (this.heartbeatInterval) {
      clearInterval(this.heartbeatInterval);
      this.heartbeatInterval = null;
    }
    if (this.heartbeatTimeout) {
      clearTimeout(this.heartbeatTimeout);
      this.heartbeatTimeout = null;
    }
  }

  flushMessageQueue() {
    while (this.messageQueue.length > 0) {
      const message = this.messageQueue.shift();
      this.send(message);
    }
  }

  disconnect() {
    if (this.ws) {
      this.ws.close();
    }
    this.clearHeartbeat();
    if (this.reconnectTimeout) {
      clearTimeout(this.reconnectTimeout);
      this.reconnectTimeout = null;
    }
  }

  getConnectionStatus() {
    return this.connectionStatus.asObservable();
  }
}
