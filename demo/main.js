import {PHP,loadPHPRuntime} from '@php-wasm/universal'
import * as loader from './runtime/php_8_3.js'
const role=document.querySelector('#role')
const frame=document.querySelector('iframe')
const message=document.querySelector('main')
let php,queue=Promise.resolve(),generation=0
window.demoRequest=(path,options={})=>{
  const url=new URL(path,location.href)
  const args={scriptPath:'/app/public/index.php',relativeUri:'/index.php'+url.search,
    method:options.method||'GET',$_SERVER:{DEMO_ROLE:role.value}}
  if(options.body){
    args.headers={'content-type':'application/x-www-form-urlencoded'}
    args.body=new TextEncoder().encode(new URLSearchParams(options.body).toString())
  }
  const job=queue.then(async()=>{
    const result=await php.run(args)
    if(result.errors)console.warn(result.errors)
    return new Response(result.bytes,{status:result.httpStatusCode,headers:result.headers})
  })
  queue=job.catch(()=>{})
  return job
}
window.navigateDemo=async path=>{
  const current=++generation
  const result=await window.demoRequest(path)
  if(current!==generation)return
  const next=result.headers.get('X-Next')
  if(next)return window.navigateDemo(next)
  window.currentDemoUrl=path
  frame.srcdoc=await result.text()
  frame.hidden=false
  message.hidden=true
}
async function start(){
  const [id,files]=await Promise.all([loadPHPRuntime(loader),fetch('app.json').then(r=>r.json())])
  php=new PHP(id)
  php.mkdir('/app')
  php.mkdir('/app/public')
  for(const [name,content] of Object.entries(files))php.writeFile('/app/'+name,content)
  await window.navigateDemo('?p=home')
  role.disabled=false
  role.onchange=()=>window.navigateDemo('?p=home')
}
start().catch(error=>{
  console.error(error)
  document.querySelector('progress').hidden=true
  document.querySelector('#loading').textContent='The demo could not load. Refresh in a current browser or open GitHub for the local setup.'
})
