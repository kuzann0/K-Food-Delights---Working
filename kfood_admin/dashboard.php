<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';
$admin = getCurrentAdmin();

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Require admin login for dashboard access (Super Admin or Admin only)
if (!$admin || !isset($_SESSION['role_id']) || ($_SESSION['role_id'] !== 1 && $_SESSION['role_id'] !== 2)) {
    header('Location: /capstone/k_food_customer/login.php');
    exit();
}

$pageTitle = "Dashboard";
$currentModule = "dashboard";

// Include the common header (kept intact)
include 'includes/header_common.php';
?>
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title><?php echo htmlspecialchars($pageTitle); ?></title>

    <link rel="stylesheet" href="css/admin_dashboard.css">
    <link rel="stylesheet" href="css/user_roles.css">
    <link rel="stylesheet" href="css/menu_creation.css">
    <link rel="stylesheet" href="css/system-monitor.css">
    <link rel="stylesheet" href="/css/inventory-alerts.css">
    
    <!-- Chart.js for analytics -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="/js/inventory-analytics.js" defer></script>

    <!-- Robust internal CSS: replace previous style block with this to prevent layout issues -->
    <style>
      :root {
        --sidebar-width: 260px;
        --content-max-width: 1200px;
        --gap: 16px;
        --card-bg: #fff;
        --muted: #666;
      }
      * { box-sizing: border-box; }
      html,body { height:100%; margin:0; font-family: "Helvetica Neue", Arial, sans-serif; background:#f7f8fa; color:#222; }

      /* Sidebar */
      .sidebar {
        position: fixed;
        top:0; left:0; bottom:0;
        width: var(--sidebar-width);
        background: linear-gradient(180deg,#2b2f3a,#212529);
        color:#fff;
        padding:20px 12px;
        overflow-y:auto;
        z-index:1000;
      }
      .sidebar h2 { margin:0 0 14px; font-size:16px; }
      .sidebar-nav, .sidebar-submenu { list-style:none; padding:0; margin:0; }
      .sidebar-nav > li { margin-bottom:6px; }
      .sidebar-nav a { display:block; padding:10px 12px; color:#e6e9ee; text-decoration:none; border-radius:8px; }
      .sidebar-nav li.active > a, .sidebar-nav a:hover { background: rgba(255,255,255,0.06); color:#fff; }
      .sidebar-submenu { margin-left:8px; margin-top:6px; }
      .sidebar-submenu li a { padding-left:26px; font-size:0.95rem; }

      /* Main */
      .dashboard-main { margin-left: var(--sidebar-width); padding:24px; min-height:100vh; overflow-y:auto; }
      .dashboard-content { max-width: var(--content-max-width); margin:0 auto; width:100%; padding-bottom:40px; }

      /* Top / quick */
      .top-row { display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:12px; }

      /* stats */
      .stats-overview { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:var(--gap); margin-bottom:20px; }
      .stat-card { background:var(--card-bg); border-radius:10px; padding:16px; box-shadow:0 1px 4px rgba(16,24,40,0.06); }
      .stat-card h3 { margin:0 0 8px; font-size:14px; color:#444; }
      .stat-value .value { font-size:20px; font-weight:700; color:#111; }

      /* monitoring */
      .monitoring-section { display:grid; grid-template-columns:1fr 360px; gap:var(--gap); align-items:start; margin-bottom:20px; }
      .dashboard-alerts, .health-checks { background:var(--card-bg); border-radius:10px; padding:16px; box-shadow:0 1px 4px rgba(16,24,40,0.06); }
      .alerts-list { max-height:420px; overflow:auto; }

      .health-checks-grid { display:grid; grid-auto-rows:min-content; gap:12px; }
      .health-check-card { padding:12px; border-radius:8px; background:#fafafa; display:flex; gap:10px; align-items:center; }
      .health-check-card .status { margin-left:auto; font-weight:700; color:var(--muted); }

      /* charts */
      .dashboard-charts { display:grid; grid-template-columns:repeat(2,minmax(260px,1fr)); gap:var(--gap); margin-bottom:20px; }
      .chart-container { background:var(--card-bg); border-radius:10px; padding:16px; min-height:180px; }
      .chart-container canvas { width:100% !important; height:160px !important; }

      /* sections full width */
      .menu-creation-section, .user-roles-section { background:var(--card-bg); border-radius:10px; padding:16px; box-shadow:0 1px 6px rgba(16,24,40,0.06); margin-bottom:20px; }

      .hidden { display:none !important; }

      @media (max-width:980px) {
        .sidebar { position:relative; width:100%; max-width:none; height:auto; }
        .dashboard-main { margin-left:0; padding:16px; }
        .monitoring-section, .dashboard-charts { grid-template-columns:1fr; }
        .stats-overview { grid-template-columns:1fr; }
      }
    </style>
</head>
<body>
  <!-- Sidebar (hierarchy) -->
  <aside class="sidebar" aria-label="Admin sidebar">
    <h2>K-Food Delights</h2>
    <ul class="sidebar-nav">
      <li class="active"><a href="#" id="dashboardLink">Dashboard</a></li>

      <li>
        <a href="#" class="toggle-parent">Maintenance</a>
        <ul class="sidebar-submenu" aria-hidden="true">
          <li><a href="modules/landing.php" id="landingPageLink">Landing Page Setting</a></li>
          <li><a href="#" id="userRolesLink">User Role Management</a></li>
          <li><a href="modules/users.php" id="userAccountsLink">User Account Management</a></li>
          <li>
            <a href="#" class="toggle-parent">Inventory Management</a>
            <ul class="sidebar-submenu" aria-hidden="true">
              <li><a href="modules/categories.php" id="productCategoryLink">Product Category</a></li>
              <li><a href="#" id="menuCreationLink">Menu Creation</a></li>
            </ul>
          </li>
        </ul>
      </li>

      <li>
        <a href="#" class="toggle-parent">Monitoring Module</a>
        <ul class="sidebar-submenu" aria-hidden="true">
          <li><a href="#" id="salesReportsLink">Sales Reports</a></li>
          <li><a href="#" id="inventoryReportLink">Inventory Report</a></li>
          <li>
            <a href="#" class="toggle-parent">Expiration Reports</a>
            <ul class="sidebar-submenu" aria-hidden="true">
              <li><a href="#" id="expirationTrackingLink">Expiration Tracking</a></li>
              <li><a href="#" id="expMenuCreationLink">Menu Creation</a></li>
            </ul>
          </li>
        </ul>
      </li>

      <li>
        <a href="#" class="toggle-parent">Order Status</a>
        <ul class="sidebar-submenu" aria-hidden="true">
          <li><a href="modules/orders.php?status=processing" id="orderProcessingLink">Order Processing</a></li>
          <li><a href="modules/orders.php?status=pending" id="pendingLink">Pending</a></li>
          <li><a href="modules/orders.php?status=delivered" id="deliveredLink">Delivered</a></li>
          <li><a href="modules/orders.php?status=completed" id="completedLink">Completed</a></li>
        </ul>
      </li>
    </ul>

    <div style="margin-top:16px; font-size:13px; color:#cfd6df;">
      <div>Signed in as:</div>
      <div style="font-weight:700; margin-top:6px;"><?php echo htmlspecialchars($admin['username'] ?? 'Admin'); ?></div>
      <div style="font-size:12px;"><?php echo htmlspecialchars($admin['role_name'] ?? 'Administrator'); ?></div>
    </div>
  </aside>

  <!-- Main -->
  <main class="dashboard-main" role="main">
    <div class="dashboard-content">

      <div class="top-row">
        <h1 style="margin:0;font-size:20px;">Administrator Dashboard</h1>
        <div>
          <a href="logout.php" class="btn-secondary" style="margin-right:8px;">Logout</a>
        </div>
      </div>

      <!-- Administrator Module / Quick cards -->
      <section aria-labelledby="maintenanceHeading" style="margin-bottom:18px;">
        <h2 id="maintenanceHeading" style="margin:0 0 8px;">Administrator Module</h2>
        <p style="color:#555;margin-top:6px;margin-bottom:12px;">
          Tools: user & role management, inventory & menu maintenance, sales reporting, order tracking,
          restocking/supplier management & stock history, expiration reports.
        </p>

        <div class="stats-overview" id="dashboardSection">
          <div class="stat-card">
            <h3>Maintenance</h3>
            <p style="margin:6px 0 10px;">Landing settings, User Roles, User Accounts, Inventory, Product Category, Menu Creation</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <a href="modules/landing.php" class="btn-secondary">Landing Settings</a>
              <a href="#" id="userRolesPanelBtn" class="btn-secondary">User Roles</a>
              <a href="modules/users.php" class="btn-secondary">User Accounts</a>
              <a href="modules/inventory.php" class="btn-secondary">Inventory</a>
              <a href="modules/categories.php" class="btn-secondary">Product Category</a>
              <a href="#" id="menuCreationPanelBtn" class="btn-secondary">Menu Creation</a>
            </div>
          </div>

          <div class="stat-card">
            <h3>Monitoring</h3>
            <p style="margin:6px 0 10px;">Sales, Inventory & Expiration Reports</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <a href="#" id="salesReportsBtn" class="btn-secondary">Sales Reports</a>
              <a href="#" id="inventoryReportBtn" class="btn-secondary">Inventory Report</a>
              <a href="#" id="expirationReportsBtn" class="btn-secondary">Expiration Reports</a>
            </div>
          </div>

          <!-- Inventory Analytics Dashboard -->
          <div class="stat-card" style="grid-column: span 2;">
            <h3>Inventory Analytics</h3>
            <?php include 'components/inventory-analytics-dashboard.php'; ?>
          </div>
          </div>

          <div class="stat-card">
            <h3>Order Status</h3>
            <p style="margin:6px 0 10px;">Pending, Delivered, Completed</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <a href="modules/orders.php?status=pending" class="btn-secondary">Pending</a>
              <a href="modules/orders.php?status=delivered" class="btn-secondary">Delivered</a>
              <a href="modules/orders.php?status=completed" class="btn-secondary">Completed</a>
            </div>
          </div>
        </div>
      </section>

      <!-- Monitoring section -->
      <div class="monitoring-section">
        <div class="dashboard-alerts" aria-live="polite">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <h2 style="margin:0;">System Alerts</h2>
            <div style="display:flex;align-items:center;gap:8px;">
              <select id="alertSeverityFilter" aria-label="Filter alerts">
                <option value="all">All Severities</option>
                <option value="critical">Critical</option>
                <option value="high">High</option>
                <option value="medium">Medium</option>
                <option value="low">Low</option>
              </select>
              <button id="refreshAlerts" class="btn-secondary" title="Refresh alerts">
                <i class="fas fa-sync-alt"></i>
              </button>
            </div>
          </div>
          <div id="alertsList" class="alerts-list">Loading alerts...</div>
        </div>

        <div class="health-checks">
          <h2 style="margin-top:0;">Health Checks</h2>
          <div class="health-checks-grid" id="healthChecksGrid">
            <div class="health-check-card" id="dbHealth">
              <i class="fas fa-database"></i>
              <span class="check-name">Database</span>
              <span class="status">Checking...</span>
            </div>
            <div class="health-check-card" id="websocketHealth">
              <i class="fas fa-plug"></i>
              <span class="check-name">WebSocket</span>
              <span class="status">Checking...</span>
            </div>
            <div class="health-check-card" id="cacheHealth">
              <i class="fas fa-memory"></i>
              <span class="check-name">Cache</span>
              <span class="status">Checking...</span>
            </div>
            <div class="health-check-card" id="queueHealth">
              <i class="fas fa-tasks"></i>
              <span class="check-name">Job Queue</span>
              <span class="status">Checking...</span>
            </div>
          </div>
        </div>
      </div>
      
      <!-- Inventory Summary -->
      <div id="inventory-summary"></div>

      <!-- Charts -->
      <div class="dashboard-charts">
        <div class="chart-container">
          <h2>Sales Trend</h2>
          <canvas id="salesChart"></canvas>
        </div>
        <div class="chart-container">
          <h2>Popular Items</h2>
          <canvas id="popularItemsChart"></canvas>
        </div>
      </div>

      <!-- User Roles Section (hidden by default) -->
      <section id="userRolesSection" class="user-roles-section hidden" aria-labelledby="userRolesHeading">
        <h2 id="userRolesHeading">User Role Management</h2>
        <p style="color:#555;">Add, update, and monitor roles assigned to user accounts.</p>

        <div style="display:flex;gap:16px;flex-wrap:wrap;">
          <div style="flex:1 1 360px;">
            <h3>Create New User</h3>
            <form id="userCreateForm" method="POST" enctype="multipart/form-data">
              <input type="hidden" id="role_id" name="role_id" value="2">
              <div class="form-row">
                <div class="form-group"><label for="first_name">First Name</label><input id="first_name" name="first_name" required></div>
                <div class="form-group"><label for="last_name">Last Name</label><input id="last_name" name="last_name" required></div>
              </div>

              <div class="form-row">
                <div class="form-group"><label for="username">Username</label><input id="username" name="username" required></div>
                <div class="form-group"><label for="email">Email</label><input id="email" name="email" type="email" required></div>
              </div>

              <div class="form-row">
                <div class="form-group"><label for="password">Password</label><input id="password" name="password" type="password" required></div>
                <div class="form-group"><label for="confirm_password">Confirm</label><input id="confirm_password" name="confirm_password" type="password" required></div>
              </div>

              <div style="margin-top:10px;">
                <button type="reset" class="btn-secondary">Reset</button>
                <button type="submit" class="btn-primary">Create Account</button>
              </div>
              <div id="userCreateMessage" style="margin-top:8px;"></div>
            </form>
          </div>

          <div style="flex:1 1 360px;">
            <h3>Existing Roles & Recent Users</h3>
            <div id="recentUsers" style="min-height:160px;">Loading recent users...</div>
          </div>
        </div>
      </section>

      <!-- Menu Creation -->
      <section id="menuCreationSection" class="menu-creation-section hidden" aria-labelledby="menuCreationHeading">
        <h2 id="menuCreationHeading">Menu Creation</h2>
        <p style="color:#555;">Generate finished goods from raw product data. Add pricing, category and images.</p>

        <div class="menu-form-container" style="margin-top:12px;">
          <form id="menuItemForm" enctype="multipart/form-data">
            <div class="form-row">
              <div class="form-group">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id"><option value="">-- Select Category --</option></select>
              </div>
              <div class="form-group">
                <label for="item_name">Item Name</label>
                <input id="item_name" name="item_name" required>
              </div>
            </div>

            <div class="form-row" style="margin-top:8px;">
              <div class="form-group"><label for="price">Price (PHP)</label><input id="price" name="price" type="number" min="0" step="0.01" required></div>
              <div class="form-group"><label for="is_available">Availability</label><select id="is_available" name="is_available"><option value="1">Available</option><option value="0">Not Available</option></select></div>
            </div>

            <div style="margin-top:10px;">
              <div class="form-group"><label for="item_image">Item Image</label><input id="item_image" name="item_image" type="file" accept="image/*"></div>
            </div>

            <div class="form-actions" style="margin-top:12px;">
              <button type="reset" class="btn-secondary">Reset</button>
              <button type="submit" class="btn-primary">Create Item</button>
            </div>
            <div id="menuCreateMessage" style="margin-top:8px;"></div>
          </form>
        </div>

        <div style="margin-top:16px;">
          <h3>Current Menu Items</h3>
          <div id="menuItemsList" style="min-height:140px;">Loading items...</div>
        </div>
      </section>

    </div> <!-- .dashboard-content -->
  </main>

  <!-- Scripts -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/js/all.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

  <script>
  const BASE_URL = "<?php echo rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\'); ?>";

  function showNotification(msg, type='success'){
    const el=document.createElement('div');
    el.textContent=msg;
    el.style.position='fixed'; el.style.right='18px'; el.style.bottom='18px';
    el.style.padding='10px 12px'; el.style.borderRadius='8px'; el.style.zIndex=10000;
    el.style.boxShadow='0 3px 8px rgba(0,0,0,0.12)';
    el.style.background = type==='success' ? '#2b7a78' : '#ff6b6b';
    el.style.color='#fff';
    document.body.appendChild(el);
    setTimeout(()=>el.remove(),3000);
  }

  document.addEventListener('DOMContentLoaded', function(){
    // Toggle parents show/hide submenu
    document.querySelectorAll('.toggle-parent').forEach(tp=>{
      tp.addEventListener('click', function(e){
        e.preventDefault();
        const submenu = this.nextElementSibling;
        if(submenu && submenu.classList.contains('sidebar-submenu')){
          submenu.style.display = submenu.style.display === 'block' ? 'none' : 'block';
        }
      });
    });

    // Section toggles
    function showSection(id){
      document.querySelectorAll('.dashboard-content > section, .dashboard-content > .stats-overview, .dashboard-content > .dashboard-charts, .dashboard-content > .monitoring-section').forEach(el=>el.classList.add('hidden'));
      document.querySelectorAll('.dashboard-content > div').forEach(el=>el.classList.add('hidden')); // hide other DIVs
      // show dashboard "overview" group (stats + monitoring + charts) if dashboard selected
      if(id === 'dashboardSection'){
        document.querySelector('.stats-overview')?.classList.remove('hidden');
        document.querySelector('.monitoring-section')?.classList.remove('hidden');
        document.querySelector('.dashboard-charts')?.classList.remove('hidden');
        // also reveal main quick section
        document.querySelector('[aria-labelledby="maintenanceHeading"]')?.classList.remove('hidden');
        return;
      }
      const target = document.getElementById(id);
      if(target) target.classList.remove('hidden');
    }

    // wire sidebar links to sections
    document.getElementById('dashboardLink').addEventListener('click', (e)=>{ e.preventDefault(); showSection('dashboardSection'); setActiveNav(e.target); });
    document.getElementById('userRolesLink').addEventListener('click', (e)=>{ e.preventDefault(); showSection('userRolesSection'); setActiveNav(e.target); });
    document.getElementById('menuCreationLink').addEventListener('click', (e)=>{ e.preventDefault(); showSection('menuCreationSection'); setActiveNav(e.target); });
    // also quick buttons
    document.getElementById('userRolesPanelBtn')?.addEventListener('click', (e)=>{ e.preventDefault(); showSection('userRolesSection'); });
    document.getElementById('menuCreationPanelBtn')?.addEventListener('click', (e)=>{ e.preventDefault(); showSection('menuCreationSection'); });

    function setActiveNav(element){
      // element may be <a>; find its parent li
      document.querySelectorAll('.sidebar-nav li').forEach(li=>li.classList.remove('active'));
      let li = element.closest('li');
      if(li) li.classList.add('active');
    }

    // Initial data load
    fetchAlerts(); fetchHealthChecks(); loadRecentUsers(); loadMenuItems(); loadCategories(); loadDashboardStats();

    // Menu creation AJAX
    document.getElementById('menuItemForm')?.addEventListener('submit', async function(e){
      e.preventDefault();
      const msgEl = document.getElementById('menuCreateMessage');
      msgEl.textContent = 'Creating...';
      const form = e.target;
      const fd = new FormData(form);
      try{
        const res = await fetch(`${BASE_URL}/api/create_menu.php`, { method:'POST', body:fd });
        const json = await res.json();
        if(json.success){ msgEl.textContent = 'Created.'; loadMenuItems(); form.reset(); showNotification('Menu item created','success'); }
        else { msgEl.textContent = json.message || 'Failed'; showNotification('Failed to create','error'); }
      } catch(err){ console.error(err); msgEl.textContent = 'Error'; showNotification('Error creating item','error'); }
    });

    // User creation AJAX
    document.getElementById('userCreateForm')?.addEventListener('submit', async function(e){
      e.preventDefault();
      const msgEl = document.getElementById('userCreateMessage');
      msgEl.textContent = 'Creating...';
      const form = e.target;
      const fd = new FormData(form);
      try{
        const res = await fetch(`${BASE_URL}/api/create_user.php`, { method:'POST', body:fd });
        const json = await res.json();
        if(json.success){ msgEl.textContent = 'Created.'; form.reset(); loadRecentUsers(); showNotification('User created','success'); }
        else { msgEl.textContent = json.message || 'Failed'; showNotification('Failed to create user','error'); }
      } catch(err){ console.error(err); msgEl.textContent='Error'; showNotification('Error creating user','error'); }
    });

    // Fetch functions
    async function fetchAlerts(){
      const el = document.getElementById('alertsList');
      try{
        const res = await fetch(`${BASE_URL}/api/alerts.php`);
        const json = await res.json();
        if(Array.isArray(json)){
          el.innerHTML = json.map(a=>`<div style="padding:8px;border-bottom:1px solid #f0f0f0;"><strong>${a.title}</strong><div style="font-size:13px;color:#666;">${a.message}</div></div>`).join('');
        } else el.textContent = 'No alerts';
      }catch(err){ el.textContent='Failed to load alerts'; console.error(err); }
    }

    async function fetchHealthChecks(){
      try{
        const res = await fetch(`${BASE_URL}/api/health.php`);
        const json = await res.json();
        const ids = ['dbHealth','websocketHealth','cacheHealth','queueHealth'];
        ids.forEach(id=>{
          const node = document.getElementById(id);
          if(!node) return;
          const statusText = json && json[id] ? json[id] : 'Unknown';
          node.querySelector('.status').innerText = statusText;
        });
      }catch(err){ console.error(err); }
    }

    async function loadRecentUsers(){
      const el = document.getElementById('recentUsers');
      try{
        const res = await fetch(`${BASE_URL}/api/recent_users.php`);
        const json = await res.json();
        if(Array.isArray(json)){
          el.innerHTML = json.map(u=>`<div style="padding:8px;border-bottom:1px solid #f3f4f6;"><strong>${u.username}</strong><div style="font-size:13px;color:#666;">${u.role_name}</div></div>`).join('');
        } else el.textContent = 'No recent users';
      }catch(err){ el.textContent='Failed to load users'; console.error(err); }
    }

    async function loadMenuItems(){
      const el = document.getElementById('menuItemsList');
      try{
        const res = await fetch(`${BASE_URL}/api/menu_items.php`);
        const json = await res.json();
        if(Array.isArray(json)){
          el.innerHTML = json.map(it=>`<div style="padding:8px;border-bottom:1px solid #f3f4f6;"><strong>${it.name}</strong><div style="font-size:13px;color:#666;">₱${Number(it.price).toFixed(2)}</div></div>`).join('');
        } else el.textContent = 'No items';
      }catch(err){ el.textContent='Failed to load menu items'; console.error(err); }
    }

    async function loadCategories(){
      const sel = document.getElementById('category_id'); if(!sel) return;
      try{
        const res = await fetch(`${BASE_URL}/api/categories.php`);
        const json = await res.json();
        if(Array.isArray(json)){ sel.innerHTML = '<option value="">-- Select Category --</option>' + json.map(c=>`<option value="${c.id}">${c.name}</option>`).join(''); }
      }catch(err){ console.error(err); }
    }

    async function loadDashboardStats(){
      try{
        const res = await fetch(`${BASE_URL}/api/dashboard_stats.php`);
        const json = await res.json();
        if(json){
          document.querySelector('#todayRevenue .value').innerText = json.todayRevenue ? `₱${Number(json.todayRevenue).toFixed(2)}` : '₱0.00';
          document.querySelector('#lowStockCount .value').innerText = json.lowStockCount ?? '0';
          document.querySelector('#activeUsers .value').innerText = json.activeUsers ?? '0';
        }
      }catch(err){ console.error(err); }
    }

    // Charts
    try{
      if(typeof Chart !== 'undefined'){
        const salesCtx = document.getElementById('salesChart').getContext('2d');
        const salesChart = new Chart(salesCtx, { type:'line', data:{ labels:[], datasets:[{ label:'Sales', data:[] }]}, options:{ responsive:true, maintainAspectRatio:false }});
        const popularCtx = document.getElementById('popularItemsChart').getContext('2d');
        const popularChart = new Chart(popularCtx, { type:'bar', data:{ labels:[], datasets:[{ label:'Popular', data:[] }]}, options:{ responsive:true, maintainAspectRatio:false }});

        (async function updateCharts(){
          try{
            const res = await fetch(`${BASE_URL}/api/chart_data.php`);
            const json = await res.json();
            if(json && json.sales){ salesChart.data.labels = json.sales.labels; salesChart.data.datasets[0].data = json.sales.data; salesChart.update(); }
            if(json && json.popular){ popularChart.data.labels = json.popular.labels; popularChart.data.datasets[0].data = json.popular.data; popularChart.update(); }
          }catch(err){ console.warn('charts update failed',err); }
        })();
      }
    }catch(err){ console.warn('chart init failed', err); }

  }); // DOMContentLoaded
  </script>
  <script src="/js/websocket-client.js"></script>
  <script src="/js/menu-websocket-handler.js"></script>
  <script src="/js/inventory-alerts.js"></script>
  <script src="/js/core/KFoodWebSocket.js"></script>
  <script src="/js/admin/AdminWebSocketHandler.js"></script>
</body>
</html>
