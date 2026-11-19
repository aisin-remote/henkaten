import { TYPES, ROLES, LEVELS, today, incidentStage, lineJudgement, plannedOperators, reportMetrics } from './trial-model.js';
import { openTrialStore } from './trial-storage.js';

const $ = selector => document.querySelector(selector);
const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[char]));
const option = (value, label, selected) => `<option value="${escape(value)}" ${selected ? 'selected' : ''}>${escape(label)}</option>`;
const dateLabel = date => date ? new Date(date).toLocaleString('id-ID', { dateStyle:'medium', timeStyle:'short' }) : '—';
const badge = (label, tone = 'secondary') => `<span class="badge bg-light-${tone}">${escape(label)}</span>`;
const statusTone = status => ({ running:'success', henkaten:'warning', stop:'danger', off:'secondary' }[status]);
const statusHtml = status => `<span class="trial-status ${escape(status)} text-${statusTone(status) === 'secondary' ? 'muted' : statusTone(status)}">${escape(status.toUpperCase())}</span>`;
const button = (label, action, id = '', style = 'light', extra = '') => `<button type="button" class="btn btn-sm btn-${style}" data-action="${action}" data-id="${escape(id)}" ${extra}>${escape(label)}</button>`;
const menus = [
    ['Operasional', [['dashboard','Dashboard'], ['lines','Line'], ['planning','Planning'], ['active','Active Employee'], ['attendance','Attendance']]],
    ['Henkaten', [['history','History & Approval'], ['report','Report'], ['management','Henkaten Management'], ['themes','Riwayat tema safety']]],
    ['Karyawan & Skill', [['employees','Master Employee'], ['skills','Skill / Job'], ['minimumSkills','Minimum Skill'], ['skillMatrix','Skill Matrix']]],
    ['Master & Dokumen', [['origins','Master Origin'], ['masterLines','Master Line'], ['standard','Standard'], ['opl','OPL'], ['yells','Yel-yel']]],
    ['Sistem', [['settings','Pengaturan']]],
];
const content = $('#trialContent');
const form = $('#trialForm');
const dialog = bootstrap.Modal.getOrCreateInstance($('#trialDialog'));
let store, state, submitForm, changeForm, filters = {}, dialogUrls = [];
let previousRoute = '';
const name = (collection, id) => state[collection]?.find(row => row.id === id)?.name || '—';
const currentLines = () => state.lines.filter(row => row.originId === state.originId);
const currentEmployees = () => state.employees.filter(row => row.originId === state.originId && row.active);
const route = () => (location.hash.slice(1) || 'dashboard').split('/');
const currentIncidents = () => state.incidents.filter(row => currentLines().some(line => line.id === row.lineId));
const stageBadge = item => { const stage = incidentStage(item); return badge(stage.label, stage.tone); };

function notify(message, error = false) {
    $('#trialFeedback').innerHTML = `<div class="alert alert-${error ? 'danger' : 'success'} mb-0">${escape(message)}</div>`;
}

function select2(root) {
    if (!window.jQuery?.fn.select2) return;
    jQuery(root).find('select').each(function () {
        if (this.dataset.native) return;
        jQuery(this).select2({ width:'100%', dropdownParent:jQuery('#trialDialog'), minimumResultsForSearch:0 });
        jQuery(this).on('select2:select select2:unselect', () => this.dispatchEvent(new Event('change', { bubbles:true })));
    });
}

function openForm(title, html, onSubmit, onChange = null, saveLabel = 'Simpan') {
    for (const url of dialogUrls) URL.revokeObjectURL(url);
    dialogUrls = [];
    jQuery('#trialFields select.select2-hidden-accessible').select2('destroy');
    $('#trialDialogTitle').textContent = title;
    $('#trialFormError').hidden = true;
    $('#trialFields').innerHTML = html;
    $('#trialSave').hidden = !onSubmit;
    $('#trialSave').textContent = saveLabel;
    $('#trialSave').disabled = false;
    submitForm = onSubmit;
    changeForm = onChange;
    select2($('#trialFields'));
    dialog.show();
}

const field = (key, label, value = '', type = 'text', extra = '') => `<div class="mb-3"><label class="form-label" for="trial-${key}">${escape(label)}</label><input class="form-control" id="trial-${key}" name="${key}" type="${type}" value="${escape(value)}" ${extra}></div>`;
const textarea = (key, label, value = '', required = true) => `<div class="mb-3"><label class="form-label" for="trial-${key}">${escape(label)}</label><textarea class="form-control" id="trial-${key}" name="${key}" rows="3" ${required ? 'required' : ''}>${escape(value)}</textarea></div>`;
function select(key, label, rows, selected = '', blank = true, multiple = false) {
    const selectedValues = Array.isArray(selected) ? selected : [selected];
    return `<div class="mb-3"><label class="form-label" for="trial-${key}">${escape(label)}</label><select class="form-select" id="trial-${key}" name="${key}" ${multiple ? 'multiple' : ''}>${blank && !multiple ? option('', 'Pilih…', !selected) : ''}${rows.map(row => option(row.id ?? row, row.name ?? row, selectedValues.includes(row.id ?? row))).join('')}</select></div>`;
}
const attachmentsField = () => '<div class="mb-3"><label class="form-label" for="trial-attachments">Lampiran</label><input class="form-control" id="trial-attachments" type="file" name="attachments" multiple accept="image/*,.pdf"><small class="text-muted">Foto/PDF, maksimal 5 MB per file. Tersimpan di browser ini.</small></div>';
async function files() {
    const selected = [...(form.elements.attachments?.files || [])];
    return selected.map(file => {
        if (file.size > 5 * 1024 * 1024) throw new Error(`${file.name} melebihi 5 MB.`);
        if (!(file.type.startsWith('image/') || file.type === 'application/pdf')) throw new Error('Lampiran harus berupa foto atau PDF.');
        return { name:file.name, type:file.type, blob:file };
    });
}

