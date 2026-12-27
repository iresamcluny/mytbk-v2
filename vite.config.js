import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            // biaude et signature : chargés par leur seule page, pas par tout le site.
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/biaude.js', 'resources/js/signature.js'],
            refresh: [`resources/views/**/*`],
        }),
        tailwindcss(),
    ],
    server: {
        cors: true,
    },
});