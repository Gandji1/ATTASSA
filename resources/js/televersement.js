/**
 * Publication rapide des vidéos.
 * Dès que le fichier est choisi : il est allégé sur le téléphone (quand le navigateur le permet et que cela fait gagner
 * du temps), puis envoyé par morceaux pendant que le membre écrit. Une coupure ne fait renvoyer que le dernier morceau.
 * Au moment de publier, il ne reste que l'identifiant à transmettre. Rien n'est jamais bloquant : si l'allègement
 * échoue, le fichier d'origine part tel quel.
 */
const Ko = 1024;
const Mo = 1024 * 1024;
const BASE = '/televersements';

const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const erreur = (message, extra = {}) => Object.assign(new Error(message), extra);
const retourReseau = () => new Promise((r) => (navigator.onLine ? r() : window.addEventListener('online', () => r(), { once: true })));

/** Faut-il faire passer ce fichier par l'envoi préparé ? (vidéos toujours ; gros audios et documents aussi) */
export function aPreparer(file) {
    if (!window.XMLHttpRequest || !window.fetch || !file?.size) return false;
    if (file.type.startsWith('image/')) return false;
    return file.type.startsWith('video') || file.size > 8 * Mo;
}

/** Réglages d'allègement selon l'usage : petit côté en pixels et débit vidéo. */
function profil(genre, qualite, duree) {
    if (genre === 'reel') return qualite === 'fhd' ? { cote: 1080, debit: 3_500_000 } : { cote: 720, debit: 1_800_000 };
    // Publication : selon la qualité de diffusion choisie (le serveur fait ensuite la version finale)
    if (qualite === 'fhd') return { cote: 1080, debit: 4_500_000 };
    if (qualite === 'hd') return { cote: 720, debit: 2_300_000 };
    if (qualite === 'eco') return { cote: 360, debit: 600_000 };
    return { cote: 480, debit: duree > 180 ? 650_000 : 900_000 };
}

/* ── Envoi par morceaux ─────────────────────────────────────────────────────────────── */

function requete(methode, url, corps, { entetes = {}, suivi, poignee } = {}) {
    return new Promise((ok, ko) => {
        const x = new XMLHttpRequest();
        x.open(methode, url);
        x.setRequestHeader('Accept', 'application/json');
        x.setRequestHeader('X-CSRF-TOKEN', window.csrfToken || '');
        Object.entries(entetes).forEach(([k, v]) => x.setRequestHeader(k, v));
        if (suivi) x.upload.onprogress = (e) => suivi(e.loaded);
        x.timeout = methode === 'PUT' ? 180000 : 45000;
        const fin = () => { poignee?.requetes.delete(x); };
        x.onload = () => {
            fin();
            let d = {}; try { d = JSON.parse(x.responseText); } catch {}
            if (x.status >= 200 && x.status < 300) return ok(d);
            ko(erreur(d.message || (x.status === 419 ? 'Votre session a expiré : rechargez la page.' : 'Erreur pendant l\'envoi.'), { statut: x.status, recu: d.recu }));
        };
        x.onerror = x.ontimeout = () => { fin(); ko(erreur('Connexion perdue pendant l\'envoi.', { statut: 0 })); };
        x.onabort = () => { fin(); ko(erreur('Envoi annulé.', { annule: true })); };
        poignee?.requetes.add(x);
        x.send(corps);
    });
}

/** Ce qui doit partir : un fichier déjà complet, ou le flux que produit l'allègement au fur et à mesure. */
class Source {
    constructor(blob = null) {
        this.blob = blob || new Blob([]);
        this.attente = [];
        this.complet = !!blob;
        this.reveil = null;
    }

    ajouter(octets) { this.attente.push(octets.slice()); this.reveil?.(); }
    fermer() { this.complet = true; this.reveil?.(); }
    abandonner() { this.abandon = true; this.reveil?.(); }

    lire() {
        if (this.attente.length) { this.blob = new Blob([this.blob, ...this.attente]); this.attente = []; }
        return this.blob;
    }

    nouveaute() { return new Promise((r) => { this.reveil = () => { this.reveil = null; r(); }; }); }
}