async function change(action, payload, message = 'Perubahan trial tersimpan di browser.') {
    state = await store.change(action, payload);
    render();
    if (message) notify(message);
}

function heading(title, subtitle = '', actions = '') {
    return `<div class="toolbar"><div class="me-auto"><h1>${escape(title)}</h1>${subtitle ? `<div class="sub">${escape(subtitle)}</div>` : ''}</div>${actions}</div>`;
}
function table(headers, rows) {
    return `<div class="card"><div class="table-responsive"><table class="table trial-table"><thead><tr>${headers.map(header => `<th scope="col">${escape(header)}</th>`).join('')}</tr></thead><tbody>${rows.length ? rows.join('') : `<tr><td colspan="${headers.length}"><div class="empty"><p>Belum ada data untuk pilihan ini.</p></div></td></tr>`}</tbody></table></div></div>`;
}
const cell = value => `<td>${value}</td>`;
const row = values => `<tr>${values.map(cell).join('')}</tr>`;
const masterButtons = (collection, id) => `<div class="trial-actions">${button('Ubah', 'master-edit', id, 'light', `data-collection="${collection}"`)}${button('Hapus', 'master-delete', id, 'light-danger', `data-collection="${collection}"`)}</div>`;

function renderContext() {
    $('#trialContext').innerHTML = `<div><label for="trial-origin">Origin</label><select class="form-select form-select-sm" id="trial-origin" data-context="originId">${state.origins.filter(origin => origin.active).map(origin => option(origin.id, origin.name, origin.id === state.originId)).join('') || option('', 'Tidak ada origin aktif', true)}</select></div>
        <div><label for="trial-shift">Shift</label><select class="form-select form-select-sm" id="trial-shift" data-context="shiftId">${state.shifts.map(shift => option(shift.id, shift.name, shift.id === state.shiftId)).join('')}</select></div>
        <div><label for="trial-role">Coba sebagai</label><select class="form-select form-select-sm" id="trial-role" data-context="role">${ROLES.map(role => option(role, role === 'ADMIN' ? 'Admin' : role, state.role === role)).join('')}</select></div>`;
    const currentRoute = route()[0];
    $('#trialNav').innerHTML = menus.map(([group, items]) => `<span class="trial-nav-group">${escape(group)}</span>${items.map(([id, title]) => `<a class="app-nav-link ${id === currentRoute || (id === 'lines' && currentRoute === 'line') ? 'active' : ''}" href="#${id}"><span>${escape(title)}</span></a>`).join('')}`).join('');
}

function incidentRow(item) {
    return `<div class="trial-row"><div class="trial-row-main"><strong>${statusHtml(item.status)} · ${escape(name('lines', item.lineId))} ${stageBadge(item)}</strong><small>${escape(item.type)} · ${escape(item.abnormality)}</small></div><small class="text-muted">${escape(dateLabel(item.date))}</small>${button('Lihat', 'incident-detail', item.id)}</div>`;
}

function lineCard(line) {
    const judgement = lineJudgement(state, line.id);
    return `<article class="card"><div class="trial-card-body"><div class="trial-line-head"><h2>${escape(line.name)}</h2>${statusHtml(judgement.status)}</div>
        <div class="trial-four">${TYPES.map(type => `<button type="button" data-action="incident-create" data-id="${line.id}" data-type="${type}"><span>${type.toUpperCase()}</span>${badge(judgement.types[type].toUpperCase(), statusTone(judgement.types[type]))}</button>`).join('')}</div>
        <a class="btn btn-light btn-sm" href="#line/${line.id}">Detail line</a></div></article>`;
}

function dashboard() {
    const lines = currentLines();
    const statuses = lines.map(line => lineJudgement(state, line.id).status);
    const worst = ['stop','henkaten','running','off'].find(status => statuses.includes(status)) || 'off';
    const latest = currentIncidents().filter(item => !incidentStage(item).done || lineJudgement(state, item.lineId).types[item.type] !== 'running')
        .sort((a,b) => b.date.localeCompare(a.date)).slice(0,2);
    const yell = state.yells.find(item => item.day === new Date().getDate());
    const briefing = state.briefing[state.originId] || {};
    return heading('Dashboard', `${state.settings.company} · ${name('origins', state.originId)}`) +
        `<div class="card"><div class="trial-card-body"><div class="trial-actions mb-3">${['supervisor','leader1','leader2'].map((key, i) => `<span>${['Supervisor','Leader 1','Leader 2'][i]} · <strong>${escape(name('employees', briefing[key]))}</strong></span>`).join('')}${button('Ubah briefing','briefing')}</div>
        ${yell ? `<div class="trial-row px-0"><strong>YEL-YEL</strong><span class="trial-row-main">${escape(yell.first)}</span>${button('Lihat semua', 'yell-detail', yell.id)}</div>` : '<p class="text-muted mb-0">Belum ada yel-yel untuk tanggal ini.</p>'}</div></div>
        <div class="card"><div class="trial-hero">${statusHtml(worst)}</div><div class="trial-card-body"><h2 class="h6">Status 4M</h2><div class="trial-four">${TYPES.map(type => {
            const values = lines.map(line => lineJudgement(state,line.id).types[type]);
            const status = ['stop','henkaten','running','off'].find(value => values.includes(value)) || 'off';
            return `<button type="button" data-action="type-detail" data-id="${type}"><strong>${type.toUpperCase()}</strong>${statusHtml(status)}</button>`;
        }).join('')}</div></div><div class="trial-card-body"><h2 class="h6">Kejadian terakhir</h2></div>${latest.map(incidentRow).join('') || '<div class="empty"><p>Tidak ada kejadian yang perlu ditampilkan.</p></div>'}</div>
        <section class="trial-section"><h2>Semua line</h2><div class="trial-grid">${lines.map(lineCard).join('')}</div></section>`;
}

