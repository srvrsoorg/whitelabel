<template>
  <section class="panel card-list">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="rocket_launch" :size="18" /></span>
      <h2 class="min-w-0 flex-1 text-[15px] font-semibold tracking-tight">{{ $t("Upgrades") }}</h2>
      <RefreshButton :loading="refreshing" @click="fetchUpgrades" />
    </div>
    <Table v-if="upgrades?.length" :head="thead" :busy="refreshing">
      <tr v-for="upgrade in upgrades" :key="upgrade.id">
        <td class="whitespace-nowrap px-4 py-3 pl-5">{{ formatDate(upgrade.started_at) }}</td>
        <td v-for="(plan, index) in [upgrade.from_plan, upgrade.to_plan]" :key="index" class="whitespace-nowrap px-4 py-3">
          <div v-if="plan">
            <p>{{ $t("{n} Core · {ram} GB RAM | {n} Cores · {ram} GB RAM", { ram: Number((plan.ram_mb / 1024).toFixed(1)) }, plan.cores) }}</p>
            <p class="text-xs text-muted-fg">{{ $t("Disk") }}: {{ plan.disk_gb }} GB</p>
          </div>
          <template v-else>-</template>
        </td>
        <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ price(upgrade.old_price) }} → {{ price(upgrade.new_price) }}</td>
        <td class="px-4 py-3 pr-5">
          <div>
            <Badge :badgeTitle="STATUS[upgrade.status].label" :variant="STATUS[upgrade.status].variant" />
            <p v-if="upgrade.error" class="mt-1 max-w-64 break-words text-xs text-muted-fg">{{ upgrade.error }}</p>
          </div>
        </td>
      </tr>
    </Table>
    <TableSkeleton v-else-if="refreshing" :head="thead" :rows="3" />
    <p v-else class="px-5 py-8 text-center text-sm text-muted-fg">{{ error || $t("No upgrades yet") }}</p>
  </section>
</template>

<script>
const STATUS = {
  running: { label: "Upgrading", variant: "warning" },
  finished: { label: "Finished", variant: "success" },
  failed: { label: "Failed", variant: "danger" },
};

export default {
  name: "AdminServerUpgrades",
  data() {
    return {
      STATUS,
      upgrades: null,
      refreshing: false,
      error: "",
      thead: [
        { title: "Date", classes: "pl-5" },
        { title: "Old Plan" },
        { title: "New Plan" },
        { title: "Price per Month" },
        { title: "Status", classes: "pr-5" },
      ],
    };
  },
  created() {
    this.fetchUpgrades();
  },
  methods: {
    price(amount) {
      return amount === null ? "-" : this.formatMonthlyPrice(amount);
    },
    async fetchUpgrades() {
      this.refreshing = true;
      try {
        const { data } = await this.$axios.get(`/admin/servers/${this.$route.params.server}/upgrades`);
        this.upgrades = data.upgrades;
      } catch ({ response }) {
        this.error = response.data.message;
        if (this.upgrades) this.$toast.error(this.error);
      } finally {
        this.refreshing = false;
      }
    },
  },
};
</script>
