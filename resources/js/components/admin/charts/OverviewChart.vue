<template>
  <apexchart type="area" height="220" :options="options" :series="series" />
</template>

<script>
import { language } from "@/language";
import { theme } from "@/theme";

export default {
  name: "OverviewChart",
  props: {
    title: { type: String, required: true },
    rows: { type: Array, required: true },
    money: Boolean,
  },
  computed: {
    series() {
      return [
        {
          name: this.title,
          data: this.rows.map((row) => [row.date, this.money ? row.total_amount : row.count]),
        },
      ];
    },
    options() {
      const format = (value) => (this.money ? this.formatCurrency(value) : Number(value).toFixed(0));
      const month = new Intl.DateTimeFormat(language.value, { month: "short", timeZone: "UTC" });
      const shortMonths = Array.from({ length: 12 }, (_, i) => month.format(Date.UTC(2026, i)));
      const day = language.value === "ja" ? "MMMd日" : "d MMM";
      const grey = theme.dark ? "#8b9096" : "#696f68";
      return {
        chart: {
          background: "transparent",
          fontFamily: "inherit",
          foreColor: grey,
          toolbar: { show: false },
          zoom: { enabled: false },
          locales: [{ name: "page", options: { shortMonths } }],
          defaultLocale: "page",
        },
        theme: { mode: theme.dark ? "dark" : "light" },
        colors: [`#${this.color_code}`],
        dataLabels: { enabled: false },
        stroke: { curve: "smooth", width: 2 },
        fill: { type: "gradient", gradient: { opacityFrom: 0.25, opacityTo: 0.02 } },
        markers: { size: 0, hover: { size: 5 } },
        grid: { borderColor: theme.dark ? "#2b2e31" : "#e1e4e0" },
        tooltip: { x: { format: language.value === "ja" ? `yyyy年${day}` : `${day} yyyy` }, y: { formatter: format } },
        yaxis: { min: 0, labels: { formatter: (value) => Number(value).toFixed(0) } },
        xaxis: {
          type: "datetime",
          axisBorder: { show: false },
          labels: { format: day, datetimeUTC: false },
        },
      };
    },
  },
};
</script>
