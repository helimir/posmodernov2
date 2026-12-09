import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import react from 'eslint-plugin-react';
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import typescript from 'typescript-eslint';

/** @type {import('eslint').Linter.Config[]} */
export default [
    js.configs.recommended,
    ...typescript.configs.recommended,
    {
        ...react.configs.flat.recommended,
        ...react.configs.flat['jsx-runtime'], // Required for React 17+
        languageOptions: {
            globals: {
                ...globals.browser,
            },
        },
        rules: {
            'react/react-in-jsx-scope': 'off',
            'react/prop-types': 'off',
            'react/no-unescaped-entities': 'off',
        },
        settings: {
            react: {
                version: 'detect',
            },
        },
    },
    {
        plugins: {
            'react-hooks': reactHooks,
        },
        rules: {
            'react-hooks/rules-of-hooks': 'error',
            'react-hooks/exhaustive-deps': 'warn',
        },
    },
    {
        ignores: [
            'vendor',
            'node_modules',
            'public',
            'tailwind.config.js',
            // El ESTADO DE EJECUCION: el almacenamiento de Laravel (la cache
            // de vistas, los logs y las compilaciones) no es codigo del
            // repositorio y lo ignora git. Ademas, en una maquina cuyo disco
            // tenga entradas corruptas, el recorrido del linter se tropieza
            // con un directorio ilegible y el gate no llega a ejecutarse.
            'storage',
            // Los ARTEFACTOS del E2E: el informe de Playwright y sus capturas
            // no son codigo del repositorio.
            'playwright-report',
            'test-results',
        ],
    },
    prettier, // Turn off all rules that might conflict with Prettier
];
