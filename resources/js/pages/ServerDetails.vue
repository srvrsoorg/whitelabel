<template>
  <Breadcrumb :breadcrumb="breadcrumb" />

  <div v-if="!server && loading" role="status" :aria-label="$t('Loading server')" class="space-y-5">
    <div :class="[cardClass, 'flex flex-wrap items-center justify-between gap-5']">
      <div class="flex items-center gap-4">
        <Skeleton class="h-12 w-12 flex-shrink-0" />
        <div class="space-y-2"><Skeleton class="h-5 w-40" /><Skeleton class="w-28" /></div>
      </div>
      <div class="flex gap-3"><Skeleton class="h-9 w-28" /><Skeleton class="h-9 w-32" /></div>
    </div>
    <div class="grid gap-5 md:grid-cols-2">
      <div v-for="card in 2" :key="card" :class="cardClass">
        <Skeleton class="my-2 h-5 w-28" />
        <div class="mt-4 grid grid-cols-3 gap-4">
          <div v-for="n in 3" :key="n" class="space-y-2.5"><Skeleton class="w-14" /><Skeleton class="h-5 w-20" /></div>
        </div>
      </div>
    </div>
    <div :class="cardClass">
      <Skeleton class="h-5 w-20" />
      <div class="mt-4 grid min-[360px]:grid-cols-2 xl:grid-cols-4 gap-x-4 gap-y-5">
        <div v-for="n in 8" :key="n" class="space-y-2.5"><Skeleton class="w-20" /><Skeleton class="w-28" /></div>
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
    <section
      :class="[cardClass, 'flex flex-col md:flex-row md:items-center justify-between gap-5']"
    >
      <div class="flex items-center gap-4 min-w-0">
        <span
          class="flex h-12 w-12 flex-shrink-0 items-center justify-center"
          v-tooltip="provider?.title"
        >
          <img v-if="provider" :src="provider.logo" :alt="provider.title" class="h-9 w-9" />
          <span v-else class="inline-flex text-muted-fg"><Icon name="dns" :size="20" /></span>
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
          <p class="mt-0.5 flex items-center gap-1.5 text-sm text-muted-fg">
            {{ server.ip || $t("No IP address yet") }}
            <button
              v-if="server.ip"
              type="button"
              :aria-label="$t('Copy IP address')"
              class="flex h-6 w-6 items-center justify-center rounded-sm hover:bg-muted hover:text-foreground"
              @click="copyToClipboard(server.ip)"
            >
              <Icon name="copy" :size="14" />
            </button>
          </p>
        </div>
      </div>

      <div class="flex flex-wrap gap-3 flex-shrink-0 max-sm:[&>*]:flex-auto">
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
      <section v-for="card in cards" :key="card.title" :class="cardClass">
        <div class="flex h-9 items-center justify-between gap-3">
          <h2 class="text-[15px] font-semibold tracking-tight">{{ $t(card.title) }}</h2>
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
        <dl class="mt-4 grid grid-cols-3 gap-4">
          <div v-for="item in card.items" :key="item.label" class="min-w-0">
            <dt class="text-sm text-muted-fg">{{ $t(item.label) }}</dt>
            <dd class="mt-1 truncate text-base sm:text-lg font-medium text-foreground">
              {{ item.value }}
            </dd>
          </div>
        </dl>
      </section>
    </div>

    <section :class="cardClass">
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Details") }}</h2>
      <dl class="mt-4 grid min-[360px]:grid-cols-2 xl:grid-cols-4 gap-x-4 gap-y-5">
        <div v-for="item in details" :key="item.label" class="min-w-0">
          <dt class="text-sm text-muted-fg">{{ $t(item.label) }}</dt>
          <dd class="mt-1 flex h-6 items-center gap-2 text-sm font-medium text-foreground">
            <img v-if="item.logo" :src="item.logo" alt="" class="h-5 w-auto flex-shrink-0" />
            <Skeleton v-if="item.loading" class="w-20" />
            <span v-else class="truncate" v-tooltip="item.value">{{ item.value }}</span>
          </dd>
        </div>
      </dl>
    </section>

    <section
      :class="[cardClass, 'flex flex-col sm:flex-row sm:items-center justify-between gap-4']"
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
      @deleted="$router.push({ name: 'dashboard' })"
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
          { name: "Servers", path: { name: "dashboard" } },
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
      cardClass: "panel p-5",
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
      } else if (status === "installing") {
        notices.push({
          color: BLUE,
          busy: true,
          text: this.$t("Your server is still being created."),
        });
      } else if (status === "failed") {
        notices.push({
          color: RED,
          icon: "error",
          text: this.$t("Your server could not be created."),
        });
      } else if (status === "offline" && !restarting) {
        notices.push({
          color: RED,
          icon: "link_off",
          text: this.$t("Your server is not connected. Please click Reconnect to try again."),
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
          canUpgrade: can.upgrade,
          items: [
            { label: "CPU", value: plan ? this.$t("{n} Core | {n} Cores", plan.cores) : "-" },
            { label: "RAM", value: plan ? `${Number((plan.ram_mb / 1024).toFixed(1))} GB` : "-" },
            { label: "Disk", value: plan ? `${plan.disk_gb} GB` : "-" },
          ],
        },
        {
          title: "Cost",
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
        {
          label: "Provider",
          value: this.provider?.title || this.server.provider_name || "-",
          logo: this.provider?.logo,
        },
        { label: "Location", value: this.location, loading: this.city === null },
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
          this.$router.push({ name: "dashboard" });
          return;
        }
      } finally {
        this.loading = false;
      }
      this.lookAgainLater();
    },
    // An upgrade and a restart go on in the background: ask until they are over.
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
