<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <div v-if="serverDetails" class="space-y-5">
    <div class="flex flex-wrap items-center gap-3">
      <h1 class="min-w-0 truncate text-2xl font-semibold tracking-tight" v-tooltip="serverDetails.name">
        <span class="skel">{{ serverDetails.name || $t("Server Details") }}</span>
      </h1>
      <ServerStatus v-if="!loading" :value="String(serverDetails.agent_status)" />
    </div>

    <section class="panel p-5">
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Details") }}</h2>
      <dl class="mt-4 grid gap-x-6 gap-y-5 min-[400px]:grid-cols-2 lg:grid-cols-3">
        <div v-for="item in details" :key="item.label" class="min-w-0 text-sm">
          <dt class="text-muted-fg">{{ $t(item.label) }}</dt>
          <dd class="mt-1 flex h-6 items-center gap-2 font-medium">
            <img v-if="item.logo" :src="item.logo" alt="" class="h-5 w-auto flex-shrink-0" />
            <span class="skel truncate" v-tooltip="item.value">{{ item.value || "-" }}</span>
            <button
              v-if="item.copy && item.value"
              type="button"
              :aria-label="$t('Copy {name}', { name: $t(item.label) })"
              class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-sm text-muted-fg hover:bg-muted hover:text-foreground"
              @click="copyToClipboard(item.value)"
            >
              <Icon name="copy" :size="13" />
            </button>
          </dd>
        </div>
      </dl>
    </section>

    <section class="panel">
      <div class="panel-head justify-between">
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Price & Usage") }}</h2>
        <Button v-if="serverDetails.subscription" type="button" variant="neutral" @click="openUpdatePlanModal">
          {{ $t("Change Price") }}
        </Button>
      </div>
      <dl class="grid gap-x-6 gap-y-5 p-5 text-sm min-[400px]:grid-cols-2 lg:grid-cols-4">
        <div v-for="item in usage" :key="item.label" class="min-w-0">
          <dt class="text-muted-fg">{{ $t(item.label) }}</dt>
          <dd class="mt-1 font-medium tabular-nums"><span class="skel">{{ item.value }}</span></dd>
        </div>
      </dl>
    </section>
  </div>
  <Modal
    :show="openModal"
    @closeModal="closeModal"
    :modalTitle="$t('Change Price')"
    :modelIcon="'draft_orders'"
  >
    <div class="flex justify-between gap-5 flex-wrap text-sm">
      <span class="font-semibold">{{ $t("Current Price") }}</span>
      <span>{{ $t("{price} / month", { price: serverDetails?.subscription ? formatMonthlyPrice(serverDetails.subscription.monthly_price) : 0 }) }}</span
      >
    </div>
    <div class="flex justify-between gap-5 flex-wrap text-sm mt-2">
      <span class="font-semibold">{{ $t("Server IP") }}</span>
      <span>{{
        serverDetails && serverDetails.ip ? serverDetails.ip : "-"
      }}</span>
    </div>
    <div class="mt-3">
      <label for="amount" class="text-sm font-semibold">{{ $t("Price per Month ({currency})", { currency: siteSettings.currency_symbol }) }}</label>
      <input
        type="text"
        name="amount"
        v-model="payload.amount"
        id="amount"
        :placeholder="$t('Enter Price')"
        class="field mt-2"
      />
      <small
        class="text-danger error_message text-xs"
        id="amount_message"
      ></small>
    </div>
    <div class="panel-foot">
      <button @click="closeModal" type="button" class="btn btn-neutral">
        {{ $t("Cancel") }}
      </button>
      <Button @click="updateServerPlan" :disabled="processing">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Update") }}
      </Button>
    </div>
  </Modal>
</template>

<script>
import ServerStatus from "@/components/user/servers/ServerStatus.vue";
import CloudProviders from "@/CloudProviders.js";
import CloudServices from "@/Services.js";
export default {
  name: "AdminServerDetails",
  components: { ServerStatus },
  data() {
    return {
      breadcrumb: {
        icon: "dns",
        pages: [
          {
            name: "Servers",
            path:{name : 'servers'}
          },
          {
            name: "Server Details",
          },
        ],
      },
      loading: true,
      serverDetails: {},
      cloudProviders: CloudProviders,
      services: CloudServices,
      openModal: false,
      payload: {
        amount: "",
      },
      processing: false,
    };
  },
  computed: {
    details() {
      const server = this.serverDetails;
      const provider = this.cloudProviders[server.provider_name];
      const service = this.services[server.web_server];
      return [
        { label: "IP Address", value: server.ip, copy: true },
        ...(server.hostname && server.hostname === server.name ? [] : [{ label: "Hostname", value: server.hostname }]),
        { label: "User", value: server.user?.name },
        { label: "Email", value: server.user?.email, copy: true },
        { label: "Cloud Provider", value: provider?.title, logo: provider?.logo },
        { label: "Web Server", value: service?.title, logo: service?.logo },
        {
          label: "Operating System",
          value: server.version ? this.operatingSystem : null,
          logo: server.version ? "/service/ubuntu.png" : null,
        },
      ];
    },
    usage() {
      const plan = this.serverDetails.subscription;
      return [
        { label: "Price", value: plan ? this.$t("{price} / month", { price: this.formatMonthlyPrice(plan.monthly_price) }) : "-" },
        { label: "Started At", value: this.formatDate(plan?.formatted_created_at) },
        { label: "Total Hours", value: plan?.total_hours ?? "-" },
        { label: "Total Charges", value: plan ? this.formatCurrency(plan.total_charges) : "-" },
      ];
    },
    operatingSystem() {
      const { operating_system: name, version } = this.serverDetails;
      if (!name) return `Ubuntu ${version}`;
      // The name often has the version in it already, such as "Ubuntu 24.04.5 LTS".
      return name.includes(version) ? name : `${name} ${version}`;
    },
  },
  async mounted() {
    await this.fetchServerDetails();
    this.loading = false;
  },
  methods: {
    openUpdatePlanModal() {
      this.openModal = true;
    },
    closeModal() {
      this.openModal = false;
      this.fetchServerDetails();
    },
    async fetchServerDetails() {
      await this.$axios
        .get(`admin/servers/${this.$route.params.server}`)
        .then(({ data }) => {
          this.serverDetails = data.server;
          this.payload.amount = data.server.subscription
            ? data.server.subscription.monthly_price
            : "";
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
    async updateServerPlan() {
      this.processing = true;
      let data = { ...this.payload };
      await this.$axios
        .patch(
          `/admin/users/${this.serverDetails.user.id}/servers/${this.serverDetails.id}/subscriptions/${this.serverDetails.subscription.id}`,
          data
        )
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
        })
        .catch((error) => {
          if (error.response && error.response.status === 422) {
            this.displayError(error.response.data);
          } else {
            this.$toast.error(error.response.data.message);
            this.closeModal();
          }
        })
        .finally(() => {
          this.processing = false;
        });
    },
  },
};
</script>
