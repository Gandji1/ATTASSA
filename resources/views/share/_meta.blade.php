{{-- Balises lues par Facebook, WhatsApp, X et Telegram quand ils récupèrent la page.
     $titre, $texte, $image et $lien sont fournis par la vue appelante. --}}
<meta property="og:site_name"   content="{{ config('app.name') }}">
<meta property="og:type"        content="{{ $type ?? 'article' }}">
<meta property="og:url"         content="{{ $lien }}">
<meta property="og:title"       content="{{ $titre }}">
<meta property="og:description" content="{{ $texte }}">
<meta property="og:locale"      content="fr_FR">
<meta property="og:image"       content="{{ $image }}">
<meta property="og:image:secure_url" content="{{ $image }}">
<meta property="og:image:type"  content="image/jpeg">
<meta property="og:image:width"  content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt"   content="{{ $titre }}">

<meta name="twitter:card"        content="summary_large_image">
<meta name="twitter:title"       content="{{ $titre }}">
<meta name="twitter:description" content="{{ $texte }}">
<meta name="twitter:image"       content="{{ $image }}">

<link rel="canonical" href="{{ $lien }}">
