<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div>
    <h1 class="mb-5 text-2xl font-semibold tracking-tight">{{ $t("Wallet") }}</h1>
    <div class="grid gap-5 xl:grid-cols-3">
      <section class="panel flex flex-col xl:col-span-2">
        <div class="panel-head">
          <span class="icon-tile"><Icon name="wallet" :size="18" /></span>
          <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Available Credits") }}</h2>
        </div>
        <div class="flex flex-1 flex-col gap-5 p-5">
          <div>
            <p class="text-3xl font-semibold tracking-tight tabular-nums">
              {{ formatCurrency(credits) }}
            </p>
            <p v-if="creditsLast" class="mt-1 text-sm text-muted-fg">{{ creditsLast }}</p>
          </div>
          <form class="mt-auto flex gap-2 sm:max-w-md" @submit.prevent="addCredit">
            <div class="relative min-w-0 flex-1">
              <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-fg">
                {{ siteSettings.currency_symbol }}
              </span>
              <input
                id="amount"
                v-model="amount"
                type="number"
                step="any"
                name="amount"
                :aria-label="$t('Amount')"
                class="field pl-8"
                placeholder="0.00"
              />
            </div>
            <Button :disabled="amount === ''"><Icon name="plus" /> {{ $t("Add Credits") }}</Button>
          </form>
          <p v-if="errorMessage" class="text-sm text-danger">{{ errorMessage }}</p>
          <div
            v-if="(paymentGateways || []).length === 0 && !fetchingProviders"
            class="flex items-start gap-2.5 rounded-lg border border-warning/25 bg-warning/5 px-3 py-2.5 text-sm"
          >
            <Icon name="warning" class="mt-0.5 text-warning" />
            <p>
              <i18n-t keypath="Payments are not available at the moment. Please {link}." tag="span" scope="global"><template #link><router-link :to="{ name: 'tickets' }" class="font-medium text-brand-text underline underline-offset-4">{{ $t("open a support ticket") }}</router-link></template></i18n-t>
            </p>
          </div>
        </div>
      </section>

      <section class="panel flex flex-col">
        <div class="panel-head">
          <span class="icon-tile"><Icon name="reminder" :size="18" /></span>
          <div class="min-w-0">
            <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Minimum Credit Reminder") }}</h2>
            <p class="text-sm text-muted-fg">{{ $t("Get an email when your credits are low.") }}</p>
          </div>
        </div>
        <form class="flex flex-1 flex-col gap-4 p-5" @submit.prevent="updateReminderMinCredit()">
          <div>
            <label for="reminder_minimum_credit" class="text-sm font-medium">{{ $t("Minimum Threshold") }}</label>
            <p class="mt-1 text-sm text-muted-fg">
              {{ $t("The email is sent when your credits fall below this amount.") }}
            </p>
          </div>
          <div class="mt-auto flex items-start gap-2">
            <div class="min-w-0 flex-1">
              <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-fg">
                  {{ siteSettings.currency_symbol }}
                </span>
                <input
                  id="reminder_minimum_credit"
                  v-model="user.reminder_minimum_credit"
                  type="number"
                  step="any"
                  class="field pl-8"
                  :placeholder="$t('Enter Minimum Credit')"
                  aria-describedby="reminder_minimum_credit_message"
                />
              </div>
              <small id="reminder_minimum_credit_message" class="error_message mt-1.5 block text-xs text-danger"></small>
            </div>
            <Button :disabled="saveDisabled">
              {{ minimumCreditReminder.processing ? $t("Please wait...") : $t("Save") }}
            </Button>
          </div>
        </form>
      </section>
    </div>

    <section class="mt-8">
      <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <h2 class="text-lg font-semibold tracking-tight">{{ $t("Usage Summary") }}</h2>
        <div class="flex w-full items-center gap-2 sm:w-auto">
          <select
            v-model="selectedMonth"
            :aria-label="$t('Month')"
            class="field sm:!w-36"
            @change="fetchUsageSummary(pagination.current_page)"
          >
            <option value="">{{ $t("Select Month") }}</option>
            <option v-for="months in month" :key="months.id" :value="months.id">{{ $label(months.name) }}</option>
          </select>
          <select
            v-model="selectedYear"
            :aria-label="$t('Year')"
            class="field sm:!w-28"
            @change="fetchUsageSummary(pagination.current_page)"
          >
            <option value="">{{ $t("Select Year") }}</option>
            <option v-for="years in year" :key="years" :value="years">{{ years }}</option>
          </select>
          <button
            type="button"
            :aria-label="$t('Refresh')"
            v-tooltip="$t('Refresh')"
            class="btn btn-neutral btn-icon"
            @click="fetchUsageSummary(pagination.current_page)"
          >
            <Icon name="refresh" :class="{ 'animate-spin': refreshing }" />
          </button>
        </div>
      </div>

      <div class="panel mt-4 flex items-center justify-between gap-4 px-5 py-4">
        <div class="flex min-w-0 items-center gap-3">
          <span class="icon-tile"><Icon name="calendar" :size="18" /></span>
          <div class="min-w-0">
            <p class="font-medium">{{ $t("Current Month Usage") }}</p>
            <p class="text-sm text-muted-fg">{{ $t("Credits you have used this month.") }}</p>
          </div>
        </div>
        <Skeleton v-if="refreshing" class="h-7 w-24" />
        <p v-else class="text-xl font-semibold tabular-nums">{{ formatCurrency(monthlyAmount) }}</p>
      </div>

      <TableSkeleton v-if="refreshing && !summary.length" :head="thead" />
      <Table v-else :head="thead" margin="mt-4" :busy="refreshing">
        <tr v-for="(item, index) in summary" :key="index" class="transition-colors hover:bg-muted/50">
          <td class="py-3 pl-5 pr-4 text-muted-fg">#{{ item.id }}</td>
          <td class="px-4 py-3">
            <p class="max-w-[220px] truncate font-medium" v-tooltip="item.server_name">{{ item.server_name }}</p>
            <p class="font-mono text-xs text-muted-fg">{{ item.server_ip }}</p>
          </td>
          <td class="whitespace-nowrap px-4 py-3 tabular-nums">
            {{ item.subscription ? formatMonthlyPrice(item.subscription.monthly_price) : "-" }}
          </td>
          <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ formatCurrency(item.deduct_amount) }}</td>
          <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ item.hours }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-muted-fg">{{ formatDate(item.last_deduct_at) }}</td>
        </tr>
        <tr v-if="!summary.length">
          <td colspan="6" class="px-6 py-3 text-center text-muted-fg">{{ $t("No usage yet") }}</td>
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
    </section>
  </div>
