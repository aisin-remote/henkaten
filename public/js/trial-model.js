export const VERSION = 1;
export const TYPES = ['man', 'machine', 'method', 'material'];
export const ROLES = ['ADMIN', 'JP', 'LDR', 'SPV', 'MGR'];
export const LEVELS = ['Leader', 'Supervisor', 'Manager'];
export const CATEGORIES = ['Safety Issue', 'Productivity Issue', 'Cost Issue', 'Quality Issue', 'Other'];
export const COLLECTIONS = ['origins', 'lines', 'machines', 'employees', 'skills', 'minimumSkills', 'management', 'yells', 'themes', 'documents'];
const rank = { off: 0, running: 1, henkaten: 2, stop: 3 };
const requiredApprovals = level => LEVELS.slice(0, LEVELS.indexOf(level) + 1);
export const today = (now = new Date()) => {
    const date = new Date(now);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};
export const uid = () => crypto.randomUUID();
const fail = message => { throw new Error(message); };
const text = (value, label) => String(value ?? '').trim() || fail(`${label} wajib diisi.`);
const find = (list, id, label) => list.find(row => row.id === id) || fail(`${label} tidak ditemukan.`);
const dateValue = value => Number.isFinite(Date.parse(value)) || fail('Tanggal tidak valid.');

export function seedTrial(now = new Date()) {
    const date = today(now);
    const timestamp = new Date(now).getTime();
    const ago = hours => new Date(timestamp - hours * 3600000).toISOString();
    const week = new Date(now);
    week.setDate(week.getDate() - (week.getDay() + 6) % 7);
    const end = new Date(week);
    end.setDate(end.getDate() + 6);
    const employees = [
        ['Operator Contoh A', '900001', 'Operator'], ['Operator Contoh B', '900002', 'Operator'],
        ['Operator Contoh C', '900003', 'Operator'], ['Operator Contoh D', '900004', 'Operator'],
        ['JP Contoh', '900005', 'JP'], ['MH Contoh', '900006', 'MH'],
        ['Leader Contoh', '900007', 'LDR'], ['Supervisor Contoh', '900008', 'SPV'],
    ].map(([name, npk, role], i) => ({ id: `emp-${i + 1}`, originId: 'origin-1', name, npk, role, active: true, skillIds: ['skill-1'] }));
    const lines = ['LINE A01', 'LINE A02', 'LINE A03'].map((name, i) => ({
        id: `line-${i + 1}`, originId: 'origin-1', name, off: false,
        positions: [1, 2].map(n => ({ id: `pos-${i + 1}-${n}`, label: String(n) })),
    }));
    const incident = (id, lineId, type, status, abnormality, hours) => ({
        id, lineId, type, status, category: 'Productivity Issue', abnormality,
        period: 'Unplanned', date: ago(hours), createdBy: 'JP Contoh', approvalLevel: 'Manager',
        managementId: 'management-1', attachments: [], troubleshoot: null, approvals: {}, events: [],
    });
    const incidents = [
        incident('issue-1', 'line-1', 'machine', 'stop', 'Sensor posisi belum mendeteksi part.', 2),
        incident('issue-2', 'line-2', 'man', 'henkaten', 'Penggantian operator pada pos 2.', 1),
        incident('issue-3', 'line-3', 'method', 'henkaten', 'Penyesuaian instruksi pemeriksaan.', 0.5),
    ];
    incidents[1].troubleshoot = { description: 'Briefing ulang dan pendampingan operator.', date: ago(0.8), resultCheck: 'ok', inspectionReport: 'no need', safetyPic: 'Petugas Contoh', part: '-', before: 'ng', after: 'ok', qualityPic: 'Petugas Contoh', doneBy: 'JP Contoh', attachments: [] };
    incidents[2].troubleshoot = { ...incidents[1].troubleshoot, description: 'Instruksi kerja diperjelas dan diuji ulang.', date: ago(0.4) };
    for (const level of LEVELS) incidents[2].approvals[level] = { name: `${level} Contoh`, date: ago(0.2) };
    incidents[2].closedAt = ago(0.2);
    return normalizeTrial({
        version: VERSION, revision: 0, role: 'JP', originId: 'origin-1', shiftId: 'shift-1',
        seededAt: new Date(now).toISOString(),
        origins: [{ id: 'origin-1', name: 'PLANT CONTOH', active: true }, { id: 'origin-2', name: 'PLANT KEDUA', active: true }],
        lines, employees,
        machines: [{ id:'machine-1', code:'MESIN-001', name:'Mesin perakitan contoh', originId:'origin-1', lineId:'line-1', position:'Pos 1', active:true,
            mapObjectId:0,mapKey:'63aab3117910704b7e8c9514f175a40fe43047acd25e66017a1968846b287406' }],
        shifts: [{ id: 'shift-1', name: 'Shift 1', start: '06:00', end: '14:15' }, { id: 'shift-2', name: 'Shift 2', start: '14:15', end: '22:15' }, { id: 'shift-3', name: 'Shift 3', start: '22:15', end: '06:00' }],
        planning: [{ id: 'plan-1', lineId: 'line-1', shiftId: 'shift-1', from: today(week), to: today(end), jpId: 'emp-5', mhId: 'emp-6', assignments: [{ posId: 'pos-1-1', employeeId: 'emp-1' }, { posId: 'pos-1-2', employeeId: 'emp-2' }] }],
        attendance: [{ id: 'attendance-1', planId: 'plan-1', employeeId: 'emp-1', date, timeIn: new Date(now).toISOString(), timeOut: null }],
        incidents: incidents.map((item, i) => i === 0 ? {...item, machineId:'machine-1', machineCode:'MESIN-001', machineName:'Mesin perakitan contoh', lineName:'LINE A01'} : item),
        skills: [{ id: 'skill-1', originId: 'origin-1', name: 'Pemeriksaan visual', level: 2 }],
        minimumSkills: [{ id: 'minimum-1', originId: 'origin-1', lineId: 'line-1', posId: 'pos-1-1', skillId: 'skill-1' }],
        management: [{ id: 'management-1', originId: 'origin-1', tableNo: 'HK-01', name: 'Perubahan kondisi mesin', type: 'machine' }],
        yells: [{ id: 'yell-1', day: new Date(now).getDate(), first: 'Periksa safety device sebelum bekerja.', second: 'Ikuti instruksi kerja di setiap pos.', third: 'Laporkan kondisi abnormal kepada JP.' }],
        themes: [{ id: 'theme-1', name: 'Bekerja aman di setiap shift', from: date, to: `${new Date(now).getFullYear()}-12-31` }],
        documents: [], briefing: {}, settings: { reminderHours: 24, dailyAt: '07:00', company: 'Perusahaan Contoh' },
    });
}

