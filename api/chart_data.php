<?php
header('Content-Type: application/json');
echo json_encode([
  'sales' => ['labels'=>['Mon','Tue','Wed','Thu','Fri'],'data'=>[1200,1500,900,1800,2000]],
  'popular' => ['labels'=>['Lasagna','Pastil','Sushi'],'data'=>[40,30,25]]
]);
