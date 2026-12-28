<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex justify-between items-center">
    <div class="text-foreground font-semibold tracking-tight text-2xl">{{ $t("Transactions") }}</div>
    <RefreshButton :loading="refreshing" @click="fetchTransactions(pagination.current_page)" />
  </div>

  <div class="h-full mt-5">
    <Table :head="thead" v-if="transactions.length > 0" :busy="refreshing">
      <tr
        class="hover:bg-muted/50"
        v-for="transaction in transactions"
        :key="transaction.id"
      >
        <td class="whitespace-nowrap py-3 pl-5 px-4">
          {{ transaction.payment_gateway }}
        </td>
        <td class="whitespace-nowrap py-3 px-4 truncate max-w-[250px]">
          <span v-tooltip="$label(transaction.service)" class="truncate">{{
            $label(transaction.service) }}</span>
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ formatCurrency(transaction.final_amount) }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ formatCurrency(transaction.discount_amount) }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ formatDate(transaction.created_at) }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          <TransactionStatus :status="transaction.status" />
        </td>
        <td class="whitespace-nowrap py-3 pl-2 pr-5 text-right">
          <button
            :disabled="isProcessing && activeTransactionKey === transaction.key"
            @click="executePayment(transaction)"
            v-if="
              transaction.status === 2 && transaction.payment_gateway !== 'Cashfree' &&
              isEnabledPaymentProvider(transaction.payment_gateway) 
            " class="btn btn-neutral">
            <Icon v-if="isProcessing && activeTransactionKey === transaction.key" name="spinner" class="animate-spin" />
            {{
              isProcessing && activeTransactionKey === transaction.key
                ? $t("Please wait...")
                : $t("Pay Now")
            }}
          </button>

          <span
            class=""
            v-if="
              (transaction.status == 2 &&
              (transaction.payment_gateway === 'Cashfree' || !isEnabledPaymentProvider(transaction.payment_gateway))) ||
              transaction.status == 0 ||
              transaction.status == 3
            "
            >-</span
          >
          <router-link
            :to="{
              name: 'viewTransaction',
              params: {
                key: transaction.key,
              },
            }"
            v-if="transaction.status == 1" class="btn btn-brand">{{ $t("Invoice") }}</router-link
          >
        </td>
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
    <template v-else>
      <TableSkeleton :head="thead" v-if="refreshing" />
      <Table :head="thead" v-else>
        <tr>
          <td colspan="7" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? $t("Please wait...") : $t("No Transactions Found") }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
</template>

<script>
import executePayment from "@/mixins/executePayment";

export default {
  mixins: [executePayment],
  data() {
    return {
      breadcrumb: {
        icon: "lab_profile",
        pages: [{ name: "Billing"},{ name: "Transactions"}],
      },
      transactions: [],
      pagination: null,
      isProcessing: false,
      refreshing: false,
      enabledPaymentProviders: [],
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      per_page: 10,
      thead: [
        { title: "Payment Gateway", classes: ["px-8 pl-5"] },
        { title: "Description" },
        { title: "Amount" },
        { title: "Discount" },
        { title: "Date & Time" },
        { title: "Status" },
        { title: "Actions", classes: "pl-2 pr-5 text-right" },
      ],
    };
  },
  created() {
    this.fetchTransactions();
    this.fetchPaymentGateway();
  },
  methods: {
    isEnabledPaymentProvider(provider) {
      return this.enabledPaymentProviders.includes(provider);
    },
    async fetchPaymentGateway() {
      await this.$axios
        .get("/enable-providers")
        .then(({ data }) => {
          this.enabledPaymentProviders = data.payment;
          this.razorpay_key = data.razorpay_client_id
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },

    async fetchTransactions(page = 1) {
      const id = this.$route.params.user;
      this.refreshing = true;
      let url = `/user/transactions?page=${page}&per_page=${this.per_page}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.transactions = data.transactions.data;
          this.pagination = {
            current_page: data.transactions.current_page,
            last_page: data.transactions.last_page,
            per_page: data.transactions.per_page,
            total: data.transactions.total,
            next_page_url: data.transactions.next_page_url,
            prev_page_url: data.transactions.prev_page_url,
          };
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
        });
    },

    handlePageChange(newPage) {
      this.fetchTransactions(newPage);
    },
    handlePerPageChange() {
      this.fetchTransactions(1);
    },
  },
};
</script>
