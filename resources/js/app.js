document.addEventListener('alpine:init', () => {
    function fmtNum(n) {
        return n > 0 ? String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
    }

    // Reusable Alpine.js component for money inputs with dot-thousand formatting.
    // Put x-data="moneyField('wireProperty', initialIntValue)" on a wrapper element.
    // Inside, use @input="handleInput($event)" on the input/flux:input.
    // Pass third arg `true` for deferred mode: changes don't trigger a request per
    // keystroke; they sync on the next Livewire request (e.g. form submit).
    Alpine.data('moneyField', (wireProp, initialVal, deferred = false) => ({
        init() {
            const n = parseInt(initialVal) || 0;
            const inp = this.$el.tagName === 'INPUT'
                ? this.$el
                : this.$el.querySelector('input');

            if (inp && n > 0) inp.value = fmtNum(n);

            if (wireProp && this.$wire) {
                this.$wire.$watch(wireProp, (v) => {
                    const n2 = Math.round(parseFloat(v) || 0);
                    const inp2 = this.$el.tagName === 'INPUT'
                        ? this.$el
                        : this.$el.querySelector('input');
                    if (inp2 && inp2 !== document.activeElement) {
                        inp2.value = n2 > 0 ? fmtNum(n2) : '';
                    }
                });
            }
        },

        handleInput(event) {
            const el = event.target;
            const raw = el.value.replace(/[^0-9]/g, '');
            const n = parseInt(raw) || 0;
            el.value = n > 0 ? fmtNum(n) : (raw ? raw : '');
            if (wireProp && this.$wire) {
                // Third arg of $wire.set: true = send immediately, false = defer
                this.$wire.set(wireProp, n || null, !deferred);
            }
        },
    }));
});
