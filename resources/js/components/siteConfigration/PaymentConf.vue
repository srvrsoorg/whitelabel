<template>
  <div class="panel p-5" v-if="payment">
    <div class="xl:grid-cols-12">
      <div class="mb-2.5">
        <img
          v-if="payment.provider == 'Razorpay'"
          src="/logo/Razorpay.png"
          :alt="app_name"
          class="dark:rounded-md dark:bg-white dark:px-2 dark:py-1 w-32 h-auto"
        />
        <img
          v-if="payment.provider == 'Paypal'"
          src="/logo/paypal.png"
          :alt="app_name"
          class="dark:rounded-md dark:bg-white dark:px-2 dark:py-1 w-28 h-auto"
        />
        <img
        v-if="payment.provider == 'Stripe'"
        src="/logo/stripe-logo.png"
        :alt="app_name"
        class="dark:rounded-md dark:bg-white dark:px-2 dark:py-1 w-auto h-10"
        />
        <img
          v-if="payment.provider == 'Cashfree'"
          src="/logo/cashfree.svg"
          :alt="app_name"
          class="dark:rounded-md dark:bg-white dark:px-2 dark:py-1 w-28 h-auto"
        />
        <img
          v-if="payment.provider == 'Lemonsqueezy'"
          src="/logo/lemon-squeezy.png"
          :alt="app_name"
          class="dark:rounded-md dark:bg-white dark:px-2 dark:py-1 w-auto h-10"
        />
      </div>
    </div>
    <div class="xl:col-span-10">
      <div class="">
        <div>
          <div
            class="bg-card-head border border-line rounded-md flex justify-between sm:items-center items-start py-2 px-3"
          >
            <span class="text-sm"
              >Enable
              <span class="capitalize">{{ payment.provider }}</span> Payment
              Gateway</span
            >
            <Switch
              @update:modelValue="toggle()"
              v-model="payment.enabled"
              :class="[
                payment.enabled
                  ? 'bg-brand'
                  : 'bg-field',
                'relative inline-flex h-6 w-11 my-1 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-0',
              ]"
            >
              <span class="sr-only">Active</span>
              <span
                aria-hidden="true"
                :class="[
                  payment.enabled ? 'translate-x-5' : 'translate-x-0',
                  'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
                ]"
              />
            </Switch>
          </div>
        </div>
        <template v-if="payment.enabled">
          <div
            class="text-sm p-3 rounded-md my-5 text-brand-text bg-brand/10"
            v-if="payment.provider === 'Stripe'"
          >
            <p>
              <b class="font-medium">Note:</b> Your Stripe keys decide if payments are real. With test
              keys, no real money is charged.
            </p>
          </div>
          <div
            class="text-sm p-3 rounded-md my-5 text-brand-text bg-brand/10"
            v-if="payment.provider === 'Cashfree'"
          >
            <p>
              <b class="font-medium">Note:</b> Make sure the currency in your Cashfree account is the same as the billing currency set in your Reseller Panel.
            </p>
          </div>
          <div
            class="text-sm p-3 rounded-md my-5 text-brand-text bg-brand/10"
            v-if="payment.provider === 'Lemonsqueezy'"
          >
            <p>
              <b class="font-medium">Note:</b> The Variant ID must be for a product with a <b class="font-medium">fixed price</b> — do <b class="font-medium">NOT</b> use "Let customers choose their price" (Pay What You Want). The amount entered by the user at checkout will automatically override the variant's price. Add your webhook URL <code class="bg-brand/10 px-1 rounded">{{ appUrl }}/api/lemon-squeezy/webhook</code> in your LemonSqueezy dashboard under Settings &rarr; Webhooks, and select the <b class="font-medium">order_created</b> event.
            </p>
          </div>
          <div class="my-5 grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <div>
              <div class="space-y-1.5">
                <div>
                  <label
                    class="font-medium whitespace-nowrap text-sm required"
                  >
                    {{ payment.provider === 'Stripe' ? 'Publishable Key' : payment.provider === 'Lemonsqueezy' ? 'API Key' : 'Client ID' }}
                  </label>
                </div>
                <div>
                  <input
                    v-model="payment.client_id"
                    type="text"
                    name="client_id"
                    :id="`${payment.provider}_client_id`"
                    class="field"
                    placeholder="Enter Client ID"
                  />
                </div>
              </div>
              <div class="space-y-1.5">
                <div>
                  <small
                    class="text-danger error_message text-xs"
                    :id="`${payment.provider}_client_id_message`"
                  ></small>
                </div>
              </div>
            </div>
            <div>
              <div class="space-y-1.5">
                <div>
                  <label
                    class="font-medium whitespace-nowrap text-sm required"
                  >
                    {{ payment.provider === 'Stripe' ? 'Secret Key' : payment.provider === 'Lemonsqueezy' ? 'Webhook Secret' : 'Client Secret' }}
                  </label>
                </div>
                <div>
                  <input
                    v-model="payment.client_secret"
                    type="text"
                    name="client_secret"
                    :id="`${payment.provider}_client_secret`"
                    class="field"
                    placeholder="Enter Client Secret"
                  />
                </div>
              </div>
              <div class="space-y-1.5">
                <div>
                  <div class="flex items-center justify-between">
                    <small
                      class="text-danger error_message text-xs"
                      :id="`${payment.provider}_client_secret_message`"
                    ></small>
                    <button
                      v-if="payment.provider === 'Lemonsqueezy'"
                      type="button"
                      @click="generateSecret"
                      class="text-xs text-brand-text hover:text-brand-text mt-1.5 flex items-center gap-1 whitespace-nowrap"
                    >
                      <span class="inline-flex"><Icon name="casino" :size="14" /></span>
                      Generate Secret (Signing secret)
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div class="my-5 grid gap-x-6 gap-y-4 sm:grid-cols-2" v-if="payment.provider === 'Lemonsqueezy'">
            <div>
              <div class="space-y-1.5">
                <div>
                  <label class="font-medium whitespace-nowrap text-sm required">
                    Store ID
                  </label>
                </div>
                <div>
                  <input
                    v-model="payment.mode"
                    type="text"
                    name="mode"
                    :id="`${payment.provider}_mode`"
                    class="field"
                    placeholder="Enter Store ID"
                  />
                </div>
              </div>
              <div class="space-y-1.5">
                <div>
                  <small class="text-danger error_message text-xs" :id="`${payment.provider}_mode_message`"></small>
                </div>
              </div>
            </div>
            <div>
              <div class="space-y-1.5">
                <div>
                  <label class="font-medium whitespace-nowrap text-sm required">
                    Variant ID
                  </label>
                </div>
                <div>
                  <input
                    v-model="payment.variant_id"
                    type="text"
                    name="variant_id"
                    :id="`${payment.provider}_variant_id`"
                    class="field"
                    placeholder="Enter Variant ID"
                  />
                </div>
              </div>
              <div class="space-y-1.5">
                <div>
                  <small class="text-danger error_message text-xs" :id="`${payment.provider}_variant_id_message`"></small>
                </div>
              </div>
            </div>
          </div>
          <div class="mt-5" v-if="'Paypal Cashfree'.includes(payment.provider)">
            <div
              class="border border-line py-3.5 rounded-md flex justify-between items-start sm:items-center px-3"
            >
              <div class="flex items-center gap-2">
                <Switch
                  v-model="payment.isTestMode"
                  :class="[
                    payment.isTestMode
                      ? 'bg-brand'
                      : 'bg-field',
                    'relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-0',
                  ]"
                >
                  <span class="sr-only">Test mode</span>
                  <span
                    aria-hidden="true"
                    :class="[
                      payment.isTestMode ? 'translate-x-5' : 'translate-x-0',
                      'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
                    ]"
                  />
                </Switch>
                <h2 class="text-sm">Test Mode</h2>
              </div>
              <Badge
                class="py-1.5"
                variant="danger"
                badgeTitle="Sandbox"
                v-if="payment.isTestMode"
              />
              <Badge badgeTitle="Production" variant="success" v-else />
            </div>
          </div>
          <div class="mt-5 flex justify-end items-center">
            <Button @click="updatePayment"> Save Settings </Button>
          </div>
        </template>
      </div>
    </div>
  </div>

  <Confirmation
    :show="openConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="'Update Payment Integration'"
    :btnBgColor="'bg-warning'"
    :submitBtnTitle="`Yes, I'm Sure`"
    @confirm="saveData"
    @closeModal="closeModal"
  >
    <template #icon>
      <span class="inline-flex text-warning"><Icon name="rule_settings" :size="18" /></span>
    </template>
    <template #content>
      <span class="text-sm text-muted-fg">
        Are you sure you want to update the integrated payment details?
      </span>
      <div class="my-5 text-sm font-medium flex gap-3">
        <div>
          <span
            class="inline-flex bg-warning/10 text-warning rounded-full p-0.5 flex items-center"
          ><Icon name="check" :size="20" /></span>
        </div>
        <span>
          The changes will apply immediately and affect the new transactions.
        </span>
      </div>
    </template>
  </Confirmation>
</template>
<script>
import { Switch } from "@headlessui/vue";
export default {
  name: "PaymentConf",
  components: {
    Switch,
  },
  props: ["provider"],
  data() {
    return {
      payment: null,
      openConfirmation: false,
      showLoader: false,
    };
  },
  created() {
    this.payment = this.provider;
  },
  watch: {
    "provider.isTestMode": {
      handler(val) {
        this.payment.mode = val ? "sandbox" : "live";
      },
    },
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
      this.$toast.success('Signing secret generated and copied to clipboard!');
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
        .post(`/admin/payments`, this.payment)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.$emit("updateValue");
          this.closeModal();
        })
        .catch(({ response }) => {
          if (response !== undefined) {
            const { status, data } = response;
            if (status === 422) {
              $.each(data.errors, (key, value) => {
                key = key.replaceAll(".", "_");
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
        if (!this.payment.enabled && this.payment.id) {
          this.$axios
            .patch(`/admin/payments/${this.payment.id}`)
            .then(({ data }) => {
              this.$toast.success(data.message);
            })
            .catch(({ response: { data } }) => {
              this.$toast.error(data.message);
            })
            .finally(() => {
              this.$emit("updateValue");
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
