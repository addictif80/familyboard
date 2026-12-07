// Module Notes (façon Apple Notes) — liste (notes/index.php) + éditeur (notes/show.php).

async function createNote() {
    const res = await apiFetch(BASE_URL + '/api/notes', { method: 'POST', body: JSON.stringify({}) });
    if (res.success) {
        window.location.href = BASE_URL + '/notes/' + res.id;
    } else {
        Dialog.toast(res.error || 'Erreur lors de la création.', 'error');
    }
}

(function initNoteEditor() {
    const container = document.querySelector('.note-editor-container');
    if (!container) return;

    const noteId = container.dataset.noteId;
    const titleInput = document.getElementById('note-title-input');
    const statusEl = document.getElementById('note-save-status');
    let editor = null;
    let saveTimer = null;

    document.addEventListener('DOMContentLoaded', function () {
        if (typeof Quill === 'undefined') return;
        editor = new Quill('#note-quill-editor', {
            theme: 'snow',
            placeholder: 'Écrivez votre note…',
            modules: { toolbar: [['bold', 'italic', 'underline'], [{ list: 'ordered' }, { list: 'bullet' }], ['link'], ['clean']] },
        });
        editor.on('text-change', scheduleSave);
    });

    titleInput.addEventListener('input', scheduleSave);

    function scheduleSave() {
        if (statusEl) statusEl.textContent = '...';
        clearTimeout(saveTimer);
        saveTimer = setTimeout(saveNote, 800);
    }

    async function saveNote() {
        const payload = {
            title: titleInput.value,
            content: editor ? editor.root.innerHTML : '',
        };
        const res = await apiFetch(BASE_URL + '/api/notes/' + noteId, { method: 'POST', body: JSON.stringify(payload) });
        if (statusEl) statusEl.textContent = res.success ? 'Enregistré' : 'Erreur';
        if (statusEl && res.success) {
            setTimeout(() => { if (statusEl.textContent === 'Enregistré') statusEl.textContent = ''; }, 2000);
        }
    }

    window.toggleNotePin = async function () {
        const res = await apiFetch(BASE_URL + '/api/notes/' + noteId + '/pin', { method: 'POST', body: JSON.stringify({}) });
        if (res.success) window.location.reload();
    };

    window.saveNoteShare = async function () {
        const ids = Array.from(document.querySelectorAll('.note-member-cb:checked')).map(cb => parseInt(cb.value, 10));
        const res = await apiFetch(BASE_URL + '/api/notes/' + noteId + '/share', { method: 'POST', body: JSON.stringify({ member_ids: ids }) });
        if (res.success) {
            closeModal('note-share-modal');
            Dialog.toast('Partage mis à jour.', 'success');
            setTimeout(() => window.location.reload(), 600);
        } else {
            Dialog.toast(res.error || 'Erreur.', 'error');
        }
    };

    window.deleteNote = async function () {
        const ok = await Dialog.confirm('Supprimer définitivement cette note ?');
        if (!ok) return;
        const res = await apiFetch(BASE_URL + '/api/notes/' + noteId + '/delete', { method: 'POST', body: JSON.stringify({}) });
        if (res.success) {
            window.location.href = BASE_URL + '/notes';
        } else {
            Dialog.toast(res.error || 'Erreur.', 'error');
        }
    };
})();
