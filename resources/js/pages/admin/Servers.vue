<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="sm:flex items-center gap-3 justify-between">
    <p class="text-2xl font-semibold tracking-tight text-foreground">Servers</p>
    <div class="mt-3 sm:mt-0 flex items-center gap-5">
      <SearchInput v-model="search" placeholder="Search" class="w-full sm:w-72" @search="handleSearch()" @clear="clearSearch" />
      <div class="flex items-center gap-5">
        <RefreshButton :loading="refreshing" @click="fetchServers(pagination.current_page)" />
      </div>
    </div>
  </div>

  <div class="h-full mt-5">
    <Table :head="thead" v-if="servers.length > 0">
      <tr
        class="hover:bg-muted/50"
        v-for="server in servers"
        :key="server.id"
      >
        <td class="whitespace-nowrap py-2 px-4 pl-5">#{{ server.id }}</td>
        <td
          class="card-title whitespace-nowrap py-3 px-4 max-w-[300px] text-sm"
        >
          <div class="flex gap-3 items-center">
            <template v-if="CloudLogos && server.cloud_provider">
              <img
                :src="CloudLogos[server.cloud_provider.provider].logo"
                class="w-7 h-auto"
                v-tooltip="
                  `${CloudLogos[server.cloud_provider.provider].title}`
                "
              />
            </template>
            <template v-else-if="hasOneCloudProvider">
              <div class="w-7 min-w-7 max-w-7"></div>
            </template>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
              <router-link
                :to="{
                  name: 'serverDetails',
                  params: {
                    server: server.id,
                  },
                }"
                class="flex items-center"
              >
                <p
                  class="truncate font-medium text-sm max-w-[200px]"
                  v-tooltip="`${server.name}`"
                >
                  {{ server.name }}
                </p>
              </router-link>
              <ServerStatus :value="server.agent_status" />
            </div>
              <div class="flex items-center font-mono text-xs">
                <span class="text-muted-fg py-0.5 truncate">
                  {{ server.ip }}
                </span>
                <span
                  @click="copyToClipboard(server.ip)"
                  class="inline-flex cursor-pointer text-muted-fg hover:text-foreground px-1 py-1"
                ><Icon name="content_copy" :size="13" /></span>
              </div>
              <span class="text-muted-fg">
                {{ server.created_at ? server.created_at : "-" }}
              </span>
            </div>
          </div>
        </td>

        <td class="whitespace-nowrap py-2 truncate px-4 max-w-[300px]">
          <div class="flex flex-col" v-if="server.user">
            <router-link
              :to="{
                name: 'userProfile',
                params: {
                  user: server.user.id,
                },
              }"
              class="flex items-center"
            >
              <p
                class="truncate font-medium text-sm max-w-[250px]"
                v-tooltip="`${server.user.name}`"
              >
                {{ server.user.name ? server.user.name : "-" }}
              </p>
            </router-link>
            <div
              class="flex items-center cursor-pointer"
              @click="copyToClipboard(server.user.email)"
            >
              <span class="max-w-40 truncate" v-tooltip="server.user.email">
                {{ server.user.email ? server.user.email : "-" }}
              </span>
              <span
                class="inline-flex cursor-pointer text-muted-fg hover:text-foreground pl-1"
              ><Icon name="content_copy" :size="13" /></span>
            </div>
          </div>
          <span v-else>-</span>
        </td>
        <td class="whitespace-nowrap py-2 px-4">
          <ServerResources :plan="server.plan" />
        </td>
        <td class="py-2 px-4 text-center">
          <div class="flex justify-center" v-if="service">
            <img
              v-tooltip="service[server.web_server].title"
              :src="service[server.web_server].logo"
              :class="['w-auto', server.web_server == 'mern' ? 'h-4' : 'h-8']"
            />
          </div>
        </td>
        <td class="whitespace-nowrap py-2 px-4 text-center cursor-pointer">
          <div class="flex items-center justify-center gap-3">
            <router-link
              :to="{
                name: 'serverDetails',
                params: {
                  server: server.id,
                },
              }" v-tooltip="'View'" class="btn-row w-8"><Icon name="visibility" /></router-link>
            <button type="button" v-tooltip="'Delete'" class="btn-row btn-row-danger w-8" @click="deleteServers(server)"><Icon name="delete" /></button>
          </div>
        </td>
      </tr>
      <template #pagination>
        <div
          v-if="pagination.total > 10"
          :class="[
            pagination.total > 10 ? 'justify-between' : 'justify-end',
            'sm:flex gap-3 py-5 px-4',
          ]"
        >
          <div v-if="pagination.total > 10">
            <Perpage v-model="per_page" :initialPerPage="pagination.per_page" @changePage="handlePerPageChange" />
          </div>
          <div v-if="servers.length > 0" class="mt-5 sm:mt-0">
            <Pagination
              :pagination="pagination"
              @page-change="handlePageChange"
            />
          </div>
        </div>
      </template>
    </Table>
    <template v-else>
      <TableSkeleton :heads="6" v-if="refreshing" />
      <Table :head="thead" v-else>
        <tr>
          <td colspan="6" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? "Please wait..." : "No Servers Found" }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
  <Confirmation
    @closeModal="openConfirmation = false"
    :show="openConfirmation"
    :showLoader="showLoader"
    :btnBgColor="'bg-danger'"
    :confirmationTitle="'Delete Server'"
    :submitBtnTitle="`Yes I'm sure`"
    @confirm="deleteServer"
  >
    <template #icon>
      <span class="inline-flex text-danger"
        ><Icon name="dns" :size="18" /></span>
    </template>

    <template v-slot:content
      ><span class="text-sm text-muted-fg"
        >Do you want to delete this server?</span
      >
      <div class="pt-1 xs:flex items-center gap-2 my-5">
        <p class="text-sm font-medium text-foreground min-w-52">Server Name</p>
        <p class="text-muted-fg text-sm truncate">
          {{ serverData ? serverData.name : "-" }}
        </p>
      </div>
      <div class="xs:flex items-center gap-2 my-5">
        <P class="text-sm font-medium text-foreground min-w-52">Server IP</P>
        <p class="text-muted-fg text-sm">
          {{ serverData ? serverData.ip : "-" }}
        </p>
      </div>
      <hr />
      <p class="my-5 text-sm font-medium">
        The server and all its data will be deleted. This can't be undone.
      </p>
    </template>
  </Confirmation>
