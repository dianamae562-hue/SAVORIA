<?php
require_once view_path('layouts/site.php');require_once view_path('layouts/auth.php');if(!empty($_SESSION['user_id'])&&(currentUser()['role']??'')==='admin'){header('Location: admin.php');exit;}
authStart('Staff sign in','Restaurant workspace','Sign in to manage reservations and restaurant operations.');
require view_path('auth/admin-login.php');
