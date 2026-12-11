// Dateien von pdf.js für «Scan einlesen» (#231, Auflage 770) aus node_modules nach public/vendor/pdfjs kopieren: Decoder
// für JBIG2- und JPEG-2000-Bilder in Scans (WebAssembly mit JS-Rückfall) und Standardschriften. So lädt der Browser alles von der eigenen
// Adresse, nie von einem CDN. Die Ziele stehen in .gitignore. Aufruf vor «build» und «dev».
import { copyFileSync, cpSync, mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const quelle = resolve(root, 'node_modules/pdfjs-dist/wasm');
const ziel = resolve(root, 'public/vendor/pdfjs/wasm');
const dateien = [
    'jbig2.wasm',
    'jbig2_nowasm_fallback.js',
    'openjpeg.wasm',
    'openjpeg_nowasm_fallback.js',
    'qcms_bg.wasm',
];

mkdirSync(ziel, { recursive: true });
for (const datei of dateien) {
    copyFileSync(resolve(quelle, datei), resolve(ziel, datei));
}
// Standardschriften (PDF ohne eingebettete Schrift)
cpSync(
    resolve(root, 'node_modules/pdfjs-dist/standard_fonts'),
    resolve(root, 'public/vendor/pdfjs/standard_fonts'),
    { recursive: true },
);
console.log(
    `pdf.js-Decoder → public/vendor/pdfjs/wasm (${dateien.length} Dateien)`,
);
