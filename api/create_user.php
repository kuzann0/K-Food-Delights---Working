<?php
header('Content-Type: application/json');
// minimal validation (replace with DB / hashing later)
if($_SERVER['REQUEST_METHOD'] !== 'POST'){
  echo json_encode(['success'=>false,'message'=>'Use POST']); exit;
}
$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = trim($_POST['password'] ?? '');
if(!$username || !$email || !$password){
  echo json_encode(['success'=>false,'message'=>'Missing fields']); exit;
}
// In production: validate, hash password, store in DB, etc.
echo json_encode(['success'=>true,'message'=>'User created','user'=>['username'=>$username,'email'=>$email]]);
