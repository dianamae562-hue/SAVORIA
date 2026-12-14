<?php
declare(strict_types=1);

// Called by integration.php --http while its disposable database exists.
function verifyHttpRoutes(array $customer): int
{
    if(!preg_match('/^savoria_verify_[a-f0-9]+$/D',(string)getenv('DB_NAME')))throw new RuntimeException('HTTP checks require the disposable integration database.');
    $checks=0;$temporary=[];$processes=[];
    $assert=static function(bool $ok,string $message) use (&$checks): void {if(!$ok)throw new RuntimeException($message);$checks++;};
    $temp=static function() use (&$temporary): string {$file=tempnam(sys_get_temp_dir(),'savoria-http-');$temporary[]=$file;return $file;};
    $request=static function(string $base,string $url,string $jar,string $method='GET',array $data=[],?string $csrf=null): array {
        $headers=[];$curl=curl_init($base.$url);
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HEADERFUNCTION=>static function($curl,string $line) use (&$headers): int {if(str_contains($line,':')){[$key,$value]=explode(':',$line,2);$headers[strtolower(trim($key))]=trim($value);}return strlen($line);}]);
        if($method==='POST')curl_setopt($curl,CURLOPT_POSTFIELDS,$data);
        if($method==='HEAD')curl_setopt($curl,CURLOPT_NOBODY,true);
        if($csrf!==null)curl_setopt($curl,CURLOPT_HTTPHEADER,['X-CSRF-Token: '.$csrf,'Accept: application/json']);
        $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
        if($body===false)throw new RuntimeException('Local HTTP request failed: '.$error);
        return ['status'=>$status,'body'=>$body,'headers'=>$headers,'json'=>json_decode($body,true)];
    };
    $csrfFrom=static function(array $response): string {if(!preg_match('/window\.APP=({[^;]+});/',$response['body'],$match))throw new RuntimeException('Missing CSRF bootstrap in rendered page.');return json_decode($match[1],true,512,JSON_THROW_ON_ERROR)['csrf'];};
    try{
        foreach(['public','legacy-root'] as $mode){
            $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException('Cannot allocate a local test port.');
            $port=(int)substr(strrchr(stream_socket_get_name($socket,false),':'),1);fclose($socket);
            $log=$temp();$anonymous=$temp();$staff=$temp();$guest=$temp();
            $command=[PHP_BINARY,'-S','127.0.0.1:'.$port];if($mode==='public')array_push($command,'-t',public_path());$command[]=base_path('scripts/router.php');
            $environment=getenv();$environment['EMAILJS_SERVICE_ID']='';$environment['RESEND_API_KEY']='';$environment['MAIL_FROM']='';$environment['EMAILJS_RESERVATION_TEMPLATE_ID']='';$mailLog=sys_get_temp_dir().'/savoria-http-mail-'.getmypid().'.log';@unlink($mailLog);$environment['MAIL_LOG_FILE']=$mailLog;
            $process=proc_open($command,[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,BASE_PATH,$environment,['bypass_shell'=>true]);
            if(!is_resource($process))throw new RuntimeException('Cannot start the local PHP test server.');$processes[]=$process;fclose($pipes[0]);
            $base='http://127.0.0.1:'.$port;$ready=false;
            for($attempt=0;$attempt<50;$attempt++){try{$response=$request($base,'/',$anonymous);$ready=$response['status']===200;if($ready)break;}catch(RuntimeException){}usleep(100000);}
            $assert($ready,'Server failed to start in '.$mode.' mode.');
            foreach(['/'=>'Savoria','/index.php'=>'Savoria','/account.php?view=login'=>'Welcome back','/account.php?view=register'=>'Create account','/account.php?view=forgot'=>'Send reset link','/account.php?view=reset'=>'Reset link expired','/account.php?view=verify'=>'Verification link expired','/admin-login.php'=>'Staff sign in','/terms.php'=>'Terms','/privacy.php'=>'Privacy'] as $url=>$text){$response=$request($base,$url,$anonymous);$assert($response['status']===200&&str_contains($response['body'],$text),$mode.': public route '.$url);}
            foreach(['/register.php'=>'account.php?view=register','/auth-view.php'=>'admin-login.php'] as $url=>$target){$response=$request($base,$url,$anonymous);$assert($response['status']===302&&($response['headers']['location']??'')===$target,$mode.': compatibility redirect '.$url);}
            foreach(['/dashboard.php','/reserve.php','/my-reservations.php','/profile.php','/notifications.php','/manage.php','/reservations.php','/admin.php','/admin-operations.php'] as $url)$assert($request($base,$url,$anonymous)['status']===302,$mode.': protected route '.$url);
            $date=date('Y-m-d',strtotime('+40 days'));
            foreach(['/controllers/api.php?action=availability&date='.$date.'&guests=1','/controllers/availability.php?date='.$date.'&guests=1'] as $url){$response=$request($base,$url,$anonymous);$assert($response['status']===200&&($response['json']['success']??false),$mode.': public availability endpoint');}
            $assert($request($base,'/controllers/login.php',$anonymous)['status']===405,$mode.': login method restriction');
            $assert($request($base,'/logout.php',$anonymous)['status']===405,$mode.': logout method restriction');
            $anonToken=$csrfFrom($request($base,'/account.php',$anonymous));
            $assert($request($base,'/controllers/reserve.php',$anonymous,'POST',[],$anonToken)['status']===401,$mode.': legacy reserve endpoint requires authentication');
            foreach(['/.env','/.env.example','/.git/config','/config/database.php','/config/database.local.php','/database/schema/restaurant_auth.sql','/app/Services/AccountAuthService.php','/bootstrap/app.php','/resources/views/public/home.php','/routes/web.php','/scripts/migrate.php','/tests/integration.php','/README.md','/storage/logs/app.log','/assets/../../.env','/assets/%2e%2e/%2e%2e/config/database.local.php','/controllers/_lib.php','/unknown.php'] as $url){$response=$request($base,$url,$anonymous);$assert(in_array($response['status'],[403,404],true),$mode.': private/unknown URL blocked: '.$url);}
            $assets=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(public_path('assets'),FilesystemIterator::SKIP_DOTS));
            foreach($assets as $asset){if(!$asset->isFile())continue;$url='/'.str_replace('\\','/',substr($asset->getPathname(),strlen(public_path())+1));$response=$request($base,$url,$anonymous);$assert($response['status']===200&&hash('sha256',$response['body'])===hash_file('sha256',$asset->getPathname()),$mode.': asset delivery '.$url);}
            $head=$request($base,'/assets/css/tokens.css',$anonymous,'HEAD');$assert($head['status']===200&&$head['body']==='',$mode.': static HEAD response');
            $staffToken=$csrfFrom($request($base,'/admin-login.php',$staff));$login=$request($base,'/controllers/login.php',$staff,'POST',['username'=>'staff','password'=>'staff-password'],$staffToken);
            $assert($login['status']===200&&($login['json']['redirect']??'')==='admin.php',$mode.': staff login through preserved URL');
            $staffToken=$csrfFrom($request($base,'/admin.php',$staff));
            foreach(['overview','reservations','tables','menu','settings','themes','availability','notifications','history'] as $view){$response=$request($base,'/admin.php?view='.$view,$staff);$assert($response['status']===200&&str_contains($response['body'],'data-admin-heading'),$mode.': admin module '.$view);}
            $guestToken=$csrfFrom($request($base,'/account.php',$guest));$login=$request($base,'/controllers/account.php?action=login',$guest,'POST',['email'=>$customer['email'],'password'=>$customer['password']],$guestToken);
            $assert($login['status']===200&&($login['json']['success']??false),$mode.': customer login through preserved URL');
            $guestToken=$csrfFrom($request($base,'/dashboard.php',$guest));
            foreach(['/dashboard.php','/reserve.php','/my-reservations.php','/profile.php','/notifications.php'] as $url)$assert($request($base,$url,$guest)['status']===200,$mode.': signed-in customer route '.$url);
            $assert($request($base,'/controllers/api.php?action=save-table',$guest,'POST',[],$guestToken)['status']===403,$mode.': role restriction remains server-side');
            $assert($request($base,'/controllers/api.php?action=save-table',$staff,'POST',['label'=>'BLOCKED'])['status']===403,$mode.': CSRF restriction remains server-side');
            $booking=$request($base,'/controllers/api.php?action=reserve',$guest,'POST',['date'=>$date,'time'=>'17:30','guests'=>1,'notes'=>'HTTP regression check','idempotency_key'=>bin2hex(random_bytes(16))],$guestToken);
            $assert($booking['status']===201&&($booking['json']['success']??false),$mode.': reservation submission through preserved API');$id=(int)$booking['json']['id'];
            $assert(($booking['json']['status']??'')==='unconfirmed',$mode.': new request waits for the emailed code');preg_match_all('/CODE: ([0-9]{6})/',(string)@file_get_contents($mailLog),$codes);$confirm=$request($base,'/controllers/api.php?action=confirm-reservation',$guest,'POST',['id'=>$id,'code'=>end($codes[1])?:'000000'],$guestToken);$assert($confirm['status']===200,$mode.': email code confirms the request');
            $approval=$request($base,'/controllers/api.php?action=decide',$staff,'POST',['id'=>$id,'decision'=>'approve'],$staffToken);$assert($approval['status']===200,$mode.': administrative approval through preserved API');
            $detail=$request($base,'/controllers/api.php?action=reservation-details&id='.$id,$guest);$assert($detail['status']===200&&str_contains($detail['json']['html']??'',$booking['json']['reference']),$mode.': reservation details and ownership');
            $cancel=$request($base,'/controllers/api.php?action=customer-cancel',$guest,'POST',['id'=>$id,'reason'=>'HTTP regression check complete'],$guestToken);$assert($cancel['status']===200,$mode.': customer cancellation through preserved API');
            $assert($request($base,'/logout.php',$guest,'POST',['csrf'=>$guestToken])['status']===302&&$request($base,'/dashboard.php',$guest)['status']===302,$mode.': customer logout invalidates access');
            $assert($request($base,'/logout.php',$staff,'POST',['csrf'=>$staffToken])['status']===302&&$request($base,'/admin.php',$staff)['status']===302,$mode.': administrator logout invalidates access');
            proc_terminate($process);proc_close($process);array_pop($processes);
        }
    }finally{
        foreach($processes as $process){proc_terminate($process);proc_close($process);}
        foreach($temporary as $file)if(is_file($file))unlink($file);
    }
    return $checks;
}
