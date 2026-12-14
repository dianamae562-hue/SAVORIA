<?php
require_once __DIR__.'/SettingsRepository.php';
final class LandingData {
 public static function load(PDO $pdo):array {
  $s=(new SettingsRepository($pdo))->all();$profile=array_replace(require base_path('config/site.php'),$s);
  $items=$pdo->query('SELECT m.*,c.name AS category FROM menu_items m JOIN menu_categories c ON c.id=m.category_id WHERE m.archived=0 ORDER BY c.sort_order,c.name,m.is_featured DESC,m.name')->fetchAll();
  $categories=[];foreach($items as $item)$categories[$item['category_id']]=['id'=>$item['category_id'],'name'=>$item['category']];
  return ['profile'=>$profile,'items'=>$items,'categories'=>array_values($categories),'maxPartySize'=>$s['max_guests'],'bookingWindowDays'=>90,'reviewDeadlineHours'=>$s['max_hold_hours'],'cancellationCutoffHours'=>$s['cancellationCutoffHours']];
 }
}