</template>

<script>
import ServerStatus from "@/components/user/servers/ServerStatus.vue";
import ServerResources from "@/components/user/servers/ServerResources.vue";
import CloudLogo from "@/CloudProviders";
import service from "@/Services";

export default {
  name: "Servers",
  components: { ServerResources,
    ServerStatus },
  data() {
    return {
      breadcrumb: {
        icon: "dns",
        pages: [
          {
            name: "Servers",
          },
        ],
      },
      refreshing: false,
      openConfirmation: false,
      showLoader: false,
      serverData: null,
      pagination: null,
      processing: false,
      servers: [],
      CloudLogos: CloudLogo,
      service: service,
      search: "",
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      current_page: 1,
      per_page: 10,
      thead: [
        {
          title: "ID",
          classes: "pl-5",
        },
        "Server",
        "User",
        {
          title: "Resources",
          classes: "whitespace-nowrap",
        },
        {
          title: "Web Server",
          classes: "text-center",
        },
        {
          title: "Actions",
          classes: "text-center",
        },
      ],
    };
  },
  mounted() {
    this.fetchServers();
    this.handleSearch = this.$debounce(this.fetchServers, 1000);
  },
  computed: {
    hasOneCloudProvider() {
      return this.servers.some((server) => server.cloud_provider !== null);
    },
  },
  methods: {
    deleteServers(server) {
      this.openConfirmation = true;
      this.serverData = server;
    },
    async deleteServer() {
      this.showLoader = true;
      await this.$axios
        .delete(`/admin/servers/${this.serverData.id}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.openConfirmation = false;
          this.fetchServers();
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
          this.openConfirmation = false;
        })
        .finally(() => {
          this.showLoader = false;
        });
    },

    async fetchServers(page = 1) {
      this.refreshing = true;
      let url = `/admin/servers?page=${page}&per_page=${this.per_page}&search=${this.search}`;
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
    clearSearch() {
      this.search = "";
      this.handleSearch();
    },
    handlePageChange(newPage) {
      this.fetchServers(newPage);
    },
    handlePerPageChange() {
      this.fetchServers(1);
    },
  },
};
</script>
