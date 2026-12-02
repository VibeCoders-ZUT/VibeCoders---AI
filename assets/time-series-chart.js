const locale = document.documentElement.lang || 'pl';
const dateFormat = new Intl.DateTimeFormat(locale, {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    timeZone: 'UTC'
});
const numberFormat = new Intl.NumberFormat(locale, { maximumFractionDigits: 2 });

function drawPlot(canvas, context, points, firstDay, lastDay) {
    const { width, height } = canvas.getBoundingClientRect();
    if (width < 1 || height < 1) {
        return;
    }

    const pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.round(width * pixelRatio);
    canvas.height = Math.round(height * pixelRatio);
    context.scale(pixelRatio, pixelRatio);
    context.font = '12px system-ui, sans-serif';

    let minimum = points[0].value;
    let maximum = minimum;
    for (const point of points) {
        minimum = Math.min(minimum, point.value);
        maximum = Math.max(maximum, point.value);
    }

    const center = minimum + (maximum - minimum) / 2;
    const valueRange = Math.max(maximum - minimum, Math.abs(center) * .02, .08);
    const scaleMinimum = center - valueRange * .6;
    const scaleMaximum = center + valueRange * .6;
    const ticks = Array.from({ length: 5 }, (_, index) =>
        scaleMinimum + (scaleMaximum - scaleMinimum) * index / 4
    );
    const valueLabels = ticks.map(value => numberFormat.format(value));
    const dateWidth = context.measureText(dateFormat.format(lastDay)).width;
    const left = Math.max(dateWidth / 2 + 4, ...valueLabels.map(label => context.measureText(label).width + 10));
    const right = width - dateWidth / 2 - 4;
    const top = 14;
    const bottom = height - 29;

    if (right <= left || bottom <= top) {
        return;
    }

    const x = day => firstDay === lastDay
        ? (left + right) / 2
        : left + (day - firstDay) / (lastDay - firstDay) * (right - left);
    const y = value => bottom - (value - scaleMinimum) / (scaleMaximum - scaleMinimum) * (bottom - top);

    context.textBaseline = 'middle';
    context.textAlign = 'right';
    context.fillStyle = '#555';
    context.strokeStyle = '#e2e2e2';
    ticks.forEach((value, index) => {
        const gridY = y(value);
        context.beginPath();
        context.moveTo(left, gridY);
        context.lineTo(right, gridY);
        context.stroke();
        context.fillText(valueLabels[index], left - 8, gridY);
    });

    context.textAlign = 'center';
    const dayStep = 86_400_000;
    const daySpan = Math.round((lastDay - firstDay) / dayStep);
    const divisions = Math.min(daySpan, Math.max(1, Math.floor((right - left) / (dateWidth + 12))));
    for (let index = 0; index <= divisions; index++) {
        const day = divisions === 0 ? firstDay : firstDay + Math.round(daySpan * index / divisions) * dayStep;
        context.fillText(dateFormat.format(day), x(day), bottom + 15);
    }
    context.beginPath();
    context.moveTo(left, top);
    context.lineTo(left, bottom);
    context.lineTo(right, bottom);
    context.strokeStyle = '#c9c9c9';
    context.stroke();

    const series = new Path2D();
    series.moveTo(x(points[0].day), y(points[0].value));
    for (const point of points.slice(1)) {
        series.lineTo(x(point.day), y(point.value));
    }

    if (points.length > 1) {
        const area = new Path2D(series);
        area.lineTo(x(points[points.length - 1].day), bottom);
        area.lineTo(x(points[0].day), bottom);
        area.closePath();
        context.fillStyle = 'rgba(20, 20, 20, .08)';
        context.fill(area);
        context.strokeStyle = '#141414';
        context.lineWidth = 2;
        context.lineJoin = 'round';
        context.stroke(series);
    }

    if (points.length <= 1 || firstDay === lastDay) {
        context.fillStyle = '#141414';
        for (const point of points) {
            context.beginPath();
            context.arc(x(point.day), y(point.value), 3, 0, Math.PI * 2);
            context.fill();
        }
    }
}

function initializeChart(chart) {
    const plot = chart.querySelector('[data-chart-plot]');
    if (!plot) {
        return;
    }

    const canvas = plot.querySelector('canvas');
    const context = canvas.getContext('2d');
    if (!context) {
        return;
    }

    const points = Array.from(chart.querySelectorAll('[data-chart-date]'), row => ({
        row,
        day: Date.parse(row.dataset.chartDate + 'T00:00:00Z'),
        value: Number(row.dataset.chartValue)
    }));
    const days = [...new Set(points.map(point => point.day))];
    const buttons = Object.fromEntries(Array.from(plot.querySelectorAll('[data-chart-action]'), button =>
        [button.dataset.chartAction, button]
    ));
    const range = plot.querySelector('[data-chart-range]');
    const minimumSize = Math.min(2, days.length);
    let start = 0;
    let size = days.length;
    let visiblePoints = points;

    const draw = () => drawPlot(canvas, context, visiblePoints, days[start], days[start + size - 1]);

    function update() {
        const from = days[start];
        const to = days[start + size - 1];
        visiblePoints = points.filter(({ day, row }) => {
            row.hidden = day < from || day > to;

            return !row.hidden;
        });

        buttons.in.disabled = size <= minimumSize;
        buttons.out.disabled = buttons.reset.disabled = size === days.length;
        buttons.earlier.disabled = start === 0;
        buttons.later.disabled = start + size === days.length;
        const rangeDates = { '%from%': dateFormat.format(from), '%to%': dateFormat.format(to) };
        range.textContent = range.dataset.chartRangeLabel.replace(/%from%|%to%/g, key => rangeDates[key]);

        draw();
    }

    function move(nextStart, nextSize = size) {
        size = nextSize;
        start = Math.max(0, Math.min(nextStart, days.length - size));
        update();
    }

    function zoom(nextSize) {
        move(start + Math.floor((size - nextSize) / 2), nextSize);
    }

    buttons.in.addEventListener('click', () => zoom(Math.max(minimumSize, Math.ceil(size / 2))));
    buttons.out.addEventListener('click', () => zoom(Math.min(days.length, size * 2)));
    buttons.earlier.addEventListener('click', () => move(start - Math.max(1, Math.floor(size / 2))));
    buttons.later.addEventListener('click', () => move(start + Math.max(1, Math.floor(size / 2))));
    buttons.reset.addEventListener('click', () => move(0, days.length));

    plot.hidden = false;
    update();
    new ResizeObserver(draw).observe(canvas);
}

for (const chart of document.querySelectorAll('[data-time-chart]')) {
    initializeChart(chart);
}
