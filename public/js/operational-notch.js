(() => {
    const notch=document.getElementById('operationalNotch');
    if(!notch) return;
    const toggle=document.getElementById('operationalNotchToggle'), panel=document.getElementById('operationalNotchPanel');
    let context=JSON.parse(document.getElementById('operationalNotchData').textContent);
    let lastRefresh=Date.now(), shiftTimer, shiftDue=Infinity, request, refreshPending=false;
    const select=notch.querySelector('[data-context-select]');
    const header=document.querySelector('.header-context-fallback');
    const headerNotification=header?.querySelector('[data-header-notification-toggle]');
    const setOpen=open=>{
        notch.classList.toggle('is-open',open);
        toggle.setAttribute('aria-expanded',String(open));
        panel.inert=!open;panel.setAttribute('aria-hidden',String(!open));
        toggle.setAttribute('aria-label',context.origin.name+', '+(context.shift?.name||'Tanpa shift')+', '+context.actions.total+' tindakan. '+(open?'Tutup':'Buka')+' kontrol shift.');
    };
    const initials=(name,fallback)=>name?.trim().split(/\s+/).slice(0,2).map(word=>[...word][0]).join('')||fallback;
    function render(){
        notch.querySelector('[data-context-origin]').textContent=context.origin.name;
        notch.querySelector('[data-context-origin]').title=context.origin.name;
        notch.querySelectorAll('[data-context-shift]').forEach(node=>node.textContent=context.shift?.name||'Tanpa shift');
        notch.querySelector('[data-context-time]').textContent=context.shift?context.shift.start+' – '+context.shift.end+' '+context.shift.timezone:'Jadwal shift belum tersedia';
        notch.querySelector('[data-context-live]').textContent=context.shift?'Berjalan':'Belum diatur';
        notch.querySelector('[data-context-live]').classList.toggle('is-unavailable',!context.shift);
        notch.querySelector('[data-context-jp]').textContent=context.jp_names.join(', ')||'Belum dijadwalkan';
        notch.querySelector('[data-context-jp-avatar]').textContent=initials(context.jp_names[0],'JP');
        notch.querySelector('[data-context-supervisor]').textContent=context.supervisor||'Belum dipilih';
        notch.querySelector('[data-context-supervisor-avatar]').textContent=initials(context.supervisor,'SP');
        notch.querySelector('[data-context-role]').textContent=context.role_label;
        const total=notch.querySelector('[data-context-total]');total.textContent=context.actions.total;total.hidden=!context.actions.total;
        notch.querySelector('[data-context-actions]').hidden=!context.actions.total;
        notch.querySelector('[data-context-empty]').hidden=!!context.actions.total;
        notch.querySelector('[data-context-summary]').textContent=context.actions.total?context.actions.total+' tindakan perlu ditindaklanjuti':'Tidak ada tindakan tertunda';
        notch.querySelector('[data-context-all]').href=context.actions.url;
        if(header){
            header.querySelector('[data-header-origin]').textContent=context.origin.name;
            header.querySelector('[data-header-origin]').title=context.origin.name;
            header.querySelector('[data-header-shift]').textContent=context.shift?.name||'Tanpa shift';
            header.querySelector('[data-header-role]').textContent=context.role_label;
            headerNotification.setAttribute('aria-label','Notifikasi, '+context.actions.total+' tindakan perlu ditindaklanjuti');
            header.querySelector('[data-header-action-dot]').hidden=!context.actions.total;
            header.querySelector('[data-header-actions]').hidden=!context.actions.total;
            header.querySelector('[data-header-empty]').hidden=!!context.actions.total;
            header.querySelector('[data-header-all]').href=context.actions.url;
        }
        for(const key of ['troubleshoot','approval','quality']){
            const data=context.actions[key];
            if(!data) continue;
            const action=notch.querySelector('[data-context-action="'+key+'"]');
            if(action){
                action.href=data.url;
                action.setAttribute('aria-disabled',String(!data.count));
                if(data.count) action.removeAttribute('tabindex');else action.tabIndex=-1;
                notch.querySelector('[data-context-count="'+key+'"]').textContent=data.count;
            }
            if(header){
                const link=header.querySelector('[data-header-action="'+key+'"]');
                if(link){
                    link.href=data.url;link.hidden=!data.count;
                    header.querySelector('[data-header-count="'+key+'"]').textContent=data.count;
                }
            }
        }
        if(select){
            const selected=context.origin.id;
            const options=[...select.options];
            if(options.length!==context.origins.length||options.some((option,index)=>option.value!==context.origins[index].id||option.textContent!==context.origins[index].name))
                select.replaceChildren(...context.origins.map(origin=>new Option(origin.name,origin.id,false,origin.id===selected)));
            select.value=selected;
        }
        setOpen(notch.classList.contains('is-open'));
        clearTimeout(shiftTimer);
        if(context.next_transition_at){
            const delay=Math.max(1000,new Date(context.next_transition_at).getTime()-new Date(context.generated_at).getTime()+1000);
            shiftDue=Date.now()+delay;shiftTimer=setTimeout(()=>refresh(),delay);
        }else shiftDue=Infinity;
    }
    async function refresh(){
        if(document.hidden||document.documentElement.hasAttribute('data-app-fullscreen')||document.fullscreenElement){refreshPending=true;return;}
        if(request){refreshPending=true;return request;}
        refreshPending=false;
        panel.setAttribute('aria-busy','true');
        request=(async()=>{
            try{
                const response=await fetch(context.refresh_url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                if(!response.ok||response.redirected) throw new Error('refresh');
                context=await response.json();lastRefresh=Date.now();render();
                notch.querySelector('[data-context-error]').hidden=true;
                if(header) header.querySelector('[data-header-error]').hidden=true;
            }catch(error){
                notch.querySelector('[data-context-error]').hidden=false;
                if(header) header.querySelector('[data-header-error]').hidden=false;
            }
            finally{panel.removeAttribute('aria-busy');request=null;}
        })();
        await request;
        if(refreshPending){refreshPending=false;refresh();}
    }
    toggle.addEventListener('click',()=>{const open=!notch.classList.contains('is-open');setOpen(open);if(open&&Date.now()-lastRefresh>10000) refresh();});
    document.addEventListener('click',event=>{if(notch.classList.contains('is-open')&&!notch.contains(event.target)) setOpen(false);});
    document.addEventListener('keydown',event=>{if(event.key==='Escape'&&notch.classList.contains('is-open')){setOpen(false);toggle.focus();}});
    notch.addEventListener('click',event=>{if(event.target.closest('[aria-disabled="true"]')) event.preventDefault();});
    notch.querySelector('[data-context-retry]').addEventListener('click',()=>refresh());
    header?.querySelector('[data-header-retry]').addEventListener('click',()=>refresh());
    headerNotification?.addEventListener('show.bs.dropdown',()=>{if(refreshPending||Date.now()-lastRefresh>10000) refresh();});
    select?.addEventListener('change',()=>{
        const selected=context.origins.find(origin=>origin.id===select.value);if(!selected) return;
        const destination=new URL(selected.url,location.origin);if(destination.origin!==location.origin) return;
        localStorage.setItem('origin_id',selected.id);
        document.cookie='origin='+encodeURIComponent(selected.id)+';path=/;max-age=2592000;SameSite=Lax';
        location.assign(destination.href);
    });
    document.addEventListener('henkaten:dashboard-updated',()=>refresh());
    document.addEventListener('henkaten:notchvisibilitychange',event=>{
        if(!event.detail.visible) setOpen(false);
        if(headerNotification) window.bootstrap?.Dropdown.getInstance(headerNotification)?.hide();
        if(refreshPending||Date.now()-lastRefresh>10000) refresh();
    });
    document.addEventListener('visibilitychange',()=>{if(!document.hidden&&(refreshPending||Date.now()>=shiftDue||Date.now()-lastRefresh>60000)) refresh();});
    window.addEventListener('pageshow',event=>{if(event.persisted) refresh();});
    window.addEventListener('pagehide',()=>clearTimeout(shiftTimer));
    render();
})();
