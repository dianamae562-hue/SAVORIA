<?php
declare(strict_types=1);
/** Places tables on the visual seating plan. Positions are percentages of the plan (0-100). */
final class FloorLayout {
    /** Fixed zones of the dining room: x0,y0,x1,y1 (percent) and the number of table columns inside. */
    public const ZONES=[
        'Garden'=>['x0'=>2,'y0'=>9,'x1'=>48,'y1'=>40,'cols'=>4],
        'Window'=>['x0'=>52,'y0'=>9,'x1'=>98,'y1'=>40,'cols'=>4],
        'Main Hall'=>['x0'=>2,'y0'=>49,'x1'=>68,'y1'=>97,'cols'=>3],
        'Private Room'=>['x0'=>72,'y0'=>49,'x1'=>98,'y1'=>97,'cols'=>1],
    ];
    /** Returns the tables with pos_x/pos_y filled in (automatic grid inside the zone when staff have not placed them). */
    public static function arrange(array $tables): array {
        $byArea=[];foreach($tables as $i=>$t)if($t['pos_x']===null||$t['pos_y']===null||$t['pos_x']===''||$t['pos_y']==='')$byArea[$t['area']][]=$i;
        foreach($byArea as $area=>$indexes){
            $zone=self::ZONES[$area]??self::ZONES['Main Hall'];$count=count($indexes);$cols=max(1,min($zone['cols'],$count));$rows=(int)ceil($count/$cols);
            foreach($indexes as $n=>$i){
                $tables[$i]['pos_x']=round($zone['x0']+(($n%$cols)+0.5)*($zone['x1']-$zone['x0'])/$cols,2);
                $tables[$i]['pos_y']=round($zone['y0']+((int)($n/$cols)+0.5)*($zone['y1']-$zone['y0'])/$rows,2);
            }
        }
        foreach($tables as &$t){$t['pos_x']=(float)$t['pos_x'];$t['pos_y']=(float)$t['pos_y'];$t['shape']=$t['shape']??'square';}
        return $tables;
    }
    public static function size(int $seats): string { return $seats<=2?'s':($seats<=4?'m':($seats<=6?'l':'xl')); }
}
