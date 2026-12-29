<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <div class="space-y-5">
    <div class="flex flex-wrap items-center gap-3">
      <h1 class="min-w-0 truncate text-2xl font-semibold tracking-tight" v-tooltip="server?.name">
        <span class="skel">{{ server?.name || $t("Server Details") }}</span>
      </h1>
      <ServerStatus v-if="server" :value="String(server.agent_status)" />
    </div>
    <router-view :server="server" />
  </div>
</template>

<script>
import ServerStatus from "@/components/user/servers/ServerStatus.vue";

const PAGES = { serverDetails: "Details", serverBilling: "Billing", serverUpgrades: "Upgrades", serverTickets: "Tickets" };

export default {
  name: "AdminServer",
  components: { ServerStatus },
  data() {
    return { server: null, loading: true };
  },
  computed: {
    breadcrumb() {
      return {
        pages: [
          { name: "Servers", path: { name: "servers" } },
          ...(this.server ? [{ name: this.server.name }] : []),
          { name: PAGES[this.$route.name] },
        ],
      };
    },
  },
  created() {
    this.fetchServer();
  },
  methods: {
    async fetchServer() {
      try {
        const { data } = await this.$axios.get(`/admin/servers/${this.$route.params.server}`);
        this.server = data.server;
      } catch ({ response }) {
        this.$toast.error(response.data.message);
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>
