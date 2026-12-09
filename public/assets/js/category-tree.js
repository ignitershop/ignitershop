/*
 * categoryTree: the category tree in the admin
 * (IgniterShop\Catalog\Views\Admin\categories\index).
 *
 * - Drag and drop with Alpine's sort plugin: every list of children is an
 *   x-sort list in one group, so a category can move within its level or
 *   into another one. The list it lands in calls move(id, position,
 *   parentId) and the hidden form posts the new place (htmx, no swap; the
 *   answer is a toast and a fresh CSRF token).
 * - Branches fold and unfold; the folded ones are remembered in
 *   localStorage.
 * - The search box shows the matching categories with their parents and
 *   switches dragging off while it filters.
 *
 * categoryPlacement (below) places one category by dragging in its form;
 * categoryPicker chooses the categories of a product; categoryProducts
 * orders the products of a category.
 */
document.addEventListener('alpine:init', () => {
    const storageKey = 'admin-category-tree-folded';

    const normalize = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

    const readFolded = () => {
        try {
            const value = JSON.parse(localStorage.getItem(storageKey) || '[]');

            return Array.isArray(value) ? value.map(String) : [];
        } catch {
            return [];
        }
    };

    // Nested lists: drop into a branch from its edge, and into an empty one
    const sortOptions = () => ({
        animation: 150,
        fallbackOnBody: true,
        swapThreshold: 0.65,
        invertSwap: true,
        emptyInsertThreshold: 6,
        ghostClass: 'category-ghost',
    });

    window.Alpine.data('categoryTree', () => ({
        folded: readFolded(),
        query: '',
        sortOptions: sortOptions(),

        get filtering() {
            return this.query !== '';
        },

        isOpen(id) {
            return this.filtering || !this.folded.includes(String(id));
        },

        toggle(id) {
            const key = String(id);
            this.folded = this.folded.includes(key) ? this.folded.filter((item) => item !== key) : [...this.folded, key];
            this.save();
        },

        expandAll() {
            this.folded = [];
            this.save();
        },

        collapseAll() {
            this.folded = Array.from(this.$root.querySelectorAll('[data-category-id]'))
                .filter((node) => node.querySelector('[data-category-id]') !== null)
                .map((node) => node.getAttribute('data-category-id'));
            this.save();
        },

        save() {
            try {
                localStorage.setItem(storageKey, JSON.stringify(this.folded));
            } catch {
                // Private mode: folding lasts for this page only
            }
        },

        filter(event) {
            this.query = normalize(event.target.value);

            // Children first, so a parent knows whether one of them matches
            const nodes = Array.from(this.$root.querySelectorAll('[data-category-id]')).reverse();
            let shown = 0;

            nodes.forEach((node) => {
                const name = normalize(node.getAttribute('data-category-name') || '');
                const childShown = Array.from(node.querySelectorAll(':scope > .category-children > ul > [data-category-id]')).some((child) => !child.hidden);
                node.hidden = this.query !== '' && !name.includes(this.query) && !childShown;
                shown += node.hidden ? 0 : 1;
            });

            this.$refs.noMatch.hidden = shown > 0;
        },

        move(id, position, parentId) {
            const form = this.$refs.place;

            form.elements.category_id.value = String(id);
            form.elements.parent_id.value = parentId === null ? '' : String(parentId);
            form.elements.position.value = String(position);
            form.requestSubmit();
        },
    }));

    // categoryPlacement: the tree in the category form. Only the edited
    // category can be dragged; where it lands goes into the form's
    // parent_id and position, saved with the rest of the form.
    window.Alpine.data('categoryPlacement', () => ({
        sortOptions: sortOptions(),

        place(position, parentId) {
            this.$refs.parent.value = parentId === null ? '' : String(parentId);
            this.$refs.position.value = String(position);
        },
    }));

    // categoryPicker: the categories of a product (its form). Search by
    // path, show only the checked ones, and count them.
    window.Alpine.data('categoryPicker', () => ({
        chosen: 0,
        label: '',
        query: '',
        chosenOnly: false,

        init() {
            const counter = this.$root.querySelector('[data-label]');
            this.label = counter ? counter.getAttribute('data-label') || '' : '';
            this.count();
        },

        get countLabel() {
            return this.label.replace('{0}', String(this.chosen));
        },

        rows() {
            return Array.from(this.$root.querySelectorAll('.category-pick'));
        },

        count() {
            this.chosen = this.rows().filter((row) => row.querySelector('input[type=checkbox]').checked).length;
            this.apply();
        },

        filter(event) {
            this.query = normalize(event.target.value);
            this.apply();
        },

        onlyChosen(event) {
            this.chosenOnly = event.target.checked;
            this.apply();
        },

        apply() {
            let shown = 0;

            this.rows().forEach((row) => {
                const checked = row.querySelector('input[type=checkbox]').checked;
                const matches = this.query === '' || normalize(row.getAttribute('data-path') || '').includes(this.query);
                row.hidden = !matches || (this.chosenOnly && !checked);
                shown += row.hidden ? 0 : 1;
            });

            if (this.$refs.noMatch) {
                this.$refs.noMatch.hidden = shown > 0;
            }
        },
    }));

    // categoryProducts: the recommended order of a category's products.
    // After a drop the whole order is posted (htmx, no swap; a toast and a
    // fresh CSRF token come back) and the numbers are updated.
    window.Alpine.data('categoryProducts', () => ({
        sortOptions: { animation: 150, ghostClass: 'category-ghost' },

        save() {
            const items = Array.from(this.$root.querySelectorAll('[data-product-id]'));

            items.forEach((item, index) => {
                const rank = item.querySelector('.category-products-rank');

                if (rank) {
                    rank.textContent = (index + 1) + '.';
                }
            });

            this.$refs.order.value = items.map((item) => item.getAttribute('data-product-id')).join(',');
            this.$refs.form.requestSubmit();
        },
    }));
});