function lineDetail(id) {
    const line = state.lines.find(row => row.id === id && row.originId === state.originId);
    if (!line) return heading('Line tidak tersedia', 'Pilih origin yang sesuai, lalu buka menu Line.');
    const judgement = lineJudgement(state, id);
    const operators = plannedOperators(state).filter(row => row.lineId === id);
    const latest = state.incidents.filter(item => item.lineId === id).sort((a,b) => b.date.localeCompare(a.date));
    return heading(line.name, 'Detail line', `${button(line.off ? 'Jalankan line' : 'Matikan line', 'line-off', id)}${button('Catat abnormality','incident-create',id,'primary')}`) +
        `<div class="card"><div class="trial-hero">${statusHtml(judgement.status)}</div><div class="trial-positions">${line.positions.map(pos => {
            const employee = operators.find(row => row.posId === pos.id);
            return `<div class="trial-position"><strong>Pos ${escape(pos.label)}</strong>${escape(name('employees', employee?.employeeId))}</div>`;
        }).join('')}</div><div class="trial-card-body"><div class="trial-four">${TYPES.map(type => `<button type="button" data-action="incident-create" data-id="${id}" data-type="${type}">${type.toUpperCase()}${statusHtml(judgement.types[type])}</button>`).join('')}</div></div></div>
        <section class="trial-section"><h2>Abnormality line</h2><div class="card">${latest.map(incidentRow).join('') || '<div class="empty"><p>Belum ada abnormality.</p></div>'}</div></section>`;
}

function filterIncidents() {
    return currentIncidents().filter(item => (!filters.type || item.type === filters.type)
        && (!filters.category || item.category === filters.category)
        && (!filters.lineId || item.lineId === filters.lineId)
        && (!filters.from || today(item.date) >= filters.from) && (!filters.to || today(item.date) <= filters.to)
        && (!filters.search || `${item.abnormality} ${name('lines',item.lineId)}`.toLowerCase().includes(filters.search.toLowerCase()))
        && (!filters.stage || (filters.stage === 'done' ? incidentStage(item).done : filters.stage === 'approval' ? !incidentStage(item).done && Boolean(item.troubleshoot) : !item.troubleshoot)))
        .sort((a,b) => filters.sort === 'asc' ? a.date.localeCompare(b.date) : b.date.localeCompare(a.date));
}

function incidentFilters() {
    const dropdown = (key,label,options) => `<label>${label}<select class="form-select form-select-sm" data-filter="${key}">${option('','Semua',!filters[key])}${options.map(([value,label]) => option(value,label,filters[key] === value)).join('')}</select></label>`;
    return `<div class="trial-filter">${dropdown('lineId','Line',currentLines().map(line => [line.id,line.name]))}${dropdown('type','4M',TYPES.map(type=>[type,type.toUpperCase()]))}${dropdown('stage','Tahap',[['troubleshoot','Menunggu troubleshoot'],['approval','Menunggu approval'],['done','Selesai']])}
        <label>Dari<input class="form-control form-control-sm" type="date" data-filter="from" value="${escape(filters.from || '')}"></label><label>Sampai<input class="form-control form-control-sm" type="date" data-filter="to" value="${escape(filters.to || '')}"></label>
        <label>Cari<input class="form-control form-control-sm" data-filter="search" value="${escape(filters.search || '')}" type="search"></label>${button('Reset filter','filter-reset')}</div>`;
}

function historyPage() {
    const items = filterIncidents();
    const perPage = filters.perPage === 'all' ? items.length || 1 : Number(filters.perPage || 10);
    const pages = Math.max(1,Math.ceil(items.length / perPage));
    filters.page = Math.min(Number(filters.page || 1),pages);
    const shown = items.slice((filters.page - 1)*perPage, filters.page*perPage);
    return heading('History & Approval', 'Riwayat kasus trial', button('Export CSV','export-history')) + incidentFilters() +
        `<div class="trial-filter"><label>Tampilkan<select class="form-select form-select-sm" data-filter="perPage">${['10','25','50','all'].map(value=>option(value,value === 'all' ? 'Semua data' : value,(filters.perPage || '10') === value)).join('')}</select></label><label>Urutan tanggal<select class="form-select form-select-sm" data-filter="sort">${option('desc','Terbaru',filters.sort !== 'asc')}${option('asc','Terlama',filters.sort === 'asc')}</select></label></div>` +
        table(['Tanggal','Line / 4M','Abnormality','Status','Aksi'],shown.map(item => row([
            escape(dateLabel(item.date)), `${escape(name('lines',item.lineId))}<small class="d-block text-muted">${escape(item.type)}</small>`, escape(item.abnormality),stageBadge(item),button('Detail / Tangani','incident-detail',item.id),
        ]))) + `<div class="trial-actions mt-3"><small class="me-auto text-muted">${items.length} kejadian · halaman ${filters.page} / ${pages}</small>${button('Sebelumnya','history-page',String(Math.max(1,filters.page - 1)))}${button('Berikutnya','history-page',String(Math.min(pages,filters.page + 1)))}</div>`;
}

