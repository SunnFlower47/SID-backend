import reactPlugin from 'eslint-plugin-react';

export default [
    {
        files: ['resources/js/**/*.{js,jsx}'],
        plugins: {
            react: reactPlugin,
            'react-hooks': {
                rules: {
                    'exhaustive-deps': { meta: {}, create: () => ({}) },
                },
            },
        },
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            parserOptions: {
                ecmaFeatures: {
                    jsx: true,
                },
            },
        },
        settings: {
            react: {
                version: 'detect',
            },
        },
        rules: {
            'react/no-danger': 'error',
        },
    },
    {
        files: ['resources/js/Components/Shared/SafeHtml.jsx'],
        rules: {
            'react/no-danger': 'off',
        },
    },
];
