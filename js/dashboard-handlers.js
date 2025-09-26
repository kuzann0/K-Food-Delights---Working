// Initialize WebSocket connection based on role
const wsClient = new DashboardWebSocket(CURRENT_ROLE); // CURRENT_ROLE should be set in your PHP template

// Handle menu item updates
wsClient.on("menu_item_created", (data) => {
  const { item } = data;
  refreshMenuTable(item);
});

wsClient.on("menu_item_updated", (data) => {
  const { item } = data;
  updateMenuItemRow(item);
});

wsClient.on("menu_item_deleted", (data) => {
  const { itemId } = data;
  removeMenuItemRow(itemId);
});

wsClient.on("order_update", (data) => {
  const { order } = data;
  updateOrderSection(order);
});

wsClient.on("inventory_update", (data) => {
  const { item } = data;
  updateInventoryRow(item);
});

// Table update functions
function refreshMenuTable(newItem = null) {
  if (newItem && document.querySelector("#menuTable")) {
    const row = createMenuTableRow(newItem);
    document
      .querySelector("#menuTable tbody")
      .insertAdjacentHTML("afterbegin", row);
    highlightRow(`menu-row-${newItem.id}`);
  } else {
    // Full refresh if needed
    fetchMenuItems();
  }
}

function updateMenuItemRow(item) {
  const row = document.querySelector(`#menu-row-${item.id}`);
  if (row) {
    row.innerHTML = createMenuTableRow(item);
    highlightRow(`menu-row-${item.id}`);
  } else {
    refreshMenuTable(item);
  }
}

function removeMenuItemRow(itemId) {
  const row = document.querySelector(`#menu-row-${itemId}`);
  if (row) {
    row.classList.add("fade-out");
    setTimeout(() => row.remove(), 500);
  }
}

function updateOrderSection(order) {
  const orderRow = document.querySelector(`#order-${order.id}`);
  if (orderRow) {
    orderRow.innerHTML = createOrderRow(order);
    highlightRow(`order-${order.id}`);
  } else {
    const orderTable = document.querySelector("#orderTable tbody");
    if (orderTable) {
      orderTable.insertAdjacentHTML("afterbegin", createOrderRow(order));
      highlightRow(`order-${order.id}`);
    }
  }
  updateOrderCounts();
}

function updateInventoryRow(item) {
  const row = document.querySelector(`#inventory-${item.id}`);
  if (row) {
    row.innerHTML = createInventoryRow(item);
    highlightRow(`inventory-${item.id}`);
  }
}

// API calls
async function fetchMenuItems() {
  try {
    const response = await fetch("/api/menu_items.php");
    const data = await response.json();
    if (data.success) {
      renderMenuTable(data.items);
    }
  } catch (error) {
    console.error("Error fetching menu items:", error);
  }
}

async function createMenuItem(formData) {
  try {
    const response = await fetch("/api/create_menu.php", {
      method: "POST",
      body: formData,
    });
    const data = await response.json();
    if (data.success) {
      // WebSocket server will broadcast the update
      return true;
    }
    throw new Error(data.message || "Failed to create menu item");
  } catch (error) {
    console.error("Error creating menu item:", error);
    return false;
  }
}

// UI Helpers
function highlightRow(rowId) {
  const row = document.querySelector(`#${rowId}`);
  if (row) {
    row.classList.add("highlight-update");
    setTimeout(() => row.classList.remove("highlight-update"), 2000);
  }
}

function createMenuTableRow(item) {
  return `
        <tr id="menu-row-${item.id}">
            <td><img src="${item.image_path || "default.jpg"}" alt="${
    item.name
  }" class="menu-thumb"></td>
            <td>${item.name}</td>
            <td>${item.category_name}</td>
            <td>₱${parseFloat(item.price).toFixed(2)}</td>
            <td>${item.availability}</td>
            <td>
                <button onclick="editMenuItem(${
                  item.id
                })" class="btn btn-sm btn-primary">Edit</button>
                <button onclick="deleteMenuItem(${
                  item.id
                })" class="btn btn-sm btn-danger">Delete</button>
            </td>
        </tr>
    `;
}

function createOrderRow(order) {
  return `
        <tr id="order-${order.id}">
            <td>#${order.id}</td>
            <td>${order.customer_name}</td>
            <td>₱${parseFloat(order.total).toFixed(2)}</td>
            <td><span class="status-badge status-${order.status}">${
    order.status
  }</span></td>
            <td>${new Date(order.created_at).toLocaleString()}</td>
            <td>
                <button onclick="viewOrder(${
                  order.id
                })" class="btn btn-sm btn-info">View</button>
                <button onclick="updateOrderStatus(${
                  order.id
                })" class="btn btn-sm btn-primary">Update</button>
            </td>
        </tr>
    `;
}

// Event Handlers
document.addEventListener("DOMContentLoaded", () => {
  // Initial data load
  fetchMenuItems();

  // Form submissions
  const menuForm = document.querySelector("#menuForm");
  if (menuForm) {
    menuForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const formData = new FormData(menuForm);
      if (await createMenuItem(formData)) {
        menuForm.reset();
        // Success message handled by WebSocket update
      }
    });
  }
});
