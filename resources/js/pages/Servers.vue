<template>
  <template v-if="!ready || (refreshing && !servers.length && search == '')">
    <Breadcrumb :breadcrumb="breadcrumb" />
    <div role="status" :aria-label="$t('Loading servers')">
      <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Servers") }}</h1>
        <div class="flex w-full items-center gap-2 sm:w-auto">
          <Skeleton class="h-9 min-w-0 flex-1 sm:w-72" />
          <Skeleton class="h-9 w-9" />
          <Skeleton class="h-9 w-24" />
        </div>
      </div>
      <ServerListSkeleton :head="thead" class="mt-5" />
    </div>
  </template>
  <template v-else>
    <template v-if="!servers.length && !isSearching && (providerList?.length === 0 || isSetBilling === false) && search == ''">
      <Breadcrumb :breadcrumb="breadcrumb" />
      <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Servers") }}</h1>
      <CloudPlatformInfo
        :isSetProviders="providerList?.length !== 0"
        :isSetBilling="isSetBilling !== false"
      />
    </template>
    <div :class="[user && user.email_verified_at === null ? 'opacity-50 pointer-events-none select-none' : '']" v-else-if="!servers.length && search == '' && !isSearching">
      <ConnectServer />
    </div>
    <template v-else>
      <Breadcrumb :breadcrumb="breadcrumb" />
      <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Servers") }}</h1>
        <div class="flex w-full items-center gap-2 sm:w-auto">
          <div class="relative min-w-0 flex-1 sm:w-72">
            <Icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-fg" />
            <input
              v-model="search"
              @input="handleSearch()"
              type="text"
              name="server-search"
              :aria-label="$t('Search Server')"
              class="field pl-9 pr-9"
              :placeholder="$t('Search Server')"
            />
            <button
              v-if="search"
              type="button"
              :aria-label="$t('Clear')"
              @click="clearSearch"
              class="absolute right-2 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded text-muted-fg hover:text-foreground"
            >
              <Icon name="close" />
            </button>
          </div>
          <button
            v-if="user"
            type="button"
            :aria-label="$t('Refresh')"
            v-tooltip="$t('Refresh')"
            class="btn btn-neutral btn-icon"
            @click="getServers(pagination.current_page)"
          >
            <Icon name="refresh" :class="{ 'animate-spin': refreshing }" />
          </button>
          <template v-if="user">
            <div
              v-if="user.email_verified_at === null"
              v-tooltip="$t('Please verify your email address to create a server.')"
            >
              <Button disabled><Icon name="plus" /> {{ $t("Create") }}</Button>
            </div>
            <router-link v-else class="btn btn-brand" :to="{ name: 'serverConnect' }">
              <Icon name="plus" /> {{ $t("Create") }}
            </router-link>
          </template>
        </div>
      </div>
      <div class="mt-5">
        <template v-if="servers.length > 0">
          <Table :head="thead" margin="mt-0" class="hidden xl:block" :busy="refreshing">
            <tr v-for="server in servers" :key="server.id" class="transition-colors hover:bg-muted/50">
              <td class="card-title max-w-[260px] py-3 pl-5 pr-4 2xl:max-w-[360px]">
                <ServerIdentity :server="server" />
              </td>
              <td class="px-4 py-3"><ServerStatus :value="server.agent_status" /></td>
              <td class="px-4 py-3"><ServerResources :plan="server.plan" /></td>
              <td class="whitespace-nowrap px-4 py-3">
                <span class="flex items-center gap-2">
                  <img
                    v-if="webServers[server.web_server]"
                    :src="webServers[server.web_server].logo"
                    alt=""
                    class="h-4 w-auto"
                  />
                  {{ webServers[server.web_server]?.title || "-" }}
                </span>
                <span v-if="server.version" class="text-xs text-muted-fg">Ubuntu {{ server.version }}</span>
              </td>
              <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ monthlyPrice(server) }}</td>
              <td
                class="hidden whitespace-nowrap px-4 py-3 text-muted-fg min-[1400px]:table-cell"
                v-tooltip="formatDate(server.created_at)"
              >
                {{ formatDay(server.created_at) }}
              </td>
              <td class="py-3 pl-2 pr-5">
                <ServerActions
                  class="justify-end"
                  :server="server"
                  :reconnecting="isProcessing"
                  @open="redirectToHostingPanel(server.id)"
                  @reconnect="reconnect(server.id)"
                  @remove="openDeleteServers(server)"
                />
              </td>
            </tr>
            <template #pagination>
              <Pagination
                v-model:perPage="per_page"
                :pagination="pagination"
                :busy="refreshing"
                @page-change="handlePageChange"
                @per-page-change="handlePerPageChange"
              />
            </template>
          </Table>

          <div class="scroll-mt-20 xl:hidden" data-list>
            <ul :class="['grid gap-4 transition-opacity md:grid-cols-2', { 'opacity-50': refreshing }]">
              <li v-for="server in servers" :key="server.id" class="panel flex flex-col p-4 text-sm">
                <div class="flex items-start justify-between gap-3">
                  <ServerIdentity :server="server" />
                  <ServerStatus :value="server.agent_status" class="flex-shrink-0" />
                </div>
                <dl class="my-4 space-y-2.5 border-t border-line pt-4">
                  <div class="flex items-center justify-between gap-4">
                    <dt class="text-muted-fg">{{ $t("Price") }}</dt>
                    <dd class="font-medium">{{ monthlyPrice(server) }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-4">
                    <dt class="text-muted-fg">{{ $t("Resources") }}</dt>
                    <dd><ServerResources :plan="server.plan" /></dd>
                  </div>
                  <div class="flex items-center justify-between gap-4">
                    <dt class="text-muted-fg">{{ $t("Web Server") }}</dt>
                    <dd>{{ webServers[server.web_server]?.title || "-" }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-4">
                    <dt class="text-muted-fg">{{ $t("OS") }}</dt>
                    <dd>{{ server.version ? `Ubuntu ${server.version}` : "-" }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-4">
                    <dt class="text-muted-fg">{{ $t("Created") }}</dt>
                    <dd>{{ formatDate(server.created_at) }}</dd>
                  </div>
                </dl>
                <ServerActions
                  class="mt-auto"
                  show-labels
                  :server="server"
                  :reconnecting="isProcessing"
                  @open="redirectToHostingPanel(server.id)"
                  @reconnect="reconnect(server.id)"
                  @remove="openDeleteServers(server)"
                />
              </li>
            </ul>

            <Pagination
              v-model:perPage="per_page"
              class="mt-4"
              :pagination="pagination"
              :busy="refreshing"
              @page-change="handlePageChange"
              @per-page-change="handlePerPageChange"
            />
          </div>
        </template>
        <ServerListSkeleton v-else-if="refreshing" :head="thead" />
        <p v-else class="panel px-6 py-8 text-center text-sm text-muted-fg">{{ $t("No Servers Found") }}</p>
        <DeleteServer
          :server="serverData"
          :show="openConfirmation"
          @close="openConfirmation = false"
          @deleted="getServers()"
        />
      </div>
    </template>
  </template>
</template>

<script>
import CloudPlatformInfo from "@/components/CloudPlatformInfo.vue";
import ConnectServer from "@/components/user/ConnectServer.vue";
import DeleteServer from "@/components/user/servers/DeleteServer.vue";
import ServerActions from "@/components/user/servers/ServerActions.vue";
import ServerListSkeleton from "@/components/user/servers/ServerListSkeleton.vue";
import ServerIdentity from "@/components/user/servers/ServerIdentity.vue";
import ServerResources from "@/components/user/servers/ServerResources.vue";
import ServerStatus from "@/components/user/servers/ServerStatus.vue";
import { mapState } from "pinia";
import { useAuthStore } from "@/store/auth";

export default {
  name: "Servers",
  components: {
    CloudPlatformInfo,
    ConnectServer,
    DeleteServer,
    ServerActions,
    ServerIdentity,
    ServerListSkeleton,
    ServerResources,
    ServerStatus,
  },

  computed: {
    ...mapState(useAuthStore, ["user"]),
  },
  watch:{
    search(newVal,preValue){
        if (preValue) {
            this.isSearching = true
        }
    }
  },
  data() {
    return {
      breadcrumb: {
        // title: "Servers",
        icon: "dns",
        pages: [{ name: "Servers" }],
      },
      refreshing: false,
      openConfirmation: false,
      serverData: null,
      ready: false,
      isSearching:false,
      servers: [],
      webServers: {
        nginx: { title: "Nginx", logo: "/logo/nginx.svg" },
        apache2: { title: "Apache", logo: "/service/apache.svg" },
        openlitespeed: { title: "OpenLiteSpeed", logo: "/logo/ols.svg" },
        mern: { title: "Node.js", logo: "/svg/node.svg" },
      },
      search: "",
      thead: [
        { title: "Name", classes: "pl-5" },
        { title: "Status" },
        { title: "Resources" },
        { title: "Web Server / OS" },
        { title: "Price" },
        { title: "Created", classes: "hidden min-[1400px]:table-cell" },
        { title: "Actions", classes: "pl-2 pr-5 text-right" },
      ],
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      per_page: 10,
      whitelabel: {
        key: "",
        domain: "whitelabel.serveravatar.test",
      },
      // null: not known, because the request failed. Then nothing is missing.
      providerList: null,
      isSetBilling: null,
      isProcessing: false,
    };
  },
  methods: {
    // null: nothing is charged for this server (yet). 0 is a real price.
    monthlyPrice({ monthly_price }) {
      return monthly_price == null
        ? "-"
        : this.$t("{price} / month", { price: this.formatMonthlyPrice(monthly_price) });
    },
    openDeleteServers(server) {
      this.openConfirmation = true;
      this.serverData = server;
    },
    async getProviders() {
      await this.$axios
        .get("/cloud-providers")
        .then(({ data }) => {
          this.providerList = data.cloud_providers;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
    async getEnabledProviders() {
      await this.$axios
        .get("/enable-providers")
        .then(({ data }) => {
          this.isSetBilling = data.basic_details !== null;
        })
        .catch((error) => {
          this.$toast.error(error.response.data.message);
        });
    },
    async reconnect(id) {
      if (this.isProcessing) return;
      this.isProcessing = true;
      await this.$axios
        .get(`/servers/${id}/reconnect`)
        .then(({ data }) => {
          this.$toast.success(data.message);
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.isProcessing = false;
          this.getServers();
        });
    },
    redirectToHostingPanel(id) {
      this.$axios
        .get(`/servers/${id}/panel`)
        .then(({ data }) => {
          window.open(data.url, "_blank");
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },

    async getServers(page = "") {
      this.refreshing = true;
      let url = `/servers?page=${page}&per_page=${this.per_page}&search=${this.search}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.servers = data.servers.data;
          this.pagination = {
            current_page: data.servers.current_page,
            last_page: data.servers.last_page,
            per_page: data.servers.per_page,
            total: data.servers.total,
            next_page_url: data.servers.next_page_url,
            prev_page_url: data.servers.prev_page_url,
          };
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
        });
    },
    handlePerPageChange() {
      this.getServers(1);
    },
    handlePageChange(newPage) {
      this.getServers(newPage);
    },
    handleSearch() {
      if (this.search === "") {
        this.getServers();
      } else {
        this.debouncedGetServers();
      }
    },
    clearSearch() {
      this.search = "";
      this.handleSearch();
    },
  },
  async mounted() {
    this.debouncedGetServers = this.$debounce(this.getServers, 500);
    await Promise.all([this.getServers(), this.getProviders(), this.getEnabledProviders()]);
    this.ready = true;
  },
};
</script>
