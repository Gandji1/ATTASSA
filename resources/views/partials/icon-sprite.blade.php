{{-- Toutes les icônes de l'application, une seule fois par page (environ 5 ko compressés).
     Chaque <x-icon> n'écrit plus qu'une référence : c'est ce qui rend les pages légères, y compris
     les cartes de publication chargées au défilement, qui retrouvent ici les icônes dont elles ont besoin. --}}
@php
    static $sprite = null;
    if ($sprite === null) {
        $jeu = require resource_path('icons.php');
        $sprite = '';
        foreach ($jeu as $cle => $tr) {
            $sprite .= '<symbol id="i-'.$cle.'" viewBox="0 0 24 24">'.$tr.'</symbol>';
        }
    }
@endphp
<svg xmlns="http://www.w3.org/2000/svg" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true" focusable="false"><defs>{!! $sprite !!}</defs></svg>
