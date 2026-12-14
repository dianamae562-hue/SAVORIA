<?php
final class SettingsRepository {
 public function __construct(private PDO $pdo){}
 public function all():array{return array_replace(array_replace(require base_path('config/site.php'),['cancellationCutoffHours'=>2,'checkin_minutes'=>20,'confirm_minutes'=>15,'max_active_per_guest'=>3,'auto_release'=>1,'proposal_hours'=>24]),json_decode($this->pdo->query('SELECT settings_json FROM restaurant_settings WHERE id=1')->fetchColumn(),true,512,JSON_THROW_ON_ERROR));}
 public function save(array $settings):void{$q=$this->pdo->prepare('UPDATE restaurant_settings SET settings_json=? WHERE id=1');$q->execute([json_encode($settings,JSON_THROW_ON_ERROR)]);}
}

