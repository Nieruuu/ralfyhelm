import ApexCharts from 'apexcharts';

document.addEventListener('alpine:init', () => {
    function fmtNum(n) {
        return n > 0 ? String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
    }

    // Reusable Alpine.js component for money inputs with dot-thousand formatting.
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
                this.$wire.set(wireProp, n || null, !deferred);
            }
        },
    }));

    // ApexCharts wrapper for Alpine.js
    // Usage: x-data="apexChart(type, series, categories, options)"
    Alpine.data('apexChart', (type, series, categories, extraOptions = {}) => ({
        chart: null,
        init() {
            const defaultOptions = {
                chart: {
                    type: type,
                    height: 280,
                    fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif',
                    toolbar: { show: false },
                    animations: { enabled: true },
                },
                series: series,
                xaxis: {
                    categories: categories,
                    labels: { style: { colors: '#a1a1aa', fontSize: '11px' } },
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                },
                yaxis: {
                    labels: {
                        style: { colors: '#a1a1aa', fontSize: '11px' },
                        formatter: (val) => {
                            if (val >= 1000000) return (val / 1000000).toFixed(1) + 'jt';
                            if (val >= 1000) return (val / 1000).toFixed(0) + 'rb';
                            return val;
                        },
                    },
                },
                grid: {
                    borderColor: document.documentElement.classList.contains('dark') ? '#3f3f46' : '#e4e4e7',
                    strokeDashArray: 4,
                },
                tooltip: {
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                    y: {
                        formatter: (val) => 'Rp ' + fmtNum(val),
                    },
                },
                dataLabels: { enabled: false },
                stroke: { curve: 'smooth', width: 3 },
                fill: {
                    type: type === 'area' ? 'gradient' : 'solid',
                    gradient: type === 'area' ? {
                        shadeIntensity: 1,
                        opacityFrom: 0.4,
                        opacityTo: 0.05,
                        stops: [0, 100],
                    } : undefined,
                },
                colors: ['#2563eb', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'],
                legend: { show: false },
            };

            const merged = this.deepMerge(defaultOptions, extraOptions);
            this.chart = new ApexCharts(this.$el, merged);
            this.chart.render();

            // Watch for dark mode changes
            const observer = new MutationObserver(() => {
                this.chart.updateOptions({
                    grid: { borderColor: document.documentElement.classList.contains('dark') ? '#3f3f46' : '#e4e4e7' },
                    tooltip: { theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light' },
                });
            });
            observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        },
        deepMerge(target, source) {
            const output = Object.assign({}, target);
            if (this.isObject(target) && this.isObject(source)) {
                Object.keys(source).forEach((key) => {
                    if (this.isObject(source[key])) {
                        if (!(key in target)) Object.assign(output, { [key]: source[key] });
                        else output[key] = this.deepMerge(target[key], source[key]);
                    } else {
                        Object.assign(output, { [key]: source[key] });
                    }
                });
            }
            return output;
        },
        isObject(item) {
            return item && typeof item === 'object' && !Array.isArray(item);
        },
    }));
});
