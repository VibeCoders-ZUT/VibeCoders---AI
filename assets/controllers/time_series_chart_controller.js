import { Controller } from '@hotwired/stimulus';

const millisecondsPerDay = 86_400_000;

export default class extends Controller {
    static targets = ['plot', 'range', 'button', 'row'];

    configure({ detail: { options } }) {
        const locale = document.documentElement.lang || 'pl';
        this.dateFormat = new Intl.DateTimeFormat(locale, {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            timeZone: 'UTC'
        });

        const formatDate = day => this.dateFormat.format(day * millisecondsPerDay);
        options.locale = locale;
        options.scales.x.ticks.callback = formatDate;
        options.plugins.tooltip = {
            filter: item => !item.dataset.isReferenceLine,
            callbacks: { title: items => (items[0] ? formatDate(items[0].parsed.x) : '') }
        };
    }

    start({ detail: { chart } }) {
        this.chart = chart;
        this.points = chart.data.datasets[0].data;
        this.days = [...new Set(this.points.map(point => point.x))];
        this.buttons = Object.fromEntries(this.buttonTargets.map(button => [button.dataset.rangeAction, button]));
        this.plotTarget.hidden = false;
        this.setRange(0, this.days.length);
        chart.resize();
    }

    changeRange({ currentTarget }) {
        const { start, size, days } = this;

        switch (currentTarget.dataset.rangeAction) {
        case 'in':
            this.zoom(Math.max(Math.min(2, days.length), Math.ceil(size / 2)));
            break;
        case 'out':
            this.zoom(Math.min(days.length, size * 2));
            break;
        case 'earlier':
            this.setRange(start - Math.max(1, Math.floor(size / 2)), size);
            break;
        case 'later':
            this.setRange(start + Math.max(1, Math.floor(size / 2)), size);
            break;
        case 'reset':
            this.setRange(0, days.length);
            break;
        }
    }

    zoom(size) {
        this.setRange(this.start + Math.floor((this.size - size) / 2), size);
    }

    setRange(start, size) {
        const { days, buttons } = this;
        this.size = size;
        this.start = Math.max(0, Math.min(start, days.length - size));
        const first = days[this.start];
        const last = days[this.start + size - 1];

        for (const row of this.rowTargets) {
            const day = Date.parse(row.dataset.chartDate + 'T00:00:00Z') / millisecondsPerDay;
            row.hidden = day < first || day > last;
        }

        buttons.in.disabled = size <= 2;
        buttons.out.disabled = buttons.reset.disabled = size === days.length;
        buttons.earlier.disabled = this.start === 0;
        buttons.later.disabled = this.start + size === days.length;
        this.rangeTarget.textContent = this.rangeTarget.dataset.chartRangeLabel
            .replace('%from%', this.dateFormat.format(first * millisecondsPerDay))
            .replace('%to%', this.dateFormat.format(last * millisecondsPerDay));

        const minX = first === last ? first - 1 : first;
        const maxX = first === last ? last + 1 : last;

        this.chart.data.datasets[0].data = this.points.filter(point => point.x >= first && point.x <= last);
        for (const dataset of this.chart.data.datasets.slice(1)) {
            if (dataset.isReferenceLine && dataset.data.length > 0) {
                const targetY = dataset.data[0].y;
                dataset.data = [{ x: minX, y: targetY }, { x: maxX, y: targetY }];
            }
        }
        this.chart.options.scales.x.ticks.stepSize = first === last ? 1 : undefined;
        this.chart.options.scales.x.min = minX;
        this.chart.options.scales.x.max = maxX;
        this.chart.update();
    }
}
