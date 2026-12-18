// CSS lives only in assets/ (app.css imports the packages, styles.css is ours). Stylelint 18 has no formatting rules (indentation), the 4 spaces are kept by hand.
export default {
    extends: ['stylelint-config-standard'],
    ignoreFiles: ['vendor/**', 'node_modules/**', 'www/**', 'temp/**', 'log/**', 'tests/**', '.docker/**'],
    rules: {
        // no floats, flex instead (AGENTS.md "No floats - flex", tests/Unit/NoFloatsCest)
        'property-disallowed-list': ['float', { message: 'No floats: use flex (d-flex, gap, ms-auto).' }],
        // Vite resolves `@import 'file.css'` strings, and the classic `(min-width: 992px)` is what Bootstrap itself writes
        'import-notation': 'string',
        'media-feature-range-notation': 'prefix',
        // `!important` is not forbidden: the card look overrides Bootstrap utilities on purpose
        'declaration-no-important': null,
    },
};
