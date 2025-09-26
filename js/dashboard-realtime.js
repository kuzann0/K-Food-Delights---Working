// Initialize WebSocket connection
const ws = new KFoodWebSocket(CURRENT_ROLE);

// Menu item handlers
ws.on("menu_item_created", (item) => {
  refreshMenuSection(item);
  showNotification(
    "New menu item added",
    `${item.name} has been added to the menu`
  );
});

ws.on("menu_item_updated", (item) => {
  updateMenuRow(item);
  showNotification("Menu item updated", `${item.name} has been updated`);
});

ws.on("menu_item_deleted", (data) => {
  removeMenuRow(data.id);
  showNotification("Menu item removed", "A menu item has been removed");
});

// Order handlers
ws.on("order_created", (order) => {
  addOrderRow(order);
  if (CURRENT_ROLE === "admin" || CURRENT_ROLE === "crew") {
    playNotificationSound();
    showNotification("New Order", `Order #${order.id} received`);
  }
});

ws.on("order_updated", (order) => {
  updateOrderRow(order);
  showNotification(
    "Order Updated",
    `Order #${order.id} status: ${order.status}`
  );
});

// Inventory handlers
ws.on("inventory_updated", (data) => {
  updateInventoryDisplay(data);
  if (data.stock_quantity <= data.reorder_point) {
    showNotification(
      "Low Stock Alert",
      `${data.item_name} is running low (${data.stock_quantity} remaining)`,
      "warning"
    );
  }
});

// UI update functions
function refreshMenuSection(item) {
  const container = document.getElementById("menuTable");
  if (!container) return;

  const row = createMenuRow(item);
  container.querySelector("tbody").insertAdjacentHTML("afterbegin", row);
  highlightRow(`menu-row-${item.id}`);
}

function updateMenuRow(item) {
  const row = document.getElementById(`menu-row-${item.id}`);
  if (row) {
    row.innerHTML = createMenuRowContent(item);
    highlightRow(`menu-row-${item.id}`);
  }
}

function removeMenuRow(itemId) {
  const row = document.getElementById(`menu-row-${itemId}`);
  if (row) {
    row.classList.add("fade-out");
    setTimeout(() => row.remove(), 500);
  }
}

function addOrderRow(order) {
  const container = document.getElementById("orderTable");
  if (!container) return;

  const row = createOrderRow(order);
  container.querySelector("tbody").insertAdjacentHTML("afterbegin", row);
  highlightRow(`order-row-${order.id}`);
}

function updateOrderRow(order) {
  const row = document.getElementById(`order-row-${order.id}`);
  if (row) {
    row.innerHTML = createOrderRowContent(order);
    highlightRow(`order-row-${order.id}`);
  }
}

function updateInventoryDisplay(data) {
  const element = document.getElementById(`inventory-item-${data.item_id}`);
  if (element) {
    element.querySelector(".stock-quantity").textContent = data.stock_quantity;
    element.className = `inventory-item ${
      data.stock_quantity <= data.reorder_point ? "low-stock" : ""
    }`;
  }
}

// Helper functions
function createMenuRowContent(item) {
  return `
        <td><img src="${item.image_path || "default.jpg"}" alt="${
    item.name
  }" class="menu-thumb"></td>
        <td>${item.name}</td>
        <td>${item.category_name}</td>
        <td>₱${parseFloat(item.price).toFixed(2)}</td>
        <td>
            <span class="badge ${
              item.stock_quantity <= 10 ? "bg-warning" : "bg-success"
            }">
                ${item.stock_quantity}
            </span>
        </td>
        <td>
            <button onclick="editMenuItem(${
              item.id
            })" class="btn btn-sm btn-primary">Edit</button>
            <button onclick="deleteMenuItem(${
              item.id
            })" class="btn btn-sm btn-danger">Delete</button>
        </td>
    `;
}

function createOrderRowContent(order) {
  return `
        <td>#${order.id}</td>
        <td>${order.customer_name}</td>
        <td>₱${parseFloat(order.total).toFixed(2)}</td>
        <td>
            <span class="badge bg-${getStatusColor(order.status)}">
                ${order.status}
            </span>
        </td>
        <td>${formatDate(order.created_at)}</td>
        <td>
            <button onclick="viewOrder(${
              order.id
            })" class="btn btn-sm btn-info">View</button>
            ${
              CURRENT_ROLE !== "customer"
                ? `
                <button onclick="updateOrderStatus(${order.id})" class="btn btn-sm btn-primary">Update</button>
            `
                : ""
            }
        </td>
    `;
}

function getStatusColor(status) {
  const colors = {
    pending: "warning",
    processing: "info",
    ready: "primary",
    completed: "success",
    cancelled: "danger",
  };
  return colors[status] || "secondary";
}

function formatDate(dateStr) {
  return new Date(dateStr).toLocaleString();
}

function highlightRow(rowId) {
  const row = document.getElementById(rowId);
  if (row) {
    row.classList.add("highlight");
    setTimeout(() => row.classList.remove("highlight"), 2000);
  }
}

function showNotification(title, message, type = "info") {
  const notification = document.createElement("div");
  notification.className = `notification notification-${type}`;
  notification.innerHTML = `
        <h4>${title}</h4>
        <p>${message}</p>
    `;

  document.getElementById("notificationContainer").appendChild(notification);

  setTimeout(() => {
    notification.classList.add("fade-out");
    setTimeout(() => notification.remove(), 500);
  }, 5000);
}

function playNotificationSound() {
  const audio = new Audio("/assets/sounds/notification.mp3");
  audio.volume = 0.5;
  audio
    .play()
    .catch((e) => console.log("Error playing notification sound:", e));
}

// Event handlers for forms
document.addEventListener("DOMContentLoaded", () => {
  // Menu form handler
  const menuForm = document.getElementById("menuForm");
  if (menuForm) {
    menuForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const formData = new FormData(menuForm);

      try {
        const response = await fetch("/api/menu_items.php?action=create", {
          method: "POST",
          body: formData,
        });

        const result = await response.json();

        if (result.success) {
          menuForm.reset();
          showNotification("Success", "Menu item created successfully");
        } else {
          throw new Error(result.message);
        }
      } catch (error) {
        showNotification("Error", error.message, "error");
      }
    });
  }

  // Order status update handler
  const orderForm = document.getElementById("orderStatusForm");
  if (orderForm) {
    orderForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const formData = new FormData(orderForm);

      try {
        const response = await fetch("/api/orders.php?action=update_status", {
          method: "POST",
          body: formData,
        });

        const result = await response.json();

        if (result.success) {
          orderForm.reset();
          showNotification("Success", "Order status updated successfully");
        } else {
          throw new Error(result.message);
        }
      } catch (error) {
        showNotification("Error", error.message, "error");
      }
    });
  }
});
