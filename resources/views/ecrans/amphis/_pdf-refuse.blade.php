{{-- Le navigateur a envoyé le PDF, mais le serveur ne l'a pas pris (trop lourd, ou réseau coupé) : sans ce message, on croit le fichier choisi. --}}
@error('pdfs.'.$id)
    <p class="w-full text-sm text-danger" role="alert" data-test="pdf-refuse">Ce PDF n’est pas arrivé. Il est peut-être trop lourd ({{ (int) \App\Domaines\Reglages\Reglages::valeur('amphis.pdf_taille_max_mo') }} Mo au plus) : allège-le, ou réessaie si le réseau a coupé.</p>
@enderror
