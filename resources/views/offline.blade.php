<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#FFFFFF">
    <title>{{ __('Hors ligne –') }} {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root{--c:249,115,22}
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:rgba(var(--c),.07);color:#1f2937;text-align:center}
        @media (prefers-color-scheme:dark){body{background:#111827;color:#f3f4f6}.card{background:#1f2937!important}p{color:#9ca3af!important}}
        .card{max-width:420px;background:#fff;border-radius:24px;padding:40px 28px;box-shadow:0 10px 40px rgba(var(--c),.18)}
        img{width:88px;height:88px;border-radius:22px}
        h1{font-size:1.4rem;margin:20px 0 8px}
        p{margin:0 0 24px;color:#6b7280;line-height:1.5}
        .list{margin:0 0 24px;padding:0;list-style:none;text-align:left}
        .list a{display:flex;justify-content:space-between;gap:12px;padding:12px 14px;border-radius:14px;text-decoration:none;color:inherit;background:rgba(var(--c),.08);margin-bottom:8px;font-weight:600}
        .list small{color:#9ca3af;font-weight:400;white-space:nowrap}
        h2{font-size:1rem;margin:0 0 10px;text-align:left}
        button{appearance:none;border:0;border-radius:999px;background:linear-gradient(135deg,rgb(var(--c)),rgb(var(--c)));color:#fff;font-weight:700;font-size:1rem;padding:14px 32px;cursor:pointer}
    </style>
    <script>
        // La couleur choisie dans l'application (mémorisée sur le téléphone)
        try {
            var t = JSON.parse(localStorage.getItem('attasa_theme')) || 'orange';
            var c = {blue:'24,119,242', green:'22,163,74', purple:'124,58,237', rose:'225,29,72', teal:'13,148,136'}[t.replace('dark-', '')];
            if (c) document.documentElement.style.setProperty('--c', c);
            if (t.indexOf('dark') === 0) document.querySelector('meta[name="theme-color"]').content = '#000000';
        } catch (e) {}
    </script>
</head>
<body>
    <main class="card">
        <img src="/icons/icon-192.png" alt="">
        <h1>{{ __('Vous êtes hors ligne') }}</h1>
        <p>{{ __('Cette page n\'est pas disponible sans connexion : vous ne l\'avez pas encore ouverte avec du réseau (les pages vues restent 7 jours), ou elle nécessite Internet (messages, paiements, lives en direct). La page se rechargera toute seule dès que la connexion reviendra.') }}</p>
        <section id="cached" hidden>
            <h2>{{ __('Disponible hors ligne') }}</h2>
            <ul class="list" id="cached-list"></ul>
        </section>
        <button type="button" onclick="location.reload()">{{ __('Réessayer') }}</button>
    </main>
    <script>
        addEventListener('online', () => location.reload());
        // Pages vues (7 jours) ou préchargées (1 h), copies conservées par le mode hors ligne
        (async () => {
            try {
                const c = await caches.open('attasa-offline-pages');
                const rows = [];
                for (const req of await c.keys()) {
                    const res = await c.match(req, { ignoreVary: true });
                    const ts = Number(res && res.headers.get('x-attasa-cached-at'));
                    const left = Math.round((res.headers.get('x-attasa-seen') === '1' ? 10080 : 60) - (Date.now() - ts) / 60000);
                    if (!ts || left <= 0 || !(res.headers.get('content-type') || '').includes('text/html')) continue;
                    rows.push({ url: req.url, left, title: decodeURIComponent(res.headers.get('x-attasa-title') || '') || new URL(req.url).pathname });
                }
                if (!rows.length) return;
                rows.sort((a, b) => (new URL(a.url).pathname === '/' ? -1 : 0) - (new URL(b.url).pathname === '/' ? -1 : 0) || b.left - a.left);
                const ul = document.getElementById('cached-list');
                for (const r of rows.slice(0, 12)) {
                    const a = document.createElement('a'); a.href = r.url;
                    const t = document.createElement('span'); t.textContent = r.title.replace(/\s*[–-]\s*Attasa$/, '');
                    const m = document.createElement('small'); m.textContent = 'encore ' + (r.left >= 1440 ? Math.floor(r.left / 1440) + ' j' : r.left + ' min');
                    a.append(t, m); const li = document.createElement('li'); li.appendChild(a); ul.appendChild(li);
                }
                document.getElementById('cached').hidden = false;
            } catch (e) {}
        })();
    </script>
</body>
</html>
