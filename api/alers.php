<?php
header('Content-Type: application/json');
$alerts = [
  ['id'=>1,'title'=>'Low stock: Rice','message'=>'Rice stock below threshold','severity'=>'high'],
  ['id'=>2,'title'=>'New order error','message'=>'Failed payment attempt','severity'=>'medium']
];
echo json_encode($alerts);
