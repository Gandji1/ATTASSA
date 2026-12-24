/* ── Booster une publication : la fenêtre complète, comme sur Facebook ─────────────────────────────
 *
 * Cinq étapes, toutes visibles (rien n'est caché dans un repli) :
 *   1. l'objectif (être vu, faire réagir, recevoir des messages, vendre, gagner des abonnés) ;
 *   2. le public : pays, région, ville, catégories de personnes, centres d'intérêt, genre, âge,
 *      avec l'audience estimée recalculée à chaque choix ;
 *   3. le nombre de personnes à toucher, qui propose le budget correspondant ;
 *   4. le budget et la durée, plus le bouton WhatsApp ;
 *   5. un récapitulatif avant de payer.
 *
 * Si un boost tourne déjà sur la publication, on le dit : l'argent et le temps s'AJOUTENT à ce qui reste.
 */

const xof = (v) => Math.round(v).toLocaleString('fr-FR');

/** 2 880 minutes → « 2 jours », 90 → « 1 h 30 ». */
function dureeLisible(min) {
    min = Math.max(0, Math.round(min));
    const j = Math.floor(min / 1440), h = Math.floor((min % 1440) / 60), m = min % 60;
    const bouts = [];
    if (j) bouts.push(j + (j > 1 ? ' jours' : ' jour'));
    if (h) bouts.push(h + ' h');
    if (m && !j) bouts.push(m + ' min');
    return bouts.join(' ') || '0 min';
}

