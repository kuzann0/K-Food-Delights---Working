class ConnectionStatusIndicator {
  constructor() {
    this.createStatusElement();
  }

  createStatusElement() {
    const indicator = document.createElement("div");
    indicator.id = "connection-status";
    indicator.style.cssText = `
            position: fixed;
            bottom: 20px;
            right: 20px;
            padding: 8px 16px;
            border-radius: 4px;
            font-size: 14px;
            z-index: 9999;
            transition: all 0.3s ease;
        `;
    document.body.appendChild(indicator);
    this.element = indicator;
  }

  updateStatus(status) {
    const statusConfig = {
      connected: {
        text: "🟢 Connected",
        color: "#4caf50",
        bgColor: "#e8f5e9",
      },
      disconnected: {
        text: "🔴 Disconnected",
        color: "#f44336",
        bgColor: "#ffebee",
      },
      connecting: {
        text: "🟡 Connecting...",
        color: "#ff9800",
        bgColor: "#fff3e0",
      },
      reconnecting: {
        text: "🟡 Reconnecting...",
        color: "#ff9800",
        bgColor: "#fff3e0",
      },
      error: {
        text: "❌ Connection Error",
        color: "#d32f2f",
        bgColor: "#ffebee",
      },
    };

    const config = statusConfig[status];
    if (!config) return;

    this.element.textContent = config.text;
    this.element.style.color = config.color;
    this.element.style.backgroundColor = config.bgColor;
    this.element.style.border = `1px solid ${config.color}`;
  }
}

// Export for module usage
if (typeof module !== "undefined" && module.exports) {
  module.exports = ConnectionStatusIndicator;
}
