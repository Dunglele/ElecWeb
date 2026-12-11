import Chart from 'chart.js/auto';

function formatVnd(value) {
    const n = Math.round(Number(value) || 0);
    return `${n.toLocaleString('vi-VN')} ₫`;
}

function formatShortVnd(value) {
    const n = Number(value) || 0;
    if (n >= 1_000_000) {
        return `${(n / 1_000_000).toFixed(1).replace(/\.0$/, '')}tr`;
    }
    if (n >= 1_000) {
        return `${Math.round(n / 1_000)}k`;
    }
    return `${Math.round(n)}`;
}

export function initAdminCharts(root = document) {
    const dataEl = root.querySelector('#ew-admin-dashboard-charts-data');
    if (!dataEl) {
        return () => {};
    }

    let payload;
    try {
        payload = JSON.parse(dataEl.textContent || '{}');
    } catch {
        return () => {};
    }

    const instances = [];

    // 1. 14-Day Revenue (Line) + Orders (Bar) Dual-Axis Chart
    const revCanvas = root.querySelector('#ew-chart-revenue-14d');
    if (revCanvas && payload.revenue_14d) {
        const revData = payload.revenue_14d;
        instances.push(
            new Chart(revCanvas, {
                data: {
                    labels: revData.labels || [],
                    datasets: [
                        {
                            type: 'line',
                            label: 'Doanh thu (₫)',
                            data: revData.revenue || [],
                            borderColor: '#004A85',
                            backgroundColor: 'rgba(0, 74, 133, 0.12)',
                            borderWidth: 2.5,
                            pointRadius: 3.5,
                            pointBackgroundColor: '#004A85',
                            fill: true,
                            tension: 0.3,
                            yAxisID: 'yRevenue',
                        },
                        {
                            type: 'bar',
                            label: 'Số đơn hàng',
                            data: revData.orders || [],
                            backgroundColor: 'rgba(230, 110, 0, 0.72)',
                            borderRadius: 4,
                            maxBarThickness: 22,
                            yAxisID: 'yOrders',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'end',
                            labels: { boxWidth: 12, font: { size: 12 } },
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => {
                                    if (ctx.dataset.yAxisID === 'yRevenue') {
                                        return ` Doanh thu: ${formatVnd(ctx.parsed.y)}`;
                                    }
                                    return ` Số đơn: ${ctx.parsed.y} đơn`;
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { font: { size: 11 } },
                        },
                        yRevenue: {
                            type: 'linear',
                            position: 'left',
                            beginAtZero: true,
                            grid: { color: '#EDF2F7' },
                            ticks: {
                                font: { size: 11 },
                                callback: (v) => formatShortVnd(v),
                            },
                        },
                        yOrders: {
                            type: 'linear',
                            position: 'right',
                            beginAtZero: true,
                            grid: { drawOnChartArea: false },
                            ticks: {
                                stepSize: 1,
                                precision: 0,
                                font: { size: 11 },
                            },
                        },
                    },
                },
            }),
        );
    }

    // 2. Order Status Distribution (Doughnut)
    const statusCanvas = root.querySelector('#ew-chart-order-status');
    if (statusCanvas && payload.order_status) {
        instances.push(
            new Chart(statusCanvas, {
                type: 'doughnut',
                data: {
                    labels: payload.order_status.labels || [],
                    datasets: [
                        {
                            data: payload.order_status.counts || [],
                            backgroundColor: ['#157347', '#0070C0', '#004A85', '#D97706', '#DC2626'],
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '62%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { boxWidth: 11, padding: 10, font: { size: 11.5 } },
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ` ${ctx.label}: ${ctx.parsed} đơn`,
                            },
                        },
                    },
                },
            }),
        );
    }

    // 3. Revenue by Category (Horizontal Bar)
    const catCanvas = root.querySelector('#ew-chart-category-revenue');
    if (catCanvas && payload.category_revenue) {
        instances.push(
            new Chart(catCanvas, {
                type: 'bar',
                data: {
                    labels: payload.category_revenue.labels || [],
                    datasets: [
                        {
                            label: 'Doanh thu',
                            data: payload.category_revenue.revenue || [],
                            backgroundColor: ['#003366', '#004A85', '#0070C0', '#0F766E', '#E66E00', '#64748B'],
                            borderRadius: 4,
                            maxBarThickness: 22,
                        },
                    ],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ` Doanh thu: ${formatVnd(ctx.parsed.x)}`,
                            },
                        },
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            grid: { color: '#EDF2F7' },
                            ticks: { font: { size: 11 }, callback: (v) => formatShortVnd(v) },
                        },
                        y: {
                            grid: { display: false },
                            ticks: { font: { size: 11 } },
                        },
                    },
                },
            }),
        );
    }

    // 4. Top Selling SKUs (Bar)
    const skuCanvas = root.querySelector('#ew-chart-top-skus');
    if (skuCanvas && payload.top_products) {
        const quantities = payload.top_products.quantities || [];
        instances.push(
            new Chart(skuCanvas, {
                type: 'bar',
                data: {
                    labels: payload.top_products.labels || [],
                    datasets: [
                        {
                            label: 'Doanh thu SKU',
                            data: payload.top_products.revenue || [],
                            backgroundColor: '#0070C0',
                            borderRadius: 4,
                            maxBarThickness: 28,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => {
                                    const qty = quantities[ctx.dataIndex] ?? 0;
                                    return ` ${formatVnd(ctx.parsed.y)} (${qty} chiếc)`;
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { font: { size: 10.5 }, maxRotation: 25, minRotation: 0 },
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: '#EDF2F7' },
                            ticks: { font: { size: 11 }, callback: (v) => formatShortVnd(v) },
                        },
                    },
                },
            }),
        );
    }

    // 5. Customer Segment & Payment Method Mix (Doughnut)
    const payCanvas = root.querySelector('#ew-chart-payment-methods');
    if (payCanvas && payload.payment_methods) {
        instances.push(
            new Chart(payCanvas, {
                type: 'doughnut',
                data: {
                    labels: payload.payment_methods.labels || [],
                    datasets: [
                        {
                            data: payload.payment_methods.counts || [],
                            backgroundColor: ['#004A85', '#0070C0', '#D946EF', '#157347', '#E66E00'],
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '58%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { boxWidth: 11, padding: 8, font: { size: 11 } },
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ` ${ctx.label}: ${ctx.parsed} đơn`,
                            },
                        },
                    },
                },
            }),
        );
    }

    return () => {
        instances.forEach((chart) => {
            try {
                chart.destroy();
            } catch {
                // Ignore destroy errors
            }
        });
    };
}
