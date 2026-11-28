<?php
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT.'/config/app.php'; requireStaff();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Location: index.php?p=sales'); exit; }
verifyCsrf();
$i=postInt('idx');
if(isset($_SESSION['cart'][$i])){array_splice($_SESSION['cart'],$i,1);setFlash('success','Removed.');}
header('Location: index.php?p=sales');exit;
