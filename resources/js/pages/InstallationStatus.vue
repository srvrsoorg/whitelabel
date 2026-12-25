<template>
  <Breadcrumb :breadcrumb="breadcrum" />
  <p class="text-xl font-medium pb-5">Installation Status</p>

  <div class="mx-auto h-full shadow bg-white rounded-md p-5">
    <div
      class="grid 2xl:grid-cols-4 xl:grid-cols-3 sm:grid-cols-2 grid-cols-1 gap-5 justify-center"
    >
      <!-- Provider Section -->
      <div class="grid">
        <div class="flex items-center gap-5">
          <span
            :class="[
              isLightColor
                ? 'bg-custom-300 text-custom-700'
                : 'bg-custom-50 text-custom-500',
              'material-symbols-outlined text-[22px] rounded-md p-1.5',
            ]"
            >cloud_done</span
          >
          <div class="text-nowrap">
            <p class="font-medium">Provider</p>
            <p class="text-tiny text-gray-500 capitalize">
              {{ server.provider_name || "-" }}
            </p>
          </div>
        </div>
      </div>
      <!-- Name Section -->
      <div class="flex items-center gap-5">
        <span
          :class="[
            isLightColor
              ? 'bg-custom-300 text-custom-700'
              : 'bg-custom-50 text-custom-500',
            'material-symbols-outlined rounded-md text-[22px] p-1.5',
          ]"
          >dns</span
        >
        <div class="md:text-nowrap">
          <p class="font-medium">Name</p>
          <p class="text-tiny text-gray-500 max-w-56 truncate" v-tooltip="server.name">
            {{ server.name || "-" }}
          </p>
        </div>
      </div>
      <!-- IP Section -->
      <div class="flex items-center gap-5">
        <span
          :class="[
            isLightColor
              ? 'bg-custom-300 text-custom-700'
              : 'text-custom-500 bg-custom-50',
            'material-symbols-outlined rounded-md text-[22px] p-1.5',
          ]"
          >location_on</span
        >
        <div class="text-nowrap">
          <p class="font-medium">IP</p>
          <p class="text-tiny text-gray-500">
            {{ server.ip && server.ip !== "8.8.8.8" ? server.ip : "-" }}
          </p>
        </div>
      </div>

      <div class="flex items-center gap-5">
        <span
          :class="[
            isLightColor
              ? 'bg-custom-300 text-custom-700'
              : 'bg-custom-50 text-custom-500',
            'material-symbols-outlined  rounded-md text-[22px] p-1.5',
          ]"
          >settings_b_roll</span
        >
        <div class="md:text-nowrap">
          <p class="font-medium">Operating System</p>
          <p class="text-tiny text-gray-500" v-if="server.version">
            Ubuntu {{ server.version }}
          </p>
          <p class="text-tiny text-gray-500" v-else>-</p>
        </div>
      </div>
    </div>
    <hr class="my-7" />
    <template v-if="hasFailed">
      <div class="flex gap-5 items-start">
        <span class="material-symbols-outlined text-[36px] text-red-500"
          >error</span
        >
        <div class="min-w-0">
          <p class="font-medium">The installation has failed</p>
          <p class="text-red-500 text-tiny break-words">{{ label }}</p>
          <p class="text-gray-500 text-tiny mt-3">
            Please delete this server and create a new one. If it fails again,
            please
            <router-link :to="{ name: 'tickets' }" class="underline"
              >open a support ticket</router-link
            >.
          </p>
          <button
            type="button"
            class="mt-5 inline-flex h-10 items-center justify-center gap-1.5 rounded-md bg-red-600 px-4 text-sm font-medium text-white hover:bg-red-700"
            @click="deleting = true"
          >
            <span class="material-symbols-outlined text-[20px]">delete</span>
            Delete Server
          </button>
        </div>
      </div>
    </template>
    <template v-else-if="response">
      <div class="flex gap-5 items-center">
        <img src="/images/Frame.png" class="w-9 h-9" />
        <div>
          <p class="font-medium">Your server is being set up</p>
          <p class="text-gray-500 text-tiny">
            You can close this page, the installation will continue.
          </p>
        </div>
      </div>
      <div class="mt-10">
        <span class="font-medium text-lg">{{ label }}</span>
        <div class="text-sm">
          <div class="mt-3" aria-hidden="true">
            <div class="overflow-hidden rounded-full bg-gray-200">
              <div
                class="h-2 rounded-full bg-gradient-to-r from-blue-700 to-blue-500"
                :style="{ width: percentage + '%' }"
              ></div>
            </div>
          </div>
          <p class="text-gray-500 mt-2">{{ percentage }}%</p>
        </div>
      </div>
    </template>
    <Skeleton v-else :count="3" />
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
      response: null,
      deleting: false,
    };
  },
  computed: {
    hasFailed() {
      return this.response?.status === "failed";
    },
    label() {
      return (this.response?.label || "Creating the server").replace(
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
            this.serverShow();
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
        });
    },
    serverShow() {
      this.$axios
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
