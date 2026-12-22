const version=new URL(import.meta.url).searchParams.get('v') || '1';
const [{normalizeTrial,lineJudgement,incidentStage,today,trialTimeline},{openTrialStore},{readTrialSpreadsheet}]=await Promise.all([
    import('./trial-model.js?v='+version),import('./trial-storage.js?v='+version),import('./trial-import.js?v='+version),
]);

const frame = document.getElementById('trialScreen');
const loading = document.getElementById('trialLoading');
const errorBox = document.getElementById('trialError');
let store, state;
const pathPages = [
    ['/dashboard/report','report'], ['/employee/planning','planning'], ['/employee/active','active'],
    ['/skill/minimum','minimumSkills'], ['/henkatenManagement','management'], ['/safetyThemeHistory','themes'],
    ['/skillMatrix','skillMatrix'], ['/lineDashboard','lines'], ['/attendance/history','attendanceHistory'], ['/attendance','attendance'], ['/history','history'],
    ['/employee','employees'], ['/dashboard','dashboard'], ['/origins','origins'], ['/lines','masterLines'], ['/machines','machines'],
    ['/standard','standard'], ['/opl','opl'], ['/yell','yells'], ['/skill','skills'], ['/settings','settings'],
];
function route() {
    const [path, query=''] = (location.hash.slice(1) || 'dashboard').split('?');
    const [page,id] = path.split('/');
    return {page,id,query:Object.fromEntries(new URLSearchParams(query))};
}
function error(message) { loading.hidden=true; errorBox.hidden=false; errorBox.replaceChildren(); const text=document.createElement('p'); text.textContent=message; errorBox.append(text); const retry=document.createElement('button'); retry.textContent='Coba lagi'; retry.onclick=()=>render(); errorBox.append(retry); }
function pageUrl(url) {
    const u = new URL(url,location.origin);
    if (u.origin !== location.origin) throw new Error('Tautan ini di luar mode trial.');
    if (u.pathname==='/trial/render' || u.pathname==='/trial') return {...route(),query:Object.fromEntries(u.searchParams)};
    let match=u.pathname.match(/^\/line\/([^/]+)/); if(match) return {page:'line',id:decodeURIComponent(match[1]),query:Object.fromEntries(u.searchParams)};
    match=u.pathname.match(/^\/machines\/([^/]+)\/history$/); if(match) return {page:'machineHistory',id:decodeURIComponent(match[1]),query:Object.fromEntries(u.searchParams)};
    match=u.pathname.match(/^\/henkaten\/([^/]+)$/); if(match) return {page:'history',query:{incident:decodeURIComponent(match[1])}};
    match=u.pathname.match(/^\/employee\/([^/]+)\/(edit|detail)$/); if(match) return {page:match[2]==='edit'?'employeeEdit':'employeeDetail',id:decodeURIComponent(match[1]),query:{}};
    match=u.pathname.match(/^\/skill\/minimumRegist\/([^/]+)\/edit/); if(match) return {page:'minimumEdit',id:decodeURIComponent(match[1]),query:{}};
    const page=pathPages.find(([path])=>u.pathname===path || u.pathname.startsWith(path+'/'))?.[1];
    if(!page) throw new Error('Tautan ini tidak tersedia dalam mode trial.');
    return {page,query:Object.fromEntries(u.searchParams)};
}
function navigate(url) {
    if(url.startsWith('#') && /^(dashboard|lines|line|history|planning|report)(\/|$)/.test(url.slice(1))) { location.hash=url; return; }
    const target=pageUrl(url), query=new URLSearchParams(target.query).toString();
    const hash=target.page+(target.id?'/'+target.id:'')+(query?'?'+query:'');
    if(location.hash==='#'+hash) render(); else location.hash=hash;
}
function snapshot() {
    const clean=JSON.parse(JSON.stringify(normalizeTrial(state), (key,value)=>key==='blob'?undefined:value));
    clean.judgements=Object.fromEntries(state.lines.map(line=>[line.id,lineJudgement(state,line.id)]));
    return clean;
}
async function htmlFor(target) {
    const response=await fetch('/trial/render', {method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({...target,state:snapshot()})});
    const result=await response.json();
    if(!response.ok) throw new Error(result.message || 'Halaman trial belum dapat ditampilkan.');
    return result.html;
}
async function render(message='') {
    loading.hidden=false; errorBox.hidden=true;
    if(message) sessionStorage.setItem('trial-feedback',message);
    const form=document.createElement('form');form.method='POST';form.action='/trial/render';form.target='trialScreen';form.hidden=true;
    const values={...route(),state:JSON.stringify(snapshot()),query:JSON.stringify(route().query),_token:document.querySelector('meta[name="csrf-token"]').content};
    for(const [name,value] of Object.entries(values)) {if(value===undefined) continue;const input=document.createElement('input');input.name=name;input.value=value;form.append(input);}
    document.body.append(form);form.submit();form.remove();
}
frame.addEventListener('load',()=>{
    loading.hidden=true;
    if(frame.contentWindow.location.pathname==='/trial/render' && !frame.contentDocument.getElementById('app')) error('Halaman trial belum dapat ditampilkan. Data percobaan tetap tersimpan di browser.');
});
const save=async(action,payload)=>{state=await store.change(action,payload);};
const fields=data=>typeof data?.get==='function' && typeof data?.[Symbol.iterator]==='function' ? data : new URLSearchParams(typeof data==='string'?data:Object.entries(data||{}).flatMap(([k,v])=>Array.isArray(v)?v.map(x=>[k,x]):[[k,v]]));
const read=(data,...keys)=>keys.map(k=>data.get(k)).find(value=>value!==null && value!=='') || '';
const rows=data=>{
    const grouped={};
    for(const [key,value] of data) { const m=key.match(/^repeater-group\[(\d+)\]\[(.+)\]$/); if(m) (grouped[m[1]]??={})[m[2]]=value; }
    return Object.keys(grouped).length?Object.values(grouped):[Object.fromEntries(data)];
};
const existingPlan=data=>state.planning.find(p=>p.lineId===read(data,'line') && p.shiftId===read(data,'shift') && (!read(data,'active_from') || p.from===read(data,'active_from')));
function uploads(data) {
    return [...data].filter(([,file])=>typeof file?.arrayBuffer==='function' && file.size).map(([,file])=>{
        if(file.size>5*1024*1024) throw new Error('Lampiran maksimal 5 MB.');
        return {name:file.name,type:file.type,blob:file};
    });
}
async function skillId(name,level=1) {
    let skill=state.skills.find(s=>s.originId===state.originId && s.name===name && s.level===Number(level));
    if(!skill) { await save('master.save',{collection:'skills',row:{originId:state.originId,name,level:Number(level)}}); skill=state.skills.at(-1); }
    return skill.id;
}
async function mutate(url,data) {
    const u=new URL(url,location.origin), path=decodeURIComponent(u.pathname); data=fields(data);
    const row=Object.fromEntries(data), id=path.split('/').filter(Boolean).at(-1);
    if(path.includes('storeHenkaten')) {
        const type=read(data,'type');
        if(type!=='man' && !read(data,'planned','unplanned')) throw new Error('Pilih periode Planned atau Unplanned dan rentang tanggal.');
        const categories=data.getAll('category[]').length?data.getAll('category[]'):data.getAll('category');
        const managementIds=data.getAll('henkatenManagement[]').length?data.getAll('henkatenManagement[]'):data.getAll('henkatenManagement');
        const payload={lineId:read(data,'line'),type,machineId:read(data,'machine_id'),status:read(data,'status'),categories,abnormality:read(data,'abnormality'),period:read(data,'period_type','planned')==='planned'||read(data,'planned')?'Planned':'Unplanned',approvalLevel:'Manager',managementIds,attachments:uploads([...data].filter(([key])=>key==='photo'))};
        if(type==='man') {
            payload.manPeriod={startsAt:read(data,'starts_at'),expectedEndAt:read(data,'expected_end_at'),endedAt:null};
            const before=data.getAll('before[]');
            payload.replacements=data.getAll('after[]').map((afterId,i)=>({beforeId:before[i],afterId,kind:'operator'})).filter(pair=>pair.afterId);
            if(read(data,'picAfter')) payload.replacements.push({beforeId:read(data,'picBefore'),afterId:read(data,'picAfter'),kind:'jp'});
            payload.sourceContent=Object.fromEntries([...data].filter(([key])=>key.startsWith('source_content[')).map(([key,value])=>[key.slice(15,-1),value]));
            payload.troubleshoot={description:read(data,'troubleshoot'),resultCheck:read(data,'resultCheck'),inspectionReport:read(data,'inspection'),part:read(data,'part'),before:read(data,'beforeTreatment'),after:read(data,'afterTreatment'),safetyPic:read(data,'picSafety'),qualityPic:read(data,'picQuality'),doneBy:read(data,'doneBy'),attachments:uploads([...data].filter(([key])=>key==='treatment_photo'))};
        }
        await save('incident.create',payload);
    } else if(/^\/dashboard\/man\/[^/]+\/end$/.test(path)) {
        await save('incident.man.end',{id:path.split('/')[3]});
    } else if(/^\/dashboard\/man\/[^/]+\/extend$/.test(path)) {
        await save('incident.man.extend',{id:path.split('/')[3],expectedEndAt:read(data,'expected_end_at')});
    } else if(path.includes('troubleshootHenkaten')) {
        await save('incident.troubleshoot',{id:read(data,'henkaten_id','id'),description:read(data,'troubleshoot'),resultCheck:read(data,'result_check','resultCheck'),inspectionReport:read(data,'inspection_report','inspection'),part:read(data,'part'),before:read(data,'before_treatment','beforeTreatment'),after:read(data,'after_treatment','afterTreatment'),safetyPic:read(data,'pic_safety','picSafety'),qualityPic:read(data,'pic_quality','picQuality'),doneBy:read(data,'done_by','doneBy'),attachments:uploads(data)});
    } else if(path.includes('troubleshootApproval')) await save('incident.approve',{id:read(data,'henkaten_id')});
    else if(path==='/dashboard/destroy') await save('incident.delete',{id:read(data,'id')||u.searchParams.get('id')});
    else if(path.includes('/attendance/store')) await save('attendance',{npk:read(data,'npk'),present:true});
    else if(path.includes('/attendance/rollback')) {
        const attendance=state.attendance.find(a=>a.id===read(data,'id'));
        if(!attendance) throw new Error('Kehadiran tidak ditemukan.');
        const status=read(data,'status').toLowerCase();
        await save('attendance',{employeeId:attendance.employeeId,planId:attendance.planId,present:status!=='pulang',reset:status==='belum hadir'});
    } else if(path.includes('updateStatus')) { const line=state.lines.find(l=>l.id===id); await save('line.off',{id,off:!line.off}); }
    else if(/\/dashboard\/select(FirstPic|SecondPic|Supervisor)/i.test(path)) {
        const selected=path.match(/select(FirstPic|SecondPic|Supervisor)/i)[1].toLowerCase();
        await save('briefing',{...state.briefing[state.originId],[{firstpic:'leader1',secondpic:'leader2',supervisor:'supervisor'}[selected]]:id});
        const label={firstpic:'Leader 1',secondpic:'Leader 2',supervisor:'Supervisor'}[selected];
        return {status:'success',success:true,message:label+' berhasil diperbarui!'};
    } else if(path==='/origins') await save('master.save',{collection:'origins',row:{name:row.name}});
    else if(path==='/machines' || /^\/machines\/[^/]+$/.test(path)) await save('master.save',{collection:'machines',row:{id:path==='/machines'?undefined:id,originId:state.originId,code:row.code,name:row.name,lineId:row.line_id,position:row.position,active:row.is_active==='1',mapObjectId:read(data,'map_object_id')===''?null:Number(read(data,'map_object_id')),mapKey:row.map_key||null}});
    else if(/^\/origins\/[^/]+\/whatsapp$/.test(path)) await save('origin.whatsapp',{id:path.split('/')[2],groupId:read(data,'whatsapp_group_id')});
    else if(path.startsWith('/origins/')) await save('origin.status',{id:path.split('/')[2],active:read(data,'is_active')==='1'});
    else if(path==='/employee/planning/move') {
        await save('planning.move',row);
    } else if(path.includes('/employee/planning/store')) {
        const line=state.lines.find(l=>l.id===read(data,'line'));
        const positions=data.getAll('pos_id[]').length?data.getAll('pos_id[]'):data.getAll('pos[]');
        const employees=data.getAll('employee_id[]');
        const assignments=positions.map((pos,i)=>({posId:line.positions.find(p=>p.id===pos || p.label===pos)?.id,employeeId:employees[i]}));
        const from=read(data,'active_from'), end=new Date(from+'T12:00:00'); end.setDate(end.getDate()+(7-end.getDay())%7);
        await save('planning.save',{lineId:line.id,shiftId:read(data,'shift'),from,to:today(end),jpId:read(data,'pic_name[]','pic_name'),mhId:read(data,'mh_name'),assignments});
    } else if(path.includes('/planning/roles')) {
        const plan=state.planning.find(p=>p.lineId===read(data,'line') && p.shiftId===read(data,'shift') && p.from===read(data,'active_from') && p.to===read(data,'expired_at'));
        if(!plan) throw new Error('Planning tidak ditemukan.');
        const jp=read(data,'jp_id'), mh=read(data,'mh_id');
        const payload={id:plan.id,jpId:jp==='__keep'?plan.jpId:jp,mhId:mh==='__keep'?plan.mhId:mh};
        if(data.has('pos_id[]')) {
            const employees=data.getAll('employee_id[]');
            payload.assignments=data.getAll('pos_id[]').map((posId,i)=>({posId,employeeId:employees[i]}));
        }
        await save('planning.roles',payload);
    } else if(path.includes('/planning/employees')) {
        const plan=existingPlan(data); if(!plan) throw new Error('Planning tidak ditemukan.');
        await save('planning.save',{...plan,assignments:data.getAll('pos_id[]').map((pos,i)=>({posId:pos,employeeId:data.getAll('employee_id[]')[i]}))});
    } else if(path.includes('/planning/destroy')) {
        const lineId=read(data,'line')||u.searchParams.get('line'), shiftId=read(data,'shift')||u.searchParams.get('shift');
        const dates=data.getAll('active_from[]');
        const from=read(data,'active_from')||u.searchParams.get('active_from'); if(from) dates.push(from);
        if(!dates.length) throw new Error('Periode planning tidak ditemukan.');
        const plans=state.planning.filter(p=>p.lineId===lineId && (!shiftId || p.shiftId===shiftId) && dates.includes(p.from));
        await save('batch',{actions:plans.map(plan=>({action:'planning.delete',payload:{id:plan.id}}))});
    } else if(path.includes('/employee/store') || /\/employee\/[^/]+\/update/.test(path)) {
        const skillNames=data.getAll('skill_name[]'), levels=data.getAll('level[]'), skillIds=[];
        for(let i=0;i<skillNames.length;i++) if(skillNames[i] && skillNames[i]!=='0') skillIds.push(await skillId(skillNames[i],levels[i]||1));
        const previous=state.employees.find(e=>e.id===path.split('/')[2]);
        await save('master.save',{collection:'employees',row:{...previous,originId:state.originId,name:read(data,'name'),npk:read(data,'npk'),role:read(data,'role')==='Leader'?'LDR':read(data,'role'),skillIds,photo:uploads(data)[0]||previous?.photo}});
    } else if(path.startsWith('/employee/status/')) await save('master.status',{collection:'employees',id,active:read(data,'is_active')==='1'});
    else if(path.includes('/employee/destroy')) await save('master.delete',{collection:'employees',id});
    else if(path.includes('/skill/minimumRegist')) {
        const line=state.lines.find(l=>l.id===read(data,'line[]','line'));
        const pos=line.positions.find(p=>p.label===read(data,'pos[]','pos') || p.id===read(data,'pos[]','pos'));
        await save('master.save',{collection:'minimumSkills',row:{id:path.split('/').length>3?id:undefined,lineId:line.id,posId:pos?.id,skillId:await skillId(read(data,'skill[]','skill'),read(data,'level[]','level')||1)}});
    } else if(path.startsWith('/skill/minimum/')) await save('master.delete',{collection:'minimumSkills',id});
    else if(path.includes('/skill/regist')) for(const item of rows(data)) for(let level=1;level<=4;level++) await skillId(item.name,level);
    else if(path.startsWith('/skill/') && read(data,'_method')==='DELETE') {
        const actions=state.skills.filter(s=>s.name===id && s.originId===read(data,'origin'))
            .map(item=>({action:'master.delete',payload:{collection:'skills',id:item.id}}));
        await save('batch',{actions});
    }
    else if(path.includes('/skill/edit/')) {
        const parts=path.split('/'); for(const item of state.skills.filter(s=>s.name===parts[3])) await save('master.save',{collection:'skills',row:{...item,name:parts[4]}});
    } else if(path==='/yellStore' || path.startsWith('/yell/')) {
        if(path!=='/yellStore' && !read(data,'day')) await save('master.delete',{collection:'yells',id});
        else await save('master.save',{collection:'yells',row:{id:state.yells.some(y=>y.id===id)?id:undefined,day:read(data,'day'),first:read(data,'item_no_1'),second:read(data,'item_no_2'),third:read(data,'item_no_3')}});
    } else if(path==='/henkatenImport') {
        const file=uploads(data)[0]; if(!file) throw new Error('Pilih file import.');
        const content=await readTrialSpreadsheet(file.blob), headers=(content.shift()||[]).map(value=>String(value).toLowerCase().trim().replace(/\s+/g,'_'));
        const actions=content.filter(row=>row.some(Boolean)).map(row=>{
            const item=Object.fromEntries(headers.map((key,i)=>[key,String(row[i]??'').trim()]));
            return {action:'master.save',payload:{collection:'management',row:{originId:state.originId,tableNo:item.table_no,name:item.henkaten_item,type:item.type?.toLowerCase()}}};
        });
        if(!['table_no','henkaten_item','type'].every(key=>headers.includes(key))) throw new Error('Gunakan kolom table_no, type, henkaten_item seperti template.');
        const unique=[...new Map(actions.map(action=>[JSON.stringify(action.payload.row),action])).values()];
        await save('batch',{actions:unique.filter(action=>!state.management.some(item=>!item.archived && item.originId===state.originId && item.tableNo===action.payload.row.tableNo && item.type===action.payload.row.type && item.name===action.payload.row.name))});
    } else if(path.includes('/henkatenManagement/store')) {
        for(const item of rows(data)) await save('master.save',{collection:'management',row:{originId:state.originId,name:item.henkaten_item,tableNo:item.table_no,type:item['4M']}});
    } else if(path.includes('/henkatenManagement/remove')) {
        const actions=state.management.filter(m=>!m.archived && m.originId===state.originId)
            .map(item=>({action:'master.delete',payload:{collection:'management',id:item.id}}));
        await save('batch',{actions});
    } else if(path.includes('/henkatenManagement/edit/')) {
        const parts=path.split('/'); const old=state.management.find(m=>!m.archived && m.originId===state.originId && m.tableNo===parts[4] && m.type===parts[5] && m.name===parts[6]);
        if(!old) throw new Error('Item tidak ditemukan.');
        await save('master.save',{collection:'management',row:{...old,tableNo:parts[7],type:parts[8],name:parts[9]}});
        return {status:'success',table:parts[7],type:parts[8],item:parts[9],message:'Perubahan trial tersimpan.'};
    } else if(path.startsWith('/settings')) await save('settings',{...state.settings,showUnscanned:data.getAll('show_unscanned_employees_on_map').at(-1)==='1'});
    else if(/^\/(standard|opl|skillMatrix)\//.test(path)) {
        const kind=path.split('/')[1]; for(const file of uploads(data)) await save('master.save',{collection:'documents',row:{originId:state.originId,name:file.name,kind,file}});
    } else if(path.startsWith('/lines')) {
        if(path.startsWith('/lines/status/')) await save('master.status',{collection:'lines',id,active:read(data,'is_active')==='1'});
        else if(read(data,'_method')==='DELETE') await save('master.delete',{collection:'lines',id});
        else {
            const existing=state.lines.find(l=>l.id===id), positions=[...data.keys()].filter(k=>/^positions\[\d+\]\[pos\]$/.test(k));
            const mappedPositions=positions.map(key=>{const prefix=key.replace(/\[pos\]$/,'');return {id:data.get(prefix+'[id]') || null,label:data.get(key),size:Number(data.get(prefix+'[size]')),top:Number(data.get(prefix+'[top]')),left:Number(data.get(prefix+'[left]'))};});
            await save('master.save',{collection:'lines',row:{...existing,originId:read(data,'origin_id')||state.originId,name:read(data,'name'),positionCount:positions.length||1,positions:mappedPositions,photo:uploads(data)[0]||existing?.photo}});
        }
    } else throw new Error('Aksi lokal belum dikenali: '+path);
    return {status:'success',success:true,message:'Data trial berhasil disimpan di browser.'};
}
async function request(url,options={}) {
    const u=new URL(url,location.origin), data=fields(options.body||options.data||Object.fromEntries(u.searchParams));
    if(u.pathname==='/getSkill') return {x:state.skills.map(s=>s.name),y:state.skills.map(s=>s.level)};
    if(u.pathname.includes('getSkillEmp')) { const employee=state.employees.find(e=>e.id===read(data,'id')); const skills=state.skills.filter(s=>employee?.skillIds.includes(s.id)); return {status:'success',x:skills.map(s=>s.name),y:skills.map(s=>s.level)}; }
    if(u.pathname.includes('getSkillPos')) return state.minimumSkills;
    if(u.pathname.includes('/getPic') || u.pathname.includes('/line/employees')) return state.employees.filter(e=>e.originId===state.originId).map(e=>({...e,employee_id:e.id}));
    if(u.pathname.includes('/dashboard/live')) return {version:'trial',html:''};
    if(u.pathname.startsWith('/line/')) return htmlFor(pageUrl(u.href));
    const result=await mutate(u.href,data);
    setTimeout(()=>render(result.message),20);
    return result;
}
function exportCsv() {
    const records=state.incidents.filter(h=>state.lines.some(l=>l.id===h.lineId && l.originId===state.originId));
    const values=[['Tanggal','Line','4M','Abnormality','Category','Table No','Status','Nomor Kasus','Kode Mesin','Nama Mesin'],...records.map(h=>[
        h.date,state.lines.find(l=>l.id===h.lineId)?.name,h.type,h.abnormality,h.categories?.join(', ')||h.category,
        (h.tables||state.management.filter(row=>(h.managementIds||[h.managementId]).includes(row.id)))
            .map(row=>row.table_no??row.tableNo).filter(Boolean).join(', '),incidentStage(h).label,h.caseNumber,h.machineCode,h.machineName,
    ])];
    const csv=values.map(r=>r.map(v=>'"'+String(v??'').replace(/^(?=[=+@\-\t\r])/,"'").replaceAll('"','""')+'"').join(',')).join('\r\n');
    const url=URL.createObjectURL(new Blob(['\uFEFF'+csv],{type:'text/csv;charset=utf-8'})); const a=document.createElement('a'); a.href=url;a.download='history-trial.csv';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
}
window.trialHost={
    timeline:lineId=>trialTimeline(state,lineId),
    get state(){ return structuredClone(state); }, route, navigate, request, render, exportCsv,
    ready(){ loading.hidden=true; },
    context:async keyValues=>{await save('context',keyValues); if(keyValues.originId) location.hash='dashboard'; await render();},
    submit:async(url,data)=>{ const result=await mutate(url,data); await render(result.message); },
    reset:async()=>{state=await store.reset();for(const key of Object.keys(localStorage)) if(key.startsWith('hk-draft:'+document.body.dataset.trialAccount+':')) localStorage.removeItem(key);location.hash='dashboard';await render('Data contoh berhasil diisi ulang.');},
    file(key){
        const match=state.documents.find(d=>key.includes(d.id)); if(match) return match.file;
        for(const item of state.incidents) { if(key.includes(item.id)) return (key.includes('-ts-')?item.troubleshoot?.attachments:item.attachments)?.[0]; }
        return null;
    },
};
window.addEventListener('hashchange',()=>render());
try {store=await openTrialStore(document.body.dataset.trialAccount);state=await store.read();await render();store.subscribe(async()=>{state=await store.read();await render();});}
catch(e){error(e.message);}
