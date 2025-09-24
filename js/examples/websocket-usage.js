// Initialize WebSocket client
const wsClient = new WebSocketClient({
  host: "localhost",
  port: 8080,
  secure: window.location.protocol === "https:",
  reconnect: {
    attempts: 5,
    initialDelay: 1000,
    maxDelay: 30000,
  },
});

// Connection status handler
wsClient.on("connection_status", (status) => {
  const statusIndicator = document.getElementById("connection-status");
  if (statusIndicator) {
    statusIndicator.className = `status-${status}`;
    statusIndicator.textContent =
      status.charAt(0).toUpperCase() + status.slice(1);
  }
});

// Authentication handlers
wsClient.on("auth_success", (data) => {
  console.log("Authenticated as:", data.role);
  document.body.classList.add(`role-${data.role}`);
});

wsClient.on("auth_error", (error) => {
  console.error("Authentication failed:", error.message);
  // Redirect to login if needed
  window.location.href = "/login.php";
});

// Order update handlers
wsClient.on("order_update", (data) => {
  switch (data.status) {
    case "new":
      playNotificationSound("new-order");
      showNotification("New Order", `Order #${data.orderId} received`);
      updateOrdersList(data);
      break;

    case "preparing":
      updateOrderStatus(data.orderId, "preparing");
      if (isCustomerOrder(data.orderId)) {
        showNotification("Order Update", "Your order is being prepared");
      }
      break;

    case "ready":
      playNotificationSound("order-ready");
      updateOrderStatus(data.orderId, "ready");
      if (isCustomerOrder(data.orderId)) {
        showNotification("Order Ready", "Your order is ready for pickup!");
      }
      break;

    case "completed":
      updateOrderStatus(data.orderId, "completed");
      removeFromActiveOrders(data.orderId);
      break;
  }
});

// Kitchen status handlers (for crew and admin)
wsClient.on("kitchen_update", (data) => {
  updateKitchenDisplay(data);
});

// System notifications
wsClient.on("system_notification", (data) => {
  showNotification(data.title, data.message, data.type);
});

// Helper functions
function showNotification(title, message, type = "info") {
  // Check if browser notifications are supported and permitted
  if ("Notification" in window && Notification.permission === "granted") {
    new Notification(title, {
      body: message,
      icon: "/assets/images/notification-icon.png",
    });
  }

  // Also show in-app notification
  const notification = document.createElement("div");
  notification.className = `notification notification-${type}`;
  notification.innerHTML = `
        <h4>${title}</h4>
        <p>${message}</p>
    `;

  document.getElementById("notifications-container").appendChild(notification);

  // Auto-remove after 5 seconds
  setTimeout(() => {
    notification.remove();
  }, 5000);
}

function updateOrderStatus(orderId, status) {
  const orderElement = document.querySelector(`#order-${orderId}`);
  if (orderElement) {
    orderElement.dataset.status = status;
    orderElement.querySelector(".status").textContent = status;
  }
}

function updateKitchenDisplay(data) {
  const kitchenDisplay = document.getElementById("kitchen-display");
  if (!kitchenDisplay) return;

  // Update specific station or general kitchen status
  if (data.station) {
    const station = kitchenDisplay.querySelector(`#station-${data.station}`);
    if (station) {
      station.dataset.status = data.status;
      station.querySelector(".queue-count").textContent = data.queueCount;
    }
  }

  // Update overall metrics
  if (data.metrics) {
    Object.entries(data.metrics).forEach(([key, value]) => {
      const metric = kitchenDisplay.querySelector(`#metric-${key}`);
      if (metric) {
        metric.textContent = value;
      }
    });
  }
}

function isCustomerOrder(orderId) {
  // Check if the order belongs to the current customer
  return customerOrders.includes(orderId);
}

function playNotificationSound(type) {
  const sounds = {
    "new-order": "/assets/sounds/new-order.mp3",
    "order-ready": "/assets/sounds/order-ready.mp3",
  };

  if (sounds[type]) {
    const audio = new Audio(sounds[type]);
    audio.play().catch((error) => {
      console.warn("Could not play notification sound:", error);
    });
  }
}

// Initialize on page load
document.addEventListener("DOMContentLoaded", () => {
  // Request notification permission
  if ("Notification" in window && Notification.permission === "default") {
    Notification.requestPermission();
  }

  // Auto-authenticate if token exists
  const token = localStorage.getItem("auth_token");
  if (token) {
    wsClient.authenticate(token);
  }
});
