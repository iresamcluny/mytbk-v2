/*
 * Lecture des codes-barres par la caméra (stock : réception et inventaire).
 *
 * On utilise BarcodeDetector, fourni par le navigateur (Chrome et Edge sur
 * Android, Windows, macOS). Il n'existe pas encore sur iPhone : le bouton
 * « Caméra » n'apparaît alors pas, et on scanne avec une douchette USB (elle
 * tape le code au clavier, puis Entrée) ou on saisit à la main.
 * Pas de bibliothèque ajoutée : voir docs/decisions.md.
 *
 * Utilisation : x-data="scanCamera('scanner')" appelle $wire.scanner(code).
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('scanCamera', (methode) => ({
        disponible: 'BarcodeDetector' in window && !!navigator.mediaDevices?.getUserMedia,
        actif: false,
        flux: null,
        dernier: null,

        async demarrer() {
            if (!this.disponible || this.actif) return;
            try {
                this.flux = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            } catch {
                this.disponible = false;
                return;
            }
            this.actif = true;
            this.$refs.video.srcObject = this.flux;
            await this.$refs.video.play();
            const detecteur = new window.BarcodeDetector({ formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128'] });

            const lire = async () => {
                if (!this.actif) return;
                try {
                    const codes = await detecteur.detect(this.$refs.video);
                    const code = codes[0]?.rawValue;
                    // Le même code vu plusieurs fois de suite ne compte qu'une fois par seconde.
                    if (code && (code !== this.dernier?.code || Date.now() - this.dernier.quand > 1500)) {
                        this.dernier = { code, quand: Date.now() };
                        navigator.vibrate?.(30);
                        this.$wire[methode](code);
                    }
                } catch {
                    // Image illisible : on réessaie à la suivante.
                }
                setTimeout(lire, 250);
            };
            lire();
        },

        arreter() {
            this.actif = false;
            this.flux?.getTracks().forEach((t) => t.stop());
            this.flux = null;
        },

        destroy() {
            this.arreter();
        },
    }));
});
