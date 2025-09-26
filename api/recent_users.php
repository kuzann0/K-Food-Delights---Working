<?php
header('Content-Type: application/json');
$users = [
  ['username'=>'jdoe','role_name'=>'Administrator'],
  ['username'=>'crew1','role_name'=>'Crew']
];
echo json_encode($users);
