// ============================================
// FamilyBoard - Assistant de migration (calendrier, contacts, listes)
// ============================================

async function importMigrationCalendar() {
    const url = document.getElementById('migration-ical-url').value.trim();
    const name = document.getElementById('migration-ical-name').value.trim() || 'Calendrier importé';
    const status = document.getElementById('migration-ical-status');
    if (!url) { status.textContent = 'Collez un lien iCal.'; return; }

    status.textContent = 'Import en cours…';
    const r = await apiFetch(`${BASE_URL}/api/calendar/caldav`, {
        method: 'POST',
        body: JSON.stringify({ name, url, color: '#9B59B6' }),
    });
    status.textContent = r.success
        ? `Calendrier importé ! Retrouvez-le dans le Calendrier.`
        : (r.error || "Impossible d'importer ce lien — vérifiez qu'il s'agit bien d'un lien iCal (.ics).");
}

async function importMigrationContacts() {
    const input = document.getElementById('migration-vcf-file');
    const status = document.getElementById('migration-vcf-status');
    if (!input.files.length) { status.textContent = 'Choisissez un fichier .vcf.'; return; }

    const form = new FormData();
    form.append('file', input.files[0]);
    status.textContent = 'Import en cours…';
    const res = await fetch(`${BASE_URL}/api/contacts/import-vcf`, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: form,
    });
    const r = await res.json();
    status.textContent = r.success
        ? `${r.count} contact(s) importé(s) ! Retrouvez-les dans Contacts.`
        : (r.error || "Erreur lors de l'import.");
}

async function importMigrationList() {
    const listId = document.getElementById('migration-list-select').value;
    const text = document.getElementById('migration-list-text').value;
    const status = document.getElementById('migration-list-status');
    if (!text.trim()) { status.textContent = 'Collez au moins une ligne.'; return; }

    status.textContent = 'Import en cours…';
    const r = await apiFetch(`${BASE_URL}/api/tasks/list/${listId}/bulk-import`, {
        method: 'POST',
        body: JSON.stringify({ text }),
    });
    status.textContent = r.success
        ? `${r.count} élément(s) ajouté(s) !`
        : (r.error || "Erreur lors de l'import.");
    if (r.success) document.getElementById('migration-list-text').value = '';
}

// ── Fichier .ics : aperçu (rien n'est écrit) puis import après confirmation ──
async function postMigrationIcs(dryRun) {
    const input = document.getElementById('migration-ics-file');
    const form = new FormData();
    form.append('file', input.files[0]);
    form.append('dry_run', dryRun ? '1' : '');
    form.append('color', document.getElementById('migration-ics-color').value);
    const res = await fetch(`${BASE_URL}/api/calendar/import-ics`, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: form });
    return res.json();
}

async function previewMigrationIcs() {
    const input = document.getElementById('migration-ics-file');
    const status = document.getElementById('migration-ics-status');
    const box = document.getElementById('migration-ics-preview');
    box.style.display = 'none';
    if (!input.files.length) { status.textContent = 'Choisissez un fichier .ics.'; return; }
    status.textContent = 'Analyse en cours…';
    let r;
    try { r = await postMigrationIcs(true); } catch (e) { status.textContent = "Impossible de lire ce fichier."; return; }
    if (!r.success) { status.textContent = r.error || 'Fichier non reconnu.'; return; }
    status.textContent = '';
    const s = r.stats || {};
    document.getElementById('migration-ics-summary').textContent =
        `${r.events} événement(s) trouvé(s) : ${r.to_create} à ajouter, ${r.duplicates} déjà présent(s) (ignorés).`;
    const notes = [];
    if (s.recurring_simplified) notes.push(`${s.recurring_simplified} événement(s) récurrent(s) repris avec leur répétition.`);
    if (s.recurring_complex) notes.push(`${s.recurring_complex} événement(s) à récurrence complexe (par exemple « toutes les 2 semaines ») : importés une seule fois, sans leur répétition.`);
    if (s.exdate_ignored) notes.push(`${s.exdate_ignored} série(s) avec des dates exclues : ces exceptions ne sont pas reprises.`);
    if (s.overrides_ignored) notes.push(`${s.overrides_ignored} occurrence(s) modifiée(s) d'une série ignorée(s).`);
    if (s.cancelled) notes.push(`${s.cancelled} événement(s) annulé(s) ignoré(s).`);
    if (s.unknown_tz) notes.push(`${s.unknown_tz} événement(s) avec un fuseau horaire inconnu : l'heure est gardée telle quelle.`);
    if (s.invalid) notes.push(`${s.invalid} événement(s) illisible(s) ignoré(s).`);
    const ul = document.getElementById('migration-ics-notes');
    ul.innerHTML = '';
    notes.forEach(n => { const li = document.createElement('li'); li.textContent = n; ul.appendChild(li); });
    document.getElementById('migration-ics-confirm').disabled = r.to_create === 0;
    box.style.display = '';
}

async function confirmMigrationIcs() {
    const status = document.getElementById('migration-ics-status');
    const btn = document.getElementById('migration-ics-confirm');
    btn.disabled = true;
    status.textContent = 'Import en cours…';
    let r;
    try { r = await postMigrationIcs(false); } catch (e) { status.textContent = "Erreur pendant l'import."; btn.disabled = false; return; }
    if (!r.success) { status.textContent = r.error || "Erreur pendant l'import."; btn.disabled = false; return; }
    status.textContent = `${r.created} événement(s) importé(s) ! Retrouvez-les dans le Calendrier.`;
    document.getElementById('migration-ics-preview').style.display = 'none';
}
