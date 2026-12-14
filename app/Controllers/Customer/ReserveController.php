<?php
require_once view_path('layouts/site.php');$customer=requireCustomer();$p=Database::connect();$repo=new GuestRepository($p);$settings=$repo->settings();$themes=(new ReservationRepository($p))->themes();$tables=$repo->activeTables();require_once view_path('components/floorplan.php');$publicError=false;$GLOBALS['customerLayout']=true;$GLOBALS['bookingPage']=true;
require view_path('customer/reserve.php');
