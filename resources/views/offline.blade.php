<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F97316">
    <title>Hors ligne – {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#fff7ed;color:#1f2937;text-align:center}
        @media (prefers-color-scheme:dark){body{background:#111827;color:#f3f4f6}.card{background:#1f2937!important}p{color:#9ca3af!important}}
        .card{max-width:420px;background:#fff;border-radius:24px;padding:40px 28px;box-shadow:0 10px 40px rgba(249,115,22,.18)}
        img{width:88px;height:88px;border-radius:22px}
        h1{font-size:1.4rem;margin:20px 0 8px}
        p{margin:0 0 24px;color:#6b7280;line-height:1.5}
        button{appearance:none;border:0;border-radius:999px;background:linear-gradient(135deg,#fb923c,#ea580c);color:#fff;font-weight:700;font-size:1rem;padding:14px 32px;cursor:pointer}
    </style>
</head>
<body>
    <main class="card">
        <img src="/icons/icon-192.png" alt="">
        <h1>Vous êtes hors ligne</h1>
        <p>{{ config('app.name') }} a besoin d'Internet pour afficher vos amis, vos messages et les lives. Vérifiez votre connexion : la page se rechargera toute seule dès qu'elle reviendra.</p>
        <button type="button" onclick="location.reload()">Réessayer</button>
    </main>
    <script>
        addEventListener('online', () => location.reload());
    </script>
</body>
</html>
