(() => {
    const host = window.parent !== window ? window.parent.trialHost : null;
    if (!host) return;
    const state = host.state;
    const route = host.route();
    const nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function() {
        if (this.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))) nativeSubmit.call(this);
    };
    window.fetch = async (url, options = {}) => {
        try {
            const value = await host.request(typeof url === 'string' ? url : url.url, options);
            return new Response(typeof value === 'string' ? value : JSON.stringify(value), {headers:{'Content-Type':typeof value === 'string'?'text/html':'application/json'}});
        } catch(error) {return new Response(JSON.stringify({status:'error',message:error.message}),{status:422,headers:{'Content-Type':'application/json'}});}
    };
    window.EventSource = class {addEventListener() {} close() {}};
    jQuery.ajax = function(url, options) {
        const config = typeof url === 'object' ? url : {...options,url};
        const deferred = jQuery.Deferred();
        host.request(config.url,{method:config.type||config.method||'GET',data:config.data})
            .then(value=>{config.success?.(value);deferred.resolve(value);})
            .catch(error=>{const xhr={status:422,responseJSON:{status:'error',message:error.message}};config.error?.(xhr);deferred.reject(xhr);})
            .finally(()=>config.complete?.());
        return deferred.promise();
    };
    function notify(message, status='error') {window.appToast?.(status,message);}
    function confirmAction(title,message,callback,label='Lanjutkan') {
        document.getElementById('appConfirmTitle').textContent=title;
        document.getElementById('appConfirmMessage').textContent=message;
        const button=document.getElementById('appConfirmButton'); button.textContent=label;
        const modal=bootstrap.Modal.getOrCreateInstance(document.getElementById('appConfirmModal'));
        button.onclick=async()=>{button.disabled=true;try{await callback();modal.hide();}catch(error){notify(error.message);}finally{button.disabled=false;}};
        modal.show();
    }
    function submit(form,submitter) {
        if(form.id==='skillEditForm') return host.request('/skill/edit/'+encodeURIComponent(document.getElementById('skillEditOldName').value)+'/'+encodeURIComponent(document.getElementById('skillEditName').value));
        if(form.id==='yellEditForm') {
            const data=new FormData(form); const id=document.getElementById('yellEditId')?.value || form.dataset.id;
            data.set('day',document.getElementById('yellEditDay').value);
            [1,2,3].forEach(i=>data.set('item_no_'+i,document.getElementById('yellEditItem'+i).value));
            return host.submit('/yell/'+id,data);
        }
        return host.submit(form.action,new FormData(form)).then(()=>{
            if(form.dataset.draft) localStorage.removeItem('hk-draft:'+document.body.dataset.userId+':'+form.dataset.draft);
        });
    }
    document.addEventListener('submit',event=>{
        const form=event.target;
        if(form.closest('.app-sidebar-footer')) {form.target='_top';return;}
        event.preventDefault();event.stopImmediatePropagation();
        if(form.method.toLowerCase()==='get') {
            if(form.classList.contains('history-export')) host.exportCsv();
            else host.navigate(form.action+'?'+new URLSearchParams(new FormData(form)));
            return;
        }
        const run=async()=>{try{window.appSubmit?.start(event.submitter);await submit(form,event.submitter);}catch(error){notify(error.message);}finally{window.appSubmit?.stop(event.submitter);}};
        if(form.dataset.confirm) confirmAction(form.dataset.confirmTitle||'Konfirmasi tindakan',form.dataset.confirm,run,form.dataset.confirmButton||'Lanjutkan');
        else run();
    },true);
    document.addEventListener('click',event=>{
        if(event.target.closest('[onclick*="location.reload"]')) {event.preventDefault();event.stopImmediatePropagation();host.render();return;}
        const card=event.target.closest('.dc-card');
        if(card && !event.target.closest('button,a')) {event.preventDefault();event.stopImmediatePropagation();host.navigate('/line/'+card.id);return;}
        const anchor=event.target.closest('a[href]');
        if(!anchor) return;
        const href=anchor.getAttribute('href');
        if(anchor.classList.contains('app-nav-link')) return;
        if(!href || href==='javascript:void(0)' || href.startsWith('#') && href!=='#dashboard' || anchor.dataset.bsToggle) return;
        if(href.startsWith('blob:') || href.startsWith('/template/') || href.includes('/template/')) return;
        if(/export/i.test(href)) {event.preventDefault();event.stopImmediatePropagation();host.exportCsv();return;}
        const file=host.file(href);
        if(file) {event.preventDefault();event.stopImmediatePropagation();const url=URL.createObjectURL(file.blob);window.open(url,'_blank','noopener');return;}
        event.preventDefault();event.stopImmediatePropagation();
        try{host.navigate(href);}catch(error){notify(error.message);}
    },true);
    document.addEventListener('change',event=>{
        if(event.target.dataset.trialContext) {event.stopImmediatePropagation();host.context({[event.target.dataset.trialContext]:event.target.value}).catch(e=>notify(e.message));}
        if(event.target.id==='lineSwitcher') {event.stopImmediatePropagation();host.navigate(event.target.value);}
    },true);
    document.addEventListener('DOMContentLoaded',()=>{
        const notch=document.getElementById('trialNotch'), toggle=document.getElementById('trialNotchToggle'), panel=document.getElementById('trialNotchPanel');
        function setNotchOpen(open) {
            host.notchOpen=open;
            notch.classList.toggle('is-open',open);
            toggle.setAttribute('aria-expanded',String(open));
            panel.inert=!open;
            panel.setAttribute('aria-hidden',String(!open));
        }
        setNotchOpen(host.notchOpen===true);
        document.addEventListener('henkaten:notchvisibilitychange',event=>{
            if(!event.detail.visible) setNotchOpen(false);
            const notification=document.querySelector('[data-header-notification-toggle]');
            if(notification) bootstrap.Dropdown.getInstance(notification)?.hide();
        });
        toggle.addEventListener('click',()=>setNotchOpen(!host.notchOpen));
        document.addEventListener('click',event=>{if(host.notchOpen && !notch.contains(event.target)) setNotchOpen(false);});
        document.addEventListener('keydown',event=>{
            if(event.key==='Escape' && host.notchOpen) {setNotchOpen(false);toggle.focus();}
        });
        const option=(value,label,selected)=>{const o=document.createElement('option');o.value=value;o.textContent=label;o.selected=selected;return o;};
        const context=document.getElementById('trialContext');
        for(const [key,label,items,value] of [
            ['originId','Origin',state.origins.filter(o=>o.active),state.originId],
            ['shiftId','Shift',state.shifts,state.shiftId],
            ['role','Coba sebagai',['JP','LDR','SPV','MGR','ADMIN'].map(r=>({id:r,name:r==='ADMIN'?'Admin':r})),state.role],
        ]) {
            const wrapper=document.createElement('div'), caption=document.createElement('label'), select=document.createElement('select');
            caption.textContent=label;caption.htmlFor='trial-'+key;select.id=caption.htmlFor;select.className='form-select form-select-sm';select.dataset.trialContext=key;
            for(const item of items) select.append(option(item.id,item.name,item.id===value));
            wrapper.append(caption,select);context.append(wrapper);
        }
        document.getElementById('trialReset').onclick=()=>{setNotchOpen(false);confirmAction('Reset trial','Semua percobaan dan lampiran di browser ini akan diganti dengan data contoh awal.',()=>host.reset(),'Reset trial');};
        document.querySelectorAll('[data-file],a[data-attachment],a[download]').forEach(element=>{
            const file=host.file(element.dataset.file||element.href);if(!file) return;
            const url=URL.createObjectURL(file.blob);
            if(element.hasAttribute('data-file')) {element.dataset.file=url;element.dataset.trialFileName=file.name;}
            else {element.href=url;if(element.hasAttribute('data-attachment')) element.dataset.attachment=file.name;else element.download=file.name;}
        });
        document.addEventListener('click',event=>{
            const button=event.target.closest('.lihat-berkas[data-trial-file-name]');if(!button) return;
            document.querySelector('[data-viewer-nama]').textContent=button.dataset.trialFileName;
            document.querySelector('[data-viewer-unduh]').download=button.dataset.trialFileName;
        });
        for(const employee of state.employees.filter(e=>e.photo?.blob)) {
            const targets=[...document.querySelectorAll('tr,.person')].filter(node=>node.textContent.includes(employee.npk));
            if(route.id===employee.id) targets.push(...document.querySelectorAll('.card'));
            for(const node of targets) {
                const avatar=node.querySelector('.av');if(!avatar) continue;
                const image=document.createElement('img');image.src=URL.createObjectURL(employee.photo.blob);image.alt=employee.name;
                image.style.cssText=avatar.style.cssText;image.className=avatar.className;image.style.objectFit='cover';avatar.replaceWith(image);
            }
        }
        const line=state.lines.find(l=>l.id===route.id);
        if(route.page==='line' && line?.photo?.blob) {
            const image=document.querySelector('.line-map-img');if(image) image.src=URL.createObjectURL(line.photo.blob);
            document.querySelector('.line-map-iso')?.setAttribute('hidden','');
            document.querySelector('.line-map')?.removeAttribute('hidden');
            document.querySelectorAll('[data-map-view]').forEach(button=>{button.classList.toggle('is-on',button.dataset.mapView==='2d');if(button.dataset.mapView==='iso') button.disabled=true;});
        }
        if(route.page==='dashboard') {
            document.querySelectorAll('.topcard-shift-person').forEach((button,index)=>button.addEventListener('click',()=>{const select=document.querySelector(button.dataset.bsTarget+' select');if(select){select.value=Object.values(state.briefing[state.originId]||{})[index]||'';jQuery(select).trigger('change.select2');}}));
        }
        const feedback=sessionStorage.getItem('trial-feedback');if(feedback){sessionStorage.removeItem('trial-feedback');setTimeout(()=>notify(feedback,'success'),100);}
        host.ready();
    });
})();