async function envoyer(source, nom, poignee) {
    let id = null;
    let envoye = 0;
    let bloc = 1 * Mo;
    let essais = 0;

    const creer = async () => {
        const d = await requete('POST', BASE, JSON.stringify({ nom }), { entetes: { 'Content-Type': 'application/json' }, poignee });
        id = d.id; envoye = 0; poignee.id = id;
    };

    for (;;) {
        if (poignee.annule || source.abandon) throw erreur('Envoi annulé.', { annule: true, id });
        try {
            if (!id) await creer();
            const blob = source.lire();
            const reste = blob.size - envoye;
            if (!source.complet && reste < bloc) { await source.nouveaute(); continue; }
            if (reste > 0) {
                const morceau = blob.slice(envoye, envoye + bloc);
                const debut = performance.now();
                const d = await requete('PUT', `${BASE}/${id}?position=${envoye}`, morceau, {
                    entetes: { 'Content-Type': 'application/octet-stream' }, poignee,
                    suivi: (n) => { poignee.octets = envoye + n; poignee.signaler(); },
                });
                // Morceaux de 4 secondes environ : petits sur un réseau faible, gros sur un bon réseau
                const duree = Math.max(0.2, (performance.now() - debut) / 1000);
                if (morceau.size === bloc) bloc = Math.round(Math.min(6 * Mo, Math.max(256 * Ko, (bloc / duree) * 4)));
                envoye = d.recu; essais = 0;
                poignee.octets = envoye; poignee.signaler();
                continue;
            }
            await requete('POST', `${BASE}/${id}/terminer`, JSON.stringify({ taille: blob.size, nom }), { entetes: { 'Content-Type': 'application/json' }, poignee });
            return { id, taille: blob.size };
        } catch (e) {
            if (e.annule) throw e;
            if (e.statut === 409 && e.recu !== undefined) { envoye = e.recu; continue; }
            if (e.statut === 404 && id && ++essais <= 3) { id = null; continue; }
            if (e.statut && e.statut < 500 && e.statut !== 408 && e.statut !== 429) throw e;
            if (++essais > (e.statut >= 500 && !id ? 3 : 25)) throw e;
            bloc = Math.max(256 * Ko, Math.round(bloc / 2));
            await retourReseau();
            await pause(Math.min(20000, 800 * 2 ** Math.min(essais, 5)));
            if (id) { try { envoye = (await requete('GET', `${BASE}/${id}`, null, { poignee })).recu; } catch {} }
        }
    }
}

