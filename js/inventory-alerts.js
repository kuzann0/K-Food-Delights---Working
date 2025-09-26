// Inventory Alert Handler
wsClient.on("inventory_alert", (data) => {
  const { alerts, timestamp, alert_level } = data;
  showInventoryAlerts(alerts, alert_level);
  updateInventoryDashboard(alerts);
});

// UI Functions for Inventory Alerts
function showInventoryAlerts(alerts, alertLevel) {
  // Create or get the alerts container
  let alertsContainer = document.getElementById("inventory-alerts");
  if (!alertsContainer) {
    alertsContainer = document.createElement("div");
    alertsContainer.id = "inventory-alerts";
    alertsContainer.className = "inventory-alerts-container";
    document.body.appendChild(alertsContainer);
  }

  // Create alert notifications
  alerts.forEach((item) => {
    const alertEl = document.createElement("div");
    alertEl.className = `inventory-alert alert alert-${
      item.alert_level === "critical" ? "danger" : "warning"
    } alert-dismissible fade show`;
    alertEl.innerHTML = `
            <strong>${item.item_name}</strong>: Low stock alert
            <br>Current stock: ${item.stock_quantity}
            <br>Reorder point: ${item.reorder_point}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        `;

    // Add to container
    alertsContainer.appendChild(alertEl);

    // Auto-remove after 10 seconds
    setTimeout(() => {
      alertEl.remove();
    }, 10000);
  });

  // Play alert sound if critical
  if (alertLevel === "critical") {
    playAlertSound();
  }
}

function updateInventoryDashboard(alerts) {
  const inventoryTable = document.getElementById("inventoryTable");
  if (!inventoryTable) return;

  alerts.forEach((item) => {
    const row = document.querySelector(`#inventory-row-${item.id}`);
    if (row) {
      // Update existing row
      row.innerHTML = createInventoryRow(item);
      row.className = `inventory-row alert-${item.alert_level}`;
      highlightRow(`inventory-row-${item.id}`);
    }
  });

  // Update inventory summary if it exists
  updateInventorySummary(alerts);
}

function updateInventorySummary(alerts) {
  const summaryEl = document.getElementById("inventory-summary");
  if (!summaryEl) return;

  const criticalCount = alerts.filter(
    (item) => item.alert_level === "critical"
  ).length;
  const warningCount = alerts.filter(
    (item) => item.alert_level === "warning"
  ).length;

  summaryEl.innerHTML = `
        <div class="inventory-summary">
            <div class="summary-item ${criticalCount > 0 ? "text-danger" : ""}">
                <i class="fas fa-exclamation-triangle"></i>
                Critical: ${criticalCount}
            </div>
            <div class="summary-item ${warningCount > 0 ? "text-warning" : ""}">
                <i class="fas fa-exclamation-circle"></i>
                Warning: ${warningCount}
            </div>
        </div>
    `;
}

function playAlertSound() {
  const audio = new Audio("/assets/sounds/alert.mp3");
  audio.volume = 0.5;
  audio.play().catch((e) => console.log("Error playing alert sound:", e));
}

// Create or update inventory row
function createInventoryRow(item) {
  return `
        <td>${item.item_name}</td>
        <td class="text-center">
            <span class="badge bg-${
              item.alert_level === "critical"
                ? "danger"
                : item.alert_level === "warning"
                ? "warning"
                : "success"
            }">
                ${item.stock_quantity}
            </span>
        </td>
        <td class="text-center">${item.reorder_point}</td>
        <td>
            <button onclick="restockItem(${
              item.id
            })" class="btn btn-sm btn-primary">
                Restock
            </button>
        </td>
    `;
}
