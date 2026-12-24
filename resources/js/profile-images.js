/*
 * Changement de photo de profil / photo de couverture.
 *
 * Avant : un fetch() sans en-tête Accept ni gestion d'erreur. Une photo de téléphone
 * (souvent > 5 Mo) était refusée par le serveur (validation → redirection) sans le moindre
 * message : la photo « ne changeait pas ». Désormais :
 *  - l'image est réduite et recompressée dans le navigateur avant l'envoi (rapide en 4G) ;
 *  - l'état « Envoi en cours… » est visible, puis un message clair en cas d'échec ;
 *  - toutes les photos de l'utilisateur affichées sur la page (en-tête, menu, profil) sont mises à jour.
 */

const MAX_SIDE = { avatar: 1600, cover: 2400 };

/** Réduit l'image à $max pixels de côté et la ré-encode en JPEG ; renvoie le fichier d'origine si impossible. */
async function shrink(file, max) {
    if (!file.type.startsWith('image/') || file.type === 'image/gif' || file.type === 'image/svg+xml') return file;
    try {
        const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const ratio = Math.min(1, max / Math.max(bmp.width, bmp.height));
        const w = Math.max(1, Math.round(bmp.width * ratio)), h = Math.max(1, Math.round(bmp.height * ratio));
        const canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h);   // PNG transparent → fond blanc en JPEG
        ctx.drawImage(bmp, 0, 0, w, h);
        bmp.close?.();
        const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', 0.88));
        if (!blob || blob.size >= file.size && ratio === 1) return file;
        return new File([blob], (file.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
    } catch {
        return file;   // navigateur sans createImageBitmap : le serveur redimensionne de toute façon
    }
}

function notify(message, type) {
    if (typeof window.toast === 'function') window.toast(message, type);
    else alert(message);
}

/**
 * @param {HTMLInputElement} input  champ fichier
 * @param {'avatar'|'cover'} kind
 */
window.uploadProfileImage = async function (input, kind) {
    const original = input.files && input.files[0];
    if (!original) return;
    const label  = input.closest('label');
    const target = document.querySelector(kind === 'cover' ? '[data-profile-cover]' : '[data-profile-avatar]');
    const url    = kind === 'cover' ? '/profile/cover' : '/profile/avatar';
    const textNode = label && label.lastChild && label.lastChild.nodeType === 3 ? label.lastChild : null;
    const originalText = textNode ? textNode.textContent : null;

    label?.classList.add('opacity-60', 'pointer-events-none');
    if (textNode && kind === 'cover') textNode.textContent = '\n            ⏳ Envoi en cours…\n        ';
    if (target) target.style.opacity = '.55';

    try {
        const file = await shrink(original, MAX_SIDE[kind]);
        const fd = new FormData();
        fd.append(kind, file, file.name);

        const res = await fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: fd,
            credentials: 'same-origin',
        });

        let data = {};
        try { data = await res.json(); } catch { /* réponse non JSON */ }

        if (!res.ok) {
            const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
            const msg = first || data.message
                || (res.status === 413 ? trad('Image trop lourde.')
                : res.status === 419 ? trad('Votre session a expiré : rechargez la page puis réessayez.')
                : res.status === 429 ? 'Trop d\'envois : patientez un instant puis réessayez.'
                : 'Échec de l\'envoi (erreur ' + res.status + ').');
            throw new Error(msg);
        }

        const newUrl = kind === 'cover' ? data.cover_url : data.avatar_url;
        if (!newUrl) throw new Error('Le serveur n\'a pas renvoyé l\'adresse de la nouvelle image.');

        if (kind === 'cover') {
            if (target) target.src = newUrl;
        } else {
            // La photo de l'utilisateur apparaît à plusieurs endroits (profil, barre du haut, menus)
            document.querySelectorAll('[data-profile-avatar], [data-me-avatar]').forEach(img => { img.src = newUrl; });
        }
        notify(kind === 'cover' ? trad('Photo de couverture mise à jour') : trad('Photo de profil mise à jour'), 'success');
    } catch (e) {
        notify(e.message || 'Impossible d\'envoyer l\'image.', 'error');
    } finally {
        if (target) target.style.opacity = '';
        label?.classList.remove('opacity-60', 'pointer-events-none');
        if (textNode && originalText !== null) textNode.textContent = originalText;
        input.value = '';   // permet de re-choisir la même photo
    }
};
