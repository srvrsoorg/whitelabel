<template>
  <template v-if="processing && search == ''">
    <TableSkeleton />
  </template>
  <template v-else>
    <template v-if="(!providerList.length || !isSetBilling) && search == ''">
      <CloudPlatformInfo
        :isSetProviders="providerList.length"
        :isSetBilling="isSetBilling"
      />
    </template>
    <div :class="[user && user.email_verified_at === null ? 'opacity-50 pointer-events-none select-none' : '']" v-else-if="!servers.length && search == '' && !isSearching">
      <ConnectServer />
    </div>
    <template v-else>
      <Breadcrumb :breadcrumb="breadcrumb" />
      <div class="sm:flex justify-between items-center mb-3">
        <p class="text-xl text-[#31363f] font-medium">Servers</p>
        <div class="xs:flex items-center gap-5 sm:mt-0 mt-4">
          <div class="relative w-full">
            <input
              v-model="search"
              @input="handleSearch()"
              type="text"
              name="account-number"
              id="account-number"
              class="block w-full sm:min-w-80 bg-[#FDFDFD] rounded-md text-sm border-0 py-2 text-gray-800 ring-1 ring-gray-300 placeholder:text-[#818995] sm:leading-5 focus:outline-none focus:ring-gray-300"
              placeholder="Search Server"
            />
            <button
              v-if="search"
              type="button"
              @click="clearSearch"
              class="absolute inset-y-0 rounded-r-md bg-[#F8F9FA] right-9 border-l flex justify-center items-center px-2"
            >
              <span v-tooltip="'Clear'" class="material-symbols-outlined text-[22px]">close</span>
            </button>
            <div
              class="pointer-events-none absolute inset-y-0 rounded-r-md bg-[#F8F9FA] right-0 border-l flex justify-center items-center px-2"
            >
              <i class="las la-search text-xl text-[#818995] -rotate-90"></i>
            </div>
          </div>

          <div
            class="flex justify-end items-center gap-5 xs:mt-0 mt-4"
            v-if="user"
          >
          
            <button
              @click="getServers(pagination.current_page, true)"
              type="button"
              :class="[
                'rounded-md px-2.5 py-1.5 bg-[#F8F9FA] border border-[#CBD5E0] text-[#818995] text-[15px]',
              ]"
            >
              <i
                class="fa-solid fa-rotate-right"
                :class="{ 'fa-spin': refreshing }"
              ></i>
            </button>
            <div
              v-if="user.email_verified_at === null"
              v-tooltip="
                'Your email address has not been verified. Please verify your email to connect a server.'
              "
            >
              <Button
                :disabled="user.email_verified_at === null"
                @click="$router.push({ name: 'serverConnect' })"
              >
                Create
              </Button>
            </div>
            <router-link
              v-else-if="user.email_verified_at !== null"
              :class="[
                isLightColor
                  ? 'bg-custom-700 text-black'
                  : 'bg-custom-500 text-white',
                'rounded-md  px-4 py-2 font-medium text-sm text-center',
              ]"
              :to="{
                name: 'serverConnect',
              }"
            >
              Create
            </router-link>
          </div>
        </div>
      </div>
      <div class="h-full mt-5">
        <template v-if="servers.length > 0">
          <Table :head="thead" class="hidden xl:block">
            <tr
              class="border-b border-primary text-[#2c3138] text-sm"
              v-for="server in servers"
              :key="server.id"
            >
              <td class="py-3 pl-5 pr-4 max-w-[245px] 2xl:max-w-[340px]">
                <ServerIdentity
                  :server="server"
                  @open="redirectToHostingPanel(server.id)"
                />
              </td>
              <td class="py-2 px-4">
                <ServerResources :plan="server.plan" />
              </td>
              <td class="py-2 px-4">
                <img
                  v-if="webServers[server.web_server]"
                  :src="webServers[server.web_server].logo"
                  :alt="webServers[server.web_server].title"
                  :class="['w-auto mx-auto', webServers[server.web_server].size]"
                  v-tooltip="webServers[server.web_server].title"
                />
                <p v-else class="text-center">-</p>
              </td>
              <td class="whitespace-nowrap py-2 px-4">
                {{ monthlyPrice(server) }}
              </td>
              <td class="whitespace-nowrap py-2 px-4">
                <div class="flex justify-center items-center gap-2 font-medium">
                  <img
                    v-if="server.version"
                    src="/logo/ubuntu.svg"
                    alt="Ubuntu"
                    v-tooltip="'Ubuntu'"
                    class="w-auto h-7"
                  />
                  {{ server.version || "-" }}
                </div>
              </td>
              <td class="py-2 pl-4 pr-6">
                <ServerActions
                  class="justify-center"
                  :server="server"
                  :reconnecting="isProcessing"
                  @open="redirectToHostingPanel(server.id)"
                  @reconnect="reconnect(server.id)"
                  @remove="openDeleteServers(server)"
                />
              </td>
            </tr>
          </Table>

          <ul class="xl:hidden grid md:grid-cols-2 gap-4">
            <li
              v-for="server in servers"
              :key="server.id"
              class="flex flex-col min-w-0 rounded-md bg-white shadow border border-primary p-4 text-[#2c3138] text-sm"
            >
              <ServerIdentity
                :server="server"
                @open="redirectToHostingPanel(server.id)"
              />
              <dl class="my-4 pt-4 border-t border-primary space-y-2.5">
                <div class="flex justify-between items-center gap-4">
                  <dt class="text-gray-500">Price</dt>
                  <dd class="font-medium">{{ monthlyPrice(server) }}</dd>
                </div>
                <div class="flex justify-between items-center gap-4">
                  <dt class="text-gray-500">Resources</dt>
                  <dd><ServerResources :plan="server.plan" /></dd>
                </div>
                <div class="flex justify-between items-center gap-4">
                  <dt class="text-gray-500">Web Server</dt>
                  <dd>{{ webServers[server.web_server]?.title || "-" }}</dd>
                </div>
                <div class="flex justify-between items-center gap-4">
                  <dt class="text-gray-500">OS</dt>
                  <dd>{{ server.version ? `Ubuntu ${server.version}` : "-" }}</dd>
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

          <div
            v-if="pagination.total > 10"
            class="sm:flex justify-between gap-3 py-5"
          >
            <Perpage v-model="per_page" :initialPerPage="pagination.per_page" @change="handlePerPageChange" />
            <div class="mt-5 sm:mt-0">
              <Pagination
                :pagination="pagination"
                @page-change="handlePageChange"
              />
            </div>
          </div>
        </template>
        <TableSkeleton v-else-if="refreshing" :heads="3" />
        <p
          v-else
          class="rounded-md bg-white shadow border border-primary text-center text-sm px-6 py-5"
        >
          No Servers Found
        </p>
        <Confirmation
          :show="openConfirmation"
          :showLoader="showLoader"
          :confirmationTitle="'Delete Server'"
          :btnBgColor="'bg-red-500'"
          :submitBtnTitle="`Yes, I'm Sure`"
          @confirm="deleteServer"
          @closeModal="closeModal"
        >
          <template #icon>
            <span class="material-symbols-outlined text-red-500 text-[22px]">
              dns
            </span>
          </template>
          <template v-slot:content
            ><span class="text-tiny text-gray-600"
              >Are you sure you want to delete your server?
            </span>
            <div class="pt-1 xs:flex items-center gap-2 my-4">
              <p class="text-tiny font-medium text-gray-800 min-w-52">
                Server Name
              </p>
              <p class="text-gray-500 text-tiny truncate">
                {{ serverData ? serverData.name : "-" }}
              </p>
            </div>
            <div class="xs:flex items-center gap-2 my-5">
              <P class="text-tiny font-medium text-gray-800 min-w-52"
                >Server IP</P
              >
              <p class="text-gray-500 text-tiny">
                {{ serverData ? serverData.ip : "-" }}
              </p>
            </div>
            <hr />
            <p class="my-5 mt-4 font-medium text-tiny">
              Once you delete your server your all data will be lost and you
              won't be able to recover it later. Therefore, before deleting your
              server make sure that you have taken backups of your data.
            </p>
          </template>
        </Confirmation>
      </div>
    </template>
  </template>
