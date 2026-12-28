<template>
  <Breadcrumb :breadcrumb="breadcrum" />
  <PageLoading v-if="loading" />
  <div class="mx-auto max-w-xl xl:mt-6">
    <section class="panel">
      <div class="flex flex-wrap items-center gap-3 border-b border-line bg-card-head px-5 py-4">
        <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl border border-line bg-card">
          <img v-if="providerLogo" :src="providerLogo" alt="" class="h-6 w-6 object-contain" />
          <Icon v-else name="server" :size="18" class="text-muted-fg" />
        </span>
        <div class="min-w-0 flex-1 basis-40">
          <h1 class="skel truncate text-base font-semibold tracking-tight" v-tooltip="server.name">{{ server.name || $t("Installation Status") }}</h1>
          <p class="mt-0.5 text-sm text-muted-fg">{{ facts }}</p>
        </div>
        <Badge v-if="response" :variant="hasFailed ? 'danger' : 'warning'" :badgeTitle="hasFailed ? $t('Failed') : $t('Installing')" />
      </div>

      <div v-if="!response" class="space-y-4 p-5"><Skeleton class="h-5 w-56" /><Skeleton class="h-2 w-full" /><Skeleton class="w-80 max-w-full" /></div>

      <template v-else-if="hasFailed">
        <div class="p-5">
          <div role="alert" class="flex gap-3 rounded-lg border border-danger/25 bg-danger/5 p-4">
            <Icon name="error" :size="18" class="mt-0.5 text-danger" />
            <div class="min-w-0 text-sm">
              <p class="break-words font-medium">{{ label }}</p>
              <p class="mt-1 text-muted-fg">
                <i18n-t keypath="Please delete this server and create a new one. If it fails again, please {link}." tag="span" scope="global"><template #link><router-link :to="{ name: 'tickets' }" class="font-medium text-brand-text underline underline-offset-4">{{ $t("open a support ticket") }}</router-link></template></i18n-t>
              </p>
            </div>
          </div>
          <InstallationSteps :steps="response.steps" class="mt-5" />
        </div>
        <div class="panel-foot">
          <button type="button" class="btn btn-danger" @click="deleting = true"><Icon name="delete" /> {{ $t("Delete Server") }}</button>
        </div>
      </template>

      <template v-else>
        <div class="p-5">
          <div class="flex items-baseline justify-between gap-4">
            <p v-if="started" class="min-w-0 text-sm text-muted-fg">{{ $t("Started {time}", { time: started }) }}</p>
            <p class="sr-only" aria-live="polite">{{ label }}</p>
            <p class="ml-auto text-sm font-semibold tabular-nums">{{ percentage }}%</p>
          </div>
          <div class="mt-2.5 overflow-hidden rounded-full bg-muted" role="progressbar" :aria-label="$t('Installation Status')" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percentage">
            <div class="h-2 rounded-full bg-brand transition-[width] duration-700" :style="{ width: percentage + '%' }"></div>
          </div>
          <InstallationSteps :steps="response.steps" class="mt-5" />
        </div>
        <div class="panel-foot">
          <p class="mr-auto min-w-0 flex-1 basis-56 text-sm text-muted-fg">{{ $t("You can close this page, the installation will continue.") }}</p>
          <router-link :to="{ name: 'customerServers' }" class="btn btn-neutral">{{ $t("Back to Servers") }}</router-link>
        </div>
      </template>
    </section>
  </div>
  <DeleteServer
    :server="server"
    :show="deleting"
    @close="deleting = false"
    @deleted="$router.push({ name: 'customerServers' })"
  />
</template>

<script>
import CloudProviders from "@/CloudProviders.js";
import DeleteServer from "@/components/user/servers/DeleteServer.vue";
import InstallationSteps from "@/components/user/servers/InstallationSteps.vue";
import { language } from "@/language";

export default {
  name: "InstallationStatus",
  components: {
    DeleteServer,
    InstallationSteps,
  },
  data() {
    return {
      breadcrum: {
        // title: "Servers",
        icon: "dns",
        pages: [
          {
            name: "Servers",
            path:{name : 'customerServers'}
          },
          {
            name: "Installation",
          },
        ],
      },
      server: {
        provider_name: "",
        name: "",
        ip: "-",
        operating_system: "",
      },
      percentage: 3,
      now: Date.now(),
      loading: true,
      response: null,
      deleting: false,
    };
  },
  computed: {
    providerLogo() {
      return CloudProviders[this.server.provider_name]?.logo;
    },
    facts() {
      const { provider_name, ip, version } = this.server;
      return [CloudProviders[provider_name]?.title ?? provider_name, version && `Ubuntu ${version}`, ip && !["-", "8.8.8.8"].includes(ip) && ip].filter(Boolean).join(" · ");
    },
    started() {
      const start = Date.parse(this.response?.started_at);
      if (!start) return null;
      const minutes = Math.max(0, Math.floor((this.now - start) / 60000));
      const format = new Intl.RelativeTimeFormat(language.value, { numeric: "auto" });
      if (!minutes) return format.format(0, "second");
      return minutes < 60 ? format.format(-minutes, "minute") : format.format(-Math.floor(minutes / 60), "hour");
    },
    hasFailed() {
      return this.response?.status === "failed";
    },
    label() {
      return (this.response?.label || this.$t("Creating the server")).replace(
        /ServerAvatar/g,
        this.app_name
      );
    },
  },
  props: {
    serverId: {
      type: String,
      required: true,
    },
  },

  mounted() {
    this.statusServer();
    this.statusTimer = setInterval(this.statusServer, 10000);
  },
  beforeUnmount() {
    if (this.statusTimer) {
      clearInterval(this.statusTimer);
    }
  },
  methods: {
    statusServer() {
      this.$axios
        .patch(`/servers/${this.$route.params.server}/update`)
        .then(({ data, headers }) => {
          if (!data.response) {
            return this.serverShow();
          } else {
            this.response = data.response;
            // The server's clock: the customer's own can be wrong, and "started" would be too.
            this.now = Date.parse(headers?.date) || Date.now();
            // The API says 5% when it can't ask how far the server is; the bar must not jump back.
            this.percentage = Math.max(this.percentage, data.response.configurationInPercentage || 0);
            this.server = data.response.server;
          }

          if (data.response && data.response.status === "failed") {
            clearInterval(this.statusTimer);
          }

          if (data.response && data.response.status === "completed") {
            clearInterval(this.statusTimer);
            this.redirectToHostingPanel();
            this.$router.push({
              name: "customerServers",
            });
          }
        })
        .catch(({ response }) => {
          if (response.status === 404) {
            this.$router.push({
              name: "customerServers",
            });
          }
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.loading = false;
        });
    },
    serverShow() {
      return this.$axios
        .get(`/servers/${this.$route.params.server}`)
        .then(({ data }) => {
          this.server = data.server;
        })
        .catch(({ response }) => {
          if (response.status === 404) {
            this.$router.push({
              name: "customerServers",
            });
          }
        });
    },
    redirectToHostingPanel() {
      this.$axios
        .get(`/servers/${this.$route.params.server}/panel`)
        .then(({ data }) => {
          window.open(data.url, "_blank");
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
  },
};
</script>
