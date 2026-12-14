<?php
declare(strict_types=1);
final class ReservationRepository {
    public function __construct(public PDO $pdo) {}
    public function themes(): array { return $this->pdo->query('SELECT * FROM themes WHERE is_active=1 ORDER BY theme_id')->fetchAll(); }
    public function tables(): array { return $this->pdo->query("SELECT * FROM dining_tables WHERE is_active=1 ORDER BY FIELD(area,'Garden','Window','Main Hall','Private Room'),label")->fetchAll(); }
    public function booked(string $date,string $time): array {
        $q=$this->pdo->prepare('SELECT table_id FROM reservations WHERE res_date=? AND res_time=? AND active=1'); $q->execute([$date,$time]); return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
    }
    public function listing(?int $userId, array $filters, int $page=1): array {
        $where=['1=1']; $args=[];
        if ($userId!==null) {$where[]='r.user_id=?';$args[]=$userId;}
        if (!empty($filters['date'])) {$where[]='r.res_date=?';$args[]=$filters['date'];}
        if (in_array($filters['status']??'', ['confirmed','cancelled'],true)) {$where[]='r.status=?';$args[]=$filters['status'];}
        if (!empty($filters['search'])) {$where[]="(CONCAT(u.firstname,' ',u.lastname) LIKE ? OR CAST(r.reservation_id AS CHAR)=?)"; $args[]='%'.$filters['search'].'%';$args[]=$filters['search'];}
        $from=' FROM reservations r JOIN users u ON u.user_id=r.user_id JOIN dining_tables t ON t.table_id=r.table_id JOIN themes th ON th.theme_id=r.theme_id WHERE '.implode(' AND ',$where);
        $q=$this->pdo->prepare('SELECT COUNT(*)'.$from);$q->execute($args);$total=(int)$q->fetchColumn();
        $page=max(1,min($page,max(1,(int)ceil($total/15))));$offset=($page-1)*15;
        // Upcoming customer visits first; dated admin lists follow seating order.
        $order = 'r.res_date DESC,r.res_time DESC';
        if ($userId !== null) {
            $now = $this->pdo->quote(date('Y-m-d H:i:s'));
            $order = "(r.status='confirmed' AND TIMESTAMP(r.res_date,r.res_time)>$now) DESC, CASE WHEN r.status='confirmed' AND TIMESTAMP(r.res_date,r.res_time)>$now THEN TIMESTAMP(r.res_date,r.res_time) END ASC, r.res_date DESC,r.res_time DESC";
        } elseif (!empty($filters['date'])) {
            $order = 'r.res_date ASC,r.res_time ASC,r.reservation_id ASC';
        }
        $q=$this->pdo->prepare("SELECT r.*,u.firstname,u.lastname,u.email,t.label,t.area,th.name AS theme".$from." ORDER BY $order LIMIT 15 OFFSET $offset");$q->execute($args);
        return ['rows'=>$q->fetchAll(),'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/15))];
    }
}
