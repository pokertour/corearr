{{-- Applied on <html> before first paint, and re-applied after every wire:navigate swap. --}}
<script>
    (function () {
        function prefersDark() {
            var stored = localStorage.getItem('corearr-theme');
            if (stored === 'light') { return false; }
            if (stored === 'dark') { return true; }
            return window.matchMedia('(prefers-color-scheme: dark)').matches;
        }

        window.applyCoreArrTheme = function () {
            document.documentElement.classList.toggle('dark', prefersDark());
        };

        window.toggleCoreArrTheme = function () {
            var isDark = !document.documentElement.classList.contains('dark');
            localStorage.setItem('corearr-theme', isDark ? 'dark' : 'light');
            window.applyCoreArrTheme();
            window.dispatchEvent(new CustomEvent('corearr-theme-changed', { detail: { dark: isDark } }));
        };

        window.applyCoreArrTheme();
        document.addEventListener('livewire:navigated', window.applyCoreArrTheme);
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', window.applyCoreArrTheme);
    })();
</script>
