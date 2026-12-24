// Configurazione di Tailwind per generare vendor/app.css (vedi tools/build.sh).
// Stessa palette "Carta topografica" che prima stava nella pagina.
module.exports = {
    content: ['./index.html'],
    theme: {
        extend: {
            colors: {
                paper:  '#EFE9DC',   // fondo pagina
                sheet:  '#FAF7F0',   // pannelli
                inset:  '#F3EEE2',   // riquadri interni
                card:   '#FFFDF8',   // schede e bottoni
                line:   '#DDD3BF',   // bordi
                ink:    '#1F2A2E',   // testo principale
                muted:  '#6A6F66',   // testo secondario
                faint:  '#9A9A8C',   // testo terziario
                accent: '#D2471C',   // arancio bussola
                forest: '#2E6B4F',   // conferme
                sea:    '#2B5F8E',   // punto A, obiettivo
            },
            fontFamily: {
                serif: ['Fraunces', 'Georgia', 'serif'],
                sans:  ['Inter', 'system-ui', 'sans-serif'],
                mono:  ['"IBM Plex Mono"', 'ui-monospace', 'monospace'],
            },
        },
    },
};