</template>

<script>
import CloudPlatformInfo from "@/components/CloudPlatformInfo.vue";
import ConnectServer from "@/components/user/ConnectServer.vue";
import ServerActions from "@/components/user/servers/ServerActions.vue";
import ServerIdentity from "@/components/user/servers/ServerIdentity.vue";
import ServerResources from "@/components/user/servers/ServerResources.vue";
import { mapState } from "pinia";
import { useAuthStore } from "@/store/auth";

export default {
  name: "Dashboard",
  components: {
    CloudPlatformInfo,
    ConnectServer,
    ServerActions,
    ServerIdentity,
    ServerResources,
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
      showLoader: false,
      processing: false,
      isSearching:false,
      servers: [],
      webServers: {
        nginx: { title: "Nginx", logo: "/logo/nginx.svg", size: "h-9" },
        apache2: { title: "Apache", logo: "/service/apache.svg", size: "h-9" },
        openlitespeed: { title: "OpenLiteSpeed", logo: "/logo/ols.svg", size: "h-9" },
        mern: { title: "NodeJs", logo: "/logo/node.svg", size: "h-5" },
      },
      search: "",
      thead: [
        {
          title: "Name",
          classes: ["w-10 pl-5"],
        },
        {
          title: "Resources (Core/RAM/Disk)",
          classes: ["w-10 whitespace-nowrap"],
        },
        {
          title: "Web Server",
          classes: ["w-10 text-center whitespace-nowrap"],
        },
        {
          title: "Price",
          classes: ["w-10"],
        },
        {
          title: "OS",
          classes: ["w-10 text-center"],
        },
        {
          title: "Actions",
          classes: ["w-10 text-center"],
        },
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
      providerList: [],
      isSetBilling: false,
      isProcessing: false,
    };
  },
  methods: {
    // null: nothing is charged for this server (yet). 0 is a real price.
    monthlyPrice({ monthly_price }) {
      return monthly_price == null
        ? "-"
        : `${this.formatMonthlyPrice(monthly_price)} / month`;
    },
    openDeleteServers(server) {
      this.openConfirmation = true;
      this.id = server.id;
      this.serverData = server;
    },
    closeModal() {
      this.openConfirmation = false;
      this.id = "";
    },
    async getProviders() {
      this.processing = true;
      await this.$axios
        .get("/cloud-providers")
        .then(({ data }) => {
          this.providerList = data.cloud_providers;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.processing = false;
        });
    },
    async getEnabledProviders() {
      this.processing = true;
      await this.$axios
        .get("/enable-providers")
        .then(({ data }) => {
          this.isSetBilling = data.basic_details ? true : false;
        })
        .catch((error) => {
          this.$toast.error(error.response.data.message);
        })
        .finally(() => {
          this.processing = false;
        });
    },
    async deleteServer() {
      this.showLoader = true;
      await this.$axios
        .delete(`/servers/${this.id}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
          this.getServers();
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
          this.closeModal();
        })
        .finally(() => {
          this.openConfirmation = false;
          this.showLoader = false;
          this.getServers();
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

    async getServers(page = "", isClickRefresh = false) {
      this.refreshing = true;
      if (!isClickRefresh) {
        this.processing = true;
      }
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
          this.processing = false;
        });
    },
    handlePerPageChange() {
      this.getServers(1, true);
    },
    handlePageChange(newPage) {
      this.getServers(newPage, true);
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
    await this.getServers();
    await this.getProviders();
    await this.getEnabledProviders();
  },
};
</script>

