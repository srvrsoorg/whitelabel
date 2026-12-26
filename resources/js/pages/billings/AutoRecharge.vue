<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="container-fluid mx-auto pb-6 sm:pb-8">
    <div class="mb-6 sm:mb-7">
      <h1 class="text-foreground font-semibold tracking-tight text-2xl tracking-tight">{{ $t("Auto Recharge") }}</h1>
      <p class="text-muted-fg text-sm mt-1">
        {{ $t("Add credits automatically when your balance is low.") }}
      </p>
    </div>

    <div
      v-if="!stripeEnabled && providersFetched"
      class="panel border-warning/30 p-5 sm:p-6"
    >
      <div class="flex items-start gap-3">
        <span class="inline-flex text-warning"><Icon name="warning" :size="20" /></span>
        <div>
          <h2 class="text-base font-medium text-foreground">{{ $t("Auto recharge is not available") }}</h2>
          <p class="text-sm text-muted-fg mt-1">
            <i18n-t keypath="If you would like to use it, please {link}." tag="span" scope="global"><template #link><router-link :to="{ name: 'tickets' }" class="font-medium underline">{{ $t("open a support ticket") }}</router-link></template></i18n-t>
          </p>
        </div>
      </div>
    </div>

    <div v-else class="grid grid-cols-1 xl:grid-cols-12 gap-5 sm:gap-6 items-start">
      <div class="panel xl:col-span-7 p-4 sm:p-6">
        <div class="flex items-start gap-3 mb-4 sm:mb-5">
          <div class="w-10 h-10 min-w-[40px] rounded-lg bg-muted border border-line flex items-center justify-center text-brand-text">
            <span class="inline-flex"><Icon name="autorenew" :size="18" /></span>
          </div>
          <div>
            <p class="font-medium text-base text-foreground">{{ $t("Auto Recharge Settings") }}</p>
            <p class="text-xs sm:text-sm text-muted-fg mt-1">
              {{ $t("Your wallet is recharged when your credits fall below the amount you set.") }}
            </p>
          </div>
        </div>

        <template v-if="fetchingProviders">
          <div class="rounded-lg border border-line bg-muted p-3 sm:p-4 mb-4">
            <Skeleton class="h-5 w-40" />
            <Skeleton class="h-4 w-64 mt-2" />
          </div>
          <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            <div>
              <Skeleton class="h-4 w-32 mb-1.5" />
              <Skeleton class="h-9" />
            </div>
            <div>
              <Skeleton class="h-4 w-32 mb-1.5" />
              <Skeleton class="h-9" />
            </div>
            <div class="xl:col-span-2">
              <Skeleton class="h-4 w-32 mb-1.5" />
              <Skeleton class="h-9" />
            </div>
          </div>
          <Skeleton class="h-10 w-36 mt-5" />
        </template>

        <template v-else>
          <div class="rounded-lg border border-line bg-muted p-3 sm:p-4 mb-5">
            <div class="flex items-center justify-between gap-3">
              <div>
                <p class="text-sm font-medium text-foreground">{{ $t("Enable Auto Recharge") }}</p>
                <p class="text-xs text-muted-fg mt-1">{{ $t("Turn on automatic recharge checks for your wallet.") }}</p>
              </div>
              <button
                type="button"
                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                :class="form.auto_recharge_enabled ? 'bg-brand' : 'bg-field'"
                @click="handleAutoRechargeToggle"
                :aria-pressed="form.auto_recharge_enabled ? 'true' : 'false'"
              >
                <span
                  class="absolute left-0.5 top-0.5 block h-5 w-5 transform rounded-full bg-white shadow transition-transform duration-200"
                  :class="form.auto_recharge_enabled ? 'translate-x-5' : 'translate-x-0'"
                ></span>
              </button>
            </div>
            <small id="auto_recharge_enabled_message" class="text-danger error_message text-xs mt-2 block"></small>
          </div>

          <div v-if="form.auto_recharge_enabled" class="grid grid-cols-1 xl:grid-cols-2 gap-4">
          <div>
            <label class="text-xs font-medium text-muted-fg block mb-1.5">{{ $t("Minimum Threshold") }}</label>
            <div class="flex items-center rounded-md">
              <div class="pointer-events-none bg-muted flex items-center px-3 border border-r-0 border-line rounded-l-lg">
                <span class="text-sm font-medium text-foreground">{{ siteSettings.currency_symbol }}</span>
              </div>
              <input
                type="number"
                v-model="form.auto_recharge_minimum_credit"
                class="field rounded-r-lg"
                :placeholder="$t('Enter minimum threshold')"
              >
            </div>
            <small id="auto_recharge_minimum_credit_message" class="text-danger error_message text-xs mt-1.5 block"></small>
          </div>

          <div>
            <label class="text-xs font-medium text-muted-fg block mb-1.5">{{ $t("Recharge Amount") }}</label>
            <div class="flex items-center rounded-md">
              <div class="pointer-events-none bg-muted flex items-center px-3 border border-r-0 border-line rounded-l-lg">
                <span class="text-sm font-medium text-foreground">{{ siteSettings.currency_symbol }}</span>
              </div>
              <input
                type="number"
                v-model="form.auto_recharge_amount"
                class="field rounded-r-lg"
                :placeholder="$t('Enter recharge amount')"
              >
            </div>
            <small id="auto_recharge_amount_message" class="text-danger error_message text-xs mt-1.5 block"></small>
          </div>

          <div class="xl:col-span-2">
            <label class="text-xs font-medium text-muted-fg block mb-1.5">{{ $t("Payment Gateway") }}</label>
            <input
              type="text"
              value="Stripe"
              disabled
              class="field bg-muted cursor-not-allowed"
            >
            <small id="auto_recharge_payment_gateway_message" class="text-danger error_message text-xs mt-1.5 block"></small>
          </div>
          </div>

          <div v-else class="rounded-lg border border-warning/30 bg-warning/10 p-3 text-xs sm:text-sm text-warning">
            {{ $t("Auto recharge is off. Turn it on to choose the amounts and the payment method.") }}
          </div>

          <div class="panel-foot -mx-4 -mb-4 mt-5 sm:-mx-6 sm:-mb-6 sm:px-6">
            <Button :disabled="savingSettings" @click="saveSettings">
              <Icon v-if="savingSettings" name="spinner" class="animate-spin" />
              {{ savingSettings ? $t("Please wait...") : $t("Save Settings") }}
            </Button>
          </div>
        </template>
      </div>

      <div class="panel xl:col-span-5 p-4 sm:p-6">
        <div class="flex items-start gap-3 mb-4 sm:mb-5">
          <div class="w-10 h-10 min-w-[40px] rounded-lg bg-muted border border-line flex items-center justify-center text-brand-text">
            <span class="inline-flex"><Icon name="credit_card" :size="18" /></span>
          </div>
          <div>
            <p class="font-medium text-base text-foreground">{{ $t("Default Payment Method") }}</p>
            <p class="text-xs sm:text-sm text-muted-fg mt-1">
              {{ $t("Save a default Stripe card so auto recharge can run without manual checkout.") }}
            </p>
          </div>
        </div>

        <div v-if="fetchingPaymentMethodStatus" class="space-y-3">
          <div class="rounded-lg border border-line p-3">
            <Skeleton class="h-4 w-1/2 mb-2" />
            <Skeleton class="h-4 w-4/5" />
          </div>
          <div class="rounded-lg border border-line p-3">
            <Skeleton class="h-4 w-1/2 mb-2" />
            <Skeleton class="h-4 w-3/4" />
          </div>
          <Skeleton class="h-10" />
        </div>
        <div v-else>
          <div
            v-if="paymentMethodStatus.payment_methods && paymentMethodStatus.payment_methods.length"
            class="space-y-3 max-h-[280px] overflow-y-auto pr-1"
          >
            <div
              v-for="card in paymentMethodStatus.payment_methods"
              :key="card.id"
              class="rounded-lg border p-3 text-sm transition-colors duration-200"
              :class="card.is_default ? 'border-success/30 bg-success/10 text-success' : 'border-line bg-card text-foreground'"
            >
              <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0 flex-1">
                  <input
                    type="radio"
                    :checked="card.is_default"
                    name="default_payment_method"
                    class="h-4 w-4 mt-1 text-brand-text border-line focus:ring-0 cursor-pointer disabled:cursor-not-allowed"
                    @change="setDefaultPaymentMethod(card.id)"
                    :disabled="updatingDefaultPaymentMethod || card.is_default"
                  >
                  <div class="min-w-0">
                    <p class="font-medium flex flex-col gap-0.5 leading-[1.35]">
                      <span class="break-all sm:break-normal">{{ card.brand?.toUpperCase() }} ****{{ card.last4 }}</span>
                      <span class="text-xs font-medium" :class="card.is_default ? 'text-success' : 'text-muted-fg'">
                        {{ $t("Exp: {date}", { date: `${card.exp_month}/${card.exp_year}` }) }}
                      </span>
                    </p>
                  </div>
                </div>
                <div class="flex items-center gap-2 pl-7 sm:pl-0 sm:justify-end">
                  <span
                    v-if="updatingDefaultPaymentMethod && updatingDefaultPaymentMethodId === card.id"
                    class="inline-flex text-brand-text animate-spin"
                  ><Icon name="progress_activity" :size="16" /></span>
                  <span
                    v-if="card.is_default"
                    class="text-xs font-medium rounded-full bg-success/10 text-success px-2 py-1 whitespace-nowrap"
                  >
                    {{ $t("Default") }}
                  </span>
                  <button
                    type="button"
                    class="text-xs rounded-md px-2 py-1 border transition-colors duration-200 inline-flex items-center gap-1.5"
                    :class="card.is_default ? 'border-line text-muted-fg cursor-not-allowed' : 'border-danger/30 text-danger hover:bg-danger/10'"
                    :disabled="removingPaymentMethod || card.is_default"
                    @click="removeDefaultPaymentMethod(card.id)"
                  >
                    <span
                      v-if="removingPaymentMethod && removingPaymentMethodId === card.id"
                      class="inline-flex animate-spin"
                    ><Icon name="progress_activity" :size="14" /></span>
                    {{ $t("Delete") }}
                  </button>
                </div>
              </div>
            </div>
          </div>
          <div v-else class="rounded-lg border border-warning/30 bg-warning/10 p-4 text-sm text-warning">
            {{ $t("No default payment method saved.") }}
          </div>
        </div>

        <div class="panel-foot -mx-4 -mb-4 mt-5 sm:-mx-6 sm:-mb-6 sm:px-6">
          <p class="mr-auto min-w-0 flex-1 basis-48 text-xs text-muted-fg">
            {{ $t("You will be redirected to Stripe to securely save your card details.") }}
          </p>
          <Button :disabled="savingPaymentMethod" @click="saveDefaultPaymentMethod">
            {{ savingPaymentMethod ? $t("Please wait...") : $t("Add New Card") }}
          </Button>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { useAuthStore } from "@/store/auth";
