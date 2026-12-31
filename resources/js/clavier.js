/* ── Le clavier ne doit jamais cacher ce que l'on est en train d'écrire ─────────────────────────
 *
 * Sur téléphone, le clavier recouvre le bas de l'écran. Dès qu'il s'ouvre sur un champ de texte :
 *  • sa hauteur est publiée dans la variable CSS --kb (le live remonte sa barre de discussion d'autant) ;
 *  • ailleurs (commentaires d'une publication…), le champ est ramené au milieu de la partie visible.
 */
const estChamp = (el) => !!el?.matches?.('textarea, input:not([type]), input[type=text], input[type=search], input[type=email], input[type=tel], input[type=number], input[type=url], input[type=password]');

export function registerClavier() {
    const vv = window.visualViewport;
    if (! vv) return;
    let avant = 0;

    const ajuster = () => {
        // Hauteur réellement affichée : sur les téléphones un peu anciens, 100vh passe sous la barre du navigateur
        document.documentElement.style.setProperty('--ecran', window.innerHeight + 'px');
        const champ = document.activeElement;
        const cache = Math.round(window.innerHeight - vv.height - vv.offsetTop);
        const hauteur = estChamp(champ) && cache > 80 ? cache : 0;
        document.documentElement.style.setProperty('--kb', hauteur + 'px');
        if (hauteur && hauteur !== avant && ! champ.closest('.lv-actions, .wa')) champ.scrollIntoView({ block: 'center', behavior: 'smooth' });
        avant = hauteur;
    };

    ajuster();
    window.addEventListener('resize', ajuster);
    vv.addEventListener('resize', ajuster);
    vv.addEventListener('scroll', ajuster);
    document.addEventListener('focusout', () => setTimeout(ajuster, 150));

    // « Commenter » : on amène le champ sous les yeux et on y place le curseur
    window.attasaVoirCommentaire = (racine) => setTimeout(() => {
        const champ = racine.querySelector('[data-comment-input]');
        if (! champ || champ.offsetParent === null) return;
        champ.focus({ preventScroll: true });
        champ.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }, 320);
}
