<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Overview") }}</h1>
    <div class="flex items-center gap-2">
      <RefreshButton :loading="refreshing" @click="load" />
      <div v-if="user?.email_verified_at === null" v-tooltip="$t('Please verify your email address to create a server.')">
        <Button disabled><Icon name="plus" /> {{ $t("Create Server") }}</Button>
      </div>
      <router-link v-else :to="{ name: 'serverConnect' }" class="btn btn-brand">
        <Icon name="plus" /> {{ $t("Create Server") }}
      </router-link>
    </div>
  </div>

  <ul class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <li v-for="card in cards" :key="card.title">
      <router-link
        :to="{ name: card.page }"
        class="panel block h-full p-5 outline-none transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-brand"
      >
        <span class="flex items-center justify-between gap-3">
          <span class="text-sm font-medium text-muted-fg">{{ $t(card.title) }}</span>
          <span class="icon-tile"><Icon :name="card.icon" :size="18" /></span>
        </span>
        <Skeleton v-if="card.value === undefined" class="mt-2 h-8 w-24" />
        <span v-else class="mt-2 block text-2xl font-semibold tabular-nums tracking-tight">{{ card.value }}</span>
        <span :class="['mt-1 block min-h-5 break-words text-sm', card.tone ?? 'text-muted-fg']">{{ card.note }}</span>
      </router-link>
    </li>
  </ul>

  <section class="panel mt-5">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="history" :size="18" /></span>
      <h2 class="flex-1 text-[15px] font-semibold tracking-tight">{{ $t("Activities") }}</h2>
      <router-link v-if="activities?.length" :to="{ name: 'AccountActivity' }" :class="linkClass">{{ $t("View all") }}</router-link>
    </div>
    <div v-if="activities === undefined" class="space-y-5 p-5"><Skeleton v-for="n in 3" :key="n" class="h-9" /></div>
    <ul v-else-if="activities?.length" class="divide-y divide-line">
      <li v-for="activity in activities" :key="activity.id" class="px-5 py-3 text-sm sm:flex sm:items-center sm:justify-between sm:gap-6">
        <p class="line-clamp-2 min-w-0 break-words">{{ activity.content || "-" }}</p>
        <p class="mt-0.5 flex-shrink-0 text-xs text-muted-fg sm:mt-0 sm:text-sm">{{ formatDate(activity.created_at) }}</p>
      </li>
    </ul>
    <p v-else class="px-5 py-10 text-center text-sm text-muted-fg">{{ activities ? $t("No Activities Found") : "-" }}</p>
  </section>
</template>

<script>
import { mapActions, mapState } from "pinia";
import { formatMonth } from "@/formatDate";
import { useAuthStore } from "@/store/auth";

const FEW_DAYS = 7;

export default {
  name: "Overview",
  data() {
    return {
      breadcrumb: { icon: "grid_view", pages: [{ name: "Overview" }] },
      linkClass: "rounded-sm text-sm font-medium text-brand-text outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand",
      refreshing: false,
      // undefined: still loading. null: could not be loaded.
      usage: undefined,
      servers: undefined,
      tickets: undefined,
      activities: undefined,
    };
  },
  computed: {
    ...mapState(useAuthStore, ["user"]),
    cards() {
      // The server counts months in UTC, so the name must not come from the local clock.
      const today = new Date();
      const days = this.user?.credits_days_left;
      const { failed, installing } = this.servers?.counts ?? {};
      const reply = this.tickets?.tickets.data[0]?.latest_reply;
      return [
        {
          title: "Available Credits",
          icon: "wallet",
          page: "wallet",
          value: this.user ? this.formatCurrency(this.user.credits) : undefined,
          note: days == null ? "" : days < 1 ? this.$t("Less than one day left") : this.$t("Enough for about {n} day | Enough for about {n} days", days),
          tone: days != null && days < FEW_DAYS ? "text-warning" : undefined,
        },
        {
          title: "Current Month Usage",
          icon: "calendar",
          page: "customerUsage",
          value: this.shown(this.usage, (usage) => this.formatCurrency(usage.monthly_deducted_amount)),
          note: formatMonth(today.getUTCFullYear(), today.getUTCMonth() + 1),
        },
        {
          title: "Servers",
          icon: "dns",
          page: "customerServers",
          value: this.shown(this.servers, (servers) => servers.total),
          note: failed ? this.$t("{n} failed", failed) : installing ? this.$t("{n} installing", installing) : this.servers?.counts && this.servers.total ? this.$t("All connected") : "",
          tone: failed ? "text-danger" : undefined,
        },
        {
          title: "Open Tickets",
          icon: "confirmation_number",
          page: "tickets",
          value: this.shown(this.tickets, (tickets) => tickets.open_tickets_count),
          note: reply ? this.$t("{time} by {name}", { time: reply.created_at_human, name: reply.reply_by }) : "",
        },
      ];
    },
  },
  created() {
    this.load();
  },
  methods: {
    ...mapActions(useAuthStore, ["getUser"]),
    shown(answer, value) {
      return answer ? value(answer) : answer === null ? "-" : undefined;
    },
    async load() {
      this.refreshing = true;
      // One part that fails must not hide the others, and several get one message.
      let error;
      const part = (name, url, read) =>
        this.$axios
          .get(url)
          .then(({ data }) => (this[name] = read(data)))
          .catch(({ response }) => {
            this[name] ??= null;
            error ??= response?.data?.message;
          });
      await Promise.all([
        this.getUser(),
        part("usage", "/usage-summaries?per_page=1", (data) => data),
        part("servers", "/servers?per_page=1", (data) => ({ ...data.servers, counts: data.counts })),
        part("tickets", "/user/tickets?status=open&per_page=1", (data) => data),
        part("activities", "/activities?per_page=5", (data) => data.activities.data),
      ]);
      if (error) this.$toast.error(error);
      this.refreshing = false;
    },
  },
};
</script>