function paretoCard(title, values, collection, filterKey) {
    const total = values.reduce((sum,[,n])=>sum+n,0);
    let cumulative = 0;
    return `<section class="card"><div class="trial-card-body"><h2 class="h6 mb-0">${escape(title)}</h2></div><div class="trial-pareto">${values.map(([id,n]) => {
        cumulative += n;
        return `<button type="button" data-action="report-drill" data-id="${escape(id)}" data-key="${filterKey}"><span><strong>${escape(collection ? name(collection,id) : id.toUpperCase())}</strong><span>${n} · kumulatif ${Math.round(cumulative / total * 100)}%</span></span><div class="trial-bar"><i style="width:${n / total * 100}%"></i></div></button>`;
    }).join('') || '<p class="text-muted">Belum ada kejadian.</p>'}</div></section>`;
}

function reportPage() {
    const metrics = reportMetrics(filterIncidents());
    return heading('Report','Analisis masalah berulang',button('Export CSV','export-history')) + incidentFilters() +
        `<div class="kpis">${[['Kejadian',metrics.total],['Selesai',metrics.done],['Menunggu',metrics.pending],['Rata-rata selesai',metrics.meanHours === null ? '—' : `${metrics.meanHours.toFixed(1)} jam`]].map(([label,value])=>`<div class="kpi"><div class="k">${label}</div><div class="v">${value}</div></div>`).join('')}</div>`+
        `<div class="trial-grid">${paretoCard('Pareto 4M',metrics.types,null,'type')}${paretoCard('Pareto line',metrics.lines,'lines','lineId')}${paretoCard('Pareto kategori',metrics.categories,null,'category')}</div>`;
}

function planningPage() {
    const plans = state.planning.filter(plan=>currentLines().some(line=>line.id === plan.lineId));
    return heading('Planning','Penempatan operator per line dan shift',button('Buat planning','planning-new','','primary')) + table(['Line / shift','Periode','Operator','JP / MH','Aksi'],plans.map(plan=>row([
        `${escape(name('lines',plan.lineId))}<small class="d-block">${escape(name('shifts',plan.shiftId))}</small>`, `${escape(plan.from)} — ${escape(plan.to)}`,
        plan.assignments.map(a=>`<div>Pos ${escape(state.lines.find(line=>line.id===plan.lineId)?.positions.find(pos=>pos.id===a.posId)?.label)} · ${escape(name('employees',a.employeeId))}</div>`).join(''),
        `${escape(name('employees',plan.jpId))}<br>${escape(name('employees',plan.mhId))}`,
        `<div class="trial-actions">${button('Ubah','planning-edit',plan.id)}${button('Hapus','planning-delete',plan.id,'light-danger')}</div>`,
    ])));
}

function attendancePage(activeOnly = false) {
    const roster = plannedOperators(state);
    return heading(activeOnly ? 'Active Employee' : 'Attendance',`${today()} · ${name('shifts',state.shiftId)}`)+
        (!activeOnly ? `<div class="card"><div class="trial-card-body"><form id="trialScan" class="trial-filter mb-0"><label for="scanNpk">Scan kartu / ketik NPK<input class="form-control" id="scanNpk" name="npk" inputmode="numeric" maxlength="6" required placeholder="900001"></label><button class="btn btn-primary" type="submit">Tandai hadir</button></form></div></div>`:'')+
        table(['Karyawan','Line / Pos','Jabatan','Kehadiran','Aksi'],roster.filter(item => !activeOnly || state.attendance.some(a=>a.planId===item.planId && a.employeeId===item.employeeId && a.date===today() && !a.timeOut)).map(item=>{
            const employee=state.employees.find(row=>row.id===item.employeeId);
            const attendance=state.attendance.find(a=>a.planId===item.planId && a.employeeId===item.employeeId && a.date===today());
            const present=attendance && !attendance.timeOut;
            return row([`${escape(employee?.name)}<small class="d-block">${escape(employee?.npk)}</small>`,`${escape(name('lines',item.lineId))} · ${escape(item.posId ? state.lines.find(l=>l.id===item.lineId)?.positions.find(p=>p.id===item.posId)?.label : '—')}`,escape(item.role),badge(present ? `Hadir · ${new Date(attendance.timeIn).toLocaleTimeString('id-ID')}`:'Belum hadir',present ? 'success':'danger'),button(present?'Tandai keluar':'Tandai hadir','attendance',item.employeeId,'light',`data-plan="${item.planId}" data-present="${present?'false':'true'}"`)]);
        }));
}

const masterTitles = { origins:'Master Origin', masterLines:'Master Line', employees:'Master Employee', skills:'Skill / Job', minimumSkills:'Minimum Skill', management:'Henkaten Management', yells:'Yel-yel', themes:'Riwayat tema safety', standard:'Standard', opl:'OPL' };
function masterPage(section) {
    const collection = section==='masterLines'?'lines': ['standard','opl'].includes(section)?'documents':section;
    let items = state[collection].filter(item=>!item.originId || item.originId===state.originId);
    if (section==='origins') items=state.origins;
    if (collection==='documents') items=items.filter(item=>item.kind===section);
    let headers=['Nama','Rincian','Aksi'];
    const rows=items.map(item=>{
        let label=item.name, detail='';
        if (section==='origins') detail=badge(item.active?'Aktif':'Nonaktif',item.active?'success':'secondary');
        if (section==='masterLines') detail=`${item.positions.length} pos`;
        if (section==='employees') detail=`${escape(item.npk)} · ${escape(item.role)}<small class="d-block">${item.skillIds.map(id=>escape(name('skills',id))).join(', ')}</small>`;
        if (section==='skills') detail=`Level ${item.level}`;
        if (section==='minimumSkills') { label=`${name('lines',item.lineId)} · Pos ${state.lines.find(line=>line.id===item.lineId)?.positions.find(pos=>pos.id===item.posId)?.label}`; detail=escape(name('skills',item.skillId)); }
        if (section==='management') detail=`${escape(item.tableNo)} · ${escape(item.type)}`;
        if (section==='yells') { label=`Tanggal ${item.day}`; detail=escape(item.first); }
        if (section==='themes') detail=`${escape(item.from)} — ${escape(item.to)}`;
        if (collection==='documents') detail=button('Lihat dokumen','document',item.id);
        const actions=section==='origins'?button(item.active?'Nonaktifkan':'Aktifkan kembali','origin-status',item.id):masterButtons(collection,item.id);
        return row([escape(label),detail,actions]);
    });
    return heading(masterTitles[section],'',button('Tambah','master-new',section,'primary'))+table(headers,rows);
}

