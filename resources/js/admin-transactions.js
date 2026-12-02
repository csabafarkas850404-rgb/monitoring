// resources/js/admin-transactions.js
//
// Az admin "Tranzakciók" nézet (admin/transactions/index.blade.php) chart-ja.
// A controller (AdminTransactionController) egyetlen szerver-oldali render
// során számolja ki a teljes válasz - a chart-adatot (bucketelt sikeres/
// sikertelen/egyéb számok) a blade JSON-ként ágyazza be egy data-* attribútumba,
// itt csak beolvassuk és Chart.js-nek adjuk - nincs külön AJAX kérés.

import { Chart } from 'chart.js/auto';

document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('transactions-chart');

    if (!canvas) return;

    const chartData = JSON.parse(canvas.dataset.chart);
    const i18n = JSON.parse(canvas.dataset.i18n);

    // Ugyanaz a szín/görbe-simítás minden sornál - a status szerinti
    // borderColor/backgroundColor pár megegyezik az admin-dashboard
    // breakdown-chart azonos státuszú színeivel (lásd app.scss
    // .admin-dashboard-breakdown-bar__segment--succeeded/failed/... - CSS-ben
    // és itt JS-ben nem vonható össze egyetlen közös forrásba, de legalább a
    // három dataset közös opciói (tension, fill) ide vannak kiszervezve).
    const commonDatasetOptions = { tension: 0.25, fill: true };

    new Chart(canvas, {
        type: 'line',
        data: {
            labels: chartData.labels,
            datasets: [
                {
                    label: i18n.succeeded,
                    data: chartData.succeeded,
                    borderColor: '#198754',
                    backgroundColor: 'rgba(25, 135, 84, .15)',
                    ...commonDatasetOptions,
                },
                {
                    label: i18n.failed,
                    data: chartData.failed,
                    borderColor: '#dc3545',
                    backgroundColor: 'rgba(220, 53, 69, .15)',
                    ...commonDatasetOptions,
                },
                {
                    label: i18n.other,
                    data: chartData.other,
                    borderColor: '#6c757d',
                    backgroundColor: 'rgba(108, 117, 125, .1)',
                    ...commonDatasetOptions,
                },
            ],
        },
        options: {
            responsive: true,
            interaction: { mode: 'index', intersect: false },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0 },
                },
            },
        },
    });
});
