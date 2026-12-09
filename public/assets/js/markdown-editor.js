/*
 * markdownEditor: the formatting buttons above a description textarea
 * (Catalog partials/translation_field, type "richtext"). Each button wraps
 * the selection or marks the selected lines with Markdown, so the admin
 * does not need to know the syntax. Without JavaScript the textarea works
 * as before and the hint under it lists the syntax.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('markdownEditor', () => ({
        bold() {
            this.wrap('**', '**', this.$root.dataset.sampleBold);
        },

        italic() {
            this.wrap('*', '*', this.$root.dataset.sampleItalic);
        },

        link() {
            this.wrap('[', '](https://)', this.$root.dataset.sampleLink);
        },

        heading() {
            this.markLines(() => '## ');
        },

        bulletList() {
            this.markLines(() => '- ');
        },

        numberedList() {
            this.markLines((index) => `${index + 1}. `);
        },

        wrap(before, after, sample) {
            const input = this.$refs.input;
            const start = input.selectionStart;
            const end = input.selectionEnd;
            const selected = input.value.slice(start, end) || sample || '';

            this.replace(start, end, before + selected + after, start + before.length, start + before.length + selected.length);
        },

        markLines(marker) {
            const input = this.$refs.input;
            const value = input.value;
            const start = value.lastIndexOf('\n', input.selectionStart - 1) + 1;
            let end = value.indexOf('\n', input.selectionEnd);
            end = end === -1 ? value.length : end;

            const lines = value.slice(start, end).split('\n').map((line, index) => marker(index) + line.replace(/^(#{1,6} |[-*] |\d+\. )/, ''));
            const text = lines.join('\n');

            this.replace(start, end, text, start, start + text.length);
        },

        replace(start, end, text, selectStart, selectEnd) {
            const input = this.$refs.input;

            input.focus();
            input.setRangeText(text, start, end, 'end');
            input.setSelectionRange(selectStart, selectEnd);
            // Let the preview and the unsaved-changes guard see the change
            input.dispatchEvent(new Event('input', { bubbles: true }));
        },
    }));
});
