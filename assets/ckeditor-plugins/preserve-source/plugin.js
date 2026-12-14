/* globals CKEDITOR */

// The WYSIWYG mode rebuilds the HTML: line breaks, indentation, "@click" attributes and "<v-x/>" tags get lost.
// Keep the source as it was until something is really edited in the WYSIWYG mode.
CKEDITOR.plugins.add('preserve-source', {
    init: function (editor) {
        'use strict';

        let source = null; // HTML before it went through the WYSIWYG mode
        let rebuilt = null; // the same HTML as the WYSIWYG mode returns it untouched

        const remember = (html) => {
            rebuilt = null;
            rebuilt = editor.getData();
            source = html;
        };

        editor.on('instanceReady', () => {
            if (editor.mode === 'wysiwyg') {
                remember(editor.element.$.value);
            }
        }, null, null, 1); // before other "instanceReady" listeners read the data

        editor.on('beforeModeUnload', () => {
            if (editor.mode === 'source') {
                source = editor.getData();
            }
        });

        editor.on('mode', () => {
            if (editor.mode === 'wysiwyg' && source !== null) {
                remember(source);
            }
        });

        // used by both the mode switch and the form submit
        editor.on('getData', (event) => {
            if (editor.mode === 'wysiwyg' && rebuilt !== null && event.data.dataValue === rebuilt) {
                event.data.dataValue = source;
            }
        }, null, null, 1000);
    },
});
