import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../../public/js/trial-model.js', import.meta.url), 'utf8');
const { seedTrial, reduceTrial, normalizeTrial, incidentStage, lineJudgement, reportMetrics, trialTimeline } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

const now = new Date('2026-11-19T08:00:00+07:00');
const act = (state, action, payload) => reduceTrial(state, action, payload, now);

test('timeline uses only local trial cases for the requested line', () => {
    const at = new Date(2026,10,19,10,45);
    const state = seedTrial(at);
    const snapshot = trialTimeline(state,'line-1',at);
    assert.deepEqual(snapshot.segments.map(s=>s.status),['running','stop']);
    assert.equal(snapshot.segments[1].to-snapshot.segments[1].from,7200);
    assert.deepEqual(snapshot.segments[1].ids,['issue-1']);
    assert.deepEqual(Object.keys(snapshot.cases),['issue-1']);
});

test('case numbers are stable, use Jakarta recording date, and do not reuse a deleted number', () => {
    assert.throws(() => normalizeTrial(null), /Data trial/);
    const original = seedTrial(now);
    const payload = {...original.incidents[0], categories:['Other'], managementIds:['management-1']};
    let state = act(original, 'incident.create', payload);
    const number = state.incidents.at(-1).caseNumber;
    assert.equal(number, 'HK-20261119-004');
    state = act(state, 'context', {role:'MGR'});
    state = act(state, 'incident.delete', {id:state.incidents.at(-1).id});
    state = act(state, 'incident.create', payload);
    assert.equal(state.incidents.at(-1).caseNumber, 'HK-20261119-005');
    const later = reduceTrial(state, 'incident.create', payload, new Date('2026-11-19T17:05:00Z'));
    assert.equal(later.incidents.at(-1).caseNumber, 'HK-20261120-001');
    assert.equal(later.incidents[0].caseNumber, original.incidents[0].caseNumber);
    const legacy = structuredClone(original);
    delete legacy.machines; delete legacy.caseSequences;
    for (const item of legacy.incidents) delete item.caseNumber;
    const upgraded = normalizeTrial(legacy);
    assert.deepEqual(upgraded.machines, []);
    assert.equal(upgraded.incidents[0].caseNumber, 'HK-20261119-001');
    assert.deepEqual(normalizeTrial(upgraded), upgraded);
    assert.equal(legacy.incidents[0].caseNumber, undefined);
});

test('machine choice is optional and rejects inactive or wrong-line machines without changing saved state', () => {
    const state = seedTrial(now);
    const payload = {...state.incidents[0], categories:['Other'], managementIds:['management-1'], machineId:''};
    assert.equal(act(state, 'incident.create', payload).incidents.at(-1).machineId, null);
    assert.equal(act(state, 'incident.create', {...payload,machineId:'machine-1'}).incidents.at(-1).machineName, 'Mesin perakitan contoh');
    assert.throws(() => act(state,'incident.create',{...payload,machineId:'machine-1',lineId:'line-2'}), /Mesin aktif/);
    assert.throws(() => act(state,'incident.create',{...payload,machineId:'machine-1',type:'man'}), /MACHINE/);
    const inactive = structuredClone(state); inactive.machines[0].active = false;
    assert.throws(() => act(inactive,'incident.create',{...payload,machineId:'machine-1'}), /Mesin aktif/);
    assert.equal(state.incidents.length, 3);
});

test('machine management preserves incident snapshots when assets move or change names', () => {
    let state = seedTrial(now);
    const old = structuredClone(state.incidents[0]);
    const machine = {...state.machines[0],code:' asset-2 ',name:'New name',lineId:'line-2',active:false};
    assert.throws(() => act(state,'master.save',{collection:'machines',row:machine}), /LDR/);
    state = act(state,'context',{role:'LDR'});
    state = act(state,'master.save',{collection:'machines',row:machine});
    assert.equal(state.machines[0].code,'ASSET-2');
    assert.equal(state.machines[0].lineId,'line-2');
    assert.equal(state.machines[0].active,false);
    assert.equal(state.machines[0].mapKey,null);
    assert.deepEqual(state.incidents[0],old);
    assert.throws(() => act(state,'master.save',{collection:'machines',row:{...machine,id:undefined}}), /sudah digunakan/);
    assert.throws(() => act(state,'master.save',{collection:'machines',row:{...machine,lineId:'unknown'}}), /origin yang sama/);
    state = act(state,'context',{role:'MGR'});
    assert.throws(() => act(state,'master.delete',{collection:'machines',id:'machine-1'}), /nonaktif/);
});

