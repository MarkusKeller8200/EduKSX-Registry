import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite-plus';

/** Tests der Rechenlogik im Browser (#689): nur TypeScript, darum ohne die Laravel-Plugins aus `vite.config.ts` (brauchen PHP). */
export default defineConfig({
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    test: { include: ['resources/js/**/*.test.ts'] },
});
