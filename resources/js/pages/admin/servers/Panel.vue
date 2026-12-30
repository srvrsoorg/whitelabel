<template>
  <Breadcrumb :breadcrumb="breadcrumb" />

  <section v-if="!server && !loading" class="panel px-6 py-10 text-center">
    <p class="text-sm text-muted-fg">{{ error }}</p>
    <Button type="button" class="mt-4" @click="fetchServer">{{ $t("Try Again") }}</Button>
  </section>

  <div v-else class="space-y-5">
    <section class="panel">
      <div v-if="server" class="flex items-center gap-4 p-5">
        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl border border-line bg-card">
          <img v-if="provider" :src="provider.logo" alt="" class="h-7 w-7 object-contain" />
          <Icon v-else name="dns" :size="20" class="text-muted-fg" />
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <h1 class="max-w-full truncate text-xl font-semibold tracking-tight" v-tooltip="server.name">{{ server.name }}</h1>
            <ServerStatus :value="String(server.agent_status)" />
          </div>
          <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-sm text-muted-fg">
            <template v-if="provider">{{ provider.title }} <span aria-hidden="true">·</span></template>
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
      <div v-else role="status" :aria-label="$t('Loading server')" class="flex items-center gap-4 p-5">
        <Skeleton class="h-12 w-12 flex-shrink-0" />
        <div class="flex h-[54px] flex-col justify-center gap-2"><Skeleton class="h-5 w-40" /><Skeleton class="w-28" /></div>
      </div>
      <ServerFacts v-if="$route.name === 'serverDetails'" :server="server" />
    </section>
    <router-view :server="server" />
  </div>
</template>

<script>
import CloudProviders from "@/CloudProviders.js";
import ServerFacts from "@/components/admin/ServerFacts.vue";
import ServerStatus from "@/components/user/servers/ServerStatus.vue";

const PAGES = { serverDetails: "Details", serverBilling: "Billing", serverUpgrades: "Upgrades", serverTickets: "Tickets" };

export default {
  name: "AdminServer",
  components: { ServerFacts, ServerStatus },
  data() {
    return { server: null, loading: true, error: "" };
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
    provider() {
      return CloudProviders[this.server.provider_name];
    },
  },
  created() {
    this.fetchServer();
  },
  methods: {
    async fetchServer() {
      this.loading = true;
      try {
        const { data } = await this.$axios.get(`/admin/servers/${this.$route.params.server}`);
        this.server = data.server;
      } catch ({ response }) {
        this.error = response.data.message;
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>
