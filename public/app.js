(()=>{
const el=s=>document.querySelector(s), icons=()=>lucide.createIcons()
icons()
window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()})
const menu=el('#menu'), errorBox=el('#error'), dialog=el('dialog')
menu?.addEventListener('shown.bs.offcanvas',()=>el('nav a').focus())
function focusError(){
  if(!errorBox?.textContent)return
  const target=el('[aria-invalid=true]')
  if(target)target.closest('.control,.check')?.after(errorBox)
  ;(target||errorBox).focus()
}
focusError()
const unread=el('.unread')
if(unread){
  const initial=Number(unread.textContent)
  let checking=false
  async function refreshBell(){
    if(checking||document.hidden||!unread.isConnected)return
    checking=true
    try{
      const res=await fetch('?p=unread',{cache:'no-store'})
      if(!res.ok)return
      const {count,uid}=await res.json()
      if(uid!==Number(unread.dataset.uid)||!unread.isConnected)return
      document.querySelectorAll('.unread').forEach(counter=>{
        counter.textContent=count
        counter.hidden=count===0
        counter.closest('a').setAttribute('aria-label','Notifications, '+count+' unread')
      })
      if(count!==initial&&el('#new-alerts'))el('#new-alerts').hidden=false
    }catch{ /* Retry on the next refresh. */ }
    finally{checking=false}
  }
  window.addEventListener('focus',refreshBell)
  document.addEventListener('visibilitychange',refreshBell)
  setInterval(refreshBell,15000)
}
el('.saved')?.scrollIntoView({block:'nearest'})
const booking=el('.booking'), prefill=el('#prefill'), feedback=el('#feedback')
let generation=0,timer,clockTimer
const loadedAt=Date.now()
function updateClock(){
  const now=new Date(Number(booking.dataset.now)*1000+(Date.now()-loadedAt))
  const today=now.toISOString().slice(0,10)
  const day=booking.elements.event_date, start=booking.elements.start_time
  day.min=today
  start.min=day.value===today?now.toISOString().slice(11,16):''
  if(day.validity.rangeUnderflow)return 'Choose today or a future date.'
  if(start.validity.rangeUnderflow)return 'This start time has passed. Choose a later time (UTC).'
  return ''
}
function scheduleClock(){
  clearTimeout(clockTimer)
  const now=Number(booking.dataset.now)*1000+(Date.now()-loadedAt)
  clockTimer=setTimeout(()=>{
    if(!booking.isConnected)return
    if(updateClock())checkSlot()
    scheduleClock()
  },60010-now%60000)
}
function checkSlot(){
  const current=++generation
  clearTimeout(timer)
  if(prefill)prefill.hidden=true
  feedback.className=''
  feedback.textContent=''
  const problem=updateClock()
  if(problem){
    feedback.textContent=problem===errorBox.textContent?'':problem
    feedback.className='issue'
    return
  }
  const params=new URLSearchParams({p:'lookup'})
  if(+booking.dataset.id)params.set('id',booking.dataset.id)
  for(const k of ['facility_id','event_date','start_time','end_time','expected_attendance']){
    const field=booking.elements[k]
    if(!field)continue
    if(!field.value&&k!=='expected_attendance')return
    params.set(k,field.value)
  }
  feedback.className='checking'
  feedback.textContent='Checking…'
  timer=setTimeout(async()=>{
    try{
      const response=await fetch('?'+params)
      const result=await response.json()
      if(current!==generation)return
      if(!result.ok&&errorBox.textContent===result.message){feedback.className='';feedback.textContent='';return}
      feedback.className=result.ok?'good':'issue'
      feedback.textContent=(result.ok?'':'Unavailable · ')+result.message
      if(prefill&&result.ok){
        params.set('p','form')
        prefill.href='?'+params
        prefill.hidden=false
      }
    }catch{
      if(current!==generation)return
      feedback.className='issue'
      feedback.textContent='Could not verify.'
    }
    feedback.animate?.([{opacity:0},{opacity:1}],matchMedia('(prefers-reduced-motion: reduce)').matches?0:120)
  },250)
}
if(booking){
  scheduleClock()
  booking.addEventListener('input',e=>{
    const previous=booking.querySelector('[aria-invalid=true]')
    if(previous&&(previous===e.target||(previous.closest('.place')&&e.target.closest('.place')))){
      previous.removeAttribute('aria-invalid')
      errorBox.textContent=''
    }
    if(['facility_id','event_date','start_time','end_time','expected_attendance'].includes(e.target.name))checkSlot()
  })
  checkSlot()
}
const filters=el('.filters')
if(filters){
  let pending, delay, editing=false
  function cancelFilter(){
    clearTimeout(delay)
    pending?.abort()
    el('#results').removeAttribute('aria-busy')
  }
  async function applyFilters(refresh=false){
    cancelFilter()
    if(!filters.checkValidity())return
    if(!refresh)editing=false
    const params=new URLSearchParams()
    for(const [key,value] of new FormData(filters)){
      if(value.trim())params.set(key,value.trim())
    }
    if(refresh){
      const offset=new URLSearchParams(location.search).get('offset')
      if(offset)params.set('offset',offset)
    }
    const url='?'+params
    const request=pending=new AbortController()
    const previous=el('#results')
    previous.setAttribute('aria-busy','true')
    try{
      const res=await fetch(url,{signal:request.signal,cache:'no-store'})
      const doc=new DOMParser().parseFromString(await res.text(),'text/html')
      if(request.signal.aborted)return
      const block=doc.querySelector('#results')
      if(res.redirected){location.assign(res.url);return}
      if(!res.ok||!block)throw Error()
      if(doc.querySelector('.account')?.textContent!==el('.account')?.textContent){
        location.reload()
        return
      }
      if(refresh&&block.isEqualNode(lastResults))return
      lastResults=block.cloneNode(true)
      previous.replaceWith(block)
      history.replaceState(null,'',url)
      errorBox.textContent=doc.querySelector('#error')?.textContent||''
      icons()
    }catch{
      if(!request.signal.aborted)errorBox.textContent='Could not update results. Select Filter to try again.'
    }finally{
      if(!request.signal.aborted)previous.removeAttribute('aria-busy')
    }
  }
  let lastResults=null
  filters.addEventListener('submit',e=>{e.preventDefault();applyFilters()})
  filters.addEventListener('input',e=>{
    editing=true
    cancelFilter()
    delay=setTimeout(()=>applyFilters(),e.target.type==='search'?250:0)
  })
  filters.addEventListener('change',e=>{
    if(e.target.type!=='search')applyFilters()
  })
  function refreshResults(){
    if(!filters.isConnected||document.hidden||el('#results').hasAttribute('aria-busy')||
       editing||el('#results').contains(document.activeElement))return
    applyFilters(true)
  }
  window.addEventListener('focus',refreshResults)
  document.addEventListener('visibilitychange',refreshResults)
  setInterval(refreshResults,15000)
}

