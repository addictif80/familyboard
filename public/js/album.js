// ============================================
// FamilyBoard - Albums photo
// ============================================

function albumOpenCreateModal() {
    document.getElementById('album-create-title').value = '';
    document.getElementById('album-create-description').value = '';
    openModal('album-create-modal');
}

async function albumCreate() {
    const title = document.getElementById('album-create-title').value.trim();
    const description = document.getElementById('album-create-description').value.trim();
    if (!title) { Dialog.toast('Le titre est obligatoire.', 'error'); return; }

    // Assistant de saisie : le bouton d'envoi n'a plus cet identifiant (repli sur un bouton détaché pour que le reste du code fonctionne inchangé).
    const btn = document.getElementById('album-create-save-btn') || document.createElement('button');
    btn.disabled = true;

    const result = await apiFetch(BASE_URL + '/api/albums', {
        method: 'POST',
        body: JSON.stringify({ title, description }),
    });

    if (result.success) {
        location.href = BASE_URL + '/albums/' + result.id;
    } else {
        Dialog.toast(result.error || "Erreur lors de la création.", 'error');
        btn.disabled = false;
    }
}

function albumOpenEditModal(id, title, description) {
    document.getElementById('album-edit-id').value = id;
    document.getElementById('album-edit-title').value = title;
    document.getElementById('album-edit-description').value = description;
    openModal('album-edit-modal');
}

async function albumSaveEdit() {
    const id = document.getElementById('album-edit-id').value;
    const title = document.getElementById('album-edit-title').value.trim();
    const description = document.getElementById('album-edit-description').value.trim();
    if (!title) { Dialog.toast('Le titre est obligatoire.', 'error'); return; }

    const result = await apiFetch(BASE_URL + '/api/albums/' + id, {
        method: 'POST',
        body: JSON.stringify({ title, description }),
    });

    if (result.success) {
        location.reload();
    } else {
        Dialog.toast(result.error || 'Erreur lors de la modification.', 'error');
    }
}

async function albumDelete(id) {
    const ok = await Dialog.confirm("Supprimer cet album et toutes ses photos ? Cette action est irréversible.");
    if (!ok) return;

    const result = await apiFetch(BASE_URL + '/api/albums/' + id + '/delete', { method: 'POST' });
    if (result.success) {
        location.href = BASE_URL + '/albums';
    } else {
        Dialog.toast(result.error || 'Erreur lors de la suppression.', 'error');
    }
}

function albumOpenShareModal(id, currentScheduleIds) {
    document.getElementById('album-share-id').value = id;
    const current = (currentScheduleIds || '').toString().split(',').filter(Boolean).map(Number);
    document.querySelectorAll('.album-share-child-cb').forEach(cb => {
        cb.checked = current.includes(parseInt(cb.value, 10));
    });
    openModal('album-share-modal');
}

async function albumSaveShare() {
    const id = document.getElementById('album-share-id').value;
    const scheduleIds = Array.from(document.querySelectorAll('.album-share-child-cb:checked')).map(cb => parseInt(cb.value, 10));

    const result = await apiFetch(BASE_URL + '/api/albums/' + id + '/share', {
        method: 'POST',
        body: JSON.stringify({ schedule_ids: scheduleIds }),
    });

    if (result.success) {
        location.reload();
    } else {
        Dialog.toast(result.error || 'Erreur lors du partage.', 'error');
    }
}

async function albumDeletePhoto(id, btn) {
    const ok = await Dialog.confirm('Supprimer cette photo ?');
    if (!ok) return;

    const result = await apiFetch(BASE_URL + '/api/albums/photos/' + id + '/delete', { method: 'POST' });
    if (result.success) {
        btn.closest('.album-photo').remove();
    } else {
        Dialog.toast(result.error || 'Erreur lors de la suppression.', 'error');
    }
}

function albumViewPhoto(src) {
    document.getElementById('album-lightbox-img').src = src;
    openModal('album-lightbox');
}

// ---- Public share link (admin only) ----

