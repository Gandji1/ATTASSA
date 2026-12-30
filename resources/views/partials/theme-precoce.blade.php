{{-- Pages sans compte : la couleur déjà choisie sur ce téléphone s'applique avant l'affichage (pas d'éclair orange). --}}
<script>
    (function () {
        try {
            var t = JSON.parse(localStorage.getItem('attasa_theme'));
            if (!/^[a-z-]{2,20}$/.test(t)) return;
            document.documentElement.setAttribute('data-theme', t);
            document.querySelector('meta[name="theme-color"]').content = t.indexOf('dark') === 0 ? '#000000' : '#FFFFFF';
        } catch (e) {}
    })();
</script>
