(function ($) {
    "use strict";

    let revenueChart = null;
    let quantityChart = null;

    function randomColor(index, alpha) {
        const palette = [
            [42, 115, 204],
            [225, 98, 53],
            [37, 166, 91],
            [173, 80, 194],
            [241, 177, 31],
            [67, 162, 214],
            [214, 84, 129],
            [95, 122, 84]
        ];

        const color = palette[index % palette.length];
        return `rgba(${color[0]}, ${color[1]}, ${color[2]}, ${alpha})`;
    }

    function setStatus(message, isError) {
        const $status = $("#bsa-status");
        $status.text(message || "");
        $status.toggleClass("bsa-error", !!isError);
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/\"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function toggleFilterInputs(type) {
        $(".bsa-filter-inputs").hide();
        $(`.bsa-filter-inputs[data-type='${type}']`).show();
    }

    function getSelectedStatuses() {
        const values = $("#bsa-statuses").val();
        if (Array.isArray(values) && values.length) {
            return values;
        }
        return Array.isArray(bsaData.defaultStatuses) ? bsaData.defaultStatuses : ["processing", "completed"];
    }

    function getPayload(actionName) {
        return {
            action: actionName,
            nonce: bsaData.nonce,
            filter_type: $("#bsa-filter-type").val(),
            start_date: $("#bsa-start-date").val(),
            end_date: $("#bsa-end-date").val(),
            specific_date: $("#bsa-specific-date").val(),
            month: $("#bsa-month").val(),
            year: $("#bsa-year").val(),
            statuses: getSelectedStatuses(),
            compare_previous: $("#bsa-compare-previous").is(":checked") ? 1 : 0
        };
    }

    function destroyCharts() {
        if (revenueChart) {
            revenueChart.destroy();
            revenueChart = null;
        }
        if (quantityChart) {
            quantityChart.destroy();
            quantityChart = null;
        }
    }

    function renderCharts(result) {
        const revenueCanvas = document.getElementById("bsa-revenue-chart");
        const quantityCanvas = document.getElementById("bsa-quantity-chart");
        const colors = result.labels.map((_, i) => randomColor(i, 0.65));
        const borderColors = result.labels.map((_, i) => randomColor(i, 1));

        destroyCharts();

        const revenueDatasets = [{
            label: "Current Revenue",
            data: result.currentRevenues,
            backgroundColor: colors,
            borderColor: borderColors,
            borderWidth: 1
        }];

        if (result.comparisonEnabled) {
            revenueDatasets.push({
                label: "Previous Revenue",
                data: result.previousRevenues,
                backgroundColor: "rgba(120, 120, 120, 0.35)",
                borderColor: "rgba(120, 120, 120, 1)",
                borderWidth: 1
            });
        }

        revenueChart = new Chart(revenueCanvas, {
            type: "bar",
            data: {
                labels: result.labels,
                datasets: revenueDatasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: true },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return `${ctx.dataset.label}: ${bsaData.currencySymbol}${ctx.raw}`;
                            }
                        }
                    }
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });

        const quantityDatasets = [{
            label: "Current Units",
            data: result.currentQuantities,
            borderColor: "rgba(42,115,204,1)",
            backgroundColor: "rgba(42,115,204,0.2)",
            pointBackgroundColor: "rgba(42,115,204,1)",
            tension: 0.25,
            fill: true
        }];

        if (result.comparisonEnabled) {
            quantityDatasets.push({
                label: "Previous Units",
                data: result.previousQuantities,
                borderColor: "rgba(120,120,120,1)",
                backgroundColor: "rgba(120,120,120,0.12)",
                pointBackgroundColor: "rgba(120,120,120,1)",
                tension: 0.25,
                fill: true
            });
        }

        quantityChart = new Chart(quantityCanvas, {
            type: "line",
            data: {
                labels: result.labels,
                datasets: quantityDatasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: true }
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });
    }

    function renderBestSellers(bestSellers) {
        const $tbody = $("#bsa-best-sellers-table tbody");
        $tbody.empty();

        if (!bestSellers || !bestSellers.length) {
            $tbody.append('<tr><td colspan="3">No data</td></tr>');
            return;
        }

        bestSellers.forEach((row) => {
            const html = `
                <tr>
                    <td>${escapeHtml(row.brand)}</td>
                    <td>${escapeHtml(row.product)}</td>
                    <td>${row.quantity}</td>
                </tr>
            `;
            $tbody.append(html);
        });
    }

    function fetchData() {
        const payload = getPayload("bsa_get_brand_sales_data");

        setStatus(bsaData.messages.loading, false);

        $.post(bsaData.ajaxUrl, payload)
            .done((response) => {
                if (!response || !response.success) {
                    const message = response && response.data && response.data.message
                        ? response.data.message
                        : bsaData.messages.error;
                    setStatus(message, true);
                    return;
                }

                const result = response.data;
                const hasBrandData = Array.isArray(result.labels) && result.labels.length > 0;
                if (!hasBrandData) {
                    setStatus(bsaData.messages.noData, false);
                    renderBestSellers([]);
                    destroyCharts();
                    return;
                }

                renderCharts(result);
                renderBestSellers(result.bestSellers);

                let text = `Showing ${result.period.start} to ${result.period.end}`;
                if (result.comparisonEnabled && result.previousPeriod) {
                    text += ` compared to ${result.previousPeriod.start} to ${result.previousPeriod.end}`;
                }
                setStatus(text, false);
            })
            .fail(() => {
                setStatus(bsaData.messages.error, true);
            });
    }

    function exportCsv() {
        const payload = getPayload("bsa_export_brand_sales_csv");
        setStatus(bsaData.messages.exporting, false);

        $.post(bsaData.ajaxUrl, payload)
            .done((response) => {
                if (!response || !response.success || !response.data || !response.data.csv) {
                    const message = response && response.data && response.data.message
                        ? response.data.message
                        : bsaData.messages.exportError;
                    setStatus(message, true);
                    return;
                }

                const filename = response.data.filename || "brand-sales-export.csv";
                const blob = new Blob([response.data.csv], { type: "text/csv;charset=utf-8;" });
                const url = window.URL.createObjectURL(blob);
                const link = document.createElement("a");
                link.href = url;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                window.URL.revokeObjectURL(url);

                setStatus(`CSV exported: ${filename}`, false);
            })
            .fail(() => {
                setStatus(bsaData.messages.exportError, true);
            });
    }

    $(document).ready(() => {
        const today = new Date();
        const thirtyDaysAgo = new Date();
        thirtyDaysAgo.setDate(today.getDate() - 30);

        const toISODate = (dt) => {
            const y = dt.getFullYear();
            const m = String(dt.getMonth() + 1).padStart(2, "0");
            const d = String(dt.getDate()).padStart(2, "0");
            return `${y}-${m}-${d}`;
        };

        $("#bsa-start-date").val(toISODate(thirtyDaysAgo));
        $("#bsa-end-date").val(toISODate(today));
        $("#bsa-specific-date").val(toISODate(today));
        $("#bsa-month").val(`${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, "0")}`);
        $("#bsa-year").val(today.getFullYear());

        toggleFilterInputs($("#bsa-filter-type").val());
        fetchData();

        $("#bsa-filter-type").on("change", function () {
            toggleFilterInputs($(this).val());
        });

        $("#bsa-filter-form").on("submit", function (e) {
            e.preventDefault();
            fetchData();
        });

        $("#bsa-export-csv").on("click", function () {
            exportCsv();
        });
    });
})(jQuery);
