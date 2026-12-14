<?php
final class BookingPolicy {
 public function __construct(public array $settings){}
 public function open(string $date,string $time,?int $now=null):bool{
  $s=$this->settings;$start=strtotime("$date $time");return validDate($date)&&in_array($time,$s['slots'],true)&&$start>($now??time())+$s['lead_minutes']*60&&$time>=$s['opening']&&date('Y-m-d H:i',$start+($s['dining_minutes']+$s['buffer_minutes'])*60)<=$date.' '.$s['closing'];
 }
 public function deadline(string $date,string $time,?int $now=null):string{
  $now??=time();$s=$this->settings;$cap=min($now+$s['max_hold_hours']*3600,strtotime("$date $time")-$s['lead_minutes']*60);$minutes=0;$deadline=$cap;
  for($cursor=$now;$cursor<$cap;$cursor+=60){$day=(int)date('N',$cursor);$clock=date('H:i',$cursor);if(in_array($day,$s['review_days'],true)&&$clock>=$s['review_open']&&$clock<$s['review_close']){$minutes++;if($minutes>=$s['review_minutes']){$deadline=min($cursor+60,$cap);break;}}}
  if($minutes<$s['minimum_review_minutes'])throw new InvalidArgumentException('There is not enough staff review time before this seating. Please choose a later visit.');return date('Y-m-d H:i:s',$deadline);
 }
 public static function validate(array $s):array{
  foreach(['restaurantName'=>80,'restaurantTagline'=>160,'restaurantAbout'=>1000,'restaurantEmail'=>120,'directionsUrl'=>240] as $field=>$limit){$s[$field]=trim((string)($s[$field]??''));if(mb_strlen($s[$field])>$limit)throw new InvalidArgumentException('Restaurant profile text is too long.');}
  if($s['restaurantEmail']&&!filter_var($s['restaurantEmail'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid restaurant email.');
  if($s['directionsUrl']&&(!filter_var($s['directionsUrl'],FILTER_VALIDATE_URL)||parse_url($s['directionsUrl'],PHP_URL_SCHEME)!=='https'))throw new InvalidArgumentException('Directions must use a valid HTTPS URL.');
  foreach(['restaurantPhone'=>40,'restaurantAddress'=>240] as $key=>$length){$s[$key]=trim((string)($s[$key]??''));if(mb_strlen($s[$key])>$length)throw new InvalidArgumentException('Keep restaurant contact details within the stated length.');}
  foreach(['opening','closing','review_open','review_close'] as $key)if(!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',(string)($s[$key]??'')))throw new InvalidArgumentException("Check $key.");
  if($s['opening']>=$s['closing']||$s['review_open']>=$s['review_close'])throw new InvalidArgumentException('Closing times must follow opening times. Overnight windows are not supported.');
  foreach(['dining_minutes'=>[15,240],'buffer_minutes'=>[0,60],'max_guests'=>[1,10],'lead_minutes'=>[15,1440],'review_minutes'=>[15,480],'max_hold_hours'=>[1,48],'minimum_review_minutes'=>[5,120],'cancel_minutes'=>[0,1440],'cancellationCutoffHours'=>[0,24],'no_show_minutes'=>[5,120],'checkin_minutes'=>[5,120],'confirm_minutes'=>[5,60],'max_active_per_guest'=>[1,10],'proposal_hours'=>[1,72],'retention_days'=>[30,3650]] as $k=>[$min,$max]){$v=filter_var($s[$k]??null,FILTER_VALIDATE_INT);if($v===false||$v<$min||$v>$max)throw new InvalidArgumentException("$k must be between $min and $max.");$s[$k]=$v;}
  $s['auto_release']=!empty($s['auto_release'])&&(string)$s['auto_release']!=='0'?1:0;
  if($s['minimum_review_minutes']>$s['review_minutes'])throw new InvalidArgumentException('Minimum review opportunity cannot exceed the response window.');
  $s['review_days']=array_values(array_unique(array_map('intval',$s['review_days']??[])));if(!$s['review_days']||array_diff($s['review_days'],range(1,7)))throw new InvalidArgumentException('Choose valid review weekdays.');
  $s['slots']=array_values(array_unique($s['slots']??[]));sort($s['slots']);if(!$s['slots']||count($s['slots'])>20)throw new InvalidArgumentException('Provide 1 to 20 seating times.');foreach($s['slots'] as $slot){if(!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$slot)||$slot<$s['opening']||strtotime($slot)+($s['dining_minutes']+$s['buffer_minutes'])*60>strtotime($s['closing']))throw new InvalidArgumentException('Every seating must fit within opening hours, including cleanup.');}return $s;
 }
}


