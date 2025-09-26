// Initialize Chart.js elements
let trendChart = null;
let usageChart = null;

// Initialize WebSocket handlers for inventory analytics
wsClient.on("inventory_update", (data) => {
  updateInventoryVisuals(data);
});

wsClient.on("inventory_alert", (data) => {
  updateAlertVisuals(data);
  showPredictiveAlerts(data);
});

async function initializeInventoryDashboard() {
  // Fetch initial data
  const trends = await fetchInventoryTrends();
  const usage = await fetchUsagePatterns();

  // Initialize charts
  setupTrendChart(trends);
  setupUsageChart(usage);

  // Setup auto-refresh
  setInterval(refreshInventoryData, 300000); // 5 minutes
}

async function fetchInventoryTrends() {
  const response = await fetch("/api/inventory_analytics.php?action=trends");
  const data = await response.json();
  return data.success ? data.data : null;
}

async function fetchUsagePatterns() {
  const response = await fetch("/api/inventory_analytics.php?action=usage");
  const data = await response.json();
  return data.success ? data.data : null;
}

function setupTrendChart(data) {
  const ctx = document.getElementById("trendChart").getContext("2d");
  trendChart = new Chart(ctx, {
    type: "line",
    data: prepareTrendData(data.trends),
    options: {
      responsive: true,
      interaction: {
        intersect: false,
        mode: "index",
      },
      plugins: {
        title: {
          display: true,
          text: "Weekly Inventory Trends",
        },
        tooltip: {
          callbacks: {
            label: function (context) {
              return `${context.dataset.label}: ${context.parsed.y} units`;
            },
          },
        },
      },
      scales: {
        y: {
          beginAtZero: true,
          title: {
            display: true,
            text: "Quantity",
          },
        },
      },
    },
  });
}

function setupUsageChart(data) {
  const ctx = document.getElementById("usageChart").getContext("2d");
  usageChart = new Chart(ctx, {
    type: "bar",
    data: prepareUsageData(data.usage_patterns),
    options: {
      responsive: true,
      plugins: {
        title: {
          display: true,
          text: "Hourly Usage Patterns",
        },
      },
      scales: {
        y: {
          beginAtZero: true,
          title: {
            display: true,
            text: "Average Usage",
          },
        },
      },
    },
  });
}

function prepareTrendData(trends) {
  const datasets = {};
  const dates = [...new Set(trends.map((t) => t.date))];

  trends.forEach((trend) => {
    if (!datasets[trend.item_name]) {
      datasets[trend.item_name] = {
        label: trend.item_name,
        data: Array(dates.length).fill(null),
        borderColor: getRandomColor(),
        tension: 0.1,
      };
    }
    const dateIndex = dates.indexOf(trend.date);
    datasets[trend.item_name].data[dateIndex] = trend.usage;
  });

  return {
    labels: dates,
    datasets: Object.values(datasets),
  };
}

function prepareUsageData(patterns) {
  const hours = Array.from({ length: 24 }, (_, i) => i);
  const datasets = {};

  patterns.forEach((pattern) => {
    if (!datasets[pattern.item_name]) {
      datasets[pattern.item_name] = {
        label: pattern.item_name,
        data: Array(24).fill(0),
        backgroundColor: getRandomColor(0.7),
      };
    }
    datasets[pattern.item_name].data[pattern.hour] = pattern.avg_usage;
  });

  return {
    labels: hours.map((h) => `${h}:00`),
    datasets: Object.values(datasets),
  };
}

function showPredictiveAlerts(data) {
  const { predictions } = data;
  const criticalItems = predictions.filter((p) => p.days_until_depletion <= 2);

  if (criticalItems.length > 0) {
    const alertContainer = document.createElement("div");
    alertContainer.className = "predictive-alert alert alert-warning";

    const alertContent = criticalItems
      .map(
        (item) => `
            <div class="predictive-item">
                <strong>${item.item_name}</strong> will run out in ${Math.ceil(
          item.days_until_depletion
        )} days
                <br>
                Suggested restock: ${item.suggested_restock} units
                <br>
                Best restock times: ${item.best_restock_hours
                  .map((h) => `${h}:00`)
                  .join(", ")}
            </div>
        `
      )
      .join("");

    alertContainer.innerHTML = `
            <h5><i class="fas fa-chart-line"></i> Predictive Alerts</h5>
            ${alertContent}
        `;

    document.getElementById("inventory-alerts").appendChild(alertContainer);
  }
}

// Utility function for random colors
function getRandomColor(alpha = 1) {
  const hue = Math.floor(Math.random() * 360);
  return `hsla(${hue}, 70%, 50%, ${alpha})`;
}

// Initialize dashboard when document is ready
document.addEventListener("DOMContentLoaded", initializeInventoryDashboard);
