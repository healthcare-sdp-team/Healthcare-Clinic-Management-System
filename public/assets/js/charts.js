(() => {
    const number = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
    const percent = (value, total) => Math.round(value / total * 100) + "%";

    /** Draw leader lines and percentages where there is room for readable labels. */
    function percentageLabels(config, font, lineColor, textColor) {
        return {
            id: "healthcarePercentages",
            afterDatasetsDraw(chart) {
                const { ctx, width, height } = chart;
                const occupied = [];
                ctx.save();
                ctx.font = font;
                ctx.textBaseline = "middle";
                chart.getDatasetMeta(0).data.forEach((arc, index) => {
                    if (!config.data[index]) return;
                    const angle = (arc.startAngle + arc.endAngle) / 2;
                    const dx = Math.cos(angle), dy = Math.sin(angle);
                    const right = dx >= 0;
                    const startX = arc.x + dx * arc.outerRadius;
                    const startY = arc.y + dy * arc.outerRadius;
                    const bendX = startX + dx * 16, y = startY + dy * 16;
                    const x = bendX + (right ? 8 : -8);
                    const label = percent(config.data[index], config.total);
                    const labelWidth = ctx.measureText(label).width;
                    const left = right ? x : x - labelWidth;
                    if (left < 2 || left + labelWidth > width - 2 || y < 8 || y > height - 8 ||
                        occupied.some(box => Math.abs(box.y - y) < 16 && left < box.right && left + labelWidth > box.left)) return;
                    occupied.push({left, right: left + labelWidth, y});
                    ctx.strokeStyle = lineColor;
                    ctx.beginPath();
                    ctx.moveTo(startX, startY);
                    ctx.lineTo(bendX, y);
                    ctx.lineTo(x, y);
                    ctx.stroke();
                    ctx.textAlign = right ? "left" : "right";
                    ctx.fillStyle = textColor;
                    ctx.fillText(label, x, y);
                });
                ctx.restore();
            },
        };
    }

    /** Build the axes and datasets for a reference-style trend chart. */
    function lineOptions(config, token) {
        const axis = title => ({
            title: { display: Boolean(title), text: title, color: token("--text-secondary") },
            grid: { color: token("--border") },
            border: { color: token("--text-secondary"), dash: [3, 4] },
            ticks: { color: token("--text-secondary"), maxTicksLimit: 7, maxRotation: 0 },
        });

        return {
            type: "line",
            data: { labels: config.labels, datasets: config.datasets.map(series => ({
                label: series.label,
                data: series.data,
                borderColor: series.color,
                backgroundColor: series.color + "20",
                borderWidth: 1.5,
                cubicInterpolationMode: series.smooth ? "monotone" : "default",
                tension: series.smooth ? 0.35 : 0,
                fill: series.fill,
                pointRadius: series.points ? 4 : 0,
                pointHoverRadius: 5,
                pointBackgroundColor: token("--surface"),
                pointBorderColor: series.color,
                pointBorderWidth: 1.4,
            })) },
            options: {
                interaction: { intersect: false, mode: "index" },
                layout: { padding: { top: 12, right: 8 } },
                scales: { x: axis(config.xLabel), y: { ...axis(config.yLabel), beginAtZero: true } },
                plugins: {
                    legend: {
                        display: config.legend,
                        position: "bottom",
                        labels: { color: token("--text-primary"), usePointStyle: true, pointStyle: "line", padding: 16 },
                    },
                    tooltip: {
                        callbacks: { label: item => item.dataset.label + ": " + number.format(item.parsed.y) },
                    },
                },
            },
        };
    }

    /** Build axes and bar groups in the orientation selected by the caller. */
    function barOptions(config, token) {
        const category = config.horizontal ? "y" : "x";
        const value = config.horizontal ? "x" : "y";
        const secondary = value + "2";
        const hasSecondary = config.datasets.some(series => series.secondary);
        const compact = new Intl.NumberFormat(undefined, { notation: "compact" });
        const axis = title => ({
            title: { display: Boolean(title), text: title, color: token("--text-secondary") },
            stacked: config.stacked,
            grid: { color: token("--border") },
            border: { color: token("--text-secondary"), dash: [3, 4] },
            ticks: { color: token("--text-secondary"), maxTicksLimit: 7, maxRotation: 0 },
        });
        const scales = {
            x: axis(config.xLabel),
            y: axis(config.yLabel),
        };
        Object.assign(scales[value], { type: "linear", beginAtZero: true });
        scales[value].ticks.callback = value => config.valuePrefix + compact.format(value);
        if (hasSecondary) {
            scales[secondary] = {
                ...axis(config.secondaryLabel),
                axis: value,
                type: "linear",
                position: config.horizontal ? "top" : "right",
                beginAtZero: true,
                grid: { drawOnChartArea: false },
            };
        }

        return {
            type: "bar",
            data: { labels: config.labels, datasets: config.datasets.map(series => ({
                label: series.label,
                data: series.data,
                backgroundColor: series.color,
                borderRadius: series.borderRadius,
                borderSkipped: config.stacked ? "middle" : "start",
                ...(series.barThickness !== null ? { maxBarThickness: series.barThickness } : { maxBarThickness: 42 }),
                [value + "AxisID"]: series.secondary ? secondary : value,
                [category + "AxisID"]: category,
            })) },
            options: {
                indexAxis: category,
                layout: { padding: { top: 12, right: 4 } },
                scales,
                plugins: {
                    legend: {
                        display: config.legend,
                        position: "bottom",
                        labels: { usePointStyle: true, pointStyle: "circle", padding: 16 },
                    },
                    tooltip: {
                        callbacks: {
                            label: item => item.dataset.label + ": "
                                + (item.dataset[value + "AxisID"] === secondary ? "" : config.valuePrefix)
                                + number.format(item.parsed[value]),
                        },
                    },
                },
            },
        };
    }

    function pieOptions(config, labelFont, token) {
        const padding = config.percentages ? 44 : 12;
        return {
            type: config.type,
            data: { labels: config.labels, datasets: [{
                data: config.data, backgroundColor: config.colors,
                borderWidth: 0, borderRadius: 5, spacing: 5, hoverOffset: 4,
            }] },
            options: {
                rotation: 90,
                radius: ({chart}) => Math.max(1, Math.min(config.diameter / 2, Math.min(chart.width, chart.height) / 2 - padding)),
                cutout: config.type === "doughnut" ? "68%" : 0,
                layout: { padding },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: { label: item => number.format(item.raw) + " (" + percent(item.raw, config.total) + ")" },
                    },
                },
            },
            plugins: config.percentages
                ? [percentageLabels(config, labelFont, token("--text-secondary"), token("--text-primary"))]
                : [],
        };
    }

    // Each figure has its own data, responsive canvas and fallback notice.
    document.querySelectorAll("[data-chart-options]").forEach(source => {
        const root = source.closest("[data-ui-chart]");
        const canvas = root.querySelector("canvas");
        const notice = root.querySelector("[data-chart-notice]");
        const styles = getComputedStyle(root);
        const token = name => styles.getPropertyValue(name).trim();
        const rootFontSize = parseFloat(getComputedStyle(document.documentElement).fontSize);
        const captionSize = parseFloat(token("--font-size-xs")) * rootFontSize;
        const labelFont = `${token("--font-weight-semibold")} ${token("--font-size-sm")} ${styles.fontFamily}`;
        try {
            const config = JSON.parse(source.textContent);
            const builders = { line: lineOptions, bar: barOptions };
            const chart = builders[config.type]?.(config, token) ?? pieOptions(config, labelFont, token);
            Object.assign(chart.options, {
                responsive: true, maintainAspectRatio: false, animation: false,
                color: token("--text-primary"),
                font: { family: styles.fontFamily, size: captionSize },
            });
            Object.assign(chart.options.plugins.tooltip, {
                enabled: config.tooltips, backgroundColor: token("--text-primary"),
                padding: 10, cornerRadius: 6,
            });
            const instance = new Chart(canvas, chart);
            document.fonts.ready.then(() => instance.update("none"));
        } catch {
            canvas.hidden = true;
            notice.hidden = false;
        }
    });
})();
