document.addEventListener('alpine:init', () => {
    function fmtNum(n) {
        return n > 0 ? String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
    }

    // Reusable Alpine.js component for money inputs with dot-thousand formatting.
    // Put x-data="moneyField('wireProperty', initialIntValue)" on a wrapper element.
    // Inside, use @input="handleInput($event)" on the input/flux:input.
    // moneyField also watches the Livewire property so external changes (e.g. quick-amount
    // buttons) are reflected in the display without using wire:model.
    Alpine.data('moneyField', (wireProp, initialVal) => ({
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
                        inp2.value = fmtNum(n2);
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
                this.$wire.set(wireProp, n || null);
            }
        },
    }));
});