export function registerBoostModal() {
    // url : adresse d'envoi (par défaut celle d'une publication ; une annonce Marketplace a la sienne)
    window.openBoost = function (postId, url) {
        const src = document.querySelector('.boost-open');
        const myPhone = src?.dataset.phone || '';
        const min = parseInt(src?.dataset.min || '200', 10);
        const cpm = parseFloat(src?.dataset.cpm || '1000') || 1000;   // prix pour 1 000 affichages
        document.getElementById('boost-modal')?.remove();

        const presetsBudget = [min, 100, 500, 1000, 5000, 20000].filter((v, i, a) => v >= min && a.indexOf(v) === i).slice(0, 6);
        const presetsPortee = [1000, 5000, 20000, 100000];
        const durations = [[30, '30 minutes'], [60, '1 heure'], [180, '3 heures'], [720, '12 heures'], [1440, '1 jour'],
            [2880, '2 jours'], [4320, '3 jours'], [10080, trad('7 jours')], [20160, '14 jours'], [43200, '30 jours']];

        const el = document.createElement('div');
        el.id = 'boost-modal';
        el.style.cssText = 'position:fixed;inset:0;z-index:99998;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center;padding:1rem;overflow:auto';
        el.innerHTML = `<div class="card card-body boost-sheet" role="dialog" aria-modal="true" aria-label=trad("Booster la publication")>
            <h3 class="font-bold text-lg mb-1">Booster ${url ? 'cette annonce' : 'cette publication'}</h3>
            <p class="text-sm text-muted mb-2">Elle sera montrée à plus de monde, signalée « Sponsorisé », et démarre tout de suite après le paiement. Ce qui n'est pas diffusé vous est rendu.</p>

            <div id="boost-encours" hidden class="boost-note mb-3"></div>

            <div class="boost-step"><p class="boost-step-t"><span>1</span> Votre objectif</p>
                <div id="boost-obj" class="flex flex-wrap gap-1.5"><span class="text-sm text-muted">Chargement…</span></div>
                <p class="text-[11px] text-muted mt-1" id="boost-obj-hint"></p>
            </div>

            <div class="boost-step"><p class="boost-step-t"><span>2</span> Qui doit voir la publication ?</p>
                <div id="boost-target-body" class="text-sm text-muted">Chargement des options…</div>
                <div class="boost-aud mt-2" id="boost-aud">Public : <b>tout le monde</b></div>
            </div>

            <div class="boost-step"><p class="boost-step-t"><span>3</span> Combien de personnes voulez-vous toucher ?</p>
                <div class="flex gap-1.5 flex-wrap mb-2" id="boost-portee-presets">${presetsPortee.map((v) => `<button type="button" class="quick-ask" data-v="${v}">${xof(v)}</button>`).join('')}</div>
                <label class="text-xs text-muted">Nombre de personnes (facultatif)
                    <input id="boost-portee" type="number" inputmode="numeric" min="1" step="100" class="input-field w-full" placeholder="Ex. 5 000"></label>
                <p class="text-[11px] text-muted mt-1" id="boost-portee-hint">Indiquez un nombre : le budget nécessaire est calculé pour vous.</p>
            </div>

            <div class="boost-step"><p class="boost-step-t"><span>4</span> Budget et durée</p>
                <div class="flex gap-1.5 flex-wrap mb-2" id="boost-presets">${presetsBudget.map((v) => `<button type="button" class="quick-ask" data-v="${v}">${xof(v)} XOF</button>`).join('')}</div>
                <label class="text-xs text-muted">Budget (XOF, minimum ${xof(min)})
                    <input id="boost-budget" type="number" inputmode="numeric" min="${min}" step="1" value="${Math.max(min, 1000)}" class="input-field w-full"></label>
                <label class="text-xs text-muted mt-2 block">Durée de diffusion
                    <select id="boost-days" class="input-field w-full">${durations.map(([m, l]) => `<option value="${m}" ${m === 1440 ? 'selected' : ''}>${l}</option>`).join('')}</select></label>
                <div class="mt-3 border rounded-lg p-3" style="border-color:var(--c-border)">
                    <label class="flex items-center gap-2 text-sm font-semibold" style="cursor:pointer"><input type="checkbox" id="boost-wa-on"> Recevoir des messages sur WhatsApp</label>
                    <p class="text-[11px] text-muted mt-1">Un bouton vert « Écrire sur WhatsApp » s'affiche sous votre publication sponsorisée.</p>
                    <div id="boost-wa-box" hidden class="mt-2">
                        <label class="text-xs text-muted">Votre numéro WhatsApp (avec l'indicatif du pays)
                            <input id="boost-wa-number" type="tel" inputmode="tel" class="input-field w-full" placeholder="+229 97 00 00 00" value="${myPhone}"></label>
                        <label class="text-xs text-muted mt-2 block">Message d'accueil (facultatif)
                            <input id="boost-wa-msg" class="input-field w-full" maxlength="160" placeholder=trad("Bonjour, je suis intéressé(e)")></label>
                    </div>
                </div>
            </div>

            <div class="boost-step boost-recap"><p class="boost-step-t"><span>5</span> Récapitulatif</p>
                <ul id="boost-recap" class="text-sm space-y-1"></ul>
            </div>

            <p class="text-sm text-red-600 mt-1" id="boost-err" hidden></p>
            <div class="flex gap-2 mt-3">
                <button type="button" class="btn-primary flex-1" id="boost-go">Booster maintenant</button>
                <button type="button" class="btn-ghost" id="boost-cancel">Annuler</button>
            </div>
        </div>`;
        document.body.appendChild(el);

        const q = (s) => el.querySelector(s);
        const budget = q('#boost-budget'), duree = q('#boost-days'), portee = q('#boost-portee');
        const recap = q('#boost-recap'), err = q('#boost-err'), audBox = q('#boost-aud');
        let objectif = 'reach', objectifs = [], audienceEstimee = null, enCours = null;

        // ── Récapitulatif : tout ce qui va être payé et diffusé, en clair ──
        const majRecap = () => {
            const b = parseFloat(budget.value) || 0, m = parseInt(duree.value, 10);
            const affichages = Math.max(1, Math.round(b / cpm * 1000));
            const o = objectifs.find((x) => x.key === objectif);
            const fin = new Date(Date.now() + (enCours ? enCours.minutes_restantes + m : m) * 60000);
            const lignes = [
                ['Objectif', o ? o.label : '—'],
                [trad('Public'), audienceEstimee ? audienceEstimee.summary : trad('Tout le monde')],
                [trad('Affichages estimés'), '≈ ' + xof(affichages)],
                [enCours ? trad('Budget après rechargement') : trad('Budget'), xof(enCours ? enCours.budget + b : b) + ' XOF'],
                [enCours ? trad('Durée totale restante') : trad('Durée'), dureeLisible(enCours ? enCours.minutes_restantes + m : m)],
                [trad('Fin de diffusion'), fin.toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })],
            ];
            recap.innerHTML = lignes.map(([k, v]) => `<li class="flex justify-between gap-3"><span class="text-muted">${k}</span><b style="text-align:right">${v}</b></li>`).join('');
            // Le nombre de personnes visé, rapporté au budget saisi
            if (portee.value) {
                const voulu = parseInt(portee.value, 10) || 0;
                const conseille = Math.max(min, Math.round(voulu / 1000 * cpm));
                q('#boost-portee-hint').innerHTML = voulu
                    ? `Pour toucher environ <b>${xof(voulu)}</b> personnes, il faut à peu près <b>${xof(conseille)} XOF</b>.`
                      + (b < conseille ? trad(' Votre budget actuel est en dessous.') : trad(' Votre budget suffit.'))
                    : '';
            }
        };

        // ── Étape 1 : objectifs ──
        const dessinerObjectifs = () => {
            q('#boost-obj').innerHTML = objectifs.map((o) => `<button type="button" class="quick-ask${o.key === objectif ? ' is-on' : ''}" data-obj="${o.key}">${o.label}</button>`).join('');
            const o = objectifs.find((x) => x.key === objectif);
            q('#boost-obj-hint').textContent = o ? o.hint : '';
            q('#boost-obj').querySelectorAll('[data-obj]').forEach((b) => b.addEventListener('click', () => { objectif = b.dataset.obj; dessinerObjectifs(); majRecap(); }));
        };

        // ── Étape 2 : public ──
        const chips = (g, list) => list.map((o) => `<label class="interest-chip" title="${(o.hint || '').replace(/"/g, '')}"><input type="checkbox" data-g="${g}" value="${o.key}"><span>${o.label}</span></label>`).join('');
        const construireAudience = () => {
            const a = {};
            ['countries', 'regions', 'categories', 'interests'].forEach((g) => {
                const v = [...el.querySelectorAll(`input[data-g="${g}"]:checked`)].map((i) => i.value);
                if (v.length) a[g] = v;
            });
            const genre = q('#boost-gender')?.value; if (genre && genre !== 'all') a.gender = genre;
            const amin = q('#boost-amin')?.value, amax = q('#boost-amax')?.value, ville = q('#boost-city')?.value.trim();
            if (amin) a.age_min = parseInt(amin, 10);
            if (amax) a.age_max = parseInt(amax, 10);
            if (ville) a.cities = [ville];
            return a;
        };
        let minuteur = null, seq = 0;
        const estimer = () => {
            clearTimeout(minuteur);
            minuteur = setTimeout(async () => {
                const a = construireAudience(), n = ++seq;
                if (!Object.keys(a).length) { audienceEstimee = null; audBox.innerHTML = 'Public : <b>tout le monde</b>'; majRecap(); return; }
                audBox.textContent = 'Calcul de l\'audience…';
                try {
                    const r = await fetch('/ads/audience-estimate', {
                        method: 'POST', credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                        body: JSON.stringify({ audience: a }),
                    });
                    if (n !== seq) return;
                    const d = await r.json();
                    audienceEstimee = d;
                    audBox.innerHTML = `Public visé : <b>${d.summary}</b><br>Audience estimée : <b>${d.match_label} personne${d.match >= 2 || d.match_label === 'moins de 20' ? 's' : ''}</b> <span class="text-[11px] text-muted">sur ${Number(d.targetable).toLocaleString('fr-FR')} membres ciblables</span>`;
                    majRecap();
                } catch (e) { audBox.textContent = trad('Audience : estimation indisponible.'); }
            }, 400);
        };

        fetch('/ads/targeting-options', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => r.json())
            .then((o) => {
                objectifs = o.objectives || [];
                dessinerObjectifs();
                const body = q('#boost-target-body');
                body.className = 'space-y-3';
                body.innerHTML = `
                    <div><p class="text-xs font-semibold mb-1">Pays</p><div class="flex flex-wrap gap-1.5">${chips('countries', o.countries)}</div></div>
                    <div><p class="text-xs font-semibold mb-1">Région</p><div class="flex flex-wrap gap-1.5">${chips('regions', o.regions)}</div>
                        <label class="text-xs text-muted mt-2 block">Ou une ville précise<input id="boost-city" class="input-field w-full" placeholder="Ex. Cotonou" maxlength="60"></label></div>
                    <div><p class="text-xs font-semibold mb-1">Catégorie de personnes</p><div class="flex flex-wrap gap-1.5">${chips('categories', o.categories)}</div></div>
                    <div><p class="text-xs font-semibold mb-1">Centres d'intérêt <span class="font-normal text-muted">(choisis à l'inscription ou déduits de ce que les membres regardent)</span></p>
                        <div class="flex flex-wrap gap-1.5">${chips('interests', o.interests)}</div></div>
                    <div class="grid grid-cols-3 gap-2">
                        <label class="text-xs text-muted">Genre<select id="boost-gender" class="input-field w-full"><option value="all">Tous</option><option value="female">Femmes</option><option value="male">Hommes</option></select></label>
                        <label class="text-xs text-muted">Âge min.<input id="boost-amin" type="number" min="13" max="90" class="input-field w-full" placeholder="18"></label>
                        <label class="text-xs text-muted">Âge max.<input id="boost-amax" type="number" min="13" max="90" class="input-field w-full" placeholder="65"></label>
                    </div>
                    <p class="text-[11px] text-muted">Sans choix, tout le monde peut voir la publication. Seuls les membres qui ont accepté la publicité personnalisée entrent dans un public ciblé.</p>`;
                body.addEventListener('input', estimer);
                body.addEventListener('change', estimer);
            })
            .catch(() => { q('#boost-target-body').textContent = trad('Options indisponibles pour le moment.'); });

        // ── Boost déjà en cours : le temps et l'argent s'ajoutent (publication ou annonce) ──
        {
            const etatUrl = url ? url.replace(/\/boost$/, '/boost/en-cours') : `/posts/${postId}/boost/en-cours`;
            fetch(etatUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => (r.ok ? r.json() : null))
                .then((d) => {
                    if (!d?.en_cours) return;
                    enCours = d;
                    const box = q('#boost-encours');
                    box.hidden = false;
                    box.innerHTML = `<b>Un boost tourne déjà ${url ? 'sur cette annonce' : 'sur cette publication'}.</b><br>
                        Budget retenu : <b>${xof(d.budget)} XOF</b> · il reste <b>${dureeLisible(d.minutes_restantes)}</b> de diffusion.<br>
                        Ce que vous ajoutez ici <b>s'additionne</b> : le temps s'ajoute au temps qui reste et le budget au budget en cours. Rien n'est interrompu.`;
                    q('#boost-go').textContent = trad('Recharger ce boost');
                    majRecap();
                })
                .catch(() => {});
        }

        // ── Liaisons ──
        el.querySelectorAll('#boost-presets button').forEach((b) => b.addEventListener('click', () => { budget.value = b.dataset.v; majRecap(); }));
        el.querySelectorAll('#boost-portee-presets button').forEach((b) => b.addEventListener('click', () => {
            portee.value = b.dataset.v;
            budget.value = Math.max(min, Math.round(parseInt(b.dataset.v, 10) / 1000 * cpm));
            majRecap();
        }));
        portee.addEventListener('input', () => {
            const v = parseInt(portee.value, 10) || 0;
            if (v > 0) budget.value = Math.max(min, Math.round(v / 1000 * cpm));
            majRecap();
        });
        budget.addEventListener('input', majRecap);
        duree.addEventListener('change', majRecap);
        majRecap();

        const waOn = q('#boost-wa-on'), waBox = q('#boost-wa-box');
        waOn.addEventListener('change', () => { waBox.hidden = !waOn.checked; if (waOn.checked) q('#boost-wa-number').focus(); });

        const fermer = () => el.remove();
        el.addEventListener('click', (e) => { if (e.target === el) fermer(); });
        q('#boost-cancel').onclick = fermer;

        q('#boost-go').onclick = async () => {
            err.hidden = true;
            const b = parseFloat(budget.value);
            if (!(b >= min)) { err.textContent = `Le budget minimum est de ${xof(min)} XOF.`; err.hidden = false; return; }
            const audience = construireAudience();
            let wa, waMsg;
            if (waOn.checked) {
                wa = q('#boost-wa-number').value.trim();
                waMsg = q('#boost-wa-msg').value.trim();
                if (!/^\+?[\d\s().-]{8,20}$/.test(wa)) { err.textContent = 'Écrivez votre numéro WhatsApp avec l\'indicatif du pays (ex. +229 97 00 00 00).'; err.hidden = false; return; }
            }
            const btn = q('#boost-go'); btn.disabled = true;
            try {
                const r = await window.act(url || `/posts/${postId}/boost`, 'POST', {
                    budget: b,
                    duration_minutes: parseInt(duree.value, 10),
                    objective: objectif,
                    reach_goal: parseInt(portee.value, 10) || undefined,
                    audience: Object.keys(audience).length ? audience : undefined,
                    whatsapp_number: wa, whatsapp_message: waMsg,
                });
                fermer();
                const recharge = enCours || (r?.topups_count > 0);
                window.toast?.(recharge
                    ? trad('Boost rechargé : le temps et le budget se sont ajoutés à ce qui restait.')
                    : (r?.status === 'active' ? trad('Boost en ligne ! Suivez les résultats dans « Mes boosts ».') : trad('Boost reçu : il démarre après un court examen.')), 'success');
                setTimeout(() => { location.href = '/ads/boosts'; }, 1200);
            } catch (e) {
                err.textContent = e?.message || 'Le boost n\'a pas pu être créé.';
                err.hidden = false; btn.disabled = false;
            }
        };
    };
}
