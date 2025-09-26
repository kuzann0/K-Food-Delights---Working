class ConnectionStatusIndicator {
  constructor(containerId) {
    this.container = document.getElementById(containerId);
    if (!this.container) {
      throw new Error(`Container element with id '${containerId}' not found`);
    }

    this.render();
    this.attachListeners();
  }

  render() {
    this.container.innerHTML = `
            <div class="connection-status">
                <span class="status-icon disconnected"></span>
                <span class="status-text">Disconnected</span>
                <div class="status-details hidden">
                    <p class="last-event"></p>
                    <button class="retry-button hidden">Retry Connection</button>
                </div>
            </div>
        `;

    // Add styles
    const style = document.createElement("style");
    style.textContent = `
            .connection-status {
                display: flex;
                align-items: center;
                padding: 8px;
                border-radius: 4px;
                background: #f5f5f5;
                margin: 8px 0;
            }

            .status-icon {
                width: 12px;
                height: 12px;
                border-radius: 50%;
                margin-right: 8px;
            }

            .status-icon.connected { background-color: #4caf50; }
            .status-icon.disconnected { background-color: #f44336; }
            .status-icon.connecting { 
                background-color: #ff9800;
                animation: pulse 1s infinite;
            }
            .status-icon.error { background-color: #f44336; }

            .status-text {
                font-size: 14px;
                color: #333;
            }

            .status-details {
                margin-left: 16px;
                font-size: 12px;
                color: #666;
            }

            .retry-button {
                padding: 4px 8px;
                border: 1px solid #ddd;
                border-radius: 4px;
                background: #fff;
                cursor: pointer;
                margin-left: 8px;
            }

            .retry-button:hover {
                background: #f0f0f0;
            }

            .hidden {
                display: none;
            }

            @keyframes pulse {
                0% { opacity: 1; }
                50% { opacity: 0.5; }
                100% { opacity: 1; }
            }
        `;
    document.head.appendChild(style);
  }

  attachListeners() {
    const retryButton = this.container.querySelector(".retry-button");
    retryButton?.addEventListener("click", () => {
      this.onRetryClick?.();
      this.updateStatus("connecting");
    });
  }

  updateStatus(status, details = "") {
    const statusIcon = this.container.querySelector(".status-icon");
    const statusText = this.container.querySelector(".status-text");
    const statusDetails = this.container.querySelector(".status-details");
    const retryButton = this.container.querySelector(".retry-button");
    const lastEvent = this.container.querySelector(".last-event");

    // Remove all status classes
    statusIcon.classList.remove(
      "connected",
      "disconnected",
      "connecting",
      "error"
    );

    // Add appropriate class and text
    switch (status) {
      case "connected":
        statusIcon.classList.add("connected");
        statusText.textContent = "Connected";
        retryButton.classList.add("hidden");
        break;
      case "disconnected":
        statusIcon.classList.add("disconnected");
        statusText.textContent = "Disconnected";
        retryButton.classList.remove("hidden");
        break;
      case "connecting":
        statusIcon.classList.add("connecting");
        statusText.textContent = "Connecting...";
        retryButton.classList.add("hidden");
        break;
      case "error":
        statusIcon.classList.add("error");
        statusText.textContent = "Connection Error";
        retryButton.classList.remove("hidden");
        break;
    }

    if (details) {
      lastEvent.textContent = details;
      statusDetails.classList.remove("hidden");
    } else {
      statusDetails.classList.add("hidden");
    }
  }

  setRetryCallback(callback) {
    this.onRetryClick = callback;
  }
}
