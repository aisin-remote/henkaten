(() => {
    const layouts = JSON.parse(document.getElementById('machineMapLayouts').textContent);
    const line = document.getElementById('machineLine');
    const select = document.getElementById('machineMapObject');
    const key = document.getElementById('machineMapKey');
    const canvas = document.getElementById('machineMapCanvas');
    const preview = document.getElementById('machineMapPreview');
    const image = document.getElementById('machineMapImage');
    const svg = document.getElementById('machineMapObjects');
    const help = document.getElementById('machineMapHelp');
    let layout;
    function choose(value) {
        select.value = value;
        const object = layout?.objects.find(item => String(item.id) === value);
        key.value = object?.key || '';
        svg.querySelectorAll('[data-object-id]').forEach(rect => rect.setAttribute('aria-pressed', String(rect.dataset.objectId === value)));
        $(select).trigger('change.select2');
    }
    function reset(values = {}) {
        layout = layouts[line.value];
        select.replaceChildren(new Option('Tanpa tautan map', ''));
        svg.replaceChildren();
        canvas.hidden = !layout;
        preview.hidden = !layout;
        preview.open = false;
        select.disabled = !layout;
        help.textContent = layout ? 'Pilih dari daftar, atau buka denah di bawah. Boleh dikosongkan; satu objek untuk satu mesin.'
            : (line.value ? 'Objek map belum tersedia untuk denah line ini. Mesin tetap bisa disimpan tanpa tautan map.' : 'Pilih line terlebih dahulu.');
        if (layout) {
            image.src = layout.url;
            for (const object of layout.objects) {
                select.append(new Option(object.label, String(object.id)));
                const [x0,y0,x1,y1] = object.bounds;
                const rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
                for (const [attr,value] of Object.entries({x:x0*1000,y:y0*1000,width:(x1-x0)*1000,height:(y1-y0)*1000,tabindex:0,role:'button','aria-label':object.label,'data-object-id':object.id})) rect.setAttribute(attr,value);
                rect.addEventListener('click', () => choose(String(object.id)));
                rect.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); choose(String(object.id)); }
                });
                svg.append(rect);
            }
        }
        const selected = layout?.objects.find(object => String(object.id) === String(values.map_object_id) && object.key === values.map_key);
        if (values.map_key && !selected) help.textContent = 'Tautan lama tidak sesuai line atau denah saat ini. Pilih ulang objek, atau simpan tanpa tautan map.';
        choose(selected ? String(selected.id) : '');
    }
    $(line).on('change', () => reset());
    $(select).on('change', () => choose(select.value));
    window.machineMapPicker = {reset};
})();