function matrixPage() {
    const skills=state.skills.filter(item=>item.originId===state.originId);
    return heading('Skill Matrix','Kompetensi karyawan dan dokumen matriks',button('Tambah dokumen','master-new','skillMatrix','primary'))+
        table(['Karyawan',...skills.map(skill=>`${skill.name} · L${skill.level}`),'Aksi'],currentEmployees().map(employee=>row([escape(employee.name),...skills.map(skill=>badge(employee.skillIds.includes(skill.id)?'Memenuhi':'—',employee.skillIds.includes(skill.id)?'success':'secondary')),button('Ubah skill','master-edit',employee.id,'light','data-collection="employees"')])) )+
        `<section class="trial-section"><h2>Dokumen Skill Matrix</h2><div class="card">${state.documents.filter(item=>item.kind==='skillMatrix' && item.originId===state.originId).map(item=>`<div class="trial-row"><strong class="trial-row-main">${escape(item.name)}</strong>${button('Lihat','document',item.id)}${masterButtons('documents',item.id)}</div>`).join('')||'<div class="empty"><p>Belum ada dokumen.</p></div>'}</div></section>`;
}

function render() {
    renderContext();
    const [section,id] = route();
    if (!state.origins.some(origin=>origin.id===state.originId && origin.active) && section!=='origins' && section!=='settings') {
        content.innerHTML=heading('Belum ada origin aktif','Pilih peran Admin, lalu aktifkan atau tambahkan origin di Master Origin.',`<a class="btn btn-primary btn-sm" href="#origins">Master Origin</a>`);
    } else if (section==='dashboard') content.innerHTML=dashboard();
    else if (section==='lines') content.innerHTML=heading('Line','Klik status 4M untuk mencatat abnormality')+`<div class="trial-grid">${currentLines().map(lineCard).join('')}</div>`;
    else if (section==='line') content.innerHTML=lineDetail(id);
    else if (section==='history') content.innerHTML=historyPage();
    else if (section==='report') content.innerHTML=reportPage();
    else if (section==='planning') content.innerHTML=planningPage();
    else if (section==='attendance' || section==='active') content.innerHTML=attendancePage(section==='active');
    else if (section==='skillMatrix') content.innerHTML=matrixPage();
    else if (masterTitles[section]) content.innerHTML=masterPage(section);
    else if (section==='settings') content.innerHTML=heading('Pengaturan')+`<div class="card"><div class="trial-card-body"><dl class="trial-detail-list"><dt>Perusahaan</dt><dd>${escape(state.settings.company)}</dd><dt>Ringkasan WA</dt><dd>${escape(state.settings.dailyAt)}</dd><dt>Pengingat masalah</dt><dd>${escape(state.settings.reminderHours)} jam</dd><dt>Pengiriman trial</dt><dd>Preview pesan di browser</dd></dl>${button('Ubah pengaturan','settings')}</div></div>`;
    else content.innerHTML=heading('Halaman tidak ditemukan')+'<a href="#dashboard">Kembali ke Dashboard</a>';
    content.setAttribute('aria-busy','false');
}

function incidentForm(lineId='',type='machine') {
    const lines=currentLines();
    if (!lines.length) throw new Error('Tambahkan line melalui Master Line terlebih dahulu.');
    openForm('Catat abnormality',select('lineId','Line',lines,lineId||lines[0].id,false)+select('type','4M',TYPES,type,false)+select('status','Status',['henkaten','stop'],'henkaten',false)+select('category','Kategori',['Safety Issue','Productivity Issue','Cost Issue','Quality Issue','Other'],'Productivity Issue',false)+select('period','Periode',['Planned','Unplanned'],'Unplanned',false)+select('managementId','Henkaten Table No.',state.management.filter(item=>item.originId===state.originId).map(item=>({id:item.id,name:`${item.tableNo} · ${item.name}`})))+textarea('abnormality','Abnormality')+select('approvalLevel','Approval sampai',LEVELS,'Manager',false)+attachmentsField(),async data=>change('incident.create',{...Object.fromEntries(data),attachments:await files()},'Abnormality trial tersimpan. Lanjutkan melalui History & Approval.'));
}

function attachmentButtons(attachments, group='incident') {
    return attachments?.length?`<div class="trial-actions my-3">${attachments.map((file,index)=>button(file.name,'attachment',String(index),'light',`data-group="${group}"`)).join('')}</div>`:'';
}

