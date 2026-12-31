<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="mb-3"><BackLink :to="{ name: 'customerServers' }">{{ $t("Back to Servers") }}</BackLink></div>

  <div v-if="!server && loading" role="status" :aria-label="$t('Loading server')" class="space-y-5">
    <div class="panel">
      <div class="flex flex-wrap items-center justify-between gap-5 p-5">
        <div class="flex items-center gap-4">
          <Skeleton class="h-12 w-12 flex-shrink-0" />
          <div class="space-y-2"><Skeleton class="h-5 w-40" /><Skeleton class="w-28" /></div>
        </div>
        <div class="flex gap-2"><Skeleton class="h-9 w-28" /><Skeleton class="h-9 w-32" /></div>
      </div>
      <div :class="factsClass">
        <div v-for="n in 3" :key="n" :class="[factClass, 'sm:space-y-2.5']"><Skeleton class="w-20" /><Skeleton class="w-28" /></div>
      </div>
    </div>
    <div class="grid gap-5 md:grid-cols-2">
      <div v-for="card in 2" :key="card" class="panel">
        <div class="panel-head"><Skeleton class="h-9 w-9" /><Skeleton class="h-5 w-28" /></div>
        <div class="grid grid-cols-3 gap-4 p-5">
          <div v-for="n in 3" :key="n" class="space-y-2.5"><Skeleton class="w-14" /><Skeleton class="h-6 w-20 max-w-full" /></div>
        </div>
      </div>
    </div>
  </div>

  <div
    v-else-if="!server"
    class="panel px-6 py-10 text-center"
  >
    <p class="text-sm text-muted-fg">{{ $t("The server could not be loaded.") }}</p>
    <Button type="button" @click="fetchServer" class="mt-4">{{ $t("Try Again") }}</Button>
  </div>

  <div v-else class="space-y-5">
    <section class="panel">
      <div class="flex flex-col justify-between gap-5 p-5 md:flex-row md:items-center">
        <div class="flex items-center gap-4 min-w-0">
          <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl border border-line bg-card">
            <img v-if="provider" :src="provider.logo" alt="" class="h-7 w-7 object-contain" />
            <Icon v-else name="dns" :size="20" class="text-muted-fg" />
          </span>
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
              <h1 class="max-w-full truncate text-xl font-semibold tracking-tight" v-tooltip="server.name">
                {{ server.name }}
              </h1>
              <Badge
                :badgeTitle="status.label"
                :variant="status.variant"
                class="flex-shrink-0 whitespace-nowrap"
              />
            </div>
            <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-sm text-muted-fg">
              <template v-if="server.provider_name">{{ provider?.title || server.provider_name }} <span aria-hidden="true">·</span></template>
              <span class="flex items-center gap-1.5">
                {{ serverIp(server) || $t("No IP address yet") }}
                <button
                  v-if="serverIp(server)"
                  type="button"
                  :aria-label="$t('Copy IP address')"
                  class="flex h-6 w-6 items-center justify-center rounded-sm hover:bg-muted hover:text-foreground"
                  @click="copyToClipboard(server.ip)"
                >
                  <Icon name="copy" :size="14" />
                </button>
              </span>
            </p>
          </div>
        </div>

        <div class="flex flex-wrap gap-2 flex-shrink-0 max-sm:[&>*]:flex-auto">
          <router-link
            v-if="isCreating"
            :to="{ name: 'InstallationStatus', params: { server: server.id } }"
            class="btn btn-brand"
          >
            {{ $t("Installation Status") }}
          </router-link>
          <template v-else>
            <button
              v-if="page.status === 'offline'"
              type="button"
              class="btn btn-neutral"
              :disabled="reconnecting"
              @click="reconnect"
            >
              <Icon name="reconnect" />
              {{ $t("Reconnect") }}
            </button>
            <button
              type="button"
              class="btn btn-neutral"
              :disabled="!page.can.restart"
              @click="dialog = 'restart'"
            >
              <Icon name="restart_alt" />
              {{ $t("Restart") }}
            </button>
            <button
              type="button"
              class="btn btn-brand"
              :disabled="!page.can.open || opening"
              @click="openPanel"
            >
              <Icon name="readiness_score" />
              {{ $t("Server Panel") }}
            </button>
          </template>
        </div>
      </div>
      <dl :class="factsClass">
        <div v-for="item in details" :key="item.label" :class="factClass">
          <dt class="flex-shrink-0 text-muted-fg">{{ $t(item.label) }}</dt>
          <dd class="flex min-h-6 min-w-0 items-center gap-2 font-medium text-foreground sm:mt-1">
            <img v-if="item.logo" :src="item.logo" alt="" class="h-4 w-4 flex-shrink-0 object-contain" />
            <Icon v-else-if="item.icon" :name="item.icon" class="text-muted-fg" />
            <Skeleton v-if="item.loading" class="w-20" />
            <span v-else class="min-w-0 break-words">{{ item.value }}</span>
          </dd>
        </div>
      </dl>
    </section>

    <div role="status" :class="notices.length ? 'space-y-3' : '!mt-0'">
      <div
        v-for="notice in notices"
        :key="notice.text"
        :class="['flex items-start gap-3 rounded-lg px-5 py-3 text-sm', notice.color]"
      >
        <span
          :class="['inline-flex ', { 'animate-spin': notice.busy }]"
          aria-hidden="true"
        ><Icon :name="notice.busy ? 'progress_activity' : notice.icon" :size="20" /></span>
        <p>
          {{ notice.text }}
          <router-link v-if="notice.link" :to="notice.link.to" class="font-medium underline">
            {{ $t(notice.link.label) }}
          </router-link>
        </p>
      </div>
    </div>

    <div class="grid md:grid-cols-2 gap-5">
      <section v-for="card in cards" :key="card.title" class="panel">
        <div class="panel-head flex-wrap">
          <span class="icon-tile"><Icon :name="card.icon" :size="18" /></span>
          <h2 class="flex-auto text-[15px] font-semibold tracking-tight">{{ $t(card.title) }}</h2>
          <button
            v-if="card.canUpgrade"
            type="button"
            class="btn btn-neutral"
            @click="dialog = 'upgrade'"
          >
            <Icon name="rocket_launch" />
            {{ $t("Upgrade") }}
          </button>
          <span v-else-if="card.note" class="text-sm text-muted-fg">{{ card.note }}</span>
        </div>
        <dl class="grid grid-cols-3 gap-2 p-5 min-[360px]:gap-4">
          <div v-for="item in card.items" :key="item.label" class="min-w-0">
            <dt class="flex items-center gap-1.5 text-sm text-muted-fg">
              <Icon v-if="item.icon" :name="item.icon" :size="14" class="hidden min-[360px]:block" />
              {{ $t(item.label) }}
            </dt>
            <dd class="mt-1 break-words text-sm font-semibold tabular-nums tracking-tight text-foreground min-[360px]:text-base xl:text-xl">
              {{ item.value }}
            </dd>
          </div>
        </dl>
      </section>
    </div>

    <section
      class="panel flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center"
    >
      <div>
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Delete server") }}</h2>
        <p class="mt-0.5 text-sm text-muted-fg">
          {{ $t("The server and all its data are deleted. This can't be undone.") }}
        </p>
      </div>
      <button
        type="button"
        class="btn btn-danger"
        :disabled="!page.can.delete"
        @click="dialog = 'delete'"
      >
        <Icon name="delete" />
        {{ $t("Delete") }}
      </button>
    </section>

    <Confirmation
      :show="dialog === 'restart'"
      :showLoader="restarting"
      :confirmationTitle="$t('Restart this server?')"
      btnBgColor="bg-warning"
      :submitBtnTitle="$t('Restart')"
      @confirm="restart"
      @closeModal="dialog = null"
    >
      <template #icon>
        <span class="inline-flex text-warning"><Icon name="restart_alt" :size="18" /></span>
      </template>
      <template #content>
        <p class="text-sm text-muted-fg">
          {{ $t("Your websites will be offline for one or two minutes. Anything still running on the server will be stopped.") }}
        </p>
      </template>
    </Confirmation>
    <UpgradeServer
      :serverId="server.id"
      :show="dialog === 'upgrade'"
      @close="dialog = null"
      @started="fetchServer"
    />
    <DeleteServer
      :server="server"
      :show="dialog === 'delete'"
      @close="dialog = null"
      @deleted="$router.push({ name: 'customerServers' })"
    />
  </div>
