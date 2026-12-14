<?php
declare(strict_types=1);
require_once __DIR__.'/paths.php';
date_default_timezone_set('Asia/Manila');
require_once base_path('config/database.php');

// Explicit loading preserves the existing global classes without adding a framework.
foreach (['Models/ReservationRepository.php','Models/SettingsRepository.php','Services/BookingPolicy.php','Models/GuestRepository.php','Models/AdminRepository.php','Models/DeliveryRepositories.php','Models/SecurityRepositories.php','Services/NotificationService.php','Services/EmailJsTransport.php','Services/GuestBookingService.php','Services/VerificationService.php','Services/BookingSubmissionService.php','Services/MaintenanceService.php','Models/ManagementRepository.php','Services/RestaurantManagementService.php','Models/AccountRepository.php','Services/AccountAuthService.php','Services/CustomerReservationsService.php','Models/LandingData.php','Services/FloorLayout.php','Services/ReservationWorkflowService.php'] as $file) require_once app_path($file);
require_once app_path('Helpers/http.php');
require_once app_path('Helpers/booking.php');
require_once app_path('Middleware/auth.php');
require_once app_path('Middleware/csrf.php');

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode','1');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => secureCookies()]);
    session_start();
}
