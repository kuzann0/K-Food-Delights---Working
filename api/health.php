<?php
header('Content-Type: application/json');
// Simulated health checks
echo json_encode([
  'dbHealth' => 'OK',
  'websocketHealth' => 'Fail',
  'cacheHealth' => 'OK',
  'queueHealth' => 'OK'
]);
