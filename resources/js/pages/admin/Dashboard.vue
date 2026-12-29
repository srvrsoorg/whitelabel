<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Dashboard") }}</h1>

  <div v-if="isSetUp === null" role="status" :aria-label="$t('Loading')" class="panel mt-5 space-y-3 p-5">
    <Skeleton class="h-5 w-40" />
    <Skeleton class="w-72 max-w-full" />
  </div>

  <section v-else-if="!isSetUp" class="panel mt-5" :aria-busy="!setup">
    <div class="panel-head head-row">
      <span class="icon-tile"><Icon name="rocket_launch" :size="18" /></span>
      <div class="head-text min-w-0">
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Getting Started") }}</h2>
        <p class="text-sm text-muted-fg">{{ $t("Complete these steps before your customers use the panel.") }}</p>
      </div>
    </div>
    <ol class="divide-y divide-line">
      <li
        v-for="step in steps"
        :key="step.key"
        class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-5 py-4"
      >
        <div class="flex min-w-0 items-start gap-3 sm:items-center">
          <span class="icon-tile"><Icon :name="step.icon" :size="18" /></span>
          <div class="min-w-0">
            <p class="flex items-center gap-1.5 font-medium">
              {{ $t(step.title) }}
              <a
                :href="`https://serveravatar.com/docs/add-on/self-hosted/${step.docs}`"
                target="_blank"
                rel="noopener"
                :aria-label="$t('Help for {name}', { name: $t(step.title) })"
                v-tooltip="$t('Help')"
                class="text-muted-fg hover:text-foreground"
              >
                <Icon name="help" :size="14" />
              </a>
            </p>
            <p class="text-sm text-muted-fg">{{ $t(step.text) }}</p>
          </div>
        </div>
        <!-- As high as the button in every state, so nothing moves on phones. -->
        <div class="flex min-h-9 items-center max-sm:ml-12">
          <Skeleton v-if="!setup" class="h-9 w-32" />
          <Badge v-else-if="setup[step.key]" :badgeTitle="$t('Done')" variant="success" />
          <router-link v-else :to="{ name: step.page }" class="btn btn-brand">{{ $t(step.button) }}</router-link>
        </div>
      </li>
    </ol>
  </section>

  <template v-else>
    <section v-for="section in sections" :key="section.key" class="mt-7 first-of-type:mt-5">
      <h2 class="flex items-center gap-3 text-lg font-semibold tracking-tight">
        <span class="icon-tile"><Icon :name="section.icon" :size="18" /></span>
        {{ $t(section.title) }}
      </h2>
      <dl class="panel mt-3 grid grid-cols-2 gap-px overflow-hidden bg-line md:grid-cols-3 xl:grid-cols-5">
        <div v-for="period in periods" :key="period.key" class="min-w-0 bg-card px-5 py-4 last:col-span-2 md:last:col-span-1">
          <dt class="text-sm text-muted-fg">{{ $t(period.title) }}</dt>
          <dd v-if="section.summary" class="mt-1 flex flex-wrap items-center justify-between gap-2">
            <span class="min-w-0 truncate text-xl font-semibold tabular-nums tracking-tight">
              {{ amount(section, section.summary[`${section.key}_${period.key}`]) }}
            </span>
            <Trend
              v-if="section.trend && period.key !== 'total'"
              :value="section.summary[`${section.key}_${period.key}_percentage`]"
            />
          </dd>
          <Skeleton v-else class="mt-1 h-7 w-24" />
        </div>
      </dl>

      <div :class="['mt-4 grid gap-4', { 'xl:grid-cols-3': section.aside }]">
        <div :class="['panel p-5', { 'xl:col-span-2': section.aside }]">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-[15px] font-semibold tracking-tight">{{ $t(section.chart) }}</h3>
            <div class="flex gap-1 rounded-lg bg-muted p-1" role="group" :aria-label="$t(section.chart)">
              <button
                v-for="range in ranges"
                :key="range.key"
                type="button"
                :aria-pressed="tabs[section.key] === range.key"
                :class="[
                  'rounded-md px-2.5 py-1 text-sm font-medium transition-colors',
                  tabs[section.key] === range.key
                    ? 'bg-card text-foreground shadow-card'
                    : 'text-muted-fg hover:text-foreground',
                ]"
                @click="showRange(section.key, range.key)"
              >
                {{ $t(range.title) }}
              </button>
            </div>
          </div>
          <OverviewChart
            v-if="section.rows"
            class="mt-3"
            :title="$t(section.title)"
            :rows="section.rows"
            :money="section.money"
          />
          <Skeleton v-else class="mt-3 h-[220px] w-full" />
        </div>

        <div v-if="section.aside === 'countries'" class="panel p-5">
          <h3 class="text-[15px] font-semibold tracking-tight">{{ $t("Users by Country") }}</h3>
          <div v-if="!userCountryCount" class="mt-4 space-y-5">
            <div v-for="n in 5" :key="n" class="space-y-2">
              <div class="flex justify-between"><Skeleton class="w-28" /><Skeleton class="w-8" /></div>
              <Skeleton class="h-1.5 w-full" />
            </div>
          </div>
          <p v-else-if="!userCountryCount.length" class="mt-4 text-sm text-muted-fg">{{ $t("No users yet") }}</p>
          <ul v-else class="mt-4 space-y-4">
            <li v-for="country in userCountryCount.slice(0, 5)" :key="country.country_name" class="text-sm">
              <p class="flex justify-between gap-3">
                <span class="truncate" v-tooltip="country.country_name">{{ country.country_name }}</span>
                <span class="tabular-nums text-muted-fg">{{ country.total }}</span>
              </p>
              <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted">
                <div class="h-full rounded-full bg-brand" :style="{ width: country.percentage + '%' }"></div>
              </div>
            </li>
          </ul>
        </div>

        <div v-else-if="section.aside === 'connections'" class="panel p-5">
          <h3 class="text-[15px] font-semibold tracking-tight">{{ $t("Connection") }}</h3>
          <dl class="mt-2 divide-y divide-line">
            <div v-for="item in connections" :key="item.title" class="flex items-center justify-between gap-3 py-3.5">
              <dt class="flex items-center gap-2.5 text-sm">
                <span :class="['h-2 w-2 flex-shrink-0', item.color]" aria-hidden="true"></span>
                {{ $t(item.title) }}
              </dt>
              <dd v-if="serverCounts" class="text-xl font-semibold tabular-nums">{{ item.count }}</dd>
              <Skeleton v-else class="h-7 w-10" />
            </div>
          </dl>
        </div>
      </div>
    </section>
  </template>