import { mapActions, mapState } from "pinia";

export default {
  data() {
    return {
      breadcrumb: {
        icon: "lab_profile",
        pages: [{ name: "Billing" }, { name: "Auto Recharge" }],
      },
      paymentGateways: [],
      form: {
        auto_recharge_enabled: false,
        auto_recharge_minimum_credit: "",
        auto_recharge_amount: "",
        auto_recharge_payment_gateway: "",
      },
      savingSettings: false,
      savingPaymentMethod: false,
      removingPaymentMethod: false,
      removingPaymentMethodId: null,
      updatingDefaultPaymentMethod: false,
      updatingDefaultPaymentMethodId: null,
      fetchingProviders: false,
      fetchingPaymentMethodStatus: false,
      paymentMethodStatus: {
        has_default_payment_method: false,
        default_payment_method: null,
        payment_methods: [],
      },
      providersFetched: false,
    };
  },
  computed: {
    ...mapState(useAuthStore, ["user"]),
    stripeAutoRechargeGateways() {
      return (this.paymentGateways || []).filter((gateway) => gateway === "Stripe");
    },
    stripeEnabled() {
      return this.paymentGateways.includes("Stripe");
    },
    isIndiaUser() {
      return (
        this.user?.effective_country_code ||
        this.user?.country_code ||
        ""
      ).toUpperCase() === "IN";
    },
  },
  created() {
    this.redirectIfIndiaUser();
    if (this.isIndiaUser) {
      return;
    }
    this.initFromUser();
    this.fetchProviders();
    this.fetchPaymentMethodStatus();
    this.verifySetupSessionFromQuery();
  },
  methods: {
    ...mapActions(useAuthStore, ["getUser"]),
    initFromUser() {
      if (!this.user) return;
      this.form.auto_recharge_enabled = !!this.user.auto_recharge_enabled;
      this.form.auto_recharge_minimum_credit = this.user.auto_recharge_minimum_credit;
      this.form.auto_recharge_amount = this.user.auto_recharge_amount;
      this.form.auto_recharge_payment_gateway = "Stripe";
    },
    fetchProviders() {
      this.fetchingProviders = true;
      this.$axios
        .get("/enable-providers")
        .then(({ data }) => {
          this.paymentGateways = data.payment || [];
          this.form.auto_recharge_payment_gateway = "Stripe";
        })
        .catch(({ response }) => {
          this.$toast.error(response?.data?.message || this.$t("The payment methods could not be loaded. Please try again."));
        })
        .finally(() => {
          this.providersFetched = true;
          this.fetchingProviders = false;
        });
    },
    redirectIfIndiaUser() {
      if (this.isIndiaUser) {
        this.$router.replace({ name: "wallet" });
      }
    },
    saveSettings() {
      this.savingSettings = true;
      this.hideError();
      this.$axios
        .patch("/auto-recharge", {
          auto_recharge_enabled: !!this.form.auto_recharge_enabled,
          auto_recharge_minimum_credit: this.form.auto_recharge_enabled
            ? this.form.auto_recharge_minimum_credit
            : null,
          auto_recharge_amount: this.form.auto_recharge_enabled
            ? this.form.auto_recharge_amount
            : null,
          auto_recharge_payment_gateway: this.form.auto_recharge_enabled
            ? this.form.auto_recharge_payment_gateway
            : null,
        })
        .then(async ({ data }) => {
          this.$toast.success(data.message);
          await this.getUser();
          this.initFromUser();
        })
        .catch(({ response }) => {
          if (response?.status !== 422) {
            this.$toast.error(response?.data?.message || this.$t("Unable to save auto recharge settings."));
          }
          if (response?.data) this.displayError(response.data);
        })
        .finally(() => {
          this.savingSettings = false;
        });
    },
    handleAutoRechargeToggle() {
      this.form.auto_recharge_enabled = !this.form.auto_recharge_enabled;

      // When disabling, save immediately so users don't need an extra click.
      if (!this.form.auto_recharge_enabled) {
        this.saveSettings();
      }
    },
    saveDefaultPaymentMethod() {
      this.savingPaymentMethod = true;
      this.$axios
        .post("/auto-recharge/setup-session", {
          gateway: "Stripe",
        })
        .then(({ data }) => {
          if (data.url) {
            window.location.href = data.url;
          } else {
            this.$toast.error(this.$t("Unable to create Stripe setup session."));
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response?.data?.message || this.$t("Unable to start payment method setup."));
        })
        .finally(() => {
          this.savingPaymentMethod = false;
        });
    },
    removeDefaultPaymentMethod(paymentMethodId) {
      this.removingPaymentMethod = true;
      this.removingPaymentMethodId = paymentMethodId;
      this.$axios
        .delete("/auto-recharge/default-payment-method", {
          data: {
            payment_method_id: paymentMethodId,
          },
        })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchPaymentMethodStatus();
        })
        .catch(({ response }) => {
          this.$toast.error(response?.data?.message || this.$t("Unable to remove default payment method."));
        })
        .finally(() => {
          this.removingPaymentMethod = false;
          this.removingPaymentMethodId = null;
        });
    },
    setDefaultPaymentMethod(paymentMethodId) {
      this.updatingDefaultPaymentMethod = true;
      this.updatingDefaultPaymentMethodId = paymentMethodId;
      this.$axios
        .patch("/auto-recharge/default-payment-method", {
          payment_method_id: paymentMethodId,
        })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchPaymentMethodStatus();
        })
        .catch(({ response }) => {
          this.$toast.error(response?.data?.message || this.$t("Unable to update default payment method."));
        })
        .finally(() => {
          this.updatingDefaultPaymentMethod = false;
          this.updatingDefaultPaymentMethodId = null;
        });
    },
    verifySetupSessionFromQuery() {
      const sessionId = this.$route.query.session_id;
      const setupStatus = this.$route.query.setup_status;
      if (!sessionId || setupStatus !== "success") return;

      this.$axios
        .post("/auto-recharge/verify-setup-session", {
          session_id: sessionId,
        })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchPaymentMethodStatus();
          this.$router.replace({ name: "autoRecharge" });
        })
        .catch(({ response }) => {
          this.$toast.error(response?.data?.message || this.$t("Unable to verify payment method setup."));
          this.$router.replace({ name: "autoRecharge" });
        });
    },
    fetchPaymentMethodStatus() {
      this.fetchingPaymentMethodStatus = true;
      this.$axios
        .get("/auto-recharge/payment-method-status")
        .then(({ data }) => {
          this.paymentMethodStatus = data;
        })
        .catch(() => {
          this.paymentMethodStatus = {
            has_default_payment_method: false,
            default_payment_method: null,
            payment_methods: [],
          };
        })
        .finally(() => {
          this.fetchingPaymentMethodStatus = false;
        });
    },
  },
};
</script>
