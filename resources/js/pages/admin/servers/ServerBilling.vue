<template>
  <section class="panel">
    <div class="panel-head flex-wrap">
      <span class="icon-tile"><Icon name="attach_money" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Price & Usage") }}</h2>
      <div class="ml-auto flex gap-2">
        <Button v-if="billing?.subscription_id" type="button" variant="neutral" :disabled="!server" @click="openPrice">
          {{ $t("Change Price") }}
        </Button>
        <RefreshButton :loading="refreshing" @click="fetchBilling" />
      </div>
    </div>
    <dl class="grid grid-cols-2 gap-x-6 gap-y-5 p-5 text-sm lg:grid-cols-4">
      <div v-for="item in usage" :key="item.label" class="min-w-0">
        <dt class="text-muted-fg">{{ $t(item.label) }}</dt>
        <Skeleton v-if="!billing && refreshing" class="mt-1 h-5 w-24 max-w-full" />
        <dd v-else class="mt-1 font-medium tabular-nums">{{ item.value }}</dd>
      </div>
    </dl>
  </section>

  <section class="panel card-list">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="calendar_month" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Charges") }}</h2>
    </div>
    <Table v-if="billing?.months.length" :head="thead" :busy="refreshing">
      <tr v-for="month in billing.months" :key="month.id">
        <td class="card-title whitespace-nowrap px-4 py-3 pl-5 font-medium"><span>{{ monthName(month.month) }}</span></td>
        <td class="whitespace-nowrap px-4 py-3">{{ formatDate(month.from) }}</td>
        <td class="whitespace-nowrap px-4 py-3">{{ formatDate(month.until) }}</td>
        <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ month.hours.toLocaleString("en-US") }}</td>
        <td class="whitespace-nowrap px-4 py-3 pr-5 text-right tabular-nums">{{ formatCurrency(month.amount) }}</td>
      </tr>
    </Table>
    <TableSkeleton v-else-if="refreshing" :head="thead" :rows="3" />
    <p v-else class="px-5 py-8 text-center text-sm text-muted-fg">{{ error || $t("No charges yet") }}</p>
  </section>

  <Modal :show="changing" :modalTitle="$t('Change Price')" modelIcon="draft_orders" @closeModal="changing = false">
    <dl class="space-y-2 text-sm">
      <div class="flex flex-wrap justify-between gap-x-5">
        <dt class="font-semibold">{{ $t("Current Price") }}</dt>
        <dd>{{ $t("{price} / month", { price: formatMonthlyPrice(billing.monthly_price) }) }}</dd>
      </div>
      <div class="flex flex-wrap justify-between gap-x-5">
        <dt class="font-semibold">{{ $t("Server IP") }}</dt>
        <dd>{{ serverIp(server) || $t("No IP address yet") }}</dd>
      </div>
    </dl>
    <form id="price-form" class="mt-4" @submit.prevent="savePrice">
      <label for="amount" class="text-sm font-semibold">{{ $t("Price per Month ({currency})", { currency: siteSettings.currency_symbol }) }}</label>
      <input id="amount" v-model="amount" type="text" inputmode="decimal" name="amount" :placeholder="$t('Enter Price')" class="field mt-2" />
      <small id="amount_message" class="error_message text-xs text-danger"></small>
    </form>
    <div class="panel-foot">
      <button type="button" class="btn btn-neutral" @click="changing = false">{{ $t("Cancel") }}</button>
      <Button form="price-form" type="submit" :disabled="saving">
        <Icon v-if="saving" name="spinner" class="animate-spin" />
        {{ saving ? $t("Please wait...") : $t("Update") }}
      </Button>
    </div>
  </Modal>
</template>

<script>
import { formatMonth } from "@/formatDate";

export default {
  name: "AdminServerBilling",
  props: {
    server: { type: Object, default: null },
  },
  data() {
    return {
      billing: null,
      refreshing: false,
      error: "",
      changing: false,
      amount: "",
      saving: false,
      thead: [
        { title: "Month", classes: "pl-5" },
        { title: "Started At" },
        { title: "Last Deducted At" },
        { title: "Hours" },
        { title: "Amount", classes: "pr-5 text-right" },
      ],
    };
  },
  computed: {
    usage() {
      const { monthly_price: price, total_hours: hours, total_charges: charges, since } = this.billing ?? {};
      return [
        { label: "Price", value: price == null ? "-" : this.$t("{price} / month", { price: this.formatMonthlyPrice(price) }) },
        { label: "Total Hours", value: hours?.toLocaleString("en-US") ?? "-" },
        { label: "Total Charges", value: charges === undefined ? "-" : this.formatCurrency(charges) },
        { label: "Charged Since", value: this.formatDay(since) },
      ];
    },
  },
  created() {
    this.fetchBilling();
  },
  methods: {
    monthName(month) {
      return formatMonth(...month.split("-").map(Number));
    },
    async fetchBilling() {
      this.refreshing = true;
      try {
        const { data } = await this.$axios.get(`/admin/servers/${this.$route.params.server}/billing`);
        this.billing = data.billing;
      } catch ({ response }) {
        this.error = response.data.message;
        if (this.billing) this.$toast.error(this.error);
      } finally {
        this.refreshing = false;
      }
    },
    openPrice() {
      this.amount = this.billing.monthly_price;
      this.changing = true;
    },
    async savePrice() {
      if (this.saving) return;
      this.saving = true;
      try {
        const { data } = await this.$axios.patch(
          `/admin/users/${this.server.user.id}/servers/${this.server.id}/subscriptions/${this.billing.subscription_id}`,
          { amount: this.amount },
        );
        this.$toast.success(data.message);
        this.changing = false;
        this.fetchBilling();
      } catch ({ response }) {
        if (response.status === 422) this.displayError(response.data);
        else this.$toast.error(response.data.message);
      } finally {
        this.saving = false;
      }
    },
  },
};
</script>