</template>

<script>
import { useAuthStore } from "@/store/auth";
import { mapState, mapActions } from "pinia";

export default {
  data() {
    return {
      breadcrumb: {
        // title: "Billing",
        icon: "lab_profile",
        pages: [
        { name: "Billing" },
        { name: "Wallet" }],
      },
      amount: "",
      errorMessage: "",
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      monthlyAmount: 0,
      per_page: 10,
      refreshing: false,
      transactions: [],
      thead: [
        { title: "ID", classes: "pl-5" },
        { title: "Server Details" },
        { title: "Price per Month" },
        { title: "Usage" },
        { title: "Hours" },
        { title: "Last Deducted At" },
      ],
      summary: [],
      month: [
        {
          id: 1,
          name: "January",
        },
        {
          id: 2,
          name: "February",
        },
        {
          id: 3,
          name: "March",
        },
        {
          id: 4,
          name: "April",
        },
        {
          id: 5,
          name: "May",
        },
        {
          id: 6,
          name: "June",
        },
        {
          id: 7,
          name: "July",
        },
        {
          id: 8,
          name: "August",
        },
        {
          id: 9,
          name: "September",
        },
        {
          id: 10,
          name: "October",
        },
        {
          id: 11,
          name: "November",
        },
        {
          id: 12,
          name: "December",
        },
      ],
      minimumCreditReminder: {
        processing: false,
        hasSavedValue: false,
      },
      selectedMonth: new Date().getMonth() + 1,
      year: [],
      processing: false,
      selectedYear: new Date().getFullYear(),
      minimumAmount: 0,
      paymentGateways: [],
      summary: [],
      fetchingProviders: false,
    };
  },
  computed: {
    ...mapState(useAuthStore, ["user"]),
    credits() {
      if (this.user) {
        return parseFloat(this.user.credits);
      }
    },
    // null: no paid server, no credits, or postpaid billing.
    creditsLast() {
      const days = this.user?.credits_days_left;
      if (days == null) return "";
      if (days < 1) return this.$t("Less than one day left");
      return this.$t("Enough for about {n} day | Enough for about {n} days", days);
    },
    saveDisabled() {
      return (
        this.minimumCreditReminder.processing ||
        (this.isEmpty(this.user?.reminder_minimum_credit) && !this.minimumCreditReminder.hasSavedValue)
      )
    }
  },
  watch: {
  user: {
	  immediate: true,
      handler(u) {
		  if (u) this.minimumCreditReminder.hasSavedValue = !this.isEmpty(u.reminder_minimum_credit)
		}
	}
},
  created() {
    this.getUser();
    this.fetchUsageSummary();
    this.fetchMinAmount();
    if (this.user) {
        this.minimumCreditReminder.hasSavedValue = !this.isEmpty(this.user.reminder_minimum_credit)
    }
  },
  methods: {
    ...mapActions(useAuthStore, ["getUser"]),
	isEmpty(v) {
		return v === null || v === undefined || v === ''
	},
    addCredit() {
      const amount = parseFloat(this.amount);
      if (!this.paymentGateways.length) {
        this.errorMessage = this.$t("Payments are not available at the moment.");
      } else if (amount < this.minimumAmount) {
        this.errorMessage = this.$t("Please add at least {amount}.", { amount: this.formatCurrency(this.minimumAmount, 2) });
      } else {
        if (amount >= this.minimumAmount) {
          this.$router.push({
            name: "checkout",
            query: {
              action: "add-credits",
              credits: this.amount,
            },
          });
          this.errorMessage = "";
        }
      }
    },
    fetchUsageSummary(page = "") {
      this.refreshing = true;
      const month = this.selectedMonth;
      const year = this.selectedYear;
      let url = `usage-summaries?month=${month}&year=${year}&page=${page}&per_page=${this.per_page}`;

      this.$axios
        .get(url)
        .then((response) => {
          this.monthlyAmount = response.data.monthly_deducted_amount;
          this.summary = response.data.usageSummaries.data;
          this.pagination = {
            current_page: response.data.usageSummaries.current_page,
            last_page: response.data.usageSummaries.last_page,
            per_page: response.data.usageSummaries.per_page,
            total: response.data.usageSummaries.total,
            next_page_url: response.data.usageSummaries.next_page_url,
            prev_page_url: response.data.usageSummaries.prev_page_url,
          };
        })
        .catch((error) => {
          this.$toast.error(error.response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
        });
    },
    handlePageChange(newPage) {
      this.fetchUsageSummary(newPage);
    },
    handlePerPageChange() {
      this.fetchUsageSummary(1);
    },
    async fetchMinAmount() {
      this.fetchingProviders = true;
      this.$axios
        .get("/enable-providers")
        .then(({ data }) => {
          this.minimumAmount = data.basic_details
            ? data.basic_details.minimum_recharge_amount
            : 1;
          this.paymentGateways = data.payment;
        })
        .catch((error) => {
          // this.$toast.error(error.response.data.message);
        })
        .finally(() => {
          this.fetchingProviders = false;
        });
    },
    async updateReminderMinCredit() {
      this.minimumCreditReminder.processing = true;
	  this.hideError()
      this.$axios
        .patch("/reminder-minimum-credit",{
          reminder_minimum_credit : this.user.reminder_minimum_credit
        })
        .then(({ data }) => {
			this.getUser()
          	this.$toast.success(data.message);
        	this.minimumCreditReminder.hasSavedValue = !this.isEmpty(this.user.reminder_minimum_credit)

        })
        .catch(({ response }) => {
          if (response.status !== 422) {
            this.$toast.error(response.data.message);
          }
          this.displayError(response.data);
        })
        .finally(() => {
			this.minimumCreditReminder.processing = false; 
        });
    },
    getYear() {
      const startYear = 2024;
      const currentYear = new Date().getFullYear();
      for (let year = startYear; year <= currentYear; year++) {
        this.year.push(year);
      }
    },
  },
  mounted() {
    this.getYear();
  },
};
</script>
