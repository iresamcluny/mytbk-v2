/*
 * Lecture des codes-barres par la caméra (stock : réception et inventaire).
 *
 * Deux moteurs :
 * - BarcodeDetector, fourni par le navigateur (Chrome et Edge sur Android,
 *   Windows, macOS) : rapide, rien à télécharger ;
 * - ZXing (bibliothèque), en repli quand BarcodeDetector manque, surtout sur
 *   iPhone (Safari). Elle n'est téléchargée qu'au premier appui sur « Caméra ».
 * La caméra exige HTTPS (ou localhost) et l'autorisation de l'utilisateur ;
 * si elle est refusée, on l'explique et la douchette ou la saisie restent là.
 * Voir docs/decisions.md.
 *
 * Utilisation : x-data="scanCamera('scanner')" appelle $wire.scanner(code).
 */
const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128'];

document.addEventListener('alpine:init', () => {
    window.Alpine.data('scanCamera', (methode) => ({
        disponible: !!navigator.mediaDevices?.getUserMedia && window.isSecureContext,
        actif: false,
        flux: null,
        arret: null,
        dernier: null,
        message: '',
        file: Promise.resolve(),

        // Un code après l'autre : le même appel fait deux fois pendant qu'une demande est en
        // cours n'est envoyé qu'une fois par Livewire (6 articles identiques en comptaient 4).
        envoyer(code) {
            this.file = this.file.then(() => this.$wire[methode](code)).catch(() => {});
        },

        // Le même code vu plusieurs fois de suite ne compte qu'une fois par 1,5 s.
        recevoir(code) {
            if (!code || (code === this.dernier?.code && Date.now() - this.dernier.quand < 1500)) return;
            this.dernier = { code, quand: Date.now() };
            navigator.vibrate?.(30);
            this.envoyer(code);
        },

        async demarrer() {
            if (!this.disponible || this.actif) return;
            this.message = '';
            try {
                this.flux = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            } catch (e) {
                this.message = e?.name === 'NotAllowedError'
                    ? 'Caméra refusée : autorise-la dans les réglages du navigateur, ou saisis le code.'
                    : 'Caméra introuvable : saisis le code ou utilise la douchette.';
                return;
            }
            this.actif = true;
            this.$refs.video.srcObject = this.flux;
            await this.$refs.video.play().catch(() => {});

            if ('BarcodeDetector' in window) {
                this.avecNavigateur();
            } else {
                await this.avecZxing();
            }
        },

        avecNavigateur() {
            const detecteur = new window.BarcodeDetector({ formats: FORMATS });
            const lire = async () => {
                if (!this.actif) return;
                try {
                    const codes = await detecteur.detect(this.$refs.video);
                    this.recevoir(codes[0]?.rawValue);
                } catch {
                    // Image illisible : on réessaie à la suivante.
                }
                setTimeout(lire, 250);
            };
            lire();
        },

        async avecZxing() {
            try {
                const [{ BrowserMultiFormatReader }, { BarcodeFormat, DecodeHintType }] = await Promise.all([
                    import('@zxing/browser'),
                    import('@zxing/library'),
                ]);
                const indices = new Map([
                    [DecodeHintType.POSSIBLE_FORMATS, [
                        BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A,
                        BarcodeFormat.UPC_E, BarcodeFormat.CODE_128,
                    ]],
                    [DecodeHintType.TRY_HARDER, true],
                ]);
                const lecteur = new BrowserMultiFormatReader(indices, { delayBetweenScanAttempts: 150 });
                const controles = await lecteur.decodeFromStream(this.flux, this.$refs.video, (resultat) => {
                    if (resultat) this.recevoir(resultat.getText());
                });
                if (this.actif) {
                    this.arret = () => controles.stop();
                } else {
                    controles.stop();
                }
            } catch {
                this.arreter();
                this.message = 'Lecture par la caméra impossible ici : saisis le code ou utilise la douchette.';
            }
        },

        arreter() {
            this.actif = false;
            this.arret?.();
            this.arret = null;
            this.flux?.getTracks().forEach((t) => t.stop());
            this.flux = null;
        },

        destroy() {
            this.arreter();
        },
    }));
});
