import fs from 'node:fs'
import {build} from 'esbuild'
const read=path=>fs.readFileSync(path,'utf8')
const out='dist/'
fs.mkdirSync(out,{recursive:true})
fs.cpSync('../licenses',out+'licenses',{recursive:true})
for(const name of fs.readdirSync('../public')){
  if(/\.(css|js|woff2|svg)$/.test(name))fs.copyFileSync('../public/'+name,out+name)
}
for(const name of ['index.html','bridge.js'])fs.copyFileSync(name,out+name)
fs.writeFileSync(out+'app.js',read('../public/app.js')
  .replaceAll('location.assign(', 'parent.navigateDemo(')
  .replaceAll('location.href','window.demoUrl')
  .replaceAll('location.search','window.demoUrl')
  .replace("history.replaceState(null,'',url)",'window.demoUrl=url'))
// Transform only the demonstration copy. Production still requires the normal session and MySQL.
function adapt(code){
  return code.replaceAll(' LOCK IN SHARE MODE','').replaceAll(' FOR UPDATE','')
    .replaceAll("DATE_FORMAT(NOW(),'%Y-%m-%d %H:%i:00')","strftime('%Y-%m-%d %H:%M:00','now')")
    .replace(/TIMESTAMP\(event_date,(\w+)\)/g,"datetime(event_date||' '||$1)")
    .replaceAll('NOW()','CURRENT_TIMESTAMP')
    .replace('LOCATE(?,r.title)','instr(lower(r.title),lower(?))')
    .replace('INSERT INTO event_requests SET requester_id=?, $set',
      'INSERT INTO event_requests (requester_id,".implode(",",FIELDS).") VALUES (?,'.concat(Array(10).fill('?').join(','),')'))
}
const php=read('../public/index.php')
  .replace(/require __DIR__\.'\/\.\.\/account.php';[\s\S]*?session_start\(\);/,read('start.php.inc'))
  .replace(/\$host=getenv[\s\S]*?(?=\$csrf=)/,read('storage.php.inc'))
  .replace(/\$uid=\(int\).*?;/,"$uid=(int)$_SERVER['DEMO_ROLE'];")
  .replace(/^if\(\$user&&\(\$_SESSION\['stamp'\].*$/m,'')
  .replace(/^\$nav\['profile'\].*$/m,'')
  .replace("['users'=>['Users','users'],'facilities'", "['facilities'")
  .replace('$id=array_key_exists', "if(in_array($page,['login','register','forgot','reset','verify','profile','users']))$page='home';\n$id=array_key_exists")
const view=read('../view.php')
  .replace('<script defer src=bootstrap.bundle.min.js>', '<script src=bridge.js></script><script defer src=bootstrap.bundle.min.js>')
  .replace(/<form method=post>.*?value=logout.*?<\/form>/,'')
  .replace(/<a class="btn secondary" href="\?p=users">.*?<\/a>/,'')
const schema=read('../schema.sql').replace('SET NAMES utf8mb4;','')
  .replaceAll('INT AUTO_INCREMENT PRIMARY KEY','INTEGER PRIMARY KEY')
  .replace(/ENUM\([^)]+\)/g,'TEXT')
  .replace(/ ENGINE=InnoDB DEFAULT CHARSET=utf8mb4/g,'')
  .replace(' ON UPDATE CURRENT_TIMESTAMP','')
  .replace('FOREIGN KEY(blocked_by) REFERENCES event_requests(request_id),','')
  .replace(/,\s*INDEX\([^\n]+/g,'')
const users=read('../demo.sql').slice(read('../demo.sql').indexOf('INSERT INTO users')).replaceAll('@hash',"'disabled'")
const files={'public/index.php':adapt(php),'service.php':adapt(read('../service.php')),
 'view.php':adapt(view),'notifications.php':read('../notifications.php'),
 'seed.sql':schema+'\n'+users+'\n'+read('sample.sql.inc')}
if(!php.includes('sqlite:/tmp/demo.sqlite')||php.includes('getenv(')||!view.includes('bridge.js')||files['service.php'].includes('INSERT INTO event_requests SET')){
  throw Error('Application structure changed. Review demo adapters before publishing.')
}
fs.writeFileSync(out+'app.json',JSON.stringify(files))
const runtime='node_modules/@php-wasm/web-8-3/asyncify/'
fs.cpSync(runtime,out+'runtime/',{recursive:true,filter:p=>!p.includes('extensions')})
fs.copyFileSync('node_modules/@php-wasm/web-8-3/LICENSE',out+'runtime/LICENSE.txt')
await build({entryPoints:['main.js'],bundle:true,format:'esm',outfile:out+'main.js',minify:true,external:['worker_threads','./runtime/php_8_3.js']})