let viewedIncident;
function detailIncident(id) {
    const item=state.incidents.find(row=>row.id===id);
    if (!item) throw new Error('Kejadian tidak ditemukan.');
    viewedIncident=id;
    const details = [['Line',name('lines',item.lineId)],['Status',item.status.toUpperCase()],['4M',item.type.toUpperCase()],['Kategori',item.category],['Abnormality',item.abnormality],['Waktu',dateLabel(item.date)],['Pelapor',item.createdBy]];
    const troubleshooting=item.troubleshoot;
    const timeline=[['Abnormality dicatat',item.date,item.createdBy]];
    if (troubleshooting) timeline.push(['Troubleshoot dicatat',troubleshooting.date,troubleshooting.doneBy]);
    for (const level of LEVELS) if(item.approvals[level]) timeline.push([`Approval ${level}`,item.approvals[level].date,item.approvals[level].name]);
    if (!incidentStage(item).done) timeline.push([incidentStage(item).label,null,'Tahap saat ini']);
    const dl=rows=>`<dl class="trial-detail-list">${rows.map(([label,value])=>`<dt>${escape(label)}</dt><dd>${escape(value)}</dd>`).join('')}</dl>`;
    openForm('Detail abnormality',`${stageBadge(item)}<div class="trial-section">${dl(details)}${attachmentButtons(item.attachments)}</div><h3 class="h6 mt-4">Penanganan</h3>${troubleshooting?dl([['Troubleshoot',troubleshooting.description],['Result check',troubleshooting.resultCheck],['PIC Safety',troubleshooting.safetyPic],['Inspection report',troubleshooting.inspectionReport],['Part',troubleshooting.part],['Before / After',`${troubleshooting.before} / ${troubleshooting.after}`],['PIC Quality',troubleshooting.qualityPic],['Ditangani oleh',troubleshooting.doneBy]])+attachmentButtons(troubleshooting.attachments,'troubleshoot'):'<p class="text-muted">Belum ada troubleshoot.</p>'}
        <div class="trial-actions">${!troubleshooting?button('Tangani','troubleshoot',id,'primary'):!incidentStage(item).done?button('Approve','approve',id,'primary'):''}${button('Preview WA','wa',id)}</div>
        <h3 class="h6 mt-4">History</h3><ol class="trial-timeline">${timeline.map(([title,time,by])=>`<li><strong>${escape(title)}</strong><time>${escape(time?dateLabel(time):'Menunggu')} · ${escape(by)}</time></li>`).join('')}</ol>`,null);
}

function troubleshootForm(id) {
    openForm('Troubleshoot abnormality',textarea('description','Troubleshoot')+select('resultCheck','Result check',['ok','ng'],'ok',false)+field('safetyPic','PIC Safety','', 'text','required')+select('inspectionReport','Inspection report',['need','no need'],'no need',false)+field('part','Part')+select('before','Before treatment',['ok','ng'],'ng',false)+select('after','After treatment',['ok','ng'],'ok',false)+field('qualityPic','PIC Quality')+field('doneBy','Ditangani oleh',`${state.role} Trial`,'text','required')+attachmentsField(),async data=>change('incident.troubleshoot',{...Object.fromEntries(data),id,attachments:await files()},'Troubleshoot tersimpan. Ganti peran untuk mencoba approval berikutnya.'));
}

function planningForm(id='') {
    const existing=state.planning.find(row=>row.id===id);
    const line=state.lines.find(row=>row.id===existing?.lineId)||currentLines()[0];
    if (!line) throw new Error('Tambahkan line terlebih dahulu.');
    const start=new Date(),end=new Date();
    end.setDate(start.getDate()+(7-start.getDay())%7);
    const assignmentFields=lineId=>{
        const selected=state.lines.find(row=>row.id===lineId);
        return selected.positions.map(pos=>select(`pos-${pos.id}`,`Pos ${pos.label}`,currentEmployees().filter(emp=>['Operator','JP'].includes(emp.role)),existing?.assignments.find(a=>a.posId===pos.id)?.employeeId || '')).join('');
    };
    openForm(id?'Ubah planning':'Buat planning',select('lineId','Line',currentLines(),line.id,false)+select('shiftId','Shift',state.shifts,existing?.shiftId||state.shiftId,false)+field('from','Aktif mulai',existing?.from||today(start),'date','required')+field('to','Berakhir',existing?.to||today(end),'date','required')+select('jpId','JP',currentEmployees(),existing?.jpId)+select('mhId','MH',currentEmployees(),existing?.mhId)+`<div id="trialAssignments">${assignmentFields(line.id)}</div>`,async data=>{
        const chosen=state.lines.find(row=>row.id===data.get('lineId'));
        const payload={lineId:chosen.id,shiftId:data.get('shiftId'),from:data.get('from'),to:data.get('to'),jpId:data.get('jpId'),mhId:data.get('mhId'),assignments:chosen.positions.map(pos=>({posId:pos.id,employeeId:data.get(`pos-${pos.id}`)||''}))};
        if(id) payload.id=id;
        await change('planning.save',payload);
    },event=>{
        if(event.target.name!=='lineId') return;
        jQuery('#trialAssignments select').select2('destroy');
        $('#trialAssignments').innerHTML=assignmentFields(event.target.value);
        select2($('#trialAssignments'));
    });
}