</template>

<script>
import CloudLogos from "@/CloudProviders.js";
import { language } from "@/language";
import Services from "@/Services.js";
import DeleteServer from "@/components/user/servers/DeleteServer.vue";
import UpgradeServer from "@/components/user/servers/UpgradeServer.vue";

const STATUSES = {
  online: { label: "Connected", variant: "success" },
  offline: { label: "Disconnected", variant: "danger" },
  installing: { label: "Installing", variant: "dark" },
  failed: { label: "Failed", variant: "danger" },
  unpaid: { label: "Unpaid", variant: "warning" },
  upgrading: { label: "Upgrading", variant: "primary" },
};
const BLUE = "bg-brand/10 text-brand-text";
const RED = "bg-danger/10 text-danger";
const YELLOW = "bg-warning/10 text-warning";
const GREEN = "bg-success/10 text-success";
const DAY = 24 * 60 * 60 * 1000;

export default {
  name: "ServerDetails",
  components: {
    DeleteServer,
    UpgradeServer,
  },
  data() {
    return {
      breadcrumb: {
        icon: "dns",
        pages: [
          { name: "Servers", path: { name: "customerServers" } },
          { name: "Details" },
        ],
      },
      loading: false,
      server: null,
      page: null,
      // null: still loading. Empty: not known, the code is shown.
      city: null,
      dialog: null,
      opening: false,
      reconnecting: false,
      restarting: false,
      timer: null,
      factsClass: "grid gap-x-4 gap-y-3 border-t border-line px-5 py-4 sm:grid-cols-3",
      factClass: "flex min-w-0 items-center justify-between gap-4 text-sm sm:block",
    };
  },
  computed: {
    status() {
      return STATUSES[this.page.status] ?? { label: this.page.status, variant: "dark" };
    },
    provider() {
      return CloudLogos[this.server.provider_name];
    },
    isCreating() {
      return ["installing", "failed"].includes(this.page.status);
    },
    isUpgrading() {
      return this.page.upgrade?.status === "running";
    },
    notices() {
      const { status, upgrade, restarting } = this.page;
      const notices = [];

      if (this.isUpgrading) {
        notices.push({
          color: BLUE,
          busy: true,
          text: `${upgrade.message} ${this.$t("You can close this page. The upgrade will continue.")}`,
        });
      } else if (upgrade && Date.now() - new Date(upgrade.finished_at) < DAY) {
        notices.push(
          upgrade.status === "finished"
            ? { color: GREEN, icon: "check_circle", text: upgrade.message }
            : { color: RED, icon: "error", text: upgrade.message }
        );
      }
      if (restarting) {
        notices.push({
          color: BLUE,
          busy: true,
          text: this.$t("Your server is restarting. It will be back in one or two minutes."),
        });
      }
      if (status === "unpaid") {
        notices.push({
          color: YELLOW,
          icon: "account_balance_wallet",
          text: this.$t("Please add credits to use this server again."),
          link: { label: "Add Credits", to: { name: "wallet" } },
        });
      }
      return notices;
    },
    location() {
      const { code, country_code } = this.page.location;
      let country = country_code;
      try {
        country = country_code && new Intl.DisplayNames([language.value], { type: "region" }).of(country_code);
      } catch {
        // Not a country code: shown as it is.
      }
      return [this.city || code, country].filter(Boolean).join(", ") || "-";
    },
    cards() {
      const { plan, cost, can } = this.page;
      return [
        {
          title: "Plan",
          icon: "server",
          canUpgrade: can.upgrade,
          items: [
            { label: "CPU", icon: "cpu", value: plan ? this.$t("{n} Core | {n} Cores", plan.cores) : "-" },
            { label: "RAM", icon: "memory", value: plan ? `${Number((plan.ram_mb / 1024).toFixed(1))} GB` : "-" },
            { label: "Disk", icon: "disk", value: plan ? `${plan.disk_gb} GB` : "-" },
          ],
        },
        {
          title: "Cost",
          icon: "wallet",
          note: cost.since ? this.$t("Since {date}", { date: this.formatDay(cost.since) }) : "",
          items: [
            // null: nothing is charged yet. 0 is a real price.
            {
              label: "Monthly",
              value: cost.monthly == null ? "-" : this.formatMonthlyPrice(cost.monthly),
            },
            { label: "So far", value: this.formatCurrency(cost.until_now, 2) },
            { label: "Hours", value: cost.hours },
          ],
        },
      ];
    },
    details() {
      const webServer = Services[this.server.web_server];
      return [
        { label: "Location", icon: "location_on", value: this.location, loading: this.city === null },
        {
          label: "Operating System",
          value: this.server.version ? `Ubuntu ${this.server.version}` : "-",
          logo: this.server.version ? "/logo/ubuntu.svg" : "",
        },
        { label: "Web Server", value: webServer?.title || "-", logo: webServer?.logo },
      ];
    },
  },
  mounted() {
    this.fetchServer();
  },
  beforeUnmount() {
    this.isGone = true;
    clearTimeout(this.timer);
  },
  methods: {
    async fetchServer() {
      clearTimeout(this.timer);
      this.loading = true;
      try {
        const { data } = await this.$axios.get(`/servers/${this.$route.params.server}`);
        this.server = data.server;
        this.page = data.page;
        if (this.city === null) this.fetchCity();
      } catch ({ response }) {
        if (response?.status === 404) {
          this.$toast.error(this.$t("This server does not exist any more."));
          this.$router.push({ name: "customerServers" });
          return;
        }
        if (response?.status === 403) return this.showError(response);
      } finally {
        this.loading = false;
      }
      this.lookAgainLater();
    },
    // Upgrades and restarts run in the background.
    lookAgainLater() {
      if (this.isGone || !this.page) return;
      const seconds = this.isUpgrading ? 10 : this.page.restarting ? 15 : 0;
      if (seconds) this.timer = setTimeout(this.fetchServer, seconds * 1000);
    },
    async fetchCity() {
      const { code } = this.page.location;
      if (!code || !this.server.cloud_provider_id) {
        this.city = "";
        return;
      }
      let city = "";
      try {
        const { data } = await this.$axios.get(
          `/cloud-providers/${this.server.cloud_provider_id}/regions`
        );
        city = Object.values(data).find(({ value }) => value === code)?.name || "";
      } catch {
        // The code of the location is shown instead.
      }
      this.city = city;
    },
    async openPanel() {
      this.opening = true;
      try {
        const { data } = await this.$axios.get(`/servers/${this.server.id}/panel`);
        window.open(data.url, "_blank");
      } catch ({ response }) {
        this.showError(response);
      } finally {
        this.opening = false;
      }
    },
    async reconnect() {
      this.reconnecting = true;
      try {
        const { data } = await this.$axios.get(`/servers/${this.server.id}/reconnect`);
        this.$toast.success(data.message);
        await this.fetchServer();
      } catch ({ response }) {
        this.showError(response);
      } finally {
        this.reconnecting = false;
      }
    },
    async restart() {
      this.restarting = true;
      try {
        const { data } = await this.$axios.post(`/servers/${this.server.id}/restart`);
        this.$toast.success(data.message);
      } catch ({ response }) {
        this.showError(response);
      } finally {
        this.restarting = false;
        this.dialog = null;
      }
      this.fetchServer();
    },
    showError(response) {
      this.$toast.error(response?.data?.message || this.$t("Something went wrong. Please try again."));
    },
  },
};
</script>