test('trial map associations are optional and an object cannot be assigned twice', () => {
    let state = act(seedTrial(now),'context',{role:'LDR'});
    const row = {...state.machines[0],id:undefined,code:'MESIN-002'};
    assert.throws(() => act(state,'master.save',{collection:'machines',row}), /sudah dikaitkan/);
    state = act(state,'master.save',{collection:'machines',row:{...row,mapObjectId:null,mapKey:null}});
    assert.equal(state.machines.at(-1).mapKey,null);
    assert.equal(state.machines[0].mapObjectId,0);
    const {mapObjectId,mapKey,...metadata} = state.machines[0];
    const edited = act(state,'master.save',{collection:'machines',row:{...metadata,name:'Updated metadata only'}});
    assert.equal(edited.machines.find(item => item.id === metadata.id).mapKey,mapKey);
    assert.throws(() => act(state,'master.save',{collection:'machines',row:{...state.machines[0],mapObjectId:-1}}), /Pilih ulang/);
});

test('seed is synthetic, complete, and deterministic for a given date', () => {
    assert.deepEqual(seedTrial(now), seedTrial(now));
    const state = seedTrial(now);
    assert.equal(state.origins.length, 2);
    assert.equal(state.incidents.length, 3);
    assert.equal(incidentStage(state.incidents[0]).label, 'Menunggu troubleshoot');
    assert.equal(incidentStage(state.incidents[1]).label, 'Menunggu approval Leader');
    assert.equal(incidentStage(state.incidents[2]).done, true);
});

test('troubleshoot and approvals require the proper role and order, without mutating the saved state', () => {
    const original = seedTrial(now);
    assert.throws(() => act(original, 'incident.approve', { id:'issue-1' }), /troubleshoot/);
    let state = act(original, 'incident.troubleshoot', { id:'issue-1', description:'Ganti sensor', doneBy:'JP Trial', resultCheck:'ok' });
    assert.equal(original.incidents[0].troubleshoot, null);
    assert.throws(() => act(state, 'incident.approve', { id:'issue-1' }), /LDR/);
    for (const role of ['LDR','SPV','MGR']) {
        state = act(state, 'context', { role });
        state = act(state, 'incident.approve', { id:'issue-1' });
    }
    assert.equal(incidentStage(state.incidents[0]).done, true);
    assert.equal(lineJudgement(state, 'line-1', now).status, 'stop');
    assert.equal(lineJudgement(state, 'line-1', new Date('2026-11-19T15:00:00+07:00')).status, 'running');
    assert.throws(() => act(state, 'incident.approve', { id:'issue-1' }), /lengkap/);
});

test('planning rejects duplicate positions, employees and overlapping occupancy', () => {
    const state = act(seedTrial(now), 'context', {role:'LDR'});
    const plan = { lineId:'line-1', shiftId:'shift-1', from:'2026-11-19', to:'2026-11-20', assignments:[{posId:'pos-1-1',employeeId:'emp-3'}] };
    assert.throws(() => act(state, 'planning.save', plan), /terjadwal/);
    const future = {...plan,from:'2026-12-01',to:'2026-12-05'};
    assert.throws(() => act(state, 'planning.save', {...future,assignments:[...future.assignments,{posId:'pos-1-1',employeeId:'emp-4'}]}), /ganda|satu operator/);
    assert.throws(() => act(state, 'planning.save', {...future,assignments:[...future.assignments,{posId:'pos-1-2',employeeId:'emp-3'}]}), /ganda/);
    const saved = act(state, 'planning.save', future);
    assert.equal(saved.planning.length, 2);
});

test('attendance scan finds current planning and repeated scans do not duplicate rows', () => {
    const initial = seedTrial(now);
    let state = act(initial, 'attendance', {npk:'900002',present:true});
    state = act(state, 'attendance', {npk:'900002',present:true});
    assert.equal(state.attendance.filter(row=>row.employeeId==='emp-2').length, 1);
    assert.throws(() => act(state, 'attendance', {npk:'123456'}), /tidak dijadwalkan/);
    state = act(state, 'attendance', {npk:'900005',present:true});
    assert.equal(state.attendance.filter(row=>row.employeeId==='emp-5').length, 1);
    state = act(state, 'attendance', {npk:'900002',present:false});
    assert.ok(state.attendance.find(row=>row.employeeId==='emp-2').timeOut);
    state = act(state, 'attendance', {npk:'900002',reset:true});
    assert.equal(state.attendance.filter(row=>row.employeeId==='emp-2').length, 0);
    state = act(state, 'attendance', {npk:'900002',present:true});
    assert.equal(state.attendance.filter(row=>row.employeeId==='emp-2').length, 1);
});

