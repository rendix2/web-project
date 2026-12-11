import nette from '@nette/eslint-plugin';
import { defineConfig, globalIgnores } from 'eslint/config';
import globals from 'globals';

// JavaScript lives only in assets/ (the Content-Security-Policy allows no inline script in the Latte templates)
export default defineConfig([
    globalIgnores(['vendor/', 'node_modules/', 'www/', 'temp/', 'log/', 'tests/', '.docker/']),
    {
        files: ['assets/**/*.js', 'vite.config.mjs', 'eslint.config.js'],
        extends: [nette.configs.recommended],
        languageOptions: {
            globals: { ...globals.browser },
        },
        rules: {
            // the style of the project is 4 spaces (as in PHP), the Nette preset wants tabs
            '@stylistic/indent': ['error', 4],
            '@stylistic/indent-binary-ops': ['error', 4],
            '@stylistic/no-tabs': 'error',
        },
    },
]);
