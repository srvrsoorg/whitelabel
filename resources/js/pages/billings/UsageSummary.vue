<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Usage Summary") }}</h1>
    <div class="flex w-full items-center gap-2 sm:w-auto">
      <select v-model="month" :aria-label="$t('Month')" class="field sm:!w-40" @change="fetchUsage(1)">
        <option value="">{{ $t("Select Month") }}</option>
        <option v-for="(name, index) in months" :key="name" :value="index + 1">{{ $label(name) }}</option>
      </select>
      <select v-model="year" :aria-label="$t('Year')" class="field sm:!w-28" @change="fetchUsage(1)">
        <option value="">{{ $t("Select Year") }}</option>
        <option v-for="option in years" :key="option" :value="option">{{ option }}</option>
      </select>
      <RefreshButton :loading="refreshing" @click="fetchUsage(pagination.current_page)" />
    </div>
  </div>

  <div class="panel mt-5 flex items-center justify-between gap-4 px-5 py-4">
    <div class="flex min-w-0 items-center gap-3">
      <span class="icon-tile"><Icon name="calendar" :size="18" /></span>
      <div class="min-w-0">
        <p class="font-medium">{{ $t("Usage") }}</p>
        <p v-if="period" class="text-sm text-muted-fg first-letter:uppercase">{{ period }}</p>
      </div>
    </div>
    <Skeleton v-if="refreshing" class="h-7 w-24" />
    <p v-else class="text-xl font-semibold tabular-nums">{{ formatCurrency(amount) }}</p>
  </div>

  <TableSkeleton v-if="refreshing && !usage.length" :head="thead" />
  <Table v-else :head="thead" margin="mt-4" :busy="refreshing">
    <tr v-for="item in usage" :key="item.id" class="transition-colors hover:bg-muted/50">
      <td class="py-3 pl-5 pr-4 text-muted-fg">#{{ item.id }}</td>
      <td class="px-4 py-3">
        <div class="min-w-0">
          <p class="max-w-[220px] truncate font-medium" v-tooltip="item.server_name">{{ item.server_name }}</p>
          <p class="font-mono text-xs text-muted-fg">{{ item.server_ip }}</p>
        </div>
      </td>
      <td class="whitespace-nowrap px-4 py-3 tabular-nums">
        {{ item.subscription ? formatMonthlyPrice(item.subscription.monthly_price) : "-" }}
      </td>
      <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ formatCurrency(item.deduct_amount) }}</td>
      <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ item.hours }}</td>
      <td class="whitespace-nowrap px-4 py-3 text-muted-fg">{{ formatDate(item.last_deduct_at) }}</td>
    </tr>
    <tr v-if="!usage.length">
      <td colspan="6" class="px-6 py-8 text-center text-muted-fg">{{ $t("No usage yet") }}</td>
    </tr>
    <template #pagination>
      <Pagination
        v-model:perPage="per_page"
        :pagination="pagination"
        :busy="refreshing"
        @page-change="fetchUsage"
        @per-page-change="fetchUsage(1)"
      />
    </template>
  </Table>
</template>

<script>
import { formatMonth } from "@/formatDate";

const FIRST_YEAR = 2024;

export default {
  name: "UsageSummary",
  data() {
    // The server counts months in UTC, so the chosen month must not come from the local clock.
    const today = new Date();
    return {
      breadcrumb: {
        icon: "lab_profile",
        pages: [{ name: "Billing" }, { name: "Usage Summary" }],
      },
      thead: [
        { title: "ID", classes: "pl-5" },
        { title: "Server Details" },
        { title: "Price per Month" },
        { title: "Usage" },
        { title: "Hours" },
        { title: "Last Deducted At" },
      ],
      months: [
        "January", "February", "March", "April", "May", "June",
        "July", "August", "September", "October", "November", "December",
      ],
      years: Array.from({ length: today.getUTCFullYear() - FIRST_YEAR + 1 }, (_, index) => FIRST_YEAR + index),
      month: today.getUTCMonth() + 1,
      year: today.getUTCFullYear(),
      usage: [],
      amount: 0,
      pagination: { current_page: 1, last_page: 1, per_page: 10, total: 0, next_page_url: null, prev_page_url: null },
      per_page: 10,
      refreshing: false,
    };
  },
  computed: {
    period() {
      return formatMonth(this.year, this.month);
    },
  },
  created() {
    this.fetchUsage(1);
  },
  methods: {
    fetchUsage(page) {
      // A slow answer for another month must not replace the chosen one.
      const request = (this.request = (this.request ?? 0) + 1);
      this.refreshing = true;
      this.$axios
        .get("/usage-summaries", { params: { month: this.month, year: this.year, page, per_page: this.per_page } })
        .then(({ data }) => {
          if (request !== this.request) return;
          const { data: rows, ...pagination } = data.usageSummaries;
          this.amount = data.filter_based_monthly_usage;
          this.usage = rows;
          this.pagination = pagination;
        })
        .catch(({ response }) => {
          if (request === this.request) this.$toast.error(response.data.message);
        })
        .finally(() => {
          if (request === this.request) this.refreshing = false;
        });
    },
  },
};
</script>
