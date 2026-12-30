<template>
  <section v-if="payment" class="panel mt-5">
    <div :class="['panel-head justify-between', { 'rounded-b-2xl border-b-0 bg-card': !payment.enabled }]">
      <ThemedLogo
        :src="gatewayLogos[payment.provider]"
        :alt="payment.provider"
        class="h-8 w-36 object-contain object-left"
      />
      <Switch
        @update:modelValue="toggle()"
        v-model="payment.enabled"
        :class="[
          payment.enabled
            ? 'bg-brand'
            : 'bg-field',
          'skel relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-0',
        ]"
      >
        <span class="sr-only">{{ $t("Enable {name} Payment Gateway", { name: payment.provider }) }}</span>
        <span
          aria-hidden="true"
          :class="[
            payment.enabled ? 'translate-x-5' : 'translate-x-0',
            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
          ]"
        />
      </Switch>
    </div>
    <div v-if="payment.enabled" class="p-5">
      <p v-if="payment.provider === 'Stripe'" class="mb-4 text-sm text-muted-fg">{{ $t("Your Stripe keys decide if payments are real. With test keys, no real money is charged.") }}</p>
      <p v-else-if="payment.provider === 'Cashfree'" class="mb-4 text-sm text-muted-fg">{{ $t("Make sure the currency in your Cashfree account is the same as the billing currency set in your Reseller Panel.") }}</p>
      <template v-else-if="payment.provider === 'Lemonsqueezy'">
        <i18n-t keypath="The Variant ID must be for a product with a {fixed}. Do {not} use &quot;Let customers choose their price&quot; (Pay What You Want). The amount entered by the user at checkout will automatically override the variant's price. Add your webhook URL {url} in your LemonSqueezy dashboard under Settings → Webhooks, and select the {event} event." tag="p" class="mb-4 text-sm text-muted-fg" scope="global">
          <template #fixed><b class="font-medium text-foreground">{{ $t("fixed price") }}</b></template>
          <template #not><b class="font-medium text-foreground">{{ $t("NOT") }}</b></template>
          <template #url><code class="break-all rounded bg-muted px-1 text-foreground">{{ appUrl }}/api/lemon-squeezy/webhook</code></template>
          <template #event><b class="font-medium text-foreground">order_created</b></template>
        </i18n-t>
      </template>
      <div class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
          <div>
            <label :for="`${payment.provider}_client_id`" class="required block text-sm font-medium">{{ payment.provider === 'Stripe' ? $t("Publishable Key") : payment.provider === 'Lemonsqueezy' ? $t("API Key") : $t("Client ID") }}</label>
            <input
              :id="`${payment.provider}_client_id`"
              v-model="payment.client_id"
              type="text"
              name="client_id"
              class="field mt-1.5"
              :placeholder="$t('Enter Client ID')"
            />
            <small :id="`${payment.provider}_client_id_message`" class="error_message text-xs text-danger"></small>
          </div>
          <div>
            <label :for="`${payment.provider}_client_secret`" class="required block text-sm font-medium">{{ payment.provider === 'Stripe' ? $t("Secret Key") : payment.provider === 'Lemonsqueezy' ? $t("Webhook Secret") : $t("Client Secret") }}</label>
            <input
              :id="`${payment.provider}_client_secret`"
              v-model="payment.client_secret"
              type="text"
              name="client_secret"
              class="field mt-1.5"
              :placeholder="$t('Enter Client Secret')"
            />
            <small :id="`${payment.provider}_client_secret_message`" class="error_message text-xs text-danger"></small>
            <button v-if="payment.provider === 'Lemonsqueezy'" type="button" class="mt-1.5 flex items-center gap-1 text-xs text-brand-text" @click="generateSecret">
              <Icon name="casino" :size="14" />
              {{ $t("Generate Secret (Signing secret)") }}
            </button>
          </div>
        <template v-if="payment.provider === 'Lemonsqueezy'">
          <div>
            <label :for="`${payment.provider}_mode`" class="required block text-sm font-medium">{{ $t("Store ID") }}</label>
            <input
              :id="`${payment.provider}_mode`"
              v-model="payment.mode"
              type="text"
              name="mode"
              class="field mt-1.5"
              :placeholder="$t('Enter Store ID')"
            />
            <small :id="`${payment.provider}_mode_message`" class="error_message text-xs text-danger"></small>
          </div>
          <div>
            <label :for="`${payment.provider}_variant_id`" class="required block text-sm font-medium">{{ $t("Variant ID") }}</label>
            <input
              :id="`${payment.provider}_variant_id`"
              v-model="payment.variant_id"
              type="text"
              name="variant_id"
              class="field mt-1.5"
              :placeholder="$t('Enter Variant ID')"
            />
            <small :id="`${payment.provider}_variant_id_message`" class="error_message text-xs text-danger"></small>
          </div>
        </template>
      </div>
    </div>
    <div v-if="payment.enabled" class="panel-foot">
      <div v-if="'Paypal Cashfree'.includes(payment.provider)" class="mr-auto flex items-center gap-2">
        <Switch
          v-model="payment.isTestMode"
          :class="[
            payment.isTestMode
              ? 'bg-brand'
              : 'bg-field',
            'relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-0',
          ]"
        >
          <span class="sr-only">{{ $t("Test mode") }}</span>
          <span
            aria-hidden="true"
            :class="[
              payment.isTestMode ? 'translate-x-5' : 'translate-x-0',
              'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
            ]"
          />
        </Switch>
        <span class="text-sm">{{ $t("Test Mode") }}</span>
        <Badge v-if="payment.isTestMode" variant="danger" :badgeTitle="$t('Sandbox')" />
        <Badge v-else variant="success" :badgeTitle="$t('Production')" />
      </div>
      <Button @click="updatePayment"> {{ $t("Save Settings") }} </Button>
    </div>
  </section>

  <Confirmation
    :show="openConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="$t('Update Payment Integration')"
    :btnBgColor="'bg-warning'"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="saveData"
    @closeModal="closeModal"
  >
    <template #icon>
      <span class="inline-flex text-warning"><Icon name="rule_settings" :size="18" /></span>
    </template>
    <template #content>
      <div class="mb-5 text-sm font-medium flex gap-3">
        <div>
          <span
            class="inline-flex bg-warning/10 text-warning rounded-full p-0.5 flex items-center"
          ><Icon name="check" :size="20" /></span>
        </div>
        <span>
          {{ $t("The changes will apply immediately and affect the new transactions.") }}
        </span>
      </div>
    </template>
  </Confirmation>
