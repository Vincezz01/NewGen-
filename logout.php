<?php 

require_once 'php_action/core.php';
addSystemLog($connect, "User Logout", "User logged out of the system");
// remove all session variables
session_unset(); 

// destroy the session 
session_destroy(); 

header('location: login.php');

?>