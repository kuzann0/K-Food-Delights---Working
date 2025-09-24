class NotificationManager {
  constructor() {
    this.permission = null;
    this.notifications = new Map();
    this.soundEnabled = true;
    this.notificationSound = new Audio("/resources/sounds/notification.mp3");

    this.checkPermission();
  }

  async checkPermission() {
    if (!("Notification" in window)) {
      console.warn("This browser does not support notifications");
      return;
    }

    if (Notification.permission === "granted") {
      this.permission = true;
    } else if (Notification.permission !== "denied") {
      try {
        const permission = await Notification.requestPermission();
        this.permission = permission === "granted";
      } catch (error) {
        console.error("Error requesting notification permission:", error);
        this.permission = false;
      }
    }
  }

  notify({
    title,
    message,
    type = "info",
    duration = 5000,
    sound = true,
    onClick = null,
  }) {
    // Browser notification
    if (this.permission && type === "important") {
      const notification = new Notification(title, {
        body: message,
        icon: "/resources/images/notification-icon.png",
      });

      if (onClick) {
        notification.onclick = onClick;
      }
    }

    // In-app notification
    const notificationId = Date.now().toString();
    const notification = this.createNotificationElement(
      notificationId,
      title,
      message,
      type
    );
    document.body.appendChild(notification);

    // Play sound if enabled
    if (sound && this.soundEnabled) {
      this.notificationSound.play().catch((error) => {
        console.warn("Could not play notification sound:", error);
      });
    }

    // Auto-dismiss after duration
    setTimeout(() => {
      this.dismissNotification(notificationId);
    }, duration);

    // Store notification reference
    this.notifications.set(notificationId, notification);

    return notificationId;
  }

  createNotificationElement(id, title, message, type) {
    const notification = document.createElement("div");
    notification.className = `notification notification-${type}`;
    notification.id = `notification-${id}`;

    notification.innerHTML = `
            <div class="notification-header">
                <h4>${title}</h4>
                <button class="close-button">&times;</button>
            </div>
            <div class="notification-body">
                <p>${message}</p>
            </div>
        `;

    // Add styles if not already added
    this.ensureStylesExist();

    // Add click handler for close button
    const closeButton = notification.querySelector(".close-button");
    closeButton.onclick = () => this.dismissNotification(id);

    return notification;
  }

  dismissNotification(id) {
    const notification = this.notifications.get(id);
    if (notification) {
      notification.classList.add("notification-hiding");
      setTimeout(() => {
        notification.remove();
        this.notifications.delete(id);
      }, 300); // Match CSS animation duration
    }
  }

  ensureStylesExist() {
    if (document.getElementById("notification-styles")) return;

    const style = document.createElement("style");
    style.id = "notification-styles";
    style.textContent = `
            .notifications-container {
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 9999;
                display: flex;
                flex-direction: column;
                gap: 10px;
                max-width: 350px;
            }

            .notification {
                background: white;
                border-radius: 4px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.15);
                margin-bottom: 10px;
                opacity: 1;
                transform: translateX(0);
                transition: all 0.3s ease;
                overflow: hidden;
            }

            .notification-hiding {
                opacity: 0;
                transform: translateX(100%);
            }

            .notification-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 10px 15px;
                background: #f8f9fa;
                border-bottom: 1px solid #eee;
            }

            .notification-header h4 {
                margin: 0;
                font-size: 16px;
                color: #333;
            }

            .notification-body {
                padding: 10px 15px;
            }

            .notification-body p {
                margin: 0;
                color: #666;
            }

            .close-button {
                background: none;
                border: none;
                font-size: 20px;
                cursor: pointer;
                padding: 0 5px;
                color: #999;
            }

            .close-button:hover {
                color: #333;
            }

            .notification-info {
                border-left: 4px solid #17a2b8;
            }

            .notification-success {
                border-left: 4px solid #28a745;
            }

            .notification-warning {
                border-left: 4px solid #ffc107;
            }

            .notification-error {
                border-left: 4px solid #dc3545;
            }

            .notification-important {
                border-left: 4px solid #6610f2;
            }
        `;
    document.head.appendChild(style);

    // Create container if it doesn't exist
    if (!document.querySelector(".notifications-container")) {
      const container = document.createElement("div");
      container.className = "notifications-container";
      document.body.appendChild(container);
    }
  }

  toggleSound(enabled = null) {
    this.soundEnabled = enabled === null ? !this.soundEnabled : enabled;
    return this.soundEnabled;
  }

  clearAll() {
    this.notifications.forEach((_, id) => this.dismissNotification(id));
  }
}
