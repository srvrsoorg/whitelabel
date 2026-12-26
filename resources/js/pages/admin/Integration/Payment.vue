<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <div class="">
    <span class="text-foreground text-2xl font-semibold tracking-tight">{{ $t("Payment Integration") }}</span>
  </div>
  <div class="my-5 rounded-md border border-brand/30 bg-brand/10 px-4 py-3 text-sm text-brand-text">
    <b class="font-medium">{{ $t("Auto Recharge Note:") }}</b> {{ $t("Auto recharge only works with Stripe. Customers with a billing address in India can't use it, because of the RBI rules for recurring payments.") }}
  </div>
  <div class="my-5">
    <PaymentConf :provider="stripe" @updateValue="fetchData()"></PaymentConf>
  </div>
  <div class="my-5">
    <PaymentConf :provider="razorpay" @updateValue="fetchData()"></PaymentConf>
  </div>
  <div class="my-5">
    <PaymentConf :provider="paypal" @updateValue="fetchData()"></PaymentConf>
  </div>
  <div class="my-5">
    <PaymentConf :provider="cashfree" @updateValue="fetchData()"></PaymentConf>
  </div>
  <div class="my-5">
    <PaymentConf :provider="lemonsqueezy" @updateValue="fetchData()"></PaymentConf>
  </div>
</template>

<script>
import PaymentConf from "@/components/siteConfigration/PaymentConf.vue";
export default {
  components: {
    PaymentConf,
  },
  name: "Payment",
  data() {
    return {
      loading: true,
      breadcrumb: {
        // title: "Integrations",
        icon: "rule_settings",
        pages: [
          {
            name: "Integrations",
          },
          { name: "Payment" }],
      },
      razorpay: {
        provider: "Razorpay",
        enabled: false,
        client_id: "",
        client_secret: "",
        mode: "sandbox",
        isTestMode: true,
        processing: false,
      },
      paypal: {
        provider: "Paypal",
        enabled: false,
        client_id: "",
        client_secret: "",
        mode: "sandbox",
        isTestMode: true,
        processing: false,
      },
      stripe: {
        provider: "Stripe",
        enabled: false,
        client_id: "",
        client_secret: "",
        mode: "sandbox",
        processing: false,
      },
      cashfree: {
        provider: "Cashfree",
        enabled: false,
        client_id: "",
        client_secret: "",
        mode: "sandbox",
        isTestMode: true,
        processing: false,
      },
      lemonsqueezy: {
        provider: "Lemonsqueezy",
        enabled: false,
        client_id: "",
        client_secret: "",
        mode: "",
        variant_id: "",
        processing: false,
      },
    };
  },
  methods: {
    async fetchData() {
      await this.$axios
        .get(`/admin/payments`)
        .then(({ data }) => {
          if (data.paymentConfigs.length) {
            data.paymentConfigs.map((data) => {
              if (Object.keys(data).length) {
                if (data.provider == "Razorpay") {
                  this.razorpay = data;
                  this.razorpay.isTestMode =
                    data.mode == "sandbox" ? true : false;
                } else if (data.provider == "Paypal") {
                  this.paypal = data;
                  this.paypal.isTestMode =
                    data.mode == "sandbox" ? true : false;
                } else if (data.provider == "Cashfree") {
                  this.cashfree = data;
                  this.cashfree.isTestMode =
                    data.mode == "sandbox" ? true : false;
                } else if (data.provider == "Stripe") {
                  this.stripe = data;
                } else if (data.provider == "Lemonsqueezy") {
                  this.lemonsqueezy = data;
                }
              }
            });
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
  },

  async mounted() {
    await this.fetchData();
    this.loading = false;
  },
};
</script>