test('planning allows optional operators, JP and MH without creating empty assignments', () => {
    const state = act(seedTrial(now), 'context', {role:'SPV'});
    const base = {...state.planning[0],id:undefined,from:'2026-12-01',to:'2026-12-05'};
    for (const staffing of [
        {assignments:base.assignments.slice(0,1),jpId:'',mhId:''},
        {assignments:[],jpId:'emp-5',mhId:''},
        {assignments:[],jpId:'',mhId:'emp-6'},
    ]) {
        const saved = act(state, 'planning.save', {...base,...staffing});
        assert.equal(saved.planning.length,state.planning.length+1);
        assert.deepEqual(saved.planning.at(-1).assignments,staffing.assignments);
    }
    const empty = act(state, 'planning.save', {...base,assignments:[{posId:'pos-1-1',employeeId:''}],jpId:'',mhId:''});
    assert.deepEqual(empty.planning,state.planning);
    assert.throws(() => act(state,'planning.save',{...base,assignments:[],jpId:'unknown',mhId:''}), /tidak ditemukan/);
});

test('trial blocks adding JP and MH into occupied planning slots independently', () => {
    const initial = act(seedTrial(now), 'context', {role:'SPV'});
    const slot = {lineId:'line-1',shiftId:'shift-1',from:'2026-12-01',to:'2026-12-05',assignments:[]};
    const jp = act(initial, 'planning.save', {...slot,jpId:'emp-5'});
    assert.throws(() => act(jp, 'planning.save', {...slot,jpId:'emp-5'}), /JP sudah terisi/);
    const withMh = act(jp, 'planning.save', {...slot,mhId:'emp-6'});
    assert.throws(() => act(withMh, 'planning.save', {...slot,mhId:'emp-6',from:'2026-12-04'}), /MH sudah terisi/);
    assert.equal(act(withMh, 'planning.save', {...slot,jpId:'emp-5',from:'2026-12-06',to:'2026-12-07'}).planning.length, withMh.planning.length + 1);
});

test('trial moves only the selected period and keeps its position number and roles', () => {
    const initial = act(seedTrial(now), 'context', {role:'SPV'});
    const week = {lineId:'line-1',shiftId:'shift-1',from:'2026-12-14',to:'2026-12-20'};
    const first = act(initial, 'planning.save', {...week,assignments:[{posId:'pos-1-1',employeeId:'emp-3'}]});
    const state = act(first, 'planning.save', {...week,from:'2026-12-17',jpId:'emp-5',mhId:'emp-6',assignments:[{posId:'pos-1-2',employeeId:'emp-4'}]});
    const request = {line:'line-1',shift:'shift-1',active_from:'2026-12-17',expired_at:'2026-12-20',new_line:'line-2',new_shift:'shift-2'};
    const occupied = act(state, 'planning.save', {...week,lineId:'line-2',shiftId:'shift-2',jpId:'emp-7',assignments:[]});
    assert.throws(() => act(occupied, 'planning.move', request), /JP sudah terisi/);
    assert.throws(() => act(state, 'planning.move', {...request,active_from:''}), /Planning tidak ditemukan/);

    const moved = act(state, 'planning.move', request);
    assert.deepEqual(moved.planning.find(plan => plan.from === '2026-12-14'), first.planning.at(-1));
    assert.deepEqual(moved.planning.find(plan => plan.from === '2026-12-17'), {
        ...state.planning.at(-1), lineId:'line-2', shiftId:'shift-2', assignments:[{posId:'pos-2-2',employeeId:'emp-4'}],
    });
});

