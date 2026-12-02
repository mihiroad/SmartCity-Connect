document.addEventListener("DOMContentLoaded", function () {

    // ========================================
    // GET CHART ELEMENTS
    // ========================================

    const canvas = document.getElementById(
        "feedbackChart"
    );

    const dataElement = document.getElementById(
        "feedbackChartData"
    );

    if (!canvas || !dataElement) {

        return;

    }


    // ========================================
    // CHART MESSAGE
    // ========================================

    function showMessage(message) {

        canvas.hidden = true;

        const messageBox = document.createElement("div");

        messageBox.className = "mf-chart-message";

        messageBox.textContent = message;

        canvas.parentElement.appendChild(messageBox);

    }


    // ========================================
    // LOAD CHART DATA
    // ========================================

    let feedbackData;

    try {

        feedbackData = JSON.parse(
            dataElement.textContent
        );

    } catch (error) {

        showMessage("Unable to load feedback statistics.");

        console.error(error);

        return;

    }

    if (
        !Array.isArray(feedbackData) ||
        feedbackData.length !== 3
    ) {

        showMessage("Invalid feedback statistics.");

        return;

    }

    feedbackData = feedbackData.map(Number);

    if (
        feedbackData.some(
            value => !Number.isFinite(value) || value < 0
        )
    ) {

        showMessage("Invalid feedback statistics.");

        return;

    }

    const totalFeedback = feedbackData.reduce(
        (total, value) => total + value,
        0
    );

    if (totalFeedback === 0) {

        showMessage(
            "No citizen feedback available yet."
        );

        return;

    }


    // ========================================
    // CHECK CHART.JS
    // ========================================

    if (typeof Chart === "undefined") {

        showMessage(
            "Chart could not load. Check your internet connection."
        );

        return;

    }


    // ========================================
    // CENTER TEXT PLUGIN
    // ========================================

    const centerTextPlugin = {

        id: "feedbackCenterText",

        afterDraw(chart) {

            const ctx = chart.ctx;

            const area = chart.chartArea;

            const centerX =
                (area.left + area.right) / 2;

            const centerY =
                (area.top + area.bottom) / 2;

            ctx.save();

            ctx.textAlign = "center";

            ctx.textBaseline = "middle";

            ctx.fillStyle = "#243247";

            ctx.font = "bold 30px Arial";

            ctx.fillText(
                totalFeedback.toLocaleString(),
                centerX,
                centerY - 10
            );

            ctx.font = "12px Arial";

            ctx.fillStyle = "#64748b";

            ctx.fillText(
                "Total Reviews",
                centerX,
                centerY + 17
            );

            ctx.restore();

        }

    };


    // ========================================
    // CREATE FEEDBACK CHART
    // ========================================

    const reducedMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;

    new Chart(canvas, {

        type: "doughnut",

        data: {

            labels: [

                "Positive Feedback",
                "Neutral Feedback",
                "Negative Feedback"

            ],

            datasets: [

                {

                    data: feedbackData,

                    backgroundColor: [

                        "#15803d",
                        "#eab308",
                        "#ef4444"

                    ],

                    borderColor: "#ffffff",

                    borderWidth: 4,

                    hoverOffset: 6

                }

            ]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            cutout: "73%",

            animation: reducedMotion
                ? false
                : { duration: 700 },

            layout: {

                padding: 10

            },

            plugins: {

                legend: {

                    display: false

                },

                tooltip: {

                    callbacks: {

                        label: function (context) {

                            const value = Number(context.raw);

                            const percentage = (
                                (value / totalFeedback) * 100
                            ).toFixed(1);

                            return context.label +
                                ": " + value +
                                " (" + percentage + "%)";

                        }

                    }

                }

            }

        },

        plugins: [

            centerTextPlugin

        ]

    });

});