const caseDay = value => {
    const parts = new Intl.DateTimeFormat('en', {timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date(value));
    return ['year','month','day'].map(type => parts.find(part => part.type === type).value).join('');
};
function nextCaseNumber(state, date) {
    const day = caseDay(date);
    const number = (state.caseSequences[day] || 0) + 1;
    state.caseSequences[day] = number;
    return `HK-${day}-${String(number).padStart(3, '0')}`;
}
export function normalizeTrial(snapshot, now = new Date()) {
    const state = structuredClone(snapshot);
    if (!state || typeof state !== 'object') return validateSnapshot(state);
    state.machines ??= [];
    validateSnapshot(state);
    state.caseSequences ??= {};
    for (const item of state.incidents || []) {
        const match = item.caseNumber?.match(/^HK-(\d{8})-(\d+)$/);
        if (match) state.caseSequences[match[1]] = Math.max(state.caseSequences[match[1]] || 0, Number(match[2]));
        const period = item.manPeriod;
        if (period && !period.endedAt && new Date(period.expectedEndAt+'+07:00') <= now) {
            period.endedAt = new Date(period.expectedEndAt+'+07:00').toISOString();
        }
    }
    for (const item of [...(state.incidents || [])].sort((a,b) => (a.createdAt || a.date).localeCompare(b.createdAt || b.date) || a.id.localeCompare(b.id))) {
        item.caseNumber ||= nextCaseNumber(state, item.createdAt || item.date);
    }
    return state;
}

export function validateSnapshot(state) {
    if (!state || state.version !== VERSION || !Array.isArray(state.incidents) || !Array.isArray(state.planning)
        || !COLLECTIONS.every(key => Array.isArray(state[key])) || !Array.isArray(state.shifts)
        || !Array.isArray(state.attendance) || !ROLES.includes(state.role)) {
        fail('Data trial tidak dapat dibaca. Gunakan Reset trial untuk memulai kembali.');
    }
    return state;
}

export function incidentStage(incident) {
    if (!incident.troubleshoot) return { label: 'Menunggu troubleshoot', tone: 'danger', done: false };
    const next = requiredApprovals(incident.approvalLevel).find(level => !incident.approvals[level]);
    return next ? { label: `Menunggu approval ${next}`, tone: 'warning', done: false } : { label: 'Selesai', tone: 'success', done: true };
}

function shiftKey(state, now) {
    const date = new Date(now);
    const minute = date.getHours() * 60 + date.getMinutes();
    const shifts = state.shifts.map(shift => ({ shift, start: Number(shift.start.slice(0, 2)) * 60 + Number(shift.start.slice(3)) }));
    const current = shifts.filter(item => item.start <= minute).sort((a, b) => b.start - a.start)[0] || shifts.at(-1);
    if (minute < current.start) date.setDate(date.getDate() - 1);
    return `${today(date)}:${current.shift.id}`;
}

export function lineJudgement(state, lineId, now = new Date()) {
    const line = find(state.lines, lineId, 'Line');
    const result = Object.fromEntries(TYPES.map(type => [type, line.off ? 'off' : 'running']));
    if (line.off) return { status: 'off', types: result };
    for (const item of state.incidents.filter(row => row.lineId === lineId)) {
        if (item.manPeriod) {
            if (item.manPeriod.endedAt || new Date(item.manPeriod.startsAt+'+07:00') > now || new Date(item.manPeriod.expectedEndAt+'+07:00') <= now) continue;
        } else if (incidentStage(item).done && shiftKey(state, item.closedAt) !== shiftKey(state, now)) continue;
        if (rank[item.status] > rank[result[item.type]]) result[item.type] = item.status;
    }
    return { types: result, status: Object.values(result).sort((a, b) => rank[b] - rank[a])[0] };
}

// Trial has no server-side status log. Reconstruct the sample from local incidents.
export function trialTimeline(state, lineId, at = new Date()) {
    const [day, shiftId] = shiftKey(state, at).split(':');
    const shift = state.shifts.find(s => s.id === shiftId);
    const seconds = value => Math.floor(new Date(value).getTime()/1000);
    const start = seconds(day+'T'+shift.start);
    let end = seconds(day+'T'+shift.end);
    if (end <= start) end += 86400;
    const now = Math.min(end, seconds(at));
    const changes = new Set([start, now]);
    const cases = {};
    const rows = state.incidents.filter(r => r.lineId === lineId).map(row => {
        const p = row.manPeriod;
        const begin = seconds(p ? p.startsAt+'+07:00' : row.date);
        const finish = p ? Math.min(seconds(p.expectedEndAt+'+07:00'), p.endedAt ? seconds(p.endedAt) : end) : end;
        for (const t of [begin, finish]) if (t > start && t < now) changes.add(t);
        cases[row.id] = {number:row.caseNumber, type:row.type, text:row.abnormality, url:'/henkaten/'+row.id};
        return {row, begin, finish};
    });
    const points = [...changes].sort((a,b)=>a-b);
    const segments = [];
    for (let i=1;i<points.length;i++) {
        const from = points[i-1], to = points[i];
        const incidents = rows.filter(r => r.begin <= from && from < r.finish)
            .map(r => r.row).filter(r => r.manPeriod || !incidentStage(r).done || shiftKey(state,r.closedAt) === shiftKey(state,at));
        const fallback = state.lines.find(line => line.id === lineId)?.off ? 'off' : 'running';
        const status = fallback === 'off' ? fallback : incidents.reduce((worst, r) =>
            rank[r.status] > rank[worst] ? r.status : worst, fallback);
        const ids = incidents.filter(r=>r.status===status).map(r=>r.id);
        const last = segments.at(-1);
        if (last?.status === status) {
            last.to = to;
            last.ids = [...new Set([...last.ids,...ids])];
        } else segments.push({status,from,to,types:[],ids});
    }
    return {shift:shift.name,start,end,now,active:now<end,segments,cases};
}

export function plannedOperators(state, now = new Date()) {
    const date = today(now);
    return state.planning.filter(plan => plan.from <= date && plan.to >= date && plan.shiftId === state.shiftId)
        .filter(plan => state.lines.some(line => line.id === plan.lineId && line.originId === state.originId))
        .flatMap(plan => [...plan.assignments.map(row => ({ ...row, role: 'Operator' })), ...[
            { employeeId: plan.jpId, role: 'JP' }, { employeeId: plan.mhId, role: 'MH' },
        ].filter(row => row.employeeId)].map(row => ({ ...row, planId: plan.id, lineId: plan.lineId })));
}

export function reportMetrics(incidents) {
    const countBy = key => Object.entries(incidents.flatMap(item => key === 'category'
        ? (item.categories?.length ? item.categories : [item.category]) : [item[key]]).reduce((counts, value) => {
        counts[value] = (counts[value] || 0) + 1;
        return counts;
    }, {})).sort((a, b) => b[1] - a[1]);
    const complete = incidents.filter(item => incidentStage(item).done);
    const hours = complete.map(item => (new Date(item.closedAt) - new Date(item.date)) / 3600000).filter(value => value >= 0);
    return { total: incidents.length, done: complete.length, pending: incidents.length - complete.length,
        meanHours: hours.length ? hours.reduce((sum, n) => sum + n, 0) / hours.length : null,
        types: countBy('type'), lines: countBy('lineId'), categories: countBy('category') };
}

function canEditMaster(role) { return ['ADMIN', 'MGR'].includes(role); }
const activeOrigin = (state, id) => find(state.origins.filter(row => row.active), id, 'Origin aktif');
const overlapsDates = (a, b) => a.from <= b.to && a.to >= b.from;
const timeRanges = shift => {
    const toMinute = time => Number(time.slice(0, 2)) * 60 + Number(time.slice(3));
    const start = toMinute(shift.start), end = toMinute(shift.end);
    return start < end ? [[start, end]] : [[start, 1440], [0, end]];
};
const shiftOverlap = (a, b) => timeRanges(a).some(([start, end]) => timeRanges(b).some(([otherStart, otherEnd]) => Math.max(start, otherStart) < Math.min(end, otherEnd)));

const lineHasDependencies = (state, id) => [state.incidents, state.planning, state.machines, state.minimumSkills]
    .some(rows => rows.some(row => row.lineId === id));

function saveMaster(state, collection, row) {
    if (!COLLECTIONS.includes(collection)) fail('Jenis master tidak dikenal.');
    if (!(collection === 'machines' ? ['ADMIN','LDR','SPV','MGR'].includes(state.role) : canEditMaster(state.role))) fail(collection === 'machines' ? 'Pilih peran LDR, SPV, MGR, atau Admin untuk mengelola mesin.' : 'Pilih peran Admin atau MGR untuk mengelola master.');
    const current = row.id ? find(state[collection], row.id, 'Data master') : null;
    const record = { ...row, id: current?.id || uid() };
    if (collection !== 'minimumSkills' && collection !== 'yells') record.name = text(record.name, 'Nama');
    if (record.originId) activeOrigin(state, record.originId);
    if (collection === 'origins') {
        record.name = record.name.toUpperCase();
        record.active = current?.active ?? true;
        if (state.origins.some(item => item.id !== record.id && item.name.toUpperCase() === record.name)) fail('Nama origin sudah digunakan.');
    }
    if (collection === 'lines') {
        activeOrigin(state, record.originId);
        if (current && current.originId !== record.originId && lineHasDependencies(state, current.id)) {
            fail('Origin tidak bisa diubah karena line sudah memiliki data terkait atau riwayat.');
        }
        const count = Number(record.positionCount);
        if (!Number.isInteger(count) || count < 1 || count > 50) fail('Jumlah pos harus 1–50.');
        if (state.lines.some(item => item.id !== record.id && item.originId === record.originId && item.name.toUpperCase() === record.name.toUpperCase())) fail('Nama line sudah digunakan.');
        record.positions = Array.from({ length: count }, (_, i) => {
            const input = row.positions?.[i] || {};
            const previous = Object.hasOwn(input, 'id')
                ? (input.id ? find(current?.positions || [], input.id, 'Pos') : null)
                : current?.positions[i];
            return { ...previous, ...input, id: previous?.id || uid(), label: input.label ?? previous?.label ?? String(i + 1) };
        });
        if (record.positions.some(pos => ['size', 'top', 'left'].some(key => pos[key] !== undefined && (!Number.isFinite(pos[key]) || pos[key] < 0)))) fail('Koordinat pos tidak valid.');
        const removed = (current?.positions || []).filter(pos => !record.positions.some(item => item.id === pos.id));
        if (state.planning.some(plan => plan.lineId === record.id && plan.assignments.some(item => removed.some(pos => pos.id === item.posId)))) fail('Pos masih dipakai planning. Ubah planning terlebih dahulu.');
        if (state.minimumSkills.some(item => item.lineId === record.id && removed.some(pos => pos.id === item.posId))) fail('Pos masih dipakai minimum skill.');
        record.off = current?.off ?? false;
    }
    if (collection === 'machines') {
        record.originId = current?.originId || record.originId;
        activeOrigin(state, record.originId);
        const line = find(state.lines.filter(item => item.originId === record.originId), record.lineId, 'Line dari origin yang sama');
        record.code = text(record.code, 'Kode mesin').toUpperCase();
        if (record.code.length > 100 || record.name.length > 255 || String(record.position || '').length > 100) fail('Kode, nama, atau posisi mesin terlalu panjang.');
        if (state.machines.some(item => item.id !== record.id && item.code.toUpperCase() === record.code)) fail('Kode mesin sudah digunakan.');
        record.lineId = line.id;
        record.position = String(record.position || '').trim();
        record.active = Boolean(record.active);
        const keepsMap = current?.lineId === record.lineId && !Object.hasOwn(row,'mapObjectId') && !Object.hasOwn(row,'mapKey');
        record.mapObjectId = keepsMap ? current.mapObjectId ?? null : row.mapObjectId ?? null;
        record.mapKey = keepsMap ? current.mapKey || null : row.mapKey || null;
        if (current && current.lineId !== record.lineId && record.mapKey === current.mapKey) {record.mapObjectId=null;record.mapKey=null;}
        if (record.mapObjectId !== null) {
            if (!Number.isInteger(record.mapObjectId) || record.mapObjectId < 0 || !/^[a-f0-9]{64}$/.test(record.mapKey || '')) fail('Pilih ulang objek pada map.');
            if (state.machines.some(item => item.id !== record.id && item.lineId === record.lineId && item.mapKey === record.mapKey)) fail('Objek ini sudah dikaitkan ke mesin lain.');
        } else record.mapKey=null;
    }
    if (collection === 'employees') {
        activeOrigin(state, record.originId);
        record.npk = text(record.npk, 'NPK');
        if (!/^[0-9]{6}$/.test(record.npk)) fail('NPK harus enam digit.');
        if (state.employees.some(item => item.id !== record.id && item.npk === record.npk)) fail('NPK sudah digunakan.');
        if (!['Operator', 'JP', 'MH', 'LDR', 'SPV', 'MGR'].includes(record.role)) fail('Jabatan tidak valid.');
        record.active = current?.active ?? true;
        record.skillIds = record.skillIds || [];
        for (const id of record.skillIds) find(state.skills.filter(skill => skill.originId === record.originId), id, 'Skill');
        if (current && current.originId !== record.originId && state.planning.some(plan => plan.assignments.some(a => a.employeeId === record.id) || plan.jpId === record.id || plan.mhId === record.id)) fail('Karyawan masih terikat planning origin sebelumnya.');
    }
    if (collection === 'skills') {
        record.level = Number(record.level);
        if (!Number.isInteger(record.level) || record.level < 1 || record.level > 4) fail('Level skill harus 1–4.');
    }
    if (collection === 'minimumSkills') {
        const line = find(state.lines, record.lineId, 'Line');
        record.originId = line.originId;
        find(line.positions, record.posId, 'Pos');
        find(state.skills.filter(item => item.originId === line.originId), record.skillId, 'Skill');
    }
    if (collection === 'yells') {
        record.day = Number(record.day);
        if (!Number.isInteger(record.day) || record.day < 1 || record.day > 31) fail('Tanggal harus 1–31.');
        if (state.yells.some(item => item.id !== record.id && item.day === record.day)) fail('Yel-yel tanggal ini sudah ada.');
        for (const key of ['first', 'second', 'third']) record[key] = text(record[key], 'Butir yel-yel');
    }
    if (collection === 'management') {
        if (!TYPES.includes(record.type)) fail('Jenis 4M tidak valid.');
        record.tableNo = text(record.tableNo, 'Nomor tabel');
    }
    if (collection === 'themes') {
        dateValue(record.from); dateValue(record.to);
        if (record.to < record.from) fail('Tanggal akhir mendahului tanggal mulai.');
    }
    if (collection === 'documents' && !record.file) fail('Pilih dokumen.');
    state[collection] = state[collection].filter(item => item.id !== record.id).concat(record);
}

function validatedPlanningAssignments(state, line, shift, payload) {
    const assignments = payload.assignments.filter(row => row.employeeId);
    if (new Set(assignments.map(row => row.posId)).size !== assignments.length || new Set(assignments.map(row => row.employeeId)).size !== assignments.length) fail('Satu pos hanya boleh satu operator dan operator tidak boleh ganda.');
    for (const row of assignments) {
        find(line.positions, row.posId, 'Pos');
        const employee = find(state.employees.filter(item => item.originId === line.originId && item.active && ['Operator', 'JP'].includes(item.role)), row.employeeId, 'Operator');
        const minimum = state.minimumSkills.filter(item => item.lineId === line.id && item.posId === row.posId);
        for (const item of minimum) {
            const required = find(state.skills, item.skillId, 'Skill minimum');
            const qualified = employee.skillIds.some(id => {
                const skill = state.skills.find(value => value.id === id);
                return skill && skill.originId === required.originId
                    && skill.name.trim().toLowerCase() === required.name.trim().toLowerCase()
                    && Number(skill.level) >= Number(required.level);
            });
            if (!qualified) fail(`Pos ${row.posId}: ${employee.name} belum memenuhi skill ${required.name}, minimum level ${required.level}.`);
        }
    }
    for (const other of state.planning.filter(row => row.id !== payload.id && overlapsDates(row, payload))) {
        if (!shiftOverlap(shift, find(state.shifts, other.shiftId, 'Shift'))) continue;
        if (assignments.some(row => other.assignments.some(a => a.employeeId === row.employeeId || (other.lineId === line.id && a.posId === row.posId)))) fail('Pos atau operator sudah terjadwal pada waktu yang sama.');
    }

    return assignments;
}

export function reduceTrial(snapshot, action, payload = {}, now = new Date()) {
    if (action === 'batch') {
        if (!Array.isArray(payload.actions) || payload.actions.length > 2000 || payload.actions.some(item => item.action === 'batch')) fail('Jumlah baris import tidak valid.');
        return payload.actions.reduce((state, item) => reduceTrial(state, item.action, item.payload, now), snapshot);
    }
    const state = normalizeTrial(snapshot, now);
    const stamp = new Date(now).toISOString();
    if (action === 'context') {
        if (payload.role) {
            if (!ROLES.includes(payload.role)) fail('Peran tidak valid.');
            state.role = payload.role;
        }
        if (payload.originId) { activeOrigin(state, payload.originId); state.originId = payload.originId; }
        if (payload.shiftId) { find(state.shifts, payload.shiftId, 'Shift'); state.shiftId = payload.shiftId; }
    } else if (action === 'master.save') {
        saveMaster(state, payload.collection, payload.row);
    } else if (action === 'origin.whatsapp') {
        if (!canEditMaster(state.role)) fail('Pilih peran Admin atau MGR.');
        const origin = find(state.origins, payload.id, 'Origin');
        let groupId = String(payload.groupId ?? '').trim();
        if (groupId && !groupId.endsWith('@g.us')) groupId += '@g.us';
        if (groupId.length > 100 || groupId && !/^[0-9]+(?:-[0-9]+)?@g\.us$/.test(groupId)) fail('Gunakan ID grup berupa angka, boleh diakhiri @g.us.');
        state.settings.whatsappGroups = { ...state.settings.whatsappGroups, [origin.id]: groupId };
    } else if (action === 'origin.status') {
        if (!canEditMaster(state.role)) fail('Pilih peran Admin atau MGR.');
        const origin = find(state.origins, payload.id, 'Origin');
        origin.active = Boolean(payload.active);
        if (!state.origins.some(row => row.id === state.originId && row.active)) state.originId = state.origins.find(row => row.active)?.id || '';
    } else if (action === 'master.status') {
        if (!canEditMaster(state.role)) fail('Pilih peran Admin atau MGR.');
        const { collection, id } = payload;
        if (!['lines', 'employees'].includes(collection)) fail('Master tidak mendukung perubahan status.');
        find(state[collection].filter(row => row.originId === state.originId), id, 'Data').active = Boolean(payload.active);
    } else if (action === 'master.delete') {
        if (!canEditMaster(state.role)) fail('Pilih peran Admin atau MGR.');
        const { collection, id } = payload;
        if (!COLLECTIONS.includes(collection) || ['origins','machines'].includes(collection)) fail('Gunakan aksi nonaktif untuk origin atau mesin.');
        const entry = find(state[collection], id, 'Data');
        if (collection === 'management') {
            entry.archived = true;
            return state;
        }
        if (collection === 'lines' && lineHasDependencies(state, id)) fail('Line masih memiliki data terkait.');
        if (collection === 'employees' && (entry.skillIds.length || state.planning.some(row => row.jpId === id || row.mhId === id || row.assignments.some(a => a.employeeId === id)))) fail('Karyawan masih memiliki data terkait.');
        if (collection === 'skills' && (state.employees.some(row => row.skillIds.includes(id)) || state.minimumSkills.some(row => row.skillId === id))) fail('Skill masih digunakan.');
        state[collection] = state[collection].filter(row => row.id !== id);
    } else if (action === 'planning.move') {
        const plan = state.planning.find(row => row.lineId === payload.line && row.shiftId === payload.shift
            && row.from === payload.active_from && row.to === payload.expired_at);
        if (!plan) fail('Planning tidak ditemukan.');
        const source = find(state.lines, plan.lineId, 'Line asal');
        const target = find(state.lines, payload.new_line, 'Line tujuan');
        const assignments = plan.assignments.map(row => {
            const position = find(source.positions, row.posId, 'Pos asal');
            const destination = target.positions.find(pos => pos.label === position.label);
            if (!destination) fail('Pos planning tidak tersedia pada line tujuan.');
            return {...row, posId: destination.id};
        });
        return reduceTrial(state, 'planning.save', {...plan, lineId: target.id, shiftId: payload.new_shift, assignments}, now);
    } else if (action === 'planning.save') {
        if (!['ADMIN', 'LDR', 'SPV', 'MGR'].includes(state.role)) fail('Pilih peran LDR, SPV, MGR, atau Admin untuk planning.');
        const line = find(state.lines, payload.lineId, 'Line');
        if (line.active === false) fail('Line nonaktif tidak bisa dipakai untuk planning baru.');
        activeOrigin(state, line.originId);
        const shift = find(state.shifts, payload.shiftId, 'Shift');
        dateValue(payload.from); dateValue(payload.to);
        if (payload.from > payload.to) fail('Rentang tanggal planning tidak valid.');
        const assignments = validatedPlanningAssignments(state, line, shift, payload);
        for (const key of ['jpId', 'mhId']) if (payload[key]) find(state.employees.filter(item => item.originId === line.originId && item.active), payload[key], 'JP/MH');
        const previous = state.planning.find(row => row.id === payload.id);
        const isMove = previous && (previous.lineId !== line.id || previous.shiftId !== shift.id);
        if ((!payload.id || isMove) && (payload.jpId || payload.mhId)) {
            const overlapping = state.planning.filter(row => row.id !== payload.id && row.lineId === line.id && overlapsDates(row, payload)
                && shiftOverlap(shift, find(state.shifts, row.shiftId, 'Shift')));
            for (const [field, role] of [['jpId', 'JP'], ['mhId', 'MH']]) {
                if (payload[field] && overlapping.some(row => row[field])) {
                    fail(`${role} sudah terisi pada line dan waktu yang bertumpang tindih. Gunakan Ubah tim untuk menggantinya.`);
                }
            }
        }
        if (payload.id) find(state.planning, payload.id, 'Planning');
        const plan = { ...payload, assignments, id: payload.id || uid() };
        if (previous && state.attendance.some(row => row.planId === plan.id) && JSON.stringify(previous) !== JSON.stringify(plan)) fail('Planning sudah memiliki attendance. Buat planning pada tanggal lain.');
        state.planning = state.planning.filter(row => row.id !== plan.id);
        if (assignments.length || plan.jpId || plan.mhId) state.planning.push(plan);
    } else if (action === 'planning.roles') {
        if (!['ADMIN', 'LDR', 'SPV', 'MGR'].includes(state.role)) fail('Peran ini tidak dapat mengubah planning.');
        const plan = find(state.planning, payload.id, 'Planning');
        const line = find(state.lines, plan.lineId, 'Line');
        activeOrigin(state, line.originId);
        const employees = state.employees.filter(employee => employee.originId === line.originId);
        if (payload.jpId && payload.jpId !== plan.jpId) find(employees.filter(employee => !['Operator', 'MH'].includes(employee.role)), payload.jpId, 'JP');
        if (payload.mhId && payload.mhId !== plan.mhId) find(employees.filter(employee => ['Operator', 'JP', 'MH'].includes(employee.role)), payload.mhId, 'MH');
        if (plan.jpId && plan.jpId !== payload.jpId && state.attendance.some(row => row.planId === plan.id && row.employeeId === plan.jpId)) {
            fail('JP sudah memiliki riwayat kehadiran pada planning ini.');
        }
        if (payload.assignments) {
            const shift = find(state.shifts, plan.shiftId, 'Shift');
            const assignments = validatedPlanningAssignments(state, line, shift, {...plan, assignments: payload.assignments});
            const removed = plan.assignments.filter(old => !assignments.some(row => row.posId === old.posId && row.employeeId === old.employeeId));
            if (state.attendance.some(row => row.planId === plan.id && removed.some(old => old.employeeId === row.employeeId))) {
                fail('Operator sudah memiliki riwayat kehadiran pada planning ini.');
            }
            plan.assignments = assignments;
        }
        plan.jpId = payload.jpId;
        plan.mhId = payload.mhId;
        if (!plan.assignments.length && !plan.jpId && !plan.mhId) state.planning = state.planning.filter(row => row.id !== plan.id);
    } else if (action === 'planning.delete') {
        if (!['ADMIN', 'LDR', 'SPV', 'MGR'].includes(state.role)) fail('Peran ini tidak dapat menghapus planning.');
        if (state.attendance.some(row => row.planId === payload.id)) fail('Planning sudah memiliki attendance.');
        state.planning = state.planning.filter(row => row.id !== payload.id);
    } else if (action === 'attendance') {
        const candidates = plannedOperators(state, now);
        const row = candidates.find(item => payload.npk
            ? state.employees.find(employee => employee.id === item.employeeId)?.npk === payload.npk
            : item.employeeId === payload.employeeId && item.planId === payload.planId);
        if (!row) fail('NPK tidak dijadwalkan pada origin, tanggal, dan shift yang dipilih.');
        const existing = state.attendance.find(item => item.planId === row.planId && item.employeeId === row.employeeId && item.date === today(now));
        if (payload.reset) state.attendance = state.attendance.filter(item => item !== existing);
        else if (!existing) state.attendance.push({ id: uid(), planId: row.planId, employeeId: row.employeeId, date: today(now), timeIn: stamp, timeOut: null });
        else existing.timeOut = payload.present === false ? stamp : null;
    } else if (action === 'incident.create') {
        const line = find(state.lines, payload.lineId, 'Line'); activeOrigin(state, line.originId);
        if (line.active === false) fail('Line nonaktif tidak bisa menerima kasus Henkaten baru.');
        if (!TYPES.includes(payload.type) || !['henkaten', 'stop'].includes(payload.status)) fail('Status/4M tidak valid.');
        if (!LEVELS.includes(payload.approvalLevel)) fail('Level approval tidak valid.');
        const categories = payload.categories || (payload.category ? [payload.category] : []);
        const managementIds = payload.managementIds || (payload.managementId ? [payload.managementId] : []);
        if (!Array.isArray(categories) || !categories.length || categories.some(category => !CATEGORIES.includes(category)) || new Set(categories).size !== categories.length) fail('Pilih kategori yang valid dan tidak ganda.');
        if (!Array.isArray(managementIds) || !managementIds.length || new Set(managementIds).size !== managementIds.length) fail('Pilih tabel Henkaten yang valid dan tidak ganda.');
        const tables = managementIds.map(id => find(state.management.filter(row => !row.archived && row.originId === line.originId), id, 'Tabel Henkaten'));
        if (payload.machineId && payload.type !== 'machine') fail('Mesin hanya dapat dipilih untuk Henkaten MACHINE.');
        const machine = payload.machineId ? find(state.machines.filter(row => row.active && row.lineId === line.id && row.originId === line.originId), payload.machineId, 'Mesin aktif pada line') : null;
        const incident={ ...payload, id: uid(), abnormality: text(payload.abnormality, 'Abnormality'),
            caseNumber:nextCaseNumber(state, stamp), createdAt:stamp,
            machineId:machine?.id || null, machineCode:machine?.code || null, machineName:machine?.name || null, lineName:line.name,
            categories, category: categories.join(', '), managementIds, managementId: managementIds[0],
            tables: tables.map(row => ({id:row.id,table_no:row.tableNo,henkaten_item:row.name})),
            createdBy: `${state.role} Trial`, date: stamp,
            attachments: payload.attachments || [], troubleshoot: null, approvals: {}, events: [] };
        if (payload.type==='man' && payload.manPeriod) {
            const period={...payload.manPeriod}, treatment=payload.troubleshoot;
            if (!period.startsAt || !period.expectedEndAt || !(period.expectedEndAt > period.startsAt)) fail('Isi periode MAN yang valid.');
            if(new Date(period.expectedEndAt+'+07:00')<=now) period.endedAt=new Date(period.expectedEndAt+'+07:00').toISOString();
            incident.manPeriod=period;
            for(const field of ['description','doneBy','part','safetyPic','qualityPic']) text(treatment?.[field],field);
            find(state.employees.filter(row=>row.originId===line.originId && row.active!==false),treatment.doneBy,'Petugas');
            for(const field of ['before','after','resultCheck']) if(!['ok','ng'].includes(treatment[field])) fail('Lengkapi Quality & Safety.');
            if(!['need','no need'].includes(treatment.inspectionReport)) fail('Isi Inspection Report.');
            const pairs=payload.replacements || [], ids=pairs.map(pair=>pair.afterId);
            if(new Set(ids).size!==ids.length || pairs.some(pair=>pair.beforeId===pair.afterId)) fail('Operator pengganti tidak boleh sama.');
            for(const id of ids) find(state.employees.filter(row=>row.originId===line.originId && row.active!==false),id,'Operator pengganti');
            const planned=plannedOperators(state,new Date(period.startsAt+'+07:00'));
            if(pairs.some(pair=>!planned.some(row=>row.lineId===line.id && row.employeeId===pair.beforeId))) fail('Operator yang diganti tidak terjadwal.');
            if(state.incidents.some(item=>item.manPeriod && !item.manPeriod.endedAt
                && item.manPeriod.startsAt<period.expectedEndAt && item.manPeriod.expectedEndAt>period.startsAt
                && item.replacements?.some(pair=>ids.includes(pair.afterId)||pairs.some(current=>current.beforeId===pair.beforeId)))) fail('Jadwal pergantian operator bertabrakan.');
            const sources=[...new Set(planned.filter(row=>row.role==='Operator' && ids.includes(row.employeeId) && row.lineId!==line.id).map(row=>row.lineId))];
            for(const sourceId of sources) text(payload.sourceContent?.[sourceId],'Konten Henkaten line terdampak');
            incident.troubleshoot={...treatment,date:stamp};
            state.incidents.push(incident);
            for(const sourceId of sources) {
                const source=find(state.lines,sourceId,'Line');
                const operators=[...new Set(planned.filter(row=>row.role==='Operator' && row.lineId===sourceId && ids.includes(row.employeeId)).map(row=>row.employeeId))]
                    .map(id=>find(state.employees,id,'Operator pengganti').name);
                let transfer=`MP ${operators.join(', ')} dialihkan untuk backup ${line.name} (${incident.caseNumber}).`;
                if(transfer.length>255) transfer=`${operators.length} MP dialihkan untuk backup ${line.name} (${incident.caseNumber}).`;
                state.incidents.push({...incident,id:uid(),caseNumber:nextCaseNumber(state,stamp),lineId:sourceId,lineName:source.name,status:'henkaten',
                    abnormality:payload.sourceContent[sourceId],manPeriod:{...period,parentId:incident.id},replacements:[],attachments:[],
                    troubleshoot:{...treatment,description:transfer,date:stamp},approvals:{}});
            }
        } else state.incidents.push(incident);
    } else if (action === 'incident.man.end') {
        if(!['JP','LDR','ADMIN'].includes(state.role)) fail('Pilih peran JP atau LDR.');
        const item=find(state.incidents,payload.id,'Kejadian');
        if(!item.manPeriod || new Date(item.manPeriod.startsAt+'+07:00')>now) fail('Periode belum dimulai.');
        if(item.manPeriod.parentId) fail('Akhiri periode dari kasus utama.');
        const parentId=item.manPeriod.parentId || item.id;
        for(const related of state.incidents.filter(row=>row.manPeriod && (row.id===parentId || row.manPeriod.parentId===parentId))) related.manPeriod.endedAt ||= stamp;
    } else if (action === 'incident.man.extend') {
        if(!['JP','LDR','ADMIN'].includes(state.role)) fail('Pilih peran JP atau LDR.');
        const item=find(state.incidents,payload.id,'Kejadian');
        const period=item.manPeriod;
        const newEnd=payload.expectedEndAt;
        if(!period || period.parentId || period.endedAt || !newEnd || !Number.isFinite(Date.parse(newEnd+'+07:00')) || newEnd<=period.expectedEndAt) fail('Periode harus terbuka dan waktu selesai baru harus lebih panjang.');
        const pairs=item.replacements || [];
        if(state.incidents.some(other=>other.id!==item.id && other.manPeriod && !other.manPeriod.endedAt
            && other.manPeriod.startsAt<newEnd && other.manPeriod.expectedEndAt>period.expectedEndAt
            && other.replacements?.some(pair=>pairs.some(current=>current.afterId===pair.afterId||current.beforeId===pair.beforeId)))) fail('Perpanjangan bertabrakan dengan jadwal pergantian operator lainnya.');
        for(const related of state.incidents.filter(row=>row.manPeriod && (row.id===item.id || row.manPeriod.parentId===item.id))) related.manPeriod.expectedEndAt=newEnd;
    } else if (action === 'incident.troubleshoot') {
        const item = find(state.incidents, payload.id, 'Kejadian');
        if (item.troubleshoot && (!item.manPeriod || item.approvals.Leader)) fail('Troubleshoot sudah dicatat.');
        if (!['JP', 'LDR', 'ADMIN'].includes(state.role)) fail('Pilih peran JP atau LDR untuk troubleshoot.');
        item.troubleshoot = { ...payload, description: text(payload.description, 'Troubleshoot'),
            doneBy: text(payload.doneBy, 'Ditangani oleh'), date: stamp };
        if (!['ok', 'ng'].includes(payload.resultCheck)) fail('Isi result check.');
    } else if (action === 'incident.approve') {
        const item = find(state.incidents, payload.id, 'Kejadian');
        if (!item.troubleshoot) fail('Catat troubleshoot terlebih dahulu.');
        const next = requiredApprovals(item.approvalLevel).find(level => !item.approvals[level]);
        if (!next) fail('Approval sudah lengkap.');
        const roles = { Leader: 'LDR', Supervisor: 'SPV', Manager: 'MGR' };
        if (state.role !== roles[next]) fail(`Approval berikutnya harus dilakukan peran ${roles[next]}.`);
        item.approvals[next] = { name: `${state.role} Trial`, date: stamp };
        if(next==='Leader' && item.manPeriod && !item.manPeriod.parentId && !item.manPeriod.endedAt &&
            !(item.replacements || []).length && new Date(item.manPeriod.startsAt+'+07:00')<=now) item.manPeriod.endedAt=stamp;
        if (incidentStage(item).done) item.closedAt = stamp;
    } else if (action === 'incident.delete') {
        if (!['ADMIN', 'MGR'].includes(state.role)) fail('Pilih peran MGR atau Admin.');
        find(state.incidents, payload.id, 'Kejadian');
        state.incidents = state.incidents.filter(item => item.id !== payload.id);
    } else if (action === 'line.off') {
        if (!['ADMIN', 'LDR', 'SPV', 'MGR'].includes(state.role)) fail('Pilih peran LDR, SPV, MGR, atau Admin.');
        find(state.lines, payload.id, 'Line').off = Boolean(payload.off);
    } else if (action === 'briefing') {
        activeOrigin(state, state.originId);
        for (const id of Object.values(payload)) if (id) find(state.employees.filter(row => row.originId === state.originId), id, 'Petugas briefing');
        state.briefing[state.originId] = payload;
    } else if (action === 'settings') {
        if (!canEditMaster(state.role)) fail('Pilih peran Admin atau MGR.');
        const hours = Number(payload.reminderHours);
        if (!Number.isFinite(hours) || hours < 1 || hours > 720 || !/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/.test(payload.dailyAt)) fail('Pengaturan waktu tidak valid.');
        state.settings = { ...payload, reminderHours: hours, company: text(payload.company, 'Perusahaan') };
    } else fail('Aksi trial tidak dikenal.');
    state.revision++;
    return state;
}
