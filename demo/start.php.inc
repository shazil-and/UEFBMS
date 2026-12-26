date_default_timezone_set('UTC');
$_SESSION=json_decode(@file_get_contents('/tmp/demo-session')?:'[]',true);
register_shutdown_function(function(){file_put_contents('/tmp/demo-session',json_encode($_SESSION));});
$_SERVER['HTTP_X_FORM']='1';