</template>

<script>
import { defineAsyncComponent } from "vue";
import Trend from "@/components/admin/Trend.vue";

const SECTIONS = [
  { key: "user", title: "Users", chart: "Users Overview", icon: "groups", trend: true, aside: "countries" },
  { key: "transaction", title: "Earnings", chart: "Earnings Overview", icon: "attach_money", trend: true, money: true },
  { key: "server", title: "Servers", chart: "Servers Overview", icon: "dns", aside: "connections" },
  { key: "subscription", title: "Subscriptions", chart: "Subscriptions Overview", icon: "loyalty", money: true },
  { key: "ticket", title: "Tickets", chart: "Tickets Overview", icon: "confirmation_number" },
];

const KEY = "dashboard-set-up";

export default {
  name: "Dashboard",
  components: {
    OverviewChart: defineAsyncComponent(() => import("@/components/admin/charts/OverviewChart.vue")),
    Trend,
  },
  data() {
    return {
      breadcrumb: {
        icon: "grid_view",
        pages: [{ name: "Dashboard" }],
      },
      setup: null,
      // Which of the two views to show. null: not known yet in this browser.
      isSetUp: null,
      steps: [
        {
          key: "application_setup",
          title: "Application Setup",
          text: "Set the name, logo and colors of your panel.",
          icon: "deployed_code",
          docs: "site-settings",
          page: "billingSetings",
          button: "Site Settings",
        },
        {
          key: "billing_management",
          title: "Billing Management",
          text: "Add your billing details, taxes and other billing settings.",
          icon: "lab_profile",
          docs: "billing/settings",
          page: "Settings",
          button: "Billing Management",
        },
        {
          key: "smtp_setup",
          title: "SMTP Setup",
          text: "Add your SMTP details, so the panel can send emails.",
          icon: "mail",
          docs: "integrations/smtp",
          page: "SMTP",
          button: "SMTP Setup",
        },
        {
          key: "payment_integration",
          title: "Payment Integrations",
          text: "Choose how your customers can pay.",
          icon: "credit_card",
          docs: "integrations/payments",
          page: "payment",
          button: "Payment Integration",
        },
        {
          key: "plan_management",
          title: "Plan Management",
          text: "Choose the plans you sell and their prices.",
          icon: "loyalty",
          docs: "billing/plan",
          page: "integrateCloudPlatForms",
          button: "Plan Management",
        },
      ],
      periods: [
        { key: "today", title: "Today" },
        { key: "last7Days", title: "Last 7 Days" },
        { key: "last30Days", title: "Last 30 Days" },
        { key: "last6Months", title: "Last 6 Months" },
        { key: "total", title: "Total" },
      ],
      ranges: [
        { key: "sevenDay", title: "Week" },
        { key: "last30Days", title: "Month" },
        { key: "thisYear", title: "Year" },
      ],
      tabs: Object.fromEntries(SECTIONS.map(({ key }) => [key, "sevenDay"])),
      summaries: {},
      charts: {},
      userCountryCount: null,
      serverCounts: null,
    };
  },
  computed: {
    sections() {
      return SECTIONS.map((section) => ({
        ...section,
        summary: this.summaries[section.key],
        rows: this.charts[section.key],
      }));
    },
    connections() {
      const { connected = 0, disconnected = 0, installing = 0 } = this.serverCounts ?? {};
      return [
        { title: "Connected Servers", count: connected, color: "bg-success" },
        { title: "Disconnected Servers", count: disconnected, color: "bg-danger" },
        { title: "Installing Servers", count: installing, color: "bg-muted-fg" },
      ];
    },
  },
  watch: {
    isSetUp(isSetUp) {
      if (isSetUp) this.fetchStatistics();
    },
  },
  created() {
    // Start with the view of the last visit, so the page doesn't change once the answer is here.
    try {
      this.isSetUp = JSON.parse(localStorage.getItem(KEY));
    } catch {
      // Not readable: wait for the answer.
    }
    this.fetchSetup();
  },
  methods: {
    amount({ money }, value) {
      return money ? this.formatCurrency(value) : value;
    },
    showRange(key, range) {
      this.tabs[key] = range;
      this.fetchChart(key);
    },
    fetchStatistics() {
      this.fetchUserCountryCount();
      this.fetchConnectedServer();
      SECTIONS.forEach(({ key }) => {
        this.fetchSummary(key);
        this.fetchChart(key);
      });
    },
    async load(url, use) {
      await this.$axios
        .get(url)
        .then(({ data }) => use(data))
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
    async fetchSetup() {
      await this.load("/admin/setup", ({ setup }) => {
        this.setup = setup;
        this.isSetUp = Object.values(setup).every((value) => value === true);
        try {
          localStorage.setItem(KEY, this.isSetUp);
        } catch {
          // Not saved: the next visit waits for the answer again.
        }
      });
      // No answer: the statistics are more useful than a list that never loads.
      if (!this.setup) this.isSetUp = true;
    },
    fetchSummary(key) {
      this.load(`/admin/dashboard/summary/${key}`, (data) => {
        this.summaries[key] = data;
      });
    },
    fetchChart(key) {
      const range = this.tabs[key];
      this.load(`/admin/dashboard/chart/${key}/${range}`, (data) => {
        // A slow answer for a range that was left must not replace the new one.
        if (this.tabs[key] !== range) return;
        this.charts[key] = data[`${key.charAt(0).toUpperCase()}${key.slice(1)}_chart_data`];
      });
    },
    fetchUserCountryCount() {
      this.load("/admin/dashboard/users-by-country", (data) => {
        this.userCountryCount = data.usersByCountry;
      });
    },
    fetchConnectedServer() {
      this.load("/admin/dashboard/server-connection-counts", (data) => {
        this.serverCounts = data.serverStatusCounts ?? {};
      });
    },
  },
};
</script>