test('planning compares skill type and minimum level in trial as in normal accounts', () => {
    const original = act(seedTrial(now), 'context', {role:'LDR'});
    const plan = {...original.planning[0],id:undefined,from:'2026-12-01',to:'2026-12-05',assignments:[{posId:'pos-1-1',employeeId:'emp-1'}]};
    for (const level of [1, 2, 3, 4]) {
        const state = structuredClone(original);
        state.skills.push({...state.skills[0],id:'skill-actual',name:' pemeriksaan VISUAL ',level});
        state.employees[0].skillIds = ['skill-actual'];
        if (level >= 2) assert.equal(act(state,'planning.save',plan).planning.length,2);
        else assert.throws(() => act(state,'planning.save',plan),/minimum level 2/);
    }
    for (const change of [{name:'Different skill'}, {originId:'origin-2'}]) {
        const state = structuredClone(original);
        state.skills.push({...state.skills[0],id:'skill-actual',level:4,...change});
        state.employees[0].skillIds = ['skill-actual'];
        assert.throws(() => act(state,'planning.save',plan),/minimum level 2/);
    }
    const empty = structuredClone(original);
    empty.employees[0].skillIds = [];
    assert.throws(() => act(empty,'planning.save',plan),/minimum level 2/);
    empty.minimumSkills = [];
    assert.equal(act(empty,'planning.save',plan).planning.length,2);
});

test('editing JP and MH preserves operator assignments and protects JP attendance', () => {
    const state = act(seedTrial(now), 'context', {role:'SPV'});
    const changed = act(state, 'planning.roles', {id:'plan-1',jpId:'emp-7',mhId:'emp-3'});
    assert.deepEqual(changed.planning[0].assignments, state.planning[0].assignments);
    assert.equal(changed.planning[0].jpId, 'emp-7');
    assert.equal(changed.planning[0].mhId, 'emp-3');
    const attended = act(state, 'attendance', {npk:'900005',present:true});
    assert.throws(() => act(attended,'planning.roles',{id:'plan-1',jpId:'',mhId:'emp-3'}), /riwayat kehadiran/);
});

test('one trial team change saves roles and positions while retaining operator attendance', () => {
    const state = act(seedTrial(now), 'context', {role:'SPV'});
    const assignments = [state.planning[0].assignments[0], {posId:'pos-1-2',employeeId:'emp-3'}];
    const changed = act(state,'planning.roles',{id:'plan-1',jpId:'emp-7',mhId:'',assignments});

    assert.deepEqual(changed.planning[0].assignments, assignments);
    assert.equal(changed.planning[0].jpId, 'emp-7');
    assert.equal(changed.planning[0].mhId, '');
    assert.deepEqual(changed.attendance, state.attendance);
    assert.throws(() => act(state,'planning.roles',{id:'plan-1',jpId:'emp-7',mhId:'',assignments:assignments.slice(1)}), /riwayat kehadiran/);
});

test('master changes, origin status and reporting stay inside the supplied snapshot', () => {
    let state = seedTrial(now);
    assert.throws(() => act(state, 'master.save', {collection:'origins',row:{name:'BARU'}}), /Admin/);
    state = act(state, 'context', {role:'ADMIN'});
    const initialCount = state.origins.length;
    const saved = act(state, 'master.save', {collection:'origins',row:{name:'PLANT BARU'}});
    assert.equal(state.origins.length, initialCount);
    assert.equal(saved.origins.length, initialCount+1);
    const inactive = act(saved, 'origin.status', {id:'origin-1',active:false});
    assert.equal(inactive.originId, 'origin-2');
    assert.equal(inactive.incidents.length, 3);
    const metrics = reportMetrics(state.incidents);
    assert.equal(metrics.done, 1);
    assert.equal(metrics.pending, 2);
    assert.equal(metrics.total, 3);
});

test('origin WhatsApp configuration stays local and requires a master role', () => {
    const original = seedTrial(now);
    assert.throws(() => act(original, 'origin.whatsapp', {id:'origin-1',groupId:'120363000000000002'}), /Admin/);
    const admin = act(original, 'context', {role:'ADMIN'});
    const saved = act(admin, 'origin.whatsapp', {id:'origin-1',groupId:' 120363000000000002 '});
    assert.equal(saved.settings.whatsappGroups['origin-1'], '120363000000000002@g.us');
    assert.equal(admin.settings.whatsappGroups, undefined);
    assert.equal(act(saved, 'origin.whatsapp', {id:'origin-1',groupId:''}).settings.whatsappGroups['origin-1'], '');
    assert.throws(() => act(saved, 'origin.whatsapp', {id:'origin-1',groupId:'https://example.test'}), /ID grup/);
});