if(document.body.dataset.page==='home'){
  async function refreshDashboard(){
    if(document.hidden||!el('.metrics'))return
    try{
      const res=await fetch('?p=home',{cache:'no-store'})
      if(res.redirected){location.assign(res.url);return}
      if(!res.ok)return
      const doc=new DOMParser().parseFromString(await res.text(),'text/html')
      if(doc.querySelector('.account')?.textContent!==el('.account')?.textContent){
        location.reload()
        return
      }
      const counts=doc.querySelectorAll('.metric strong')
      const upcoming=doc.querySelector('#upcoming')
      if(upcoming&&upcoming.textContent!==el('#upcoming').textContent){
        el('#upcoming').replaceWith(upcoming)
        icons()
      }
      document.querySelectorAll('.metric strong').forEach((item,i)=>{
        if(counts[i]&&item.textContent!==counts[i].textContent)item.textContent=counts[i].textContent
      })
      const next=doc.querySelector('.hero-actions a[href*="queue"],.hero-actions a[href*="detail"]')
      const current=el('.hero-actions a')
      if(next&&current&&next.href!==current.href){
        current.replaceWith(next)
        icons()
      }
    }catch{ /* Keep the current dashboard until the next refresh. */ }
  }
  window.addEventListener('focus',refreshDashboard)
  document.addEventListener('visibilitychange',refreshDashboard)
  setInterval(refreshDashboard,15000)
}

const password=el('[data-new-password]'), confirmPassword=el('#confirm_password')
function checkPassword(){
  const value=password.value
  const rules={
    length:[...value.replace(/^ +| +$/g,'')].length>=12,
    upper:/\p{Lu}/u.test(value),lower:/\p{Ll}/u.test(value),
    digit:/[0-9]/.test(value),symbol:/[\p{P}\p{S}]/u.test(value),
    bytes:new TextEncoder().encode(value).length<=72
  }
  let missing=''
  for(const item of document.querySelectorAll('#password-rules li')){
    const ok=value!==''&&rules[item.dataset.rule]
    item.classList.toggle('met',ok)
    item.firstElementChild.textContent=ok?'✓':'○'
    if(!ok&&!missing)missing=item.lastChild.textContent
  }
  password.setCustomValidity(value&&missing?'Password requirement — '+missing+'.':'')
  if(!confirmPassword)return
  const matches=value===confirmPassword.value
  const message=el('#password-match')
  message.textContent=!confirmPassword.value?'':matches?'✓ Passwords match':'Passwords do not match yet.'
  message.classList.toggle('met',matches)
  confirmPassword.setCustomValidity(confirmPassword.value&&!matches?'Passwords do not match.':'')
}
if(password){
  password.addEventListener('input',checkPassword)
  confirmPassword?.addEventListener('input',checkPassword)
  checkPassword()
}

