<?php
header('Content-Type: application/json');
echo json_encode([
  'todayRevenue' => 12500.50,
  'lowStockCount' => 4,
  'activeUsers' => 18
]);