function effacer(id) {
    if (!id) return;
    fetch(`${BASE}/${id}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': window.csrfToken || '', Accept: 'application/json' }, keepalive: true }).catch(() => {});
}

/* ── Allègement sur le téléphone (WebCodecs) ────────────────────────────────────────── */

/**
 * Prépare la version allégée. Renvoie null quand ce n'est pas possible ou pas utile (on envoie alors l'original),
 * sinon { source, lancer(), estimation, annuler() }.
 */
async function preparerAllegement(file, genre, qualite, surAvance) {
    if (!file.type.startsWith('video') || file.size < 6 * Mo || !window.VideoEncoder || !window.VideoDecoder) return null;
    const mb = await import('mediabunny');
    const input = new mb.Input({ source: new mb.BlobSource(file), formats: mb.ALL_FORMATS });
    const video = await input.getPrimaryVideoTrack();
    if (!video || !(await video.canDecode())) return null;
    const duree = await input.computeDuration();
    if (!duree || !isFinite(duree)) return null;
    const l = await video.getDisplayWidth();
    const h = await video.getDisplayHeight();
    const p = profil(genre, qualite, duree);
    const estimation = Math.round(((p.debit + 96000) * duree) / 8);
    if (estimation > file.size * 0.7) return null;   // déjà léger : le recoder ferait perdre du temps et de la qualité

    const echelle = Math.min(1, p.cote / Math.min(l, h));
    const pair = (n) => Math.max(2, Math.round((n * echelle) / 2) * 2);
    const largeur = pair(l);
    const hauteur = pair(h);
    if (!(await mb.canEncodeVideo('avc', { width: largeur, height: hauteur, bitrate: p.debit }))) return null;
    const son = await input.getPrimaryAudioTrack();

    const source = new Source();
    const output = new mb.Output({
        format: new mb.Mp4OutputFormat({ fastStart: 'fragmented' }),
        target: new mb.AppendOnlyStreamTarget(new WritableStream({ write: (octets) => { source.ajouter(octets); } })),
    });
    const conversion = await mb.Conversion.init({
        input, output, showWarnings: false,
        video: { width: largeur, height: hauteur, fit: 'fill', codec: 'avc', bitrate: p.debit, forceTranscode: true },
        audio: { codec: 'aac' },
    });
    // Jamais de vidéo sans son ni d'image manquante : au moindre doute on envoie l'original
    const perdu = conversion.discardedTracks.some((d) => d.track === video || (son && d.track === son));
    if (!conversion.isValid || perdu) return null;

    return {
        source,
        estimation,
        annuler() { conversion.cancel().catch(() => {}); },
        async lancer() {
            let dernier = performance.now();
            const veille = setInterval(() => { if (performance.now() - dernier > 60000) conversion.cancel().catch(() => {}); }, 5000);
            conversion.onProgress = (v) => { dernier = performance.now(); surAvance(v); };
            try { await conversion.execute(); } finally { clearInterval(veille); }
            source.fermer();
        },
    };
}

/* ── Préparation complète ───────────────────────────────────────────────────────────── */

/**
 * @returns {{ promesse: Promise<{id:string}>, suivre(fn): void, etat(): {etape:string, pct:number}, annuler(): void, allege(): Blob|null }}
 */
export function preparer(file, { genre = 'post', qualite = 'hd' } = {}) {
    const ecouteurs = new Set();
    const poignee = { id: null, annule: false, octets: 0, requetes: new Set(), signaler: () => signaler() };
    let etape = 'preparation';
    let avance = 0;
    let estimation = file.size;
    let avecAllegement = false;
    let pct = 0;
    let source = null;
    let allegement = null;
    let allege = null;

    function signaler() {
        if (etape !== 'pret' && etape !== 'echec') {
            const total = source?.complet ? source.lire().size : (avance > 0.1 ? Math.max(source?.lire().size || 0, source.lire().size / avance) : estimation);
            const envoi = total ? Math.min(1, poignee.octets / total) : 0;
            const v = avecAllegement ? 0.3 * avance + 0.69 * envoi : 0.99 * envoi;
            pct = Math.max(pct, Math.min(99, Math.round(v * 100)));
            etape = avecAllegement && avance < 1 ? 'preparation' : 'envoi';
        }
        ecouteurs.forEach((f) => f({ etape, pct }));
    }

    const travail = async () => {
        try { allegement = await preparerAllegement(file, genre, qualite, (v) => { avance = v; signaler(); }); }
        catch (e) { console.warn('Allègement indisponible', e); allegement = null; }
        if (poignee.annule) throw erreur('Envoi annulé.', { annule: true });

        if (allegement) {
            avecAllegement = true;
            estimation = allegement.estimation;
            source = allegement.source;
            const nom = file.name.replace(/\.[^.]*$/, '') + '.mp4';
            const envoi = envoyer(source, nom, poignee);
            envoi.catch(() => {});
            try {
                await allegement.lancer();
                avance = 1; allege = new File([source.lire()], nom, { type: 'video/mp4' });
                return await envoi;
            } catch (e) {
                if (poignee.annule) throw erreur('Envoi annulé.', { annule: true });
                if (source.complet) throw e;   // l'allègement a réussi : c'est l'envoi qui a échoué
                console.warn('Allègement abandonné', e);
                source.abandonner();
                poignee.requetes.forEach((x) => x.abort());
                await envoi.catch(() => {});
                effacer(poignee.id);
                Object.assign(poignee, { id: null, octets: 0 });
            }
        }
        avecAllegement = false; estimation = file.size; etape = 'envoi';
        source = new Source(file);
        return await envoyer(source, file.name, poignee);
    };

    const promesse = travail().then(
        (r) => { etape = 'pret'; pct = 100; signaler(); return r; },
        (e) => { etape = 'echec'; effacer(poignee.id); signaler(); throw e; },
    );
    promesse.catch(() => {});

    return {
        promesse,
        suivre(f) { ecouteurs.add(f); f({ etape, pct }); },
        etat: () => ({ etape, pct }),
        allege: () => allege,
        annuler() {
            if (poignee.annule) return;
            poignee.annule = true;
            allegement?.annuler();
            source?.abandonner();
            poignee.requetes.forEach((x) => x.abort());
            effacer(poignee.id);
        },
    };
}

/** La publication elle-même, avec l'avancement de ce qui reste à envoyer (photos, texte). */
export function publier(url, donnees, suivi) {
    return new Promise((ok, ko) => {
        const x = new XMLHttpRequest();
        x.open('POST', url);
        x.setRequestHeader('Accept', 'application/json');
        x.setRequestHeader('X-CSRF-TOKEN', window.csrfToken || '');
        x.upload.onprogress = (e) => { if (e.lengthComputable) suivi?.(e.loaded / e.total); };
        x.onload = () => {
            let data = {}; try { data = JSON.parse(x.responseText); } catch {}
            ok({ ok: x.status >= 200 && x.status < 300, status: x.status, data });
        };
        x.onerror = () => ko(erreur('Connexion perdue pendant l\'envoi : réessayez.'));
        x.send(donnees);
    });
}

/** Avertit avant de quitter la page tant qu'une publication est en cours. Renvoie la fonction qui lève l'avertissement. */
export function retenirLaPage() {
    const f = (e) => { e.preventDefault(); e.returnValue = ''; };
    window.addEventListener('beforeunload', f);
    return () => window.removeEventListener('beforeunload', f);
}

export function libelleEtape(etape) {
    const t = window.trad || ((s) => s);
    return etape === 'preparation' ? t('Préparation de la vidéo…') : etape === 'envoi' ? t('Envoi…') : etape === 'pret' ? t('Prête à publier') : t('Publication…');
}
