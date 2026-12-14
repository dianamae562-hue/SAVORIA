<?php
$u=currentUser();header('Location: '.($u&&$u['role']==='customer'?'my-reservations.php':'account.php?view=login&return=my-reservations.php'),true,302);exit;