function validateField(field){
  const {name,value}=field
  if(!name||field.type==='hidden'||field.type==='password'||!field.willValidate)return
  let message=''
  if(value&&!value.trim()&&field.required)message='Complete this field.'
  else if(value.trim()){
    if(name==='full_name'&&(!/^[\p{L}\p{M} .’'‐‑-]+$/u.test(value.trim())||!/\p{L}/u.test(value)))
      message='Use letters, spaces, apostrophes, periods or hyphens.'
    if(['department','title','organizer','event_type','facility_name','location','description','comment'].includes(name)&&!/[\p{L}\p{N}]/u.test(value))
      message='Include at least one letter or number.'
    if(field.type==='email'&&!/^[^\s@]+@[^\s@.]+(?:\.[^\s@.]+)+$/.test(value.trim()))
      message='Enter a valid email address.'
    if(field.type==='number'&&!/^[0-9]+$/.test(value))message='Enter a positive whole number.'
    if(name==='event_date'&&!/^[1-9]\d{3}-\d{2}-\d{2}$/.test(value))message='Choose a valid event date.'
    if(name==='code'&&!/^[0-9]{6}$/.test(value.trim())&&!/^[0-9a-f]{20}$/i.test(value.replace(/[ -]/g,'')))
      message='Enter a six-digit authenticator code or a backup code.'
    if(name==='reset_code'&&!/^[0-9a-f]{32}$/i.test(value.replace(/[ -]/g,'')))
      message='Enter the complete reset code.'
  }
  field.setCustomValidity(message)
}
document.querySelectorAll('.control input,.control select,.control textarea').forEach(validateField)
document.addEventListener('input',e=>{
  const field=e.target
  if(!field.closest('.control,.check'))return
  validateField(field)
  if(field.getAttribute('aria-invalid')==='true'){
    field.removeAttribute('aria-invalid')
    errorBox.textContent=''
  }
  if(booking&&['start_time','end_time'].includes(field.name)){
    const {start_time:start,end_time:end}=booking.elements
    end.setCustomValidity(start.value&&end.value&&end.value<=start.value?'End time must be after start time.':'')
  }
})
document.addEventListener('submit',async e=>{
  const form=e.target,button=e.submitter
  if(form===booking&&updateClock()){
    e.preventDefault()
    checkSlot()
    form.reportValidity()
    return
  }
  if(form.method!=='post'){
    if(form===booking){e.preventDefault();checkSlot()}
    return
  }
  e.preventDefault()
  if(!button||form.dataset.busy)return
  if(button.value!=='reject'&&form.querySelector('#comment'))errorBox.textContent=''
  const invalid=[...form.elements].find(f=>(f.required||button.value==='reject'&&f.name==='comment')&&!f.value.trim())
  if(invalid){
    invalid.setAttribute('aria-invalid','true')
    invalid.setAttribute('aria-describedby','error')
    errorBox.textContent=invalid.name==='comment'?'Enter a reason to reject this request.':'Complete this field.'
    focusError()
    invalid.addEventListener('input',()=>{
      invalid.removeAttribute('aria-invalid')
      errorBox.textContent=''
    },{once:true})
    return
  }
  if(button.hasAttribute('data-confirm')){
    el('#ask').textContent=button.textContent.trim()+'?'
    el('dialog p').textContent=(form.dataset.title||form.elements.title.value)+' '+button.dataset.confirm
    el('dialog .secondary').onclick=()=>dialog.close('back')
    el('dialog .primary').onclick=()=>dialog.close('yes')
    dialog.returnValue=''
    dialog.showModal()
    await new Promise(resolve=>dialog.addEventListener('close',resolve,{once:true}))
    button.focus()
    if(dialog.returnValue!=='yes')return
  }
  const data=new FormData(form)
  data.set(button.name,button.value)
  form.dataset.busy='1'
  form.querySelectorAll('button').forEach(b=>b.disabled=true)
  try{
    const res=await fetch(location.href,{method:'POST',body:data,headers:{'X-Form':'1'}})
    if(res.headers.has("X-Next")){location.assign(res.headers.get("X-Next"));return}
    if(res.redirected){location.assign(res.url);return}
    const html=await res.text()
    if(!html||res.status>=500)throw Error()
    // Re-render the escaped server form without replaying the POST on reload.
    clearTimeout(timer)
    clearTimeout(clockTimer)
    ++generation
    document.open()
    document.write(html)
    document.close()
  }catch{
    errorBox.textContent='Could not confirm this action. Check your connection and try again.'
    errorBox.focus()
    delete form.dataset.busy
    form.querySelectorAll('button').forEach(b=>b.disabled=false)
  }
})

})()
