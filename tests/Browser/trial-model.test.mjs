import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../../public/js/trial-model.js', import.meta.url), 'utf8');
const { seedTrial, reduceTrial, incidentStage, lineJudgement, reportMetrics } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

const now = new Date('2026-11-19T08:00:00+07:00');
const act = (state, action, payload) => reduceTrial(state, action, payload, now);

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
