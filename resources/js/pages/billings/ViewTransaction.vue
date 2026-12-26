<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="container-fluid mx-auto">
    <div class="flex justify-between items-center mb-5">
      <Skeleton v-if="loading" class="h-7 w-40" />
      <div v-else class="text-foreground font-semibold tracking-tight text-2xl">{{ title }}</div>
      <Button
        :disabled="!transaction"
        @click="print()">
        <span class="inline-flex"><Icon name="print" :size="18" /></span>
        {{ $t("Print") }}
      </Button>
    </div>

    <div v-if="loading" role="status" :aria-label="$t('Loading payment')" class="panel px-4 py-8 sm:px-6 lg:px-8">
      <div class="flex justify-between gap-4"><Skeleton class="h-8 w-40" /><Skeleton class="h-7 w-32" /></div>
      <div class="mt-6 space-y-2"><Skeleton class="h-5 w-36" /><Skeleton class="w-64" /></div>
      <div class="my-6 flex flex-wrap justify-between gap-8 rounded-md bg-muted p-4 xl:p-6">
        <div v-for="n in 2" :key="n" class="space-y-3">
          <Skeleton class="h-5 w-32" />
          <Skeleton v-for="row in 3" :key="row" class="w-60" />
        </div>
      </div>
      <div class="flex flex-wrap justify-between gap-8 border-t border-line pt-6">
        <div class="space-y-3"><Skeleton class="h-5 w-28" /><Skeleton class="w-56" /></div>
        <div class="w-full space-y-4 sm:w-72">
          <div v-for="n in 4" :key="n" class="flex justify-between"><Skeleton class="w-24" /><Skeleton class="w-20" /></div>
        </div>
      </div>
    </div>
    <div
      class="panel px-4 py-8 sm:px-6 lg:px-8"
      id="printableArea"
      v-else-if="transaction"
    >
      <div
        class="xs:flex justify-between items-center gap-2 font-semibold tracking-tight text-lg"
      >
        <BrandLogo />
        <p class="text-xl font-semibold mt-4 xs:mt-0 uppercase">{{ title }}</p>
      </div>
      <div class="justify-between mt-5 gap-5 sm:flex">
        <div class="">
          <div class="font-medium text-lg py-0.5">
            {{
              transaction.company_address && transaction.company_address.name
                ? transaction.company_address.name
                : ""
            }}
          </div>
          <div class="text-muted-fg text-sm max-w-[400px]">
            {{
              transaction.company_address && transaction.company_address.address
                ? transaction.company_address.address
                : ""
            }}
          </div>
        </div>
        <div>
          <div
            class="my-2.5"
            v-for="(taxNumber, index) in transaction.company_tax_numbers"
            :key="index"
          >
            <div class="xs:flex justify-between gap-5">
              <span class="text-sm font-medium block xl:min-w-32">
                {{ taxNumber.name ? taxNumber.name : "" }}
              </span>
              <span class="text-muted-fg text-sm">
                {{ taxNumber.value ? taxNumber.value : "" }}
              </span>
            </div>
          </div>
        </div>
      </div>

      <div
        class="rounded-md bg-muted print:bg-muted print:border-t print:border-line my-5 p-4 xl:p-6"
      >
        <div class="md:flex justify-between gap-5 gap-x-10">
          <div class="">
            <p class="text-lg font-medium text-foreground">
              {{ isInvoice ? $t("Invoice Details") : $t("Details") }}
            </p>
            <div class="mt-2">
              <div class="text-foreground font-medium gap-5 sm:flex py-1">
                <p
                  class="text-muted-fg text-sm text-nowrap sm:grid-cols-1 min-w-36"
                >
                  {{ $t("Transaction ID") }}
                </p>
                <span
                  class="text-sm xl:max-w-[300px] sm:max-w-[200px] w-full break-all sm:truncate sm:line-clamp-none line-clamp-1"
                  v-tooltip="transaction.transaction_id"
                  >{{
                    transaction.transaction_id
                      ? transaction.transaction_id
                      : "-"
                  }}</span
                >
              </div>
              <div class="font-medium sm:flex gap-5 items-center py-1">
                <p class="text-muted-fg text-sm whitespace-nowrap min-w-36">
                  {{ isInvoice ? $t("Invoice Number") : $t("Payment Number") }}
                </p>

                <span class="text-sm">
                  {{ transaction.id ? transaction.id : "" }}</span
                >
              </div>
              <div class="font-medium sm:flex gap-5 items-center py-1">
                <p class="text-muted-fg text-sm whitespace-nowrap min-w-36">
                  {{ isInvoice ? $t("Invoice Date") : $t("Date") }}
                </p>
                <span class="text-sm">
                  {{ date }}</span
                >
              </div>
            </div>
          </div>
          <div class="mt-5 md:mt-0">
            <p
              class="text-lg font-medium justify-end flex"
              v-if="transaction && transaction.address"
            >
              {{ $t("Billed to") }}
            </p>
            <div class="xs:text-end mt-2" v-if="transaction">
              <div class="text-foreground font-medium justify-end flex text-sm py-0.5">
                {{ transaction.address?.name || "" }}
              </div>

              <div class="text-sm text-muted-fg md:max-w-[400px] justify-end flex py-0.5">
                {{ transaction.address?.address || "" }}
              </div>
              <div>
                <div
                  class="my-2.5 justify-between text-[16px] gap-5 xs:flex items-center"
                  v-for="(taxNumber, index) in transaction.tax_numbers"
                  :key="index"
                >
                  <span class="text-foreground text-sm block font-medium">
                    {{ taxNumber.name || "-" }}
                  </span>
                  <span
                    class="mt-1 text-muted-fg justify-self-end text-sm font-medium"
                  >
                    {{ taxNumber.value || "-" }}
                  </span>
                </div>
              </div>

              <!-- Display Status Badge -->
              <div
                :class="
                  transaction.billingDetail
                    ? 'mt-10'
                    : 'flex justify-between md:gap-10 gap-5 mt-2'
                "
              >
                <span class="text-foreground font-medium text-sm">
                  {{ $t("Status") }}
                </span>

                <Badge
                  :badgeTitle="status.title"
                  :variant="status.variant"
                  :rounded="true"
                />
              </div>
            </div>
          </div>
        </div>
      </div>

      <hr class="mt-10" />

      <div class="grid xl:grid-cols-9 sm:grid-cols-12 grid-cols-1 gap-5 sm:gap-x-10 mt-5">
        <div class="xl:col-span-6 md:col-span-7 sm:col-span-6">
          <span class="text-foreground font-medium text-lg">{{ $t("Description") }}</span>
          <div class="my-2">
            <span class="text-muted-fg text-sm break-words">{{
              $label(transaction.service) }}</span>
          </div>
        </div>
        <div class="xl:col-span-3 md:col-span-5 sm:col-span-6">
          <div class="text-foreground font-medium flex flex-wrap justify-end gap-4">
            <div class="">
              <span class="text-foreground font-medium text-[18px]"
                >{{ $t("Amount") }}</span
              >
              <div class="">
                <span class="text-foreground text-[16px] py-2 flex justify-end">
                  {{ formatSubTotal(transaction) }}
                </span>
              </div>
            </div>
          </div>
          <div class="border-dashed border-y-2 sm:pl-5 pb-3 w-full">
            <div class="pt-3 flex gap-5 justify-between text-sm">
              <p class="text-muted-fg truncate font-medium">{{ $t("Sub Total") }}</p>
              <div class="text-foreground font-medium text-end">
                {{ formatSubTotal(transaction) }}
              </div>
            </div>
            <div
              v-if="Number(transaction.discount_amount) > 0"
              class="pt-3 flex justify-between gap-5 text-sm"
            >
              <div class="text-muted-fg truncate font-medium">{{ $t("Discount") }}</div>
              <div class="text-foreground font-medium text-end">
                {{ formatCurrency(-transaction.discount_amount) }}
              </div>
            </div>
            <template
              v-if="
                transaction.tax_details && transaction.tax_details.length > 0
              "
            >
              <div
                class="pt-3 flex gap-10 text-sm"
                v-for="(tax, index) in transaction.tax_details"
                :key="index"
              >
                <div
                  class="w-1/2 text-muted-fg truncate font-medium"
                  v-tooltip="`${tax.label} (${tax.tax}%)`"
                >
                  {{ tax.label }} ({{ tax.tax }}%)
                </div>
                <div class="w-1/2 text-foreground font-medium text-end">
                  {{ formatCurrency(tax.tax_amount) }}
                </div>
              </div>
            </template>
          </div>
          <div class="pt-3 font-medium flex justify-between gap-5 w-full">
            <div
              @click="fetchBilling"
              class="text-foreground sm:pl-5 text-[16px]"
            >
              {{ $t("Total Amount") }}
            </div>
            <div
              :class="[
                'text-[16px] font-semibold text-end',
                'text-brand-text',
              ]"
            >
              {{ formatCurrency(transaction.final_amount) }}
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
<script>
export default {
  name: "viewTransaction",
  data() {
    return {
      breadcrumb: {
        title: "Billing",
        icon: "lab_profile",
        pages: [{ name: "Transactions",  path: { name: "transactions" } }, { name: "Details" }],
      },
      transaction: null,
      loading: true,
      thead: [
        "#",
        "Description",
        { title: "Net Amount", classes: ["text-right"] },
      ],
    };
  },
  computed: {
    // A refunded payment was paid, so it has an invoice too.
    isInvoice() {
      return [1, 3].includes(Number(this.transaction?.status));
    },
    title() {
      if (!this.transaction) return "";
      return this.isInvoice ? this.$t("Tax Invoice") : this.$t("Payment Details");
    },
    status() {
      return (
        {
          0: { title: "Failed", variant: "danger" },
          1: { title: "Paid", variant: "success" },
          2: { title: "Pending", variant: "warning" },
          3: { title: "Refunded", variant: "primary" },
        }[this.transaction.status] ?? { title: "-", variant: "dark" }
      );
    },
    date() {
      return this.formatDate(this.isInvoice ? this.transaction.paid_at : this.transaction.created_at);
    },
  },
  created() {
    this.fetchTransaction();
  },
  methods: {
    fetchTransaction() {
      this.$axios
        .get(`/user/transactions/${this.$route.params.key}`)
        .then(({ data }) => {
          this.transaction = data.transaction;
        })
        .catch((error) => {
          if (error.response) {
            this.$toast.error(error.response.data.message);
          }
        })
        .finally(() => {
          this.loading = false;
        });
    },
    print() {
      const printableArea = document.getElementById('printableArea');
      printableArea.classList.add('print-mode');
      setTimeout(() => {
        window.print();
        printableArea.classList.remove('print-mode');
      }, 100);
    },
  },
};
</script>

<style>
@media print {
    @page {
        margin: 0.1px 0.1px;
    }
    body {
        margin: 0;
        padding: 0;
    }

    #printableArea {
        width: 100%;
        margin: 0 auto;
        background: white;
    }
}
.print-mode {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: white;
    z-index: 9999;
    padding: 20px;
}
</style>
