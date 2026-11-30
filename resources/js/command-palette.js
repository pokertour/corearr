/**
 * ⌘K / Ctrl+K command palette (Alpine `commandPalette` component).
 * Items are rendered server-side into a JSON script tag so labels stay translated.
 */
export function registerCommandPalette(Alpine) {
    Alpine.data('commandPalette', (items = []) => ({
        open: false,
        query: '',
        active: 0,
        items,

        onKeydown(event) {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                this.toggle();
            }
        },

        get results() {
            const query = this.query.trim().toLowerCase();
            const matches = this.items.filter((item) => !query || `${item.label} ${item.keywords ?? ''}`.toLowerCase().includes(query));

            if (query.length >= 2) {
                matches.push({
                    id: 'search-media',
                    label: `${window.CoreArr?.i18n?.searchLibraryFor ?? 'Search library for'} “${this.query.trim()}”`,
                    group: window.CoreArr?.i18n?.search ?? 'Search',
                    icon: 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
                    href: `/media?search=${encodeURIComponent(this.query.trim())}`,
                });
            }

            return matches;
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        show() {
            this.open = true;
            this.query = '';
            this.active = 0;
            requestAnimationFrame(() => setTimeout(() => this.$refs.input?.focus(), 30));
        },

        close() {
            this.open = false;
        },

        move(step) {
            const count = this.results.length;
            if (count === 0) {
                return;
            }
            this.active = (this.active + step + count) % count;
            this.$nextTick(() => this.$refs.list?.querySelector(`[data-index="${this.active}"]`)?.scrollIntoView({ block: 'nearest' }));
        },

        run(item = this.results[this.active]) {
            if (!item) {
                return;
            }

            this.close();

            if (item.action === 'stack') {
                if (!item.confirm || window.confirm(item.confirm)) {
                    window.Livewire?.dispatch('run-stack-action', { action: item.value });
                }
            } else if (item.action === 'theme') {
                window.toggleCoreArrTheme();
            } else if (item.action === 'logout') {
                document.getElementById('command-palette-logout')?.submit();
            } else if (item.href) {
                window.Livewire ? window.Livewire.navigate(item.href) : (window.location.href = item.href);
            }
        },
    }));
}
