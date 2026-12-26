window.demoUrl=parent.currentDemoUrl
window.fetch=(url,options)=>parent.demoRequest(url,options)
document.addEventListener('click',event=>{
  const link=event.target.closest('a')
  if(!link)return
  const path=link.getAttribute('href')
  if(path?.startsWith('?')){
    event.preventDefault()
    parent.navigateDemo(path)
  }
})
