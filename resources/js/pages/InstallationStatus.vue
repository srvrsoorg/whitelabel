<template>
  <Breadcrumb :breadcrumb="breadcrum" />
  <PageLoading v-if="loading" />
  <p class="text-2xl font-semibold tracking-tight pb-5">{{ $t("Installation Status") }}</p>

  <div class="panel mx-auto h-full p-5">
    <div
      class="grid 2xl:grid-cols-4 xl:grid-cols-3 sm:grid-cols-2 grid-cols-1 gap-5 justify-center"
    >
      <!-- Provider Section -->
      <div class="grid">
        <div class="flex items-center gap-5">
          <span
            class="bg-brand/10 text-brand-text inline-flex rounded-md p-1.5"
            ><Icon name="cloud_done" :size="18" /></span>
          <div class="text-nowrap">
            <p class="font-medium">{{ $t("Provider") }}</p>
            <p class="skel text-sm text-muted-fg capitalize">
              {{ server.provider_name || "-" }}
            </p>
          </div>
        </div>
      </div>
      <!-- Name Section -->
      <div class="flex items-center gap-5">
        <span
          class="bg-brand/10 text-brand-text inline-flex rounded-md p-1.5"
          ><Icon name="dns" :size="18" /></span>
        <div class="md:text-nowrap">
          <p class="font-medium">{{ $t("Name") }}</p>
          <p class="skel text-sm text-muted-fg max-w-56 truncate" v-tooltip="server.name">
            {{ server.name || "-" }}
          </p>
        </div>
      </div>
      <!-- IP Section -->
      <div class="flex items-center gap-5">
        <span
          class="text-brand-text bg-brand/10 inline-flex rounded-md p-1.5"
          ><Icon name="location_on" :size="18" /></span>
        <div class="text-nowrap">
          <p class="font-medium">{{ $t("IP") }}</p>
          <p class="skel text-sm text-muted-fg">
            {{ server.ip && server.ip !== "8.8.8.8" ? server.ip : "-" }}
          </p>
        </div>
      </div>

      <div class="flex items-center gap-5">
        <span
          class="bg-brand/10 text-brand-text inline-flex rounded-md p-1.5"
          ><Icon name="settings_b_roll" :size="18" /></span>
        <div class="md:text-nowrap">
          <p class="font-medium">{{ $t("Operating System") }}</p>
          <p class="skel text-sm text-muted-fg" v-if="server.version">
            Ubuntu {{ server.version }}
          </p>
          <p class="skel text-sm text-muted-fg" v-else>-</p>
        </div>
      </div>
    </div>
    <hr class="my-7" />
    <template v-if="hasFailed">
      <div class="flex gap-5 items-start">
        <span class="inline-flex text-danger"
          ><Icon name="error" :size="36" /></span>
        <div class="min-w-0">
          <p class="font-medium">{{ $t("The installation has failed") }}</p>
          <p class="text-danger text-sm break-words">{{ label }}</p>
          <p class="text-muted-fg text-sm mt-3">
            <i18n-t keypath="Please delete this server and create a new one. If it fails again, please {link}." tag="span" scope="global"><template #link><router-link :to="{ name: 'tickets' }" class="underline">{{ $t("open a support ticket") }}</router-link></template></i18n-t>
          </p>
          <button
            type="button"
            @click="deleting = true" class="btn btn-danger mt-5">
            <span class="inline-flex"><Icon name="delete" :size="20" /></span>
            {{ $t("Delete Server") }}
          </button>
        </div>
      </div>
    </template>
    <template v-else-if="response">
      <div class="flex gap-5 items-center">
        <img src="/images/Frame.png" class="w-9 h-9" />
        <div>
          <p class="font-medium">{{ $t("Your server is being set up") }}</p>
          <p class="text-muted-fg text-sm">
            {{ $t("You can close this page, the installation will continue.") }}
          </p>
        </div>
      </div>
      <div class="mt-10">
        <span class="font-medium text-lg">{{ label }}</span>
        <div class="text-sm">
          <div class="mt-3" aria-hidden="true">
            <div class="overflow-hidden rounded-full bg-muted">
              <div
                class="h-2 rounded-full bg-gradient-to-r from-brand to-brand"
                :style="{ width: percentage + '%' }"
              ></div>
            </div>
          </div>
          <p class="text-muted-fg mt-2">{{ percentage }}%</p>
        </div>
      </div>
    </template>
    <div v-else class="space-y-3">
      <Skeleton class="h-5 w-56" />
      <Skeleton class="w-80 max-w-full" />
      <Skeleton class="!mt-8 h-2 w-full" />
    </div>
  </div>
  <DeleteServer
    :server="server"
    :show="deleting"
    @close="deleting = false"
    @deleted="$router.push({ name: 'dashboard' })"
  />
</template>

<script>
import DeleteServer from "@/components/user/servers/DeleteServer.vue";

export default {
  name: "InstallationStatus",
  components: {
    DeleteServer,
  },
  data() {
    return {
      breadcrum: {
        // title: "Servers",
        icon: "dns",
        pages: [
          {
            name: "Servers",
            path:{name : 'dashboard'}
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
      loading: true,
      response: null,
      deleting: false,
    };
  },
  computed: {
    hasFailed() {
      return this.response?.status === "failed";
    },
    label() {
      return (this.response?.label || this.$t("Creating the server")).replace(
        /ServerAvatar/g,
        this.app_name
      );
    },
    percentage() {
      return this.response?.configurationInPercentage || 3;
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
        .then(({ data }) => {
          if (!data.response) {
            return this.serverShow();
          } else {
            this.response = data.response;
            this.server = data.response.server;
          }

          if (data.response && data.response.status === "failed") {
            clearInterval(this.statusTimer);
          }

          if (data.response && data.response.status === "completed") {
            clearInterval(this.statusTimer);
            this.redirectToHostingPanel();
            this.$router.push({
              name: "dashboard",
            });
          }
        })
        .catch(({ response }) => {
          if (response.status === 404) {
            this.$router.push({
              name: "dashboard",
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
              name: "dashboard",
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