function masterForm(section,id='') {
    const collection=section==='masterLines'?'lines':['standard','opl','skillMatrix'].includes(section)?'documents':section;
    const existing=state[collection].find(item=>item.id===id)||{};
    const originId=existing.originId||state.originId;
    let html='';
    if(!['yells','minimumSkills'].includes(collection)) html=field('name','Nama',existing.name,'text','required maxlength="100"');
    if(collection==='lines') html+=field('positionCount','Jumlah pos',existing.positions?.length||2,'number','min="1" max="50" required');
    if(collection==='employees') html+=field('npk','NPK',existing.npk,'text','pattern="[0-9]{6}" maxlength="6" required')+select('role','Jabatan',['Operator','JP','MH','LDR','SPV','MGR'],existing.role||'Operator',false)+select('skillIds','Skill',state.skills.filter(row=>row.originId===originId),existing.skillIds||[],false,true);
    if(collection==='skills') html+=field('level','Level',existing.level||1,'number','min="1" max="4" required');
    if(collection==='management') html+=field('tableNo','Table No.',existing.tableNo,'text','required')+select('type','4M',TYPES,existing.type||'machine',false);
    if(collection==='minimumSkills') {
        const line=currentLines().find(row=>row.id===existing.lineId)||currentLines()[0];
        if(!line) throw new Error('Tambahkan line terlebih dahulu.');
        const allPositions=currentLines().flatMap(l=>l.positions.map(pos=>({id:pos.id,name:`${l.name} · Pos ${pos.label}`})));
        html+=select('posId','Line / Pos',allPositions,existing.posId||line.positions[0].id,false)+select('skillId','Skill minimum',state.skills.filter(row=>row.originId===originId),existing.skillId);
    }
    if(collection==='yells') html+=field('day','Tanggal',existing.day||new Date().getDate(),'number','min="1" max="31" required')+textarea('first','Butir 1',existing.first)+textarea('second','Butir 2',existing.second)+textarea('third','Butir 3',existing.third);
    if(collection==='themes') html+=field('from','Mulai',existing.from||today(),'date','required')+field('to','Selesai',existing.to||today(),'date','required');
    if(collection==='documents') html+=attachmentsField()+`<small class="text-muted">${existing.file?`File saat ini ${escape(existing.file.name)}. Pilih file untuk mengganti.`:'Pilih satu dokumen.'}</small>`;
    openForm(id?'Ubah data':'Tambah data',html,async data=>{
        const record={...Object.fromEntries(data)};
        if(id) record.id=id;
        if(!['origins','yells','themes'].includes(collection)) record.originId=originId;
        if(collection==='employees') record.skillIds=data.getAll('skillIds');
        if(collection==='minimumSkills') record.lineId=state.lines.find(line=>line.positions.some(pos=>pos.id===record.posId))?.id;
        if(collection==='documents') {
            const selected=await files();
            if(selected.length>1) throw new Error('Pilih satu dokumen per data.');
            record.file=selected[0]||existing.file;
            record.kind=existing.kind||section;
            delete record.attachments;
        }
        await change('master.save',{collection,row:record});
    });
}

function confirm(title, message, callback, label='Lanjutkan') {
    openForm(title,`<p>${escape(message)}</p>`,callback,null,label);
}

function previewFile(file) {
    if(!file?.blob) throw new Error('File lokal tidak tersedia.');
    const url=URL.createObjectURL(file.blob);
    const body=file.type.startsWith('image/')?`<img src="${url}" alt="${escape(file.name)}" class="img-fluid">`:`<iframe class="trial-document-frame" src="${url}" sandbox="" title="${escape(file.name)}"></iframe>`;
    openForm(file.name,body+`<a class="btn btn-light btn-sm mt-3" href="${url}" download="${escape(file.name)}">Unduh</a>`,null);
    dialogUrls.push(url);
}

function waPreview(id) {
    const item=state.incidents.find(row=>row.id===id);
    const values=[['LINE',name('lines',item.lineId)],['LINE STATUS',item.status.toUpperCase()],['4M',item.type],['CATEGORY',item.category],['ABNORMALITY',item.abnormality],['TIME',dateLabel(item.date)],['PIC',item.createdBy]];
    if(item.troubleshoot) values.push(['TROUBLESHOOT',item.troubleshoot.description],['DONE BY',item.troubleshoot.doneBy],['RESULT CHECK',item.troubleshoot.resultCheck]);
    values.push(['PROGRESS',incidentStage(item).label]);
    const width=Math.max(...values.map(([key])=>key.length));
    const message=`------ AIIA HENKATEN ALERT ------\n\n${values.map(([key,value])=>`${key.padEnd(width)} : ${value}`).join('\n')}\n\n------ BY AISIN BISA ------`;
    openForm('Preview WhatsApp',`<p class="text-muted">Simulasi pesan untuk data trial.</p><pre class="trial-message">${escape(message)}</pre>`,null);
}

function exportHistory() {
    const rows=[['Tanggal','Line','4M','Status line','Abnormality','Tahap','Troubleshoot'],...filterIncidents().map(item=>[item.date,name('lines',item.lineId),item.type,item.status,item.abnormality,incidentStage(item).label,item.troubleshoot?.description||''])];
    const csv=rows.map(values=>values.map(value=>{
        let string=String(value);
        if(/^[=+\-@\t\r]/.test(string)) string=`'${string}`;
        return `"${string.replaceAll('"','""')}"`;
    }).join(',')).join('\r\n');
    const url=URL.createObjectURL(new Blob(['\uFEFF'+csv],{type:'text/csv;charset=utf-8'}));
    const link=document.createElement('a'); link.href=url; link.download='history-trial.csv'; link.click();
    setTimeout(()=>URL.revokeObjectURL(url),1000);
}

