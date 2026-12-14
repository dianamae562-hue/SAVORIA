<?php
// Preserve the legacy settings/history entry point and its deep links.
$view=(string)($_GET['view']??'settings');$_GET['view']=in_array($view,['settings','history'],true)?$view:'settings';
require app_path('Controllers/Admin/WorkspaceController.php');
