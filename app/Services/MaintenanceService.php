<?php
final class MaintenanceService {
 private MaintenanceRepository $records;
 public function __construct(private GuestRepository $repo,private GuestBookingService $bookings,private NotificationService $notifications){$this->records=new MaintenanceRepository($repo);}
 public function run():void{$this->records->started();try{$this->bookings->expire();(new CustomerReservationsService(new AccountRepository($this->repo->pdo),$this->repo,$this->bookings,$this->notifications))->reminders();$workflow=new ReservationWorkflowService($this->repo,new AccountRepository($this->repo->pdo),$this->notifications,new EmailTransport());$workflow->releaseNoShows();$workflow->expireProposals();$this->notifications->deliver();$this->records->purge(date('Y-m-d H:i:s',time()-86400),date('Y-m-d H:i:s',time()-$this->repo->settings()['retention_days']*86400));$this->records->success();}catch(Throwable $e){$this->records->failed();throw $e;}}
}