</template>
<script>
import { Switch } from "@headlessui/vue";
import gatewayLogos from "@/PaymentGateways";
export default {
  name: "PaymentConf",
  components: {
    Switch,
  },
  props: ["provider"],
  data() {
    return {
      payment: null,
      gatewayLogos,
      openConfirmation: false,
      showLoader: false,
    };
  },
  created() {
    this.payment = this.provider;
  },
  watch: {
    provider: {
      handler(val) {
        if (val) {
          this.payment = val;
        }
      },
      deep: true,
    },
  },
  computed: {
    // Saved as "production" for Cashfree, but the API only takes "live".
    mode() {
      if (!["Paypal", "Cashfree"].includes(this.payment.provider)) return this.payment.mode;
      return this.payment.isTestMode ? "sandbox" : "live";
    },
    appUrl() {
      return window.location.origin;
    },
  },
  methods: {
    async generateSecret() {
      const array = new Uint8Array(20);
      window.crypto.getRandomValues(array);
      const secret = Array.from(array)
        .map(b => b.toString(16).padStart(2, '0'))
        .join('');
      this.payment.client_secret = secret;
      await navigator.clipboard.writeText(secret);
      this.$toast.success(this.$t("Signing secret generated and copied to clipboard!"));
    },
    async updatePayment() {
      this.openConfirmation = true;
    },
    closeModal() {
      this.openConfirmation = false;
      this.showLoader = false;
    },
    async saveData() {
      if (this.showLoader) return;
      this.showLoader = true;
      this.hideError();
      await this.$axios
        .post(`/admin/payments`, { ...this.payment, mode: this.mode })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.$emit("updateValue", this.payment.provider);
          this.closeModal();
        })
        .catch(({ response }) => {
          if (response !== undefined) {
            const { status, data } = response;
            if (status === 422) {
              $.each(data.errors, (key, value) => {
                key = key.replaceAll(".", "_");
                if (!$(`#${this.payment.provider}_${key}_message`).length) this.$toast.error(value[0]);
                $(`#${this.payment.provider}_${key}`).addClass(
                  "border-danger"
                );
                $(`#${this.payment.provider}_${key}_message`)
                  .html(value[0])
                  .fadeIn();
              });
            } else {
              this.$toast.error(data.message);
            }
            this.closeModal();
          }
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
    async toggle() {
      setTimeout(() => {
        if (!this.payment.enabled) {
          // Never saved: there is nothing to switch off.
          if (!this.payment.id) return;
          this.$axios
            .patch(`/admin/payments/${this.payment.id}`)
            .then(({ data }) => {
              this.$toast.success(data.message);
            })
            .catch(({ response: { data } }) => {
              this.$toast.error(data.message);
            })
            .finally(() => {
              this.$emit("updateValue", this.payment.provider);
            });
        } else {
          const isLSReady = this.payment.provider !== 'Lemonsqueezy' ||
            (this.payment.mode && this.payment.variant_id);
          if (this.payment.client_id && this.payment.client_secret && isLSReady) {
            this.saveData();
          }
        }
      }, 200);
    },
  },
};
</script>
