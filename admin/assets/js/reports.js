document.addEventListener("DOMContentLoaded", function () {

    // ========================================
    // DATE FILTER VALIDATION
    // ========================================

    const fromDate = document.getElementById("from_date");

    const toDate = document.getElementById("to_date");

    const reportFilter = document.getElementById("reportFilter");

    if (fromDate && toDate && reportFilter) {

        function validateDates() {

            toDate.setCustomValidity("");

            if (
                fromDate.value &&
                toDate.value &&
                fromDate.value > toDate.value
            ) {

                toDate.setCustomValidity(
                    "To date must be on or after From date."
                );

                return false;

            }

            return true;

        }

        fromDate.addEventListener("change", validateDates);

        toDate.addEventListener("change", validateDates);

        reportFilter.addEventListener("submit", function (event) {

            if (!validateDates()) {

                event.preventDefault();

                toDate.reportValidity();

            }

        });

    }


    // ========================================
    // PRINT REPORT
    // ========================================

    const printButton = document.getElementById("printReport");

    if (printButton) {

        printButton.addEventListener("click", function () {

            window.print();

        });

    }


    // ========================================
    // LOAD CHART DATA
    // ========================================

    const dataElement = document.getElementById("reportChartData");

    if (!dataElement) {

        return;

    }

    let data;

    try {

        data = JSON.parse(dataElement.textContent);

    } catch (error) {

        console.error("Invalid report chart data.", error);

        return;

    }


    // ========================================
    // CHART EMPTY STATE
    // ========================================

    function showChartMessage(canvas, message) {

        if (!canvas || !canvas.parentElement) {

            return;

        }

        const container = canvas.parentElement;

        canvas.hidden = true;

        const messageElement = document.createElement("div");

        messageElement.className = "rp-chart-message";

        messageElement.textContent = message;

        container.appendChild(messageElement);

    }

    if (typeof Chart === "undefined") {

        document.querySelectorAll(".rp-chart-container canvas")
            .forEach(function (canvas) {

                showChartMessage(
                    canvas,
                    "Charts could not load. Check your internet connection."
                );

            });

        return;

    }


    // ========================================
    // CHART DEFAULT SETTINGS
    // ========================================

    Chart.defaults.font.family = "Arial, sans-serif";

    Chart.defaults.font.size = 11;

    Chart.defaults.color = "#64748b";

    const charts = [];

    const reducedMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;

    function hasData(values) {

        return values.some(function (value) {

            return Number(value) > 0;

        });

    }

    function createChart(id, config, values) {

        const canvas = document.getElementById(id);

        if (!canvas) {

            return;

        }

        if (!hasData(values)) {

            showChartMessage(
                canvas,
                "No complaint data available for this period."
            );

            return;

        }

        config.options = {

            responsive: true,

            maintainAspectRatio: false,

            animation: reducedMotion ? false : {
                duration: 700
            },

            ...config.options

        };

        const chart = new Chart(canvas, config);

        charts.push(chart);

    }


    // ========================================
    // MONTHLY COMPLAINT CHART
    // ========================================

    createChart("monthlyChart", {

        type: "bar",

        data: {

            labels: data.monthlyLabels,

            datasets: [

                {
                    label: "Total Complaints",

                    data: data.monthlyValues,

                    backgroundColor: "#93c5fd",

                    borderRadius: 5,

                    maxBarThickness: 30
                },

                {
                    label: "Currently Resolved",

                    data: data.monthlyResolved,

                    backgroundColor: "#15803d",

                    borderRadius: 5,

                    maxBarThickness: 30
                }

            ]

        },

        options: {

            plugins: {

                legend: {

                    position: "bottom",

                    labels: {

                        usePointStyle: true,

                        padding: 20

                    }

                }

            },

            scales: {

                x: {

                    grid: {

                        display: false

                    }

                },

                y: {

                    beginAtZero: true,

                    ticks: {

                        precision: 0

                    },

                    grid: {

                        color: "#edf2ee"

                    }

                }

            }

        }

    }, data.monthlyValues);


    // ========================================
    // STATUS DOUGHNUT CHART
    // ========================================

    createChart("statusChart", {

        type: "doughnut",

        data: {

            labels: data.statusLabels,

            datasets: [

                {

                    data: data.statusValues,

                    backgroundColor: [

                        "#f59e0b",
                        "#60a5fa",
                        "#8b5cf6",
                        "#2563eb",
                        "#15803d",
                        "#ef4444",
                        "#f97316",
                        "#64748b"

                    ],

                    borderWidth: 3,

                    borderColor: "#ffffff",

                    hoverOffset: 5

                }

            ]

        },

        options: {

            cutout: "68%",

            plugins: {

                legend: {

                    position: "bottom",

                    labels: {

                        usePointStyle: true,

                        padding: 14,

                        boxWidth: 9

                    }

                }

            }

        }

    }, data.statusValues);


    // ========================================
    // PRIORITY CHART
    // ========================================

    createChart("priorityChart", {

        type: "bar",

        data: {

            labels: data.priorityLabels,

            datasets: [

                {

                    label: "Complaints",

                    data: data.priorityValues,

                    backgroundColor: [

                        "#22c55e",
                        "#f59e0b",
                        "#f97316",
                        "#dc2626"

                    ],

                    borderRadius: 7,

                    maxBarThickness: 48

                }

            ]

        },

        options: {

            plugins: {

                legend: {

                    display: false

                }

            },

            scales: {

                x: {

                    grid: {

                        display: false

                    }

                },

                y: {

                    beginAtZero: true,

                    ticks: {

                        precision: 0

                    },

                    grid: {

                        color: "#edf2ee"

                    }

                }

            }

        }

    }, data.priorityValues);


    // ========================================
    // CATEGORY HORIZONTAL BAR CHART
    // ========================================

    createChart("categoryChart", {

        type: "bar",

        data: {

            labels: data.categoryLabels,

            datasets: [

                {

                    label: "Complaints",

                    data: data.categoryValues,

                    backgroundColor: "#15803d",

                    borderRadius: 5,

                    maxBarThickness: 24

                }

            ]

        },

        options: {

            indexAxis: "y",

            plugins: {

                legend: {

                    display: false

                }

            },

            scales: {

                x: {

                    beginAtZero: true,

                    ticks: {

                        precision: 0

                    },

                    grid: {

                        color: "#edf2ee"

                    }

                },

                y: {

                    grid: {

                        display: false

                    }

                }

            }

        }

    }, data.categoryValues);


    // ========================================
    // RESIZE CHARTS FOR PRINT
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