<?php pageStart($titles[$view],$user,$view); ?><div id="adminRegion" data-list-region><?php
if($error)errorCard('This section could not be loaded. Your records have not been changed.','adminRegion');
else{
 if(in_array($view,['settings','themes','availability','notifications','history'],true)){?><div class="admin-settings-context"><span>Restaurant settings</span><p>Service policies, guest communication, and records.</p></div><?php settingsNav($view);}
 $template=match($view){'tables','themes'=>'records','requests','approved','declined'=>'reservations',default=>$view};require view_path('admin/').$template.'.php';
}
?></div><?php pageEnd();
