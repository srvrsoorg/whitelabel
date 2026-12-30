<template>
  <VueApexCharts type="bar" height="100%" :options="options" :series="series" />
</template>

<script>
import VueApexCharts from "vue3-apexcharts";
import { formatDays } from "@/formatDate";
import { theme } from "@/theme";

// The top of the axis and its lines, in round numbers.
function scale(highest) {
  const rough = highest / 4;
  const power = 10 ** Math.floor(Math.log10(rough));
  const step = [1, 2, 2.5, 5, 10].find((size) => size * power >= rough) * power;
  const lines = Math.ceil(highest / step);
  return { step, lines, max: step * lines };
}

export default {
  name: "OverviewChart",
  components: { VueApexCharts },
  props: {
    title: { type: String, required: true },
    // { from, to, value }: one bar each
    rows: { type: Array, required: true },
  },
  computed: {
    series() {
      return [{ name: this.title, data: this.rows.map(({ value }) => value) }];
    },
    options() {
      const { step, lines, max } = scale(Math.max(...this.rows.map(({ value }) => value)));
      const every = Math.ceil(this.rows.length / (window.innerWidth < 360 ? 3 : window.innerWidth < 640 ? 4 : 10));
      return {
        chart: {
          background: "transparent",
          fontFamily: "inherit",
          foreColor: theme.dark ? "#8b9096" : "#696f68",
          toolbar: { show: false },
          zoom: { enabled: false },
          animations: { enabled: false },
        },
        theme: { mode: theme.dark ? "dark" : "light" },
        colors: [`#${this.color_code}`],
        dataLabels: { enabled: false },
        legend: { show: false },
        plotOptions: { bar: { columnWidth: this.rows.length > 7 ? "65%" : "45%", borderRadius: 3, borderRadiusApplication: "end" } },
        grid: { borderColor: theme.dark ? "#2b2e31" : "#e1e4e0", padding: { left: 8, right: 20, bottom: -8 } },
        tooltip: {
          x: { formatter: (_, { dataPointIndex }) => formatDays(this.rows[dataPointIndex].from, this.rows[dataPointIndex].to) },
          y: { formatter: (value) => this.formatCurrency(value, 2) },
        },
        yaxis: { min: 0, max, tickAmount: lines, labels: { formatter: (value) => this.formatCurrency(value, step % 1 ? 2 : 0) } },
        xaxis: {
          categories: this.rows.map(({ from }, i) => (i % every ? "" : formatDays(from, from, false))),
          axisBorder: { show: false },
          axisTicks: { show: false },
          labels: { rotate: 0, hideOverlappingLabels: false },
          tooltip: { enabled: false },
        },
      };
    },
  },
};
</script>
