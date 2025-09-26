class ConnectionStatusIndicator {
  constructor(containerId = "connection-status") {
    this.container =
      document.getElementById(containerId) || this.createContainer(containerId);
    this.status = "disconnected";
    this.render();
  }

  createContainer(id) {
    const div = document.createElement("div");
    div.id = id;
    div.className = "connection-status-indicator";
    document.body.appendChild(div);
    return div;
  }

  updateStatus(status, message = "") {
    this.status = status;
    this.render(message);
  }

  render(message = "") {
    const statusClasses = {
      connected: "status-connected",
      disconnected: "status-disconnected",
      connecting: "status-connecting",
      error: "status-error",
      fallback: "status-fallback",
    };

    const statusMessages = {
      connected: "Connected",
      disconnected: "Disconnected",
      connecting: "Connecting...",
      error: "Connection Error",
      fallback: "Using Fallback",
    };

    this.container.className = `connection-status-indicator ${
      statusClasses[this.status]
    }`;
    this.container.innerHTML = `
            <div class="status-icon"></div>
            <span class="status-text">${statusMessages[this.status]}</span>
            ${message ? `<span class="status-message">${message}</span>` : ""}
        `;
  }
}
