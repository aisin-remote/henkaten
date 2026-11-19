(() => {
    const root=document.documentElement;
    const key='henkaten:notch-hidden:'+document.getElementById('notchVisibilityScript').dataset.userId;
    function readPreference(){
        try{return localStorage.getItem(key)==='1';}catch(error){return false;}
    }
    root.toggleAttribute('data-notch-hidden',readPreference());
    function sync(){
        const preferred=!root.hasAttribute('data-notch-hidden');
        document.querySelectorAll('[data-notch-visibility]').forEach(input=>input.checked=preferred);
        const visible=preferred&&!root.hasAttribute('data-app-fullscreen')&&!document.fullscreenElement;
        document.dispatchEvent(new CustomEvent('henkaten:notchvisibilitychange',{detail:{visible}}));
    }
    document.addEventListener('DOMContentLoaded',()=>{
        document.querySelectorAll('[data-notch-visibility]').forEach(input=>input.addEventListener('change',()=>{
            root.toggleAttribute('data-notch-hidden',!input.checked);
            try{localStorage.setItem(key,input.checked?'0':'1');}catch(error){}
            sync();
        }));
        sync();
    });
    window.addEventListener('storage',event=>{
        if(event.key===key||event.key===null){root.toggleAttribute('data-notch-hidden',readPreference());sync();}
    });
    document.addEventListener('henkaten:fullscreenchange',sync);
    document.addEventListener('fullscreenchange',sync);
})();
