<template>
  <Breadcrumb :breadcrumb="breadcrumb" />

  <div v-if="!server && loading" role="status" aria-label="Loading server">
    <Skeleton :count="1" height="h-24" />
    <div class="grid md:grid-cols-2 gap-x-5 mt-3">
      <Skeleton :count="2" height="h-36" />
    </div>
    <Skeleton :count="1" height="h-36" />
  </div>

  <div
    v-else-if="!server"
    class="rounded-md bg-white shadow border border-primary px-6 py-10 text-center"
  >
    <p class="text-tiny text-gray-600">The server could not be loaded.</p>
    <Button type="button" class="mt-4" @click="fetchServer">Try Again</Button>
  </div>

  <div v-else class="space-y-5">
    <section
      :class="[cardClass, 'flex flex-col md:flex-row md:items-center justify-between gap-5']"
    >
      <div class="flex items-center gap-4 min-w-0">
        <span
          class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-lg border border-primary bg-gray-50"
          v-tooltip="provider?.title"
        >
          <img v-if="provider" :src="provider.logo" :alt="provider.title" class="h-auto w-7" />
          <span v-else class="material-symbols-outlined text-gray-500">dns</span>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <h1 class="max-w-full truncate text-lg font-medium text-[#31363f]" v-tooltip="server.name">
              {{ server.name }}
            </h1>
            <Badge
              :badgeTitle="status.label"
              :variant="status.variant"
              class="flex-shrink-0 whitespace-nowrap"
            />
          </div>
          <p class="mt-0.5 flex items-center gap-1.5 text-tiny text-gray-500">
            {{ server.ip || "No IP address yet" }}
            <button
              v-if="server.ip"
              type="button"
              aria-label="Copy IP address"
              class="material-symbols-outlined text-[16px] text-blue-500"
              @click="copyToClipboard(server.ip)"
            >
              content_copy
            </button>
          </p>
        </div>
      </div>

      <div class="grid grid-cols-2 sm:flex gap-3 flex-shrink-0">
        <router-link
          v-if="isCreating"
          :to="{ name: 'InstallationStatus', params: { server: server.id } }"
          :class="[buttonClass, 'col-span-2 border-transparent bg-custom-500', textColorClass]"
        >
          Installation Status
        </router-link>
        <template v-else>
          <button
            v-if="page.status === 'offline'"
            type="button"
            :class="[buttonClass, outlineClass]"
            :disabled="reconnecting"
            @click="reconnect"
          >
            <span class="material-symbols-outlined text-[20px] -rotate-45">link</span>
            Reconnect
          </button>
          <button
            type="button"
            :class="[buttonClass, outlineClass]"
            :disabled="!page.can.restart"
            @click="dialog = 'restart'"
          >
            <span class="material-symbols-outlined text-[20px]">restart_alt</span>
            Restart
          </button>
          <button
            type="button"
            :class="[
              buttonClass,
              'border-transparent bg-custom-500',
              textColorClass,
              { 'max-sm:col-span-2': page.status === 'offline' },
            ]"
            :disabled="!page.can.open || opening"
            @click="openPanel"
          >
            <span class="material-symbols-outlined text-[20px]">readiness_score</span>
            Server Panel
          </button>
        </template>
      </div>
    </section>

    <div role="status" :class="notices.length ? 'space-y-3' : '!mt-0'">
      <div
        v-for="notice in notices"
        :key="notice.text"
        :class="['flex items-start gap-3 rounded-lg px-5 py-3 text-tiny', notice.color]"
      >
        <span
          :class="['material-symbols-outlined text-[20px]', { 'animate-spin': notice.busy }]"
          aria-hidden="true"
        >
          {{ notice.busy ? "progress_activity" : notice.icon }}
        </span>
        <p>
          {{ notice.text }}
          <router-link v-if="notice.link" :to="notice.link.to" class="font-medium underline">
            {{ notice.link.label }}
          </router-link>
        </p>
      </div>
    </div>

    <div class="grid md:grid-cols-2 gap-5">
      <section v-for="card in cards" :key="card.title" :class="cardClass">
        <div class="flex h-9 items-center justify-between gap-3">
          <h2 class="font-medium text-[#31363f]">{{ card.title }}</h2>
          <button
            v-if="card.canUpgrade"
            type="button"
            :class="[
              'inline-flex h-9 items-center gap-1.5 rounded-md bg-custom-50 px-3 text-sm font-medium',
              isLightColor ? 'text-custom-700' : 'text-custom-500',
            ]"
            @click="dialog = 'upgrade'"
          >
            <span class="material-symbols-outlined text-[18px]">rocket_launch</span>
            Upgrade
          </button>
          <span v-else-if="card.note" class="text-sm text-gray-500">{{ card.note }}</span>
        </div>
        <dl class="mt-4 grid grid-cols-3 gap-4">
          <div v-for="item in card.items" :key="item.label" class="min-w-0">
            <dt class="text-sm text-gray-500">{{ item.label }}</dt>
            <dd class="mt-1 truncate text-base sm:text-lg font-medium text-[#31363f]">
              {{ item.value }}
            </dd>
          </div>
        </dl>
      </section>
    </div>

    <section :class="cardClass">
      <h2 class="font-medium text-[#31363f]">Details</h2>
      <dl class="mt-4 grid min-[360px]:grid-cols-2 xl:grid-cols-4 gap-x-4 gap-y-5">
        <div v-for="item in details" :key="item.label" class="min-w-0">
          <dt class="text-sm text-gray-500">{{ item.label }}</dt>
          <dd class="mt-1 flex h-6 items-center gap-2 text-tiny font-medium text-[#31363f]">
            <img v-if="item.logo" :src="item.logo" alt="" class="h-5 w-auto flex-shrink-0" />
            <span v-if="item.loading" class="h-4 w-20 animate-pulse rounded bg-gray-200"></span>
            <span v-else class="truncate" v-tooltip="item.value">{{ item.value }}</span>
          </dd>
        </div>
      </dl>
    </section>

    <section
      :class="[cardClass, 'flex flex-col sm:flex-row sm:items-center justify-between gap-4']"
    >
      <div>
        <h2 class="font-medium text-[#31363f]">Delete server</h2>
        <p class="mt-0.5 text-sm text-gray-500">
          The server and all its data are deleted. This can't be undone.
        </p>
      </div>
      <button
        type="button"
        :class="[buttonClass, 'border-red-200 bg-white text-red-600 hover:bg-red-50']"
        :disabled="!page.can.delete"
        @click="dialog = 'delete'"
      >
        <span class="material-symbols-outlined text-[20px]">delete</span>
        Delete
      </button>
    </section>

    <Confirmation
      :show="dialog === 'restart'"
      :showLoader="restarting"
      confirmationTitle="Restart this server?"
      btnBgColor="bg-[#FFB74D]"
      submitBtnTitle="Restart"
      @confirm="restart"
      @closeModal="dialog = null"
    >
      <template #icon>
        <span class="material-symbols-outlined text-orange-600 text-[22px]">restart_alt</span>
      </template>
      <template #content>
        <p class="text-tiny text-gray-600">
          Your websites will be offline for one or two minutes. Anything still
          running on the server will be stopped.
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
const BLUE = "bg-blue-50 text-blue-700";
const RED = "bg-red-50 text-red-700";
const YELLOW = "bg-yellow-50 text-yellow-800";
const GREEN = "bg-green-50 text-green-700";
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
      cardClass: "rounded-lg border border-primary bg-white p-5 shadow-sm min-w-0",
      buttonClass:
        "inline-flex h-10 items-center justify-center gap-1.5 whitespace-nowrap rounded-md border px-4 text-sm font-medium disabled:opacity-50 disabled:pointer-events-none",
      outlineClass: "border-gray-300 bg-white text-gray-700 hover:bg-gray-50",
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
          text: `${upgrade.message} You can close this page. The upgrade will continue.`,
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
          text: "Your server is restarting. It will be back in one or two minutes.",
        });
      }
      if (status === "unpaid") {
        notices.push({
          color: YELLOW,
          icon: "account_balance_wallet",
          text: "Please add credits to use this server again.",
          link: { label: "Add Credits", to: { name: "wallet" } },
        });
      } else if (status === "installing") {
        notices.push({
          color: BLUE,
          busy: true,
          text: "Your server is still being created.",
        });
      } else if (status === "failed") {
        notices.push({
          color: RED,
          icon: "error",
          text: "Your server could not be created.",
        });
      } else if (status === "offline" && !restarting) {
        notices.push({
          color: RED,
          icon: "link_off",
          text: "Your server is not connected. Please click Reconnect to try again.",
        });
      }
      return notices;
    },
    location() {
      const { code, country_code } = this.page.location;
      let country = country_code;
      try {
        country = country_code && new Intl.DisplayNames(["en"], { type: "region" }).of(country_code);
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
            { label: "CPU", value: plan ? `${plan.cores} ${plan.cores === 1 ? "Core" : "Cores"}` : "-" },
            { label: "RAM", value: plan ? `${Number((plan.ram_mb / 1024).toFixed(1))} GB` : "-" },
            { label: "Disk", value: plan ? `${plan.disk_gb} GB` : "-" },
          ],
        },
        {
          title: "Cost",
          note: cost.since ? `Since ${this.formatDay(cost.since)}` : "",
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
    formatDay(date) {
      return new Date(date).toLocaleDateString("en-GB", {
        day: "numeric",
        month: "short",
        year: "numeric",
      });
    },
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
          this.$toast.error("This server does not exist any more.");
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
      this.$toast.error(response?.data?.message || "Something went wrong. Please try again.");
    },
  },
};
</script>