function albumOpenPublicLinkModal(albumId, link) {
    document.getElementById('album-public-link-album-id').value = albumId;
    const inactive = document.getElementById('album-public-link-inactive');
    const active = document.getElementById('album-public-link-active');

    if (link) {
        inactive.style.display = 'none';
        active.style.display = 'block';
        document.getElementById('album-public-link-url').value = link.url || (BASE_URL + '/album/' + link.token);
        document.getElementById('album-public-link-allow-upload').checked = Number(link.allow_upload) === 1;
    } else {
        inactive.style.display = 'block';
        active.style.display = 'none';
        document.getElementById('album-public-link-allow-upload-new').checked = false;
    }
    openModal('album-public-link-modal');
}

async function albumGeneratePublicLink() {
    const albumId = document.getElementById('album-public-link-album-id').value;
    const allowUpload = document.getElementById('album-public-link-allow-upload-new').checked;

    const result = await apiFetch(BASE_URL + '/api/albums/' + albumId + '/public-link', {
        method: 'POST',
        body: JSON.stringify({ allow_upload: allowUpload }),
    });

    if (result.success) {
        albumOpenPublicLinkModal(albumId, result.link);
        Dialog.toast('Lien public généré.', 'success');
    } else {
        Dialog.toast(result.error || 'Erreur lors de la génération du lien.', 'error');
    }
}

async function albumToggleAllowUpload() {
    const albumId = document.getElementById('album-public-link-album-id').value;
    const allowUpload = document.getElementById('album-public-link-allow-upload').checked;

    const result = await apiFetch(BASE_URL + '/api/albums/' + albumId + '/public-link/update', {
        method: 'POST',
        body: JSON.stringify({ allow_upload: allowUpload }),
    });
    if (!result.success) {
        Dialog.toast(result.error || 'Erreur lors de la mise à jour.', 'error');
    }
}

async function albumRevokePublicLink() {
    const ok = await Dialog.confirm('Révoquer ce lien public ? Il ne fonctionnera plus.');
    if (!ok) return;

    const albumId = document.getElementById('album-public-link-album-id').value;
    const result = await apiFetch(BASE_URL + '/api/albums/' + albumId + '/public-link/revoke', { method: 'POST' });
    if (result.success) {
        albumOpenPublicLinkModal(albumId, null);
        Dialog.toast('Lien révoqué.', 'success');
    } else {
        Dialog.toast(result.error || 'Erreur lors de la révocation.', 'error');
    }
}

function albumCopyPublicLink() {
    const input = document.getElementById('album-public-link-url');
    input.select();
    navigator.clipboard?.writeText(input.value).then(() => Dialog.toast('Lien copié.', 'success'));
}

// ---- Portée d'affichage dans l'onglet Photos du mur ----

async function albumSetWallScope(albumId, scope) {
    const r = await apiFetch(BASE_URL + '/api/albums/' + albumId + '/wall-scope', {
        method: 'POST',
        body: JSON.stringify({ scope: scope || null }),
    });
    if (r.success) {
        Dialog.toast(scope ? 'Album affiché sur le mur.' : 'Album retiré du mur.', 'success');
    } else {
        Dialog.toast(r.error || 'Erreur.', 'error');
    }
}

// ---- Partage vers le mur familial ----

function openShareToWallModal(photoId) {
    document.getElementById('share-to-wall-photo-id').value = photoId;
    document.getElementById('share-to-wall-caption').value = '';
    document.getElementById('share-to-wall-scope').value = 'personal';
    openModal('album-share-to-wall-modal');
}

async function confirmShareToWall() {
    const photoId = document.getElementById('share-to-wall-photo-id').value;
    const caption = document.getElementById('share-to-wall-caption').value.trim();
    const scope = document.getElementById('share-to-wall-scope').value;
    const r = await apiFetch(BASE_URL + '/api/wall/share-photo', {
        method: 'POST',
        body: JSON.stringify({ photo_id: photoId, caption, scope }),
    });
    if (r.success) {
        closeModal('album-share-to-wall-modal');
        Dialog.toast(r.pending ? 'Publication envoyée à l\'administrateur pour validation.' : 'Photo partagée sur le mur !');
    } else {
        Dialog.toast(r.error || 'Erreur.', 'error');
    }
}
