<?php 

session_start();

require_once 'db_connect.php';

// echo $_SESSION['userId'];

if(!$_SESSION['userId']) {
	header('location: login.php');	
} 
addSystemLog($connect, "User Login", "User logged into the system"); 


?>