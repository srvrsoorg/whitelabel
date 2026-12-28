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
          <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Minimum Credit Reminder") }}</h2>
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
      minimumCreditReminder: {
        processing: false,
        hasSavedValue: false,
      },
      minimumAmount: 0,
      paymentGateways: [],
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
  },
};
</script>