test('trial line and employee can be deactivated without dropping history', () => {
    const active = act(seedTrial(now), 'context', {role:'MGR'});
    const line = act(active, 'master.status', {collection:'lines',id:'line-1',active:false});
    const inactive = act(line, 'master.status', {collection:'employees',id:'emp-1',active:false});
    assert.equal(inactive.lines.find(row=>row.id==='line-1').active,false);
    assert.equal(inactive.employees.find(row=>row.id==='emp-1').active,false);
    assert.deepEqual(inactive.planning,active.planning);
    assert.deepEqual(inactive.attendance,active.attendance);
    assert.deepEqual(inactive.incidents,active.incidents);
    assert.throws(()=>act(inactive,'master.delete',{collection:'lines',id:'line-1'}),/data terkait/);
    assert.throws(()=>act(inactive,'master.delete',{collection:'employees',id:'emp-1'}),/data terkait/);
});

test('trial prevents moving an in-use line to another origin', () => {
    const state = act(seedTrial(now), 'context', {role:'MGR'});
    const line = state.lines.find(row=>row.id==='line-1');
    assert.throws(()=>act(state,'master.save',{collection:'lines',row:{...line,originId:'origin-2'}}),/Origin tidak bisa diubah/);
    const empty = act(state,'master.save',{collection:'lines',row:{originId:'origin-1',name:'Empty line',positionCount:1}});
    const created = empty.lines.at(-1);
    const moved = act(empty,'master.save',{collection:'lines',row:{...created,originId:'origin-2'}});
    assert.equal(moved.lines.find(row=>row.id===created.id).originId,'origin-2');
});

test('incidents accept multiple categories and tables, counting each category once per event', () => {
    let state = seedTrial(now);
    state.management.push({...state.management[0],id:'management-extra',tableNo:'HK-02',name:'Cek tool'});
    const payload = {lineId:'line-1',type:'machine',status:'henkaten',approvalLevel:'Manager',
        abnormality:'Sensor error',categories:['Cost Issue','Quality Issue'],managementIds:['management-1','management-extra']};
    const saved = act(state,'incident.create',payload);
    const incident = saved.incidents.at(-1);
    assert.deepEqual(incident.categories,payload.categories);
    assert.deepEqual(incident.tables.map(row=>row.table_no),[state.management[0].tableNo,'HK-02']);
    assert.equal(incident.category,'Cost Issue, Quality Issue');
    const metrics = reportMetrics(saved.incidents);
    assert.equal(metrics.total,state.incidents.length+1);
    assert.equal(metrics.categories.find(([label])=>label==='Cost Issue')[1],1);
    assert.equal(metrics.categories.find(([label])=>label==='Quality Issue')[1],1);
    assert.throws(()=>act(state,'incident.create',{...payload,categories:[]}),/kategori/);
    assert.throws(()=>act(state,'incident.create',{...payload,managementIds:['management-1','unknown']}),/tidak ditemukan/);
    assert.throws(()=>act(state,'incident.create',{...payload,categories:['Cost Issue','Cost Issue']}),/kategori/);
    const foreign = {...state.management[0],id:'foreign',originId:'origin-2'};
    state.management.push(foreign);
    assert.throws(()=>act(state,'incident.create',{...payload,managementIds:[foreign.id]}),/tidak ditemukan/);

    const archived = act(act(saved, 'context', {role:'MGR'}), 'master.delete', {collection:'management', id:'management-1'});
    assert.equal(archived.management.find(row=>row.id==='management-1').archived, true);
    assert.deepEqual(archived.incidents.at(-1).tables, incident.tables);
    assert.throws(()=>act(archived,'incident.create',payload),/tidak ditemukan/);
});

test('local import validates the entire batch before saving any rows', () => {
    const state = act(seedTrial(now), 'context', {role:'ADMIN'});
    const item = name => ({action:'master.save',payload:{collection:'management',row:{originId:'origin-1',tableNo:'HK-02',name,type:'machine'}}});
    const saved = act(state, 'batch', {actions:[item('Item A'),item('Item B')]});
    assert.equal(saved.management.length,state.management.length+2);
    assert.throws(()=>act(state,'batch',{actions:[item('Valid'),item('')]}),/wajib/);
    assert.equal(state.management.length,1);
    const moved = act(state,'master.save',{collection:'lines',row:{...state.lines[0],positionCount:2,positions:[{label:'1',top:80,left:120,size:5},{label:'2',top:90,left:150,size:5}]}});
    assert.equal(moved.lines.find(line=>line.id==='line-1').positions[0].top,80);
    assert.equal(state.lines[0].positions[0].top,undefined);
    assert.equal(act(state,'incident.delete',{id:'issue-1'}).incidents.length,2);
});

