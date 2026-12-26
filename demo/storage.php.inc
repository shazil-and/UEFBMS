$db=new PDO('sqlite:/tmp/demo.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if(!$db->query("SELECT count(*) FROM sqlite_master WHERE name='users'")->fetchColumn()){
    $db->exec(file_get_contents('/app/seed.sql'));
}
