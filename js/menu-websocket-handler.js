// Initialize WebSocket connection for menu updates
const menuWebSocket = new WebSocketClient();

// Handle menu item updates
menuWebSocket.on("menu_item_created", (data) => {
  // Refresh the menu items display
  if (typeof refreshMenuItems === "function") {
    refreshMenuItems();
  } else {
    // If no refresh function exists, we can add the item directly to the DOM
    const menuContainer = document.querySelector("#menu-items-container");
    if (menuContainer) {
      const item = data.data;
      const itemHtml = `
                <div class="menu-item" data-id="${item.id}">
                    <img src="${
                      item.image_path || "default-menu-item.jpg"
                    }" alt="${item.name}">
                    <h3>${item.name}</h3>
                    <p class="category">${item.category_name}</p>
                    <p class="price">₱${parseFloat(item.price).toFixed(2)}</p>
                    <p class="status">${item.availability}</p>
                </div>
            `;
      menuContainer.insertAdjacentHTML("afterbegin", itemHtml);
    }
  }
});
