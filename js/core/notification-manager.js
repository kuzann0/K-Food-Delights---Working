// Notification Manager for consistent UI notifications
class NotificationManager {
  constructor() {
    this.container = this.createContainer();
    this.notifications = new Map();
    this.counter = 0;
  }

  createContainer() {
    const container = document.createElement("div");
    container.id = "notification-container";
    container.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 10000;
        `;
    document.body.appendChild(container);
    return container;
  }

  show(message, type = "info", duration = 5000) {
    const id = `notification-${++this.counter}`;
    const notification = this.createNotification(id, message, type);

    this.container.appendChild(notification);
    this.notifications.set(id, notification);

    // Auto-remove after duration
    if (duration > 0) {
      setTimeout(() => this.remove(id), duration);
    }

    return id;
  }

  createNotification(id, message, type) {
    const notification = document.createElement("div");
    notification.id = id;
    notification.className = `notification notification-${type}`;

    const colors = {
      info: "#2196F3",
      success: "#4CAF50",
      warning: "#FF9800",
      error: "#F44336",
    };

    notification.style.cssText = `
            margin-bottom: 10px;
            padding: 15px 20px;
            border-radius: 4px;
            background-color: white;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-width: 300px;
            border-left: 4px solid ${colors[type] || colors.info};
            animation: slideIn 0.3s ease-out;
        `;

    const messageSpan = document.createElement("span");
    messageSpan.textContent = message;
    messageSpan.style.cssText = `
            color: #333;
            flex-grow: 1;
            margin-right: 10px;
        `;

    const closeButton = document.createElement("button");
    closeButton.innerHTML = "&times;";
    closeButton.style.cssText = `
            background: none;
            border: none;
            color: #666;
            font-size: 20px;
            cursor: pointer;
            padding: 0 5px;
        `;
    closeButton.onclick = () => this.remove(id);

    notification.appendChild(messageSpan);
    notification.appendChild(closeButton);

    return notification;
  }

  remove(id) {
    const notification = this.notifications.get(id);
    if (notification) {
      notification.style.animation = "slideOut 0.3s ease-out";
      setTimeout(() => {
        notification.remove();
        this.notifications.delete(id);
      }, 300);
    }
  }

  // Convenience methods for different notification types
  success(message, duration) {
    return this.show(message, "success", duration);
  }

  error(message, duration) {
    return this.show(message, "error", duration);
  }

  warning(message, duration) {
    return this.show(message, "warning", duration);
  }

  info(message, duration) {
    return this.show(message, "info", duration);
  }
}

// Add CSS animations
const style = document.createElement("style");
style.textContent = `
    @keyframes slideIn {
        from { transform: translateX(100%); opacity: 0; }
        to { transform: translateX(0); opacity: 1; }
    }
    @keyframes slideOut {
        from { transform: translateX(0); opacity: 1; }
        to { transform: translateX(100%); opacity: 0; }
    }
`;
document.head.appendChild(style);

// Create singleton instance
const notificationManager = new NotificationManager();

// Export for module usage
if (typeof module !== "undefined" && module.exports) {
  module.exports = notificationManager;
} else {
  window.notificationManager = notificationManager;
}
