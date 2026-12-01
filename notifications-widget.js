(function () {
  if (document.getElementById('cozy-site-notifications')) return;
  const style = document.createElement('style');
  style.textContent = `
    #cozy-site-notifications{position:fixed;right:20px;bottom:20px;z-index:99999;font:14px Arial,sans-serif;color:#2c1a11}
    #cozy-site-notifications .cozy-nbtn{border:0;border-radius:50%;width:52px;height:52px;background:#5c2c16;color:#fff;box-shadow:0 4px 16px #0003;font-size:22px;cursor:pointer;position:relative}
    #cozy-site-notifications .cozy-count{position:absolute;top:-4px;right:-4px;background:#d94736;color:#fff;border-radius:99px;min-width:19px;padding:3px;font-size:11px}
    #cozy-site-notifications .cozy-panel{display:none;position:absolute;right:0;bottom:62px;width:min(340px,calc(100vw - 32px));max-height:55vh;overflow:auto;background:#fffaf4;border:1px solid #e5d5c6;border-radius:14px;box-shadow:0 8px 30px #0002}
    #cozy-site-notifications.open .cozy-panel{display:block}
    #cozy-site-notifications .cozy-head{padding:13px 15px;font-weight:700;border-bottom:1px solid #eadfd5}
    #cozy-site-notifications .cozy-entry{padding:12px 15px;border-bottom:1px solid #f0e7df;cursor:pointer}
    #cozy-site-notifications .cozy-entry.unread{background:#fff0dc}
    #cozy-site-notifications .cozy-entry small{display:block;color:#806d5c;margin-top:5px;line-height:1.4}
    #cozy-site-notifications .cozy-empty{padding:18px;color:#806d5c}
  `;
  document.head.appendChild(style);
  const wrap = document.createElement('div');
  wrap.id = 'cozy-site-notifications';
  wrap.innerHTML = '<div class="cozy-panel"><div class="cozy-head">Website notifications</div><div class="cozy-list"><div class="cozy-empty">Loading…</div></div></div><button class="cozy-nbtn" type="button" aria-label="Website notifications">♧<span class="cozy-count" hidden>0</span></button>';
  document.body.appendChild(wrap);
  const button = wrap.querySelector('.cozy-nbtn');
  const badge = wrap.querySelector('.cozy-count');
  const list = wrap.querySelector('.cozy-list');
  let loaded = false;
  async function refresh() {
    try {
      const res = await fetch('notifications.php', {credentials:'same-origin',cache:'no-store'});
      if (res.status === 401) { wrap.style.display='none'; return; }
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.message || 'Failed');
      wrap.style.display='';
      badge.textContent = data.unread > 99 ? '99+' : String(data.unread);
      badge.hidden = !data.unread;
      list.replaceChildren();
      if (!data.notifications.length) {
        const empty=document.createElement('div'); empty.className='cozy-empty'; empty.textContent='You have no notifications yet.'; list.appendChild(empty);
      } else data.notifications.forEach(n => {
        const item=document.createElement('div');
        item.className='cozy-entry'+(Number(n.is_read)?'':' unread');
        const title=document.createElement('strong'); title.textContent=n.title;
        const message=document.createElement('small'); message.textContent=n.message;
        const time=document.createElement('small'); time.textContent=new Date(String(n.created_at).replace(' ','T')).toLocaleString();
        item.append(title,message,time);
        item.addEventListener('click',async()=>{
          if (!Number(n.is_read)) {
            try { await fetch('notifications.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({notification_id:Number(n.notification_id)})}); }
            catch (_) {}
            refresh();
          }
        });
        list.appendChild(item);
      });
      loaded=true;
    } catch (_) {
      if (!loaded) list.innerHTML='<div class="cozy-empty">Notifications are unavailable. Please run database_notification_migration.sql in phpMyAdmin.</div>';
    }
  }
  button.addEventListener('click',()=>{wrap.classList.toggle('open'); if(wrap.classList.contains('open'))refresh();});
  document.addEventListener('click',e=>{if(!wrap.contains(e.target))wrap.classList.remove('open');});
  refresh();
  window.setInterval(refresh,45000);
})();