test('a MAN form saves its treatment and linked source line before approval, and ends both together', () => {
    const original = seedTrial(now);
    original.planning.push({...original.planning[0],id:'borrow-plan',lineId:'line-3',jpId:null,mhId:null,
        assignments:[{posId:'pos-3-1',employeeId:'emp-3'}]});
    const payload={lineId:'line-1',type:'man',status:'henkaten',categories:['Other'],managementIds:['management-1'],
        abnormality:'Izin sebentar',period:'Unplanned',approvalLevel:'Manager',
        manPeriod:{startsAt:'2026-11-19T08:00',expectedEndAt:'2026-11-19T08:10',endedAt:null},
        replacements:[{beforeId:'emp-1',afterId:'emp-3',kind:'operator'}],
        sourceContent:{'line-3':'Operator membantu LINE A01'},
        troubleshoot:{description:'Briefing',doneBy:'emp-5',part:'Part',safetyPic:'Safety',qualityPic:'QA',
            before:'ng',after:'ok',resultCheck:'ok',inspectionReport:'no need'}};
    assert.throws(()=>act(original,'incident.create',{...payload,sourceContent:{}}),/Konten Henkaten/);
    let state=act(original,'incident.create',payload);
    const [main,source]=state.incidents.slice(-2);
    assert.match(incidentStage(main).label,/Menunggu approval/);
    assert.equal(source.manPeriod.parentId,main.id);
    assert.match(incidentStage(source).label,/Menunggu approval/);
    assert.equal(source.troubleshoot.description,`MP Operator Contoh C dialihkan untuk backup LINE A01 (${main.caseNumber}).`);
    assert.equal(source.troubleshoot.doneBy,main.troubleshoot.doneBy);
    assert.equal(source.troubleshoot.resultCheck,main.troubleshoot.resultCheck);
    assert.equal(lineJudgement(state,'line-1',now).types.man,'henkaten');
    assert.equal(lineJudgement(state,'line-3',now).types.man,'henkaten');
    const afterDeadline = new Date('2026-11-19T08:11:00+07:00');
    const expired = normalizeTrial(state, afterDeadline);
    assert.equal(expired.incidents.at(-2).manPeriod.endedAt,'2026-11-19T01:10:00.000Z');
    assert.equal(expired.incidents.at(-1).manPeriod.endedAt,'2026-11-19T01:10:00.000Z');
    assert.equal(lineJudgement(state,'line-1',afterDeadline).types.man,'running');
    assert.throws(()=>reduceTrial(state,'incident.man.extend',{id:main.id,expectedEndAt:'2026-11-19T09:00'},afterDeadline),/Periode/);
    state=act(state,'incident.man.extend',{id:main.id,expectedEndAt:'2026-11-19T09:00'});
    assert.equal(state.incidents.at(-1).manPeriod.expectedEndAt,'2026-11-19T09:00');
    assert.equal(lineJudgement(state,'line-1',afterDeadline).types.man,'henkaten');
    state=act(state,'incident.man.end',{id:main.id});
    assert.equal(lineJudgement(state,'line-1',now).types.man,'running');
    assert.equal(lineJudgement(state,'line-3',now).types.man,'running');
    assert.match(incidentStage(state.incidents.at(-2)).label,/Menunggu approval/);
});

test('CSV import preserves quoted commas, escaped quotes, and multiline items', async () => {
    const parserSource=await readFile(new URL('../../public/js/trial-import.js',import.meta.url),'utf8');
    const {readTrialCsv}=await import(`data:text/javascript;base64,${Buffer.from(parserSource).toString('base64')}`);
    assert.deepEqual(readTrialCsv('table_no,type,henkaten_item\r\n1,machine,"Sensor, tester"\r\n2,man,"MP ""baru""\ntraining"'),[
        ['table_no','type','henkaten_item'],['1','machine','Sensor, tester'],['2','man','MP "baru"\ntraining'],
    ]);
    assert.throws(()=>readTrialCsv('a,b\n"unfinished'),/kutip/);
});