const actions={
    'incident-create':element=>incidentForm(element.dataset.id,element.dataset.type),
    'incident-detail':element=>detailIncident(element.dataset.id),
    'troubleshoot':element=>troubleshootForm(element.dataset.id),
    'approve':element=>confirm('Approval abnormality',`Setujui penanganan sebagai ${state.role}?`,()=>change('incident.approve',{id:element.dataset.id}),'Approve'),
    'wa':element=>waPreview(element.dataset.id),
    'planning-new':()=>planningForm(), 'planning-edit':element=>planningForm(element.dataset.id),
    'planning-delete':element=>confirm('Hapus planning','Hapus planning trial ini?',()=>change('planning.delete',{id:element.dataset.id}),'Hapus'),
    'master-new':element=>masterForm(element.dataset.id),
    'master-edit':element=>masterForm(element.dataset.collection,element.dataset.id),
    'master-delete':element=>confirm('Hapus data','Hapus data trial yang dipilih?',()=>change('master.delete',{collection:element.dataset.collection,id:element.dataset.id}),'Hapus'),
    'origin-status':element=>{
        const origin=state.origins.find(item=>item.id===element.dataset.id);
        confirm(origin.active?'Nonaktifkan origin':'Aktifkan origin',`${origin.name} akan ${origin.active?'dinonaktifkan':'diaktifkan'}.`,()=>change('origin.status',{id:origin.id,active:!origin.active}));
    },
    'line-off':element=>change('line.off',{id:element.dataset.id,off:!state.lines.find(item=>item.id===element.dataset.id).off}),
    'attendance':element=>change('attendance',{employeeId:element.dataset.id,planId:element.dataset.plan,present:element.dataset.present==='true'}),
    'filter-reset':()=>{filters={};render();},
    'history-page':element=>{filters.page=Number(element.dataset.id);render();},
    'report-drill':element=>{
        filters[element.dataset.key]=element.dataset.id;
        filters.page=1; location.hash='history'; render();
    },
    'export-history':()=>exportHistory(),
    'type-detail':element=>{
        const items=currentIncidents().filter(item=>item.type===element.dataset.id && !incidentStage(item).done);
        openForm(`Status ${element.dataset.id.toUpperCase()}`,items.map(incidentRow).join('')||'<p>Tidak ada problem terbuka.</p>',null);
    },
    'attachment':element=>{
        const item=state.incidents.find(row=>row.id===viewedIncident);
        previewFile((element.dataset.group==='troubleshoot'?item.troubleshoot.attachments:item.attachments)[Number(element.dataset.id)]);
    },
    'document':element=>previewFile(state.documents.find(item=>item.id===element.dataset.id).file),
    'yell-detail':element=>{
        const item=state.yells.find(row=>row.id===element.dataset.id);
        openForm('Yel-yel hari ini',`<ul>${[item.first,item.second,item.third].map(value=>`<li class="mb-3">${escape(value)}</li>`).join('')}</ul>`,null);
    },
    'briefing':()=>{
        const existing=state.briefing[state.originId]||{};
        openForm('Briefing shift',select('supervisor','Supervisor',currentEmployees(),existing.supervisor)+select('leader1','Leader 1',currentEmployees(),existing.leader1)+select('leader2','Leader 2',currentEmployees(),existing.leader2),data=>change('briefing',Object.fromEntries(data)));
    },
    'settings':()=>openForm('Pengaturan trial',field('company','Perusahaan',state.settings.company,'text','required')+field('dailyAt','Ringkasan WA',state.settings.dailyAt,'time','required')+field('reminderHours','Pengingat setelah (jam)',state.settings.reminderHours,'number','min="1" max="720" required'),data=>change('settings',Object.fromEntries(data))),
};

document.addEventListener('click',async event=>{
    const target=event.target.closest('[data-action]');
    if(!target) return;
    try { await actions[target.dataset.action]?.(target); }
    catch(error) { notify(error.message,true); }
});

document.addEventListener('change',async event=>{
    if(event.target.closest('#trialFields')) { changeForm?.(event); return; }
    const key=event.target.dataset.context;
    try {
        if(key) { await change('context',{[key]:event.target.value},''); return; }
        if(event.target.dataset.filter) {
            filters[event.target.dataset.filter]=event.target.value;
            if(event.target.dataset.filter!=='page') filters.page=1;
            render();
        }
    } catch(error) { notify(error.message,true); }
});

form.addEventListener('submit',async event=>{
    event.preventDefault();
    if(!submitForm) return;
    const save=$('#trialSave');
    save.disabled=true; save.setAttribute('aria-busy','true');
    $('#trialFormError').hidden=true;
    try { await submitForm(new FormData(form)); dialog.hide(); }
    catch(error) { $('#trialFormError').textContent=error.message; $('#trialFormError').hidden=false; }
    finally { save.disabled=false; save.removeAttribute('aria-busy'); }
});

document.addEventListener('submit',async event=>{
    if(event.target.id!=='trialScan') return;
    event.preventDefault();
    try { await change('attendance',{npk:new FormData(event.target).get('npk').trim(),present:true},'Kehadiran trial tercatat.'); }
    catch(error) { notify(error.message,true); }
});

$('#trialReset').addEventListener('click',()=>confirm('Reset trial','Semua percobaan dan lampiran di browser ini akan diganti dengan data contoh awal.',async()=>{
    state=await store.reset(); filters={}; location.hash='dashboard'; render(); notify('Data contoh berhasil diisi ulang.');
},'Reset trial'));
$('#trialTheme').addEventListener('click',()=>{
    const theme=document.documentElement.dataset.theme==='dark'?'light':'dark';
    document.documentElement.dataset.theme=theme; localStorage.setItem('tema',theme);
});
$('#trialMenu').addEventListener('click',event=>{event.preventDefault();$('#trialSidebar').classList.toggle('is-open');});
window.addEventListener('hashchange',()=>{
    const section=route()[0];
    if(section!==previousRoute && !['history','report'].includes(section)) filters={};
    previousRoute=section;
    $('#trialFeedback').innerHTML=''; $('#trialSidebar').classList.remove('is-open'); render();
});

try {
    store=await openTrialStore(document.body.dataset.trialAccount);
    state=await store.read(); render();
    store.subscribe(async()=>{
        try { state=await store.read(); render(); }
        catch(error) { notify(error.message,true); }
    });
    $('#trialDialog').addEventListener('hidden.bs.modal',()=>{
        for(const url of dialogUrls) URL.revokeObjectURL(url);
        dialogUrls=[];
    });
    window.addEventListener('pagehide',()=>store.close(),{once:true});
    window.addEventListener('pageshow',event=>{if(event.persisted) location.reload();});
} catch(error) {
    content.setAttribute('aria-busy','false');
    content.innerHTML=`<div class="alert alert-danger" role="alert">${escape(error.message)}</div>`;
    if(!store) $('#trialReset').disabled=true;
}
