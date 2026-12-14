<?php
declare(strict_types=1);

function validDate(string $d): bool {
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$d); $today=new DateTimeImmutable('today');
    return $date && $date->format('Y-m-d')===$d && $date >= $today && $date <= $today->modify('+90 days');
}

function slotOpen(string $d,string $t): bool { return (new BookingPolicy((new SettingsRepository(Database::connect()))->all()))->open($d,$t); }

function canCancel(array $r): bool { $s=(new SettingsRepository(Database::connect()))->all();return in_array($r['status'],['unconfirmed','pending','confirmed'],true) && strtotime($r['res_date'].' '.$r['res_time'])>time()+$s['cancel_minutes']*60; }
