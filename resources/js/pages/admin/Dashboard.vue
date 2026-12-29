<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Dashboard") }}</h1>
    <RefreshButton v-if="isSetUp" :loading="refreshing" @click="fetchStatistics" />
  </div>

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
    <!-- Title, number and note are rows of the list, so they stay level when one card needs two lines. -->
    <ul class="mt-1 grid grid-cols-2 gap-x-4 md:grid-cols-6 xl:grid-cols-5">
      <li
        v-for="card in cards"
        :key="card.title"
        class="row-span-3 mt-4 grid min-w-0 grid-rows-subgrid first:col-span-2 md:col-span-2 md:first:col-span-3 md:[&:nth-child(2)]:col-span-3 xl:!col-span-1"
      >
        <router-link :to="{ name: card.page }" class="panel panel-link row-span-3 !grid grid-rows-subgrid p-4">
          <span class="flex items-center justify-between gap-2">
            <span class="min-w-0 break-words text-sm font-medium text-muted-fg">{{ $t(card.title) }}</span>
            <span class="icon-tile !h-8 !w-8 max-sm:hidden"><Icon :name="card.icon" :size="16" /></span>
          </span>
          <Skeleton v-if="card.value === undefined" class="mt-1 h-8 w-24" />
          <span v-else class="mt-1 block truncate text-2xl font-semibold tabular-nums tracking-tight max-sm:text-xl" :title="card.value">
            {{ card.value }}
          </span>
          <span class="mt-1 block min-h-4 text-xs tabular-nums text-muted-fg">{{ card.note }}</span>
        </router-link>
      </li>
    </ul>

    <div class="mt-4 grid gap-4 xl:grid-cols-3">
      <section class="panel flex flex-col xl:col-span-2">
        <div class="panel-head flex-wrap">
          <span class="icon-tile"><Icon name="attach_money" :size="18" /></span>
          <h2 class="min-w-0 flex-1 text-[15px] font-semibold tracking-tight">{{ $t("Earnings") }}</h2>
          <div class="flex gap-1 rounded-lg bg-muted p-1 max-sm:w-full" role="group" :aria-label="$t('Earnings')">
            <button
              v-for="item in ranges"
              :key="item.key"
              type="button"
              :aria-pressed="range === item.key"
              :class="[
                'rounded-md px-2.5 py-1 text-[13px] font-medium outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand max-sm:flex-1 max-sm:px-1.5 max-sm:text-xs sm:text-sm',
                range === item.key ? 'bg-card text-foreground shadow-card' : 'text-muted-fg hover:text-foreground',
              ]"
              @click="showRange(item.key)"
            >
              {{ $t(item.title) }}
            </button>
          </div>
        </div>
        <div class="px-5 pt-4">
          <Skeleton v-if="earned === undefined" class="h-7 w-28" />
          <p v-else class="text-xl font-semibold tabular-nums tracking-tight">{{ earned }}</p>
        </div>
        <!-- As high as the cards beside it. -->
        <div class="relative mx-3 mb-2 mt-1 min-h-[230px] flex-1">
          <Skeleton v-if="rows === undefined" class="absolute inset-2 !h-auto" />
          <p v-else-if="!hasNumbers" class="absolute inset-0 flex items-center justify-center text-sm text-muted-fg">
            {{ rows ? $t("Nothing in this period") : "-" }}
          </p>
          <OverviewChart v-else class="absolute inset-0" :title="$t('Earnings')" :rows="rows" />
        </div>
      </section>

      <div class="grid gap-4 md:max-xl:grid-cols-2 xl:flex xl:flex-col">
        <section class="panel">
          <CardHead icon="dns" :title="$t('Server Status')" page="servers" />
          <div class="px-5 py-4">
            <div class="flex h-2 gap-0.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
              <template v-for="state in connections" :key="state.title">
                <span v-if="state.count" :class="state.color" :style="{ flexGrow: state.count }" class="min-w-1"></span>
              </template>
            </div>
            <dl class="mt-3 space-y-2 text-sm">
              <div v-for="state in connections" :key="state.title" class="flex items-center justify-between gap-3">
                <dt class="flex items-center gap-2">
                  <span :class="['h-2 w-2 flex-shrink-0 rounded-full', state.color]" aria-hidden="true"></span>
                  {{ $t(state.title) }}
                </dt>
                <Skeleton v-if="servers === undefined" class="h-5 w-8" />
                <dd v-else class="font-semibold tabular-nums">{{ servers ? state.count : "-" }}</dd>
              </div>
            </dl>
          </div>
        </section>
        <section class="panel xl:flex-1">
          <CardHead icon="settings_applications" :title="$t('Users by Country')" page="adminUsers" />
          <div v-if="countries === undefined" class="space-y-3 px-5 py-4">
            <Skeleton v-for="n in 3" :key="n" class="h-5 w-full" />
          </div>
          <ul v-else-if="countries?.length" class="space-y-3 px-5 py-4 text-sm">
            <li v-for="country in countries.slice(0, 5)" :key="country.country_name">
              <p class="flex justify-between gap-3">
                <span class="min-w-0 break-words">{{ country.country_name || "-" }}</span>
                <span class="flex-shrink-0 font-semibold tabular-nums">{{ country.total }}</span>
              </p>
              <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                <div class="h-full rounded-full bg-brand" :style="{ width: country.percentage + '%' }"></div>
              </div>
            </li>
          </ul>
          <p v-else class="px-5 py-4 text-sm text-muted-fg">{{ countries ? $t("No users yet") : "-" }}</p>
        </section>
      </div>
    </div>

    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <section v-for="list in lists" :key="list.title" class="panel md:max-xl:first:col-span-2">
        <CardHead :icon="list.icon" :title="$t(list.title)" :page="list.page" />
        <div v-if="list.rows === undefined" class="space-y-4 p-5">
          <Skeleton v-for="n in 5" :key="n" class="h-9 w-full" />
        </div>
        <ul v-else-if="list.rows?.length" class="divide-y divide-line text-sm">
          <li v-for="row in list.rows" :key="row.id">
            <component
              :is="row.to ? 'router-link' : 'div'"
              :to="row.to"
              :class="[
                'flex items-center gap-3 px-5 py-2.5 outline-none',
                { 'transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand': row.to },
              ]"
            >
              <UserAvatar :src="row.user?.avatar" :name="row.user?.name" class="h-8 w-8 text-xs max-[359px]:hidden xl:max-[1399px]:hidden" />
              <span class="min-w-0 flex-1">
                <span class="block truncate font-medium" :title="row.title">{{ row.title }}</span>
                <span class="block truncate text-xs text-muted-fg" :title="row.text">{{ row.text }}</span>
              </span>
              <span class="flex flex-shrink-0 flex-col items-end gap-0.5">
                <span :class="row.amount ? 'font-semibold tabular-nums' : 'text-xs leading-5 text-muted-fg'">{{ row.amount ?? row.date }}</span>
                <TransactionStatus v-if="row.amount" :status="row.status" />
                <UserStatus v-else-if="list.page === 'adminUsers'" :status="row.status" />
                <Badge v-else-if="row.status === 'open'" :badgeTitle="$t('Open')" variant="success" />
                <Badge v-else :badgeTitle="$t('Closed')" variant="dark" />
              </span>
            </component>
          </li>
        </ul>
        <p v-else class="px-5 py-8 text-center text-sm text-muted-fg">{{ list.rows ? $t(list.empty) : "-" }}</p>
      </section>
    </div>
  </template>
