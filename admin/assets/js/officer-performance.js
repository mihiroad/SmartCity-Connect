document.addEventListener("DOMContentLoaded", function () {

    // ========================================
    // PRINT PERFORMANCE REPORT
    // ========================================

    const printButton = document.getElementById(
        "printPerformance"
    );

    if (printButton) {

        printButton.addEventListener("click", function () {

            window.print();

        });

    }


    // ========================================
    // CSV EXPORT
    // ========================================

    const exportButton = document.getElementById(
        "exportPerformance"
    );

    function escapeCsv(value) {

        let text = String(value ?? "").trim();

        // Prevent spreadsheet formula injection.

        if (/^[\s]*[=+\-@]/.test(text)) {

            text = "'" + text;

        }

        return '"' + text.replace(/"/g, '""') + '"';

    }

    if (exportButton) {

        exportButton.addEventListener("click", function () {

            const table = document.getElementById(
                "performanceTable"
            );

            if (!table) {

                return;

            }

            const csvRows = [];

            table.querySelectorAll("tr").forEach(function (row) {

                const values = [];

                row.querySelectorAll("th, td")
                    .forEach(function (cell) {

                        const copy = cell.cloneNode(true);

                        copy.querySelectorAll(
                            ".op-avatar, i, .op-progress-track"
                        ).forEach(function (element) {

                            element.remove();

                        });

                        const value = copy.textContent
                            .replace(/\s+/g, " ")
                            .trim();

                        values.push(escapeCsv(value));

                    });

                csvRows.push(values.join(","));

            });

            const csv = "\uFEFF" + csvRows.join("\r\n");

            const blob = new Blob(
                [csv],
                {
                    type: "text/csv;charset=utf-8;"
                }
            );

            const url = URL.createObjectURL(blob);

            const link = document.createElement("a");

            const today = new Date();

            const date = [
                today.getFullYear(),
                String(today.getMonth() + 1).padStart(2, "0"),
                String(today.getDate()).padStart(2, "0")
            ].join("-");

            link.href = url;

            link.download =
                "officer-performance-" + date + ".csv";

            document.body.appendChild(link);

            link.click();

            link.remove();

            setTimeout(function () {

                URL.revokeObjectURL(url);

            }, 1000);

        });

    }


    // ========================================
    // LOAD CHART DATA
    // ========================================

    const dataElement = document.getElementById(
        "officerChartData"
    );

    if (!dataElement) {

        return;

    }

    let data;

    try {

        data = JSON.parse(dataElement.textContent);

    } catch (error) {

        console.error(
            "Unable to load officer chart data.",
            error
        );

        return;

    }


    // ========================================
    // CHART EMPTY STATE
    // ========================================

    function showChartMessage(canvas, message) {

        if (!canvas || !canvas.parentElement) {

            return;

        }

        canvas.hidden = true;

        const messageBox = document.createElement("div");

        messageBox.className = "op-chart-message";

        messageBox.textContent = message;

        canvas.parentElement.appendChild(messageBox);

    }

    const comparisonCanvas = document.getElementById(
        "officerPerformanceChart"
    );

    const workloadCanvas = document.getElementById(
        "workloadChart"
    );

    if (typeof Chart === "undefined") {

        showChartMessage(
            comparisonCanvas,
            "Charts could not load. Check your internet connection."
        );

        showChartMessage(
            workloadCanvas,
            "Charts could not load. Check your internet connection."
        );

        return;

    }


    // ========================================
    // CHART SETTINGS
    // ========================================

    Chart.defaults.font.family = "Arial, sans-serif";

    Chart.defaults.font.size = 11;

    Chart.defaults.color = "#64748b";

    const charts = [];

    const reducedMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;


    // ========================================
    // OFFICER PERFORMANCE COMPARISON
    // ========================================

    if (comparisonCanvas) {

        const comparison = data.comparison;

        if (
            comparison.names.length === 0 ||
            !comparison.assigned.some(value => value > 0)
        ) {

            showChartMessage(
                comparisonCanvas,
                "No assigned complaint data available."
            );

        } else {

            const comparisonChart = new Chart(
                comparisonCanvas,
                {

                    type: "bar",

                    data: {

                        labels: comparison.names,

                        datasets: [

                            {
                                label: "Resolved",

                                data: comparison.resolved,

                                backgroundColor: "#15803d",

                                borderRadius: 4,

                                maxBarThickness: 26
                            },

                            {
                                label: "Open",

                                data: comparison.open,

                                backgroundColor: "#f59e0b",

                                borderRadius: 4,

                                maxBarThickness: 26
                            },

                            {
                                label: "Rejected",

                                data: comparison.rejected,

                                backgroundColor: "#ef4444",

                                borderRadius: 4,

                                maxBarThickness: 26
                            }

                        ]

                    },

                    options: {

                        indexAxis: "y",

                        responsive: true,

                        maintainAspectRatio: false,

                        animation: reducedMotion
                            ? false
                            : { duration: 700 },

                        plugins: {

                            legend: {

                                position: "bottom",

                                labels: {

                                    usePointStyle: true,

                                    padding: 18

                                }

                            },

                            tooltip: {

                                callbacks: {

                                    footer: function (items) {

                                        const index =
                                            items[0].dataIndex;

                                        return "Total Assigned: " +
                                            comparison.assigned[index];

                                    }

                                }

                            }

                        },

                        scales: {

                            x: {

                                stacked: true,

                                beginAtZero: true,

                                ticks: {

                                    precision: 0

                                },

                                grid: {

                                    color: "#edf2ee"

                                }

                            },

                            y: {

                                stacked: true,

                                grid: {

                                    display: false

                                }

                            }

                        }

                    }

                }
            );

            charts.push(comparisonChart);

        }

    }


    // ========================================
    // WORKLOAD DOUGHNUT CHART
    // ========================================

    if (workloadCanvas) {

        if (!data.workload.some(value => value > 0)) {

            showChartMessage(
                workloadCanvas,
                "No complaint workload data available."
            );

        } else {

            const workloadChart = new Chart(
                workloadCanvas,
                {

                    type: "doughnut",

                    data: {

                        labels: [
                            "Resolved",
                            "Open",
                            "Rejected"
                        ],

                        datasets: [

                            {

                                data: data.workload,

                                backgroundColor: [
                                    "#15803d",
                                    "#f59e0b",
                                    "#ef4444"
                                ],

                                borderColor: "#ffffff",

                                borderWidth: 3,

                                hoverOffset: 5

                            }

                        ]

                    },

                    options: {

                        responsive: true,

                        maintainAspectRatio: false,

                        cutout: "68%",

                        animation: reducedMotion
                            ? false
                            : { duration: 700 },

                        plugins: {

                            legend: {

                                position: "bottom",

                                labels: {

                                    usePointStyle: true,

                                    padding: 15

                                }

                            }

                        }

                    }

                }
            );

            charts.push(workloadChart);

        }

    }


    // ========================================
    // PRINT CHART RESIZING
    // ========================================

    window.addEventListener("beforeprint", function () {

        charts.forEach(function (chart) {

            chart.resize();

        });

    });

    window.addEventListener("afterprint", function () {

        charts.forEach(function (chart) {

            chart.resize();

        });

    });

});