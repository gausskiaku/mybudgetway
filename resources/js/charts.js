import {
    Chart,
    LineController,
    BarController,
    DoughnutController,
    LineElement,
    PointElement,
    BarElement,
    ArcElement,
    LinearScale,
    CategoryScale,
    Filler,
    Tooltip,
    Legend,
} from 'chart.js';

Chart.register(
    LineController,
    BarController,
    DoughnutController,
    LineElement,
    PointElement,
    BarElement,
    ArcElement,
    LinearScale,
    CategoryScale,
    Filler,
    Tooltip,
    Legend,
);

function css(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

const instances = new WeakMap();

/**
 * Charts read their data from a JSON data attribute rendered by the server.
 * All numbers come from the financial engine; the chart only draws them.
 */
export function initCharts(root) {
    root.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
        let spec;
        try {
            spec = JSON.parse(canvas.dataset.chart);
        } catch {
            return;
        }
        instances.get(canvas)?.destroy();

        const text = css('--c-text');
        const muted = css('--c-muted');
        const line = css('--c-line');
        const palette = {
            planned: css('--c-planned'),
            actual: css('--c-accent'),
            projected: css('--c-mint'),
            warning: css('--c-warning'),
            danger: css('--c-danger'),
        };
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const datasets = (spec.datasets || []).map((d) => {
            const color = palette[d.color] || d.color || palette.actual;
            const base = {
                label: d.label,
                data: d.data,
                borderColor: color,
                backgroundColor: d.type === 'bar' || spec.type === 'bar' ? color : 'transparent',
                borderWidth: 2,
                pointRadius: 2,
                spanGaps: false,
                tension: 0.25,
            };
            if (d.dash === 'dashed') base.borderDash = [6, 4];
            if (d.dash === 'dotted') base.borderDash = [2, 3];
            if (d.fillBelowZero) {
                base.fill = { target: { value: 0 }, below: palette.danger + '33', above: 'transparent' };
            }
            if (d.type) base.type = d.type;
            return base;
        });

        // Axis numbers in the page language (8 000 in French, 8,000 in English).
        const locale = document.documentElement.lang === 'fr' ? 'fr-CA' : 'en-CA';
        const axisFmt = new Intl.NumberFormat(locale, { maximumFractionDigits: 0 });
        const isDoughnut = spec.type === 'doughnut';
        const chart = new Chart(canvas, {
            type: spec.type || 'line',
            data: {
                labels: spec.labels,
                datasets: isDoughnut
                    ? [{ data: spec.values, backgroundColor: spec.colors, borderWidth: 0 }]
                    : datasets,
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: reduce ? false : { duration: 200 },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: spec.legend !== false, labels: { color: text, boxWidth: 12 } },
                    tooltip: {
                        callbacks: spec.currency
                            ? {
                                  label: (ctx) => {
                                      const v = ctx.parsed.y ?? ctx.parsed;
                                      const fmt = new Intl.NumberFormat(locale, {
                                          style: 'currency',
                                          currency: spec.currency,
                                      });
                                      return `${ctx.dataset.label || ctx.label}: ${fmt.format(v)}`;
                                  },
                              }
                            : {},
                    },
                },
                scales: isDoughnut
                    ? {}
                    : {
                          x: { ticks: { color: muted }, grid: { color: 'transparent' } },
                          y: {
                              ticks: { color: muted, callback: (v) => axisFmt.format(v) },
                              grid: {
                                  color: (c) => (c.tick && c.tick.value === 0 ? muted : line),
                                  lineWidth: (c) => (c.tick && c.tick.value === 0 ? 1.5 : 1),
                              },
                          },
                      },
            },
        });
        instances.set(canvas, chart);
    });
}
