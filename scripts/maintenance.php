<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../bootstrap/app.php';$repo=new GuestRepository(Database::connect());$notifications=new NotificationService($repo,new EmailTransport());$bookings=new GuestBookingService($repo,$notifications);
try{(new MaintenanceService($repo,$bookings,$notifications))->run();echo "Maintenance completed. Check Notifications for delivery failures.\n";}catch(Throwable){fwrite(STDERR,"Maintenance failed. Check configuration and maintenance health.\n");exit(1);}