</template>

<script>
import { mapState } from "pinia";
import { defineAsyncComponent } from "vue";
import { useAuthStore } from "@/store/auth";
import { formatDay } from "@/formatDate";
import CardHead from "@/components/admin/CardHead.vue";
import UserStatus from "@/components/admin/UserStatus.vue";

const KEY = "dashboard-set-up";

export default {
  name: "Dashboard",
  components: {
    OverviewChart: defineAsyncComponent(() => import("@/components/admin/charts/OverviewChart.vue")),
    CardHead,
    UserStatus,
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
      // The API has two names for the same period: in the numbers and for the chart.
      ranges: [
        { key: "last7Days", title: "Last 7 Days", chart: "sevenDay" },
        { key: "last30Days", title: "Last 30 Days", chart: "last30Days" },
        { key: "last6Months", title: "Last 6 Months", chart: "sixMonth" },
      ],
      range: "last30Days",
      refreshing: false,
      // undefined: still loading. null: could not be loaded.
      summaries: {},
      charts: {},
      countries: undefined,
      servers: undefined,
      transactions: undefined,
      users: undefined,
      tickets: undefined,
      ticketCounts: undefined,
    };
  },
  computed: {
    ...mapState(useAuthStore, ["user"]),
    chart() {
      return this.ranges.find(({ key }) => key === this.range).chart;
    },
    // Everything there is; the note says how much of it is new.
    cards() {
      const numbers = (key) => {
        const recent = this.number(key, "last30Days");
        return { value: this.number(key, "total"), note: recent && `${this.$t("Last 30 Days")}: ${recent}` };
      };
      const { open, all } = this.ticketCounts ?? {};
      return [
        { title: "Total Earnings", icon: "attach_money", page: "adminTransaction", ...numbers("transaction") },
        { title: "Total Subscriptions", icon: "loyalty", page: "servers", ...numbers("subscription") },
        { title: "Total Users", icon: "groups", page: "adminUsers", ...numbers("user") },
        { title: "Total Servers", icon: "dns", page: "servers", ...numbers("server") },
        {
          title: "Open Tickets",
          icon: "confirmation_number",
          page: "admintickets",
          value: this.ticketCounts ? this.count(open) : this.ticketCounts === null ? "-" : undefined,
          note: this.ticketCounts && `${this.$t("All Tickets")}: ${this.count(all)}`,
        },
      ];
    },
    earned() {
      return this.number("transaction", this.range);
    },
    // One bar for each day; in the long period for each week, counted back from today.
    rows() {
      const days = this.charts[this.chart];
      if (!days) return days;
      const size = this.range === "last6Months" ? 7 : 1;
      const rows = [];
      for (let end = days.length; end > 0; end -= size) {
        const part = days.slice(Math.max(0, end - size), end);
        rows.unshift({
          from: part[0].date,
          to: part.at(-1).date,
          value: part.reduce((sum, day) => sum + Number(day.total_amount), 0),
        });
      }
      return rows;
    },
    hasNumbers() {
      return this.rows?.some(({ value }) => value > 0);
    },
    connections() {
      const { connected = 0, disconnected = 0, installing = 0 } = this.servers ?? {};
      return [
        { title: "Connected", count: connected, color: "bg-success" },
        { title: "Disconnected", count: disconnected, color: "bg-danger" },
        { title: "Installing", count: installing, color: "bg-muted-fg" },
      ];
    },
    lists() {
      const userPage = (name, user) => user && { name, params: { user: user.id } };
      return [
        {
          title: "Latest Transactions",
          icon: "attach_money",
          page: "adminTransaction",
          empty: "No Transactions Found",
          rows: this.transactions && this.transactions.map(({ id, user, final_amount, payment_gateway, status, created_at }) => ({
            id,
            user,
            status,
            to: userPage("userTransactions", user),
            title: user?.name || "-",
            text: [formatDay(created_at), payment_gateway].filter(Boolean).join(" · "),
            amount: this.formatCurrency(final_amount, 2),
          })),
        },
        {
          title: "New Users",
          icon: "groups",
          page: "adminUsers",
          empty: "No Users Found",
          // The number of users is without the administrator too.
          rows: this.users && this.users.filter(({ id }) => id !== this.user?.id).slice(0, 5).map((user) => ({
            id: user.id,
            user,
            status: user.status,
            to: userPage("userProfile", user),
            title: user.name || "-",
            text: user.email,
            date: formatDay(user.created_at),
          })),
        },
        {
          title: "Latest Tickets",
          icon: "confirmation_number",
          page: "admintickets",
          empty: "No Tickets Found",
          rows: this.tickets && this.tickets.map(({ id, user, title, status, created_at, latest_reply }) => ({
            id,
            user,
            status,
            to: { name: "adminTicketShow", params: { id } },
            title,
            text: user?.name || "-",
            // The API sorts by the last reply.
            date: formatDay(latest_reply?.created_at ?? created_at),
          })),
        },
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
    count(value) {
      return value.toLocaleString(window.siteSettings?.locale ?? "en-US");
    },
    number(key, name) {
      const summary = this.summaries[key];
      if (!summary) return summary === null ? "-" : undefined;
      const value = summary[`${key}_${name}`];
      return ["transaction", "subscription"].includes(key) ? this.formatCurrency(value, 2) : this.count(value);
    },
    showRange(range) {
      this.range = range;
      this.showChart();
    },
    async showChart() {
      if (!this.charts[this.chart]) this.report([await this.fetchChart(this.chart)]);
    },
    async fetchStatistics() {
      this.refreshing = true;
      const { chart } = this;
      this.report(
        await Promise.all([
          ...["transaction", "subscription", "user", "server"].map((key) => this.part(`dashboard/summary/${key}`, (data) => (this.summaries[key] = data), this.summaries[key])),
          this.fetchChart(chart),
          this.part("dashboard/users-by-country", (data) => (this.countries = data && data.usersByCountry), this.countries),
          this.part("dashboard/server-connection-counts", (data) => (this.servers = data && data.serverStatusCounts), this.servers),
          this.part("transactions?page=1&per_page=5", (data) => (this.transactions = data && data.transactions.data), this.transactions),
          this.part("users?page=1&per_page=6", (data) => (this.users = data && data.users.data), this.users),
          this.part(
            "tickets?page=1&per_page=5",
            (data) => {
              this.tickets = data && data.tickets.data;
              this.ticketCounts = data && { open: data.open_tickets_count, all: data.open_tickets_count + data.closed_tickets_count };
            },
            this.tickets,
          ),
        ]),
      );
      // The other charts are from before.
      this.charts = { [chart]: this.charts[chart] };
      this.refreshing = false;
      // Another one was chosen in the meantime.
      if (chart !== this.chart) this.showChart();
    },
    fetchChart(chart) {
      return this.part(`dashboard/chart/transaction/${chart}`, (data) => (this.charts[chart] = data && data.Transaction_chart_data), this.charts[chart]);
    },
    // Gives the message of an error. What was there before stays.
    part(url, use, old) {
      return this.$axios
        .get(`/admin/${url}`)
        .then(({ data }) => void use(data))
        .catch(({ response }) => {
          if (!old) use(null);
          return response?.data?.message;
        });
    },
    // One part that fails must not hide the others, and several get one message.
    report(errors) {
      const error = errors.find(Boolean);
      if (error) this.$toast.error(error);
    },
    async fetchSetup() {
      try {
        const { data } = await this.$axios.get("/admin/setup");
        this.setup = data.setup;
        this.isSetUp = Object.values(data.setup).every((value) => value === true);
        try {
          localStorage.setItem(KEY, this.isSetUp);
        } catch {
          // Not saved: the next visit waits for the answer again.
        }
      } catch ({ response }) {
        this.report([response?.data?.message]);
      }
      // No answer: the statistics are more useful than a list that never loads.
      if (!this.setup) this.isSetUp = true;
    },
  },
};
</script>
