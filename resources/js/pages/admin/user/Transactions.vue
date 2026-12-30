<template>
  <div class="flex flex-wrap gap-3 justify-between items-center pt-5">
    <h1
      class="flex gap-3 justify-between text-foreground items-center text-2xl font-semibold tracking-tight"
    >
      {{ $t("Transactions") }}
    </h1>

    <div class="flex items-center gap-2">
      <RefreshButton :loading="refreshing" @click="fetchTransaction(pagination.current_page)" />
      <Button @click="openModal('create')"><Icon name="plus" /> {{ $t("Create") }}</Button>
    </div>
  </div>

  <div class="h-full mt-5">
    <Table :head="thead" v-if="userTransaction.length > 0" :busy="refreshing">
      <tr
        class="hover:bg-muted/50"
        v-for="user_transaction in userTransaction"
        :key="user_transaction.id"
      >
        <td class="whitespace-nowrap py-3 px-4 pl-5">
          <p>#{{ user_transaction.id }}</p>
        </td>
        <td class="whitespace-nowrap py-3 truncate px-4 max-w-[200px]">
          <span v-tooltip="user_transaction.transaction_id" class="truncate block">
            {{
              user_transaction.transaction_id
                ? user_transaction.transaction_id
                : "-"
            }}
          </span>
        </td>
        <td class="whitespace-nowrap py-3 px-4 truncate max-w-[220px]">
          <span v-tooltip="$label(user_transaction.service)" class="truncate block">
            {{ user_transaction.service ? $label(user_transaction.service) : "-" }}
          </span>
        </td>
        <td class="p-4">
          <p>
            {{
              user_transaction.final_amount
                ? formatCurrency(user_transaction.final_amount)
                : "-"
            }}
          </p>
        </td>
        <td class="p-4">
          <p>
            {{
              user_transaction.payment_gateway
                ? user_transaction.payment_gateway
                : "-"
            }}
          </p>
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          <p>
            {{ formatDate(user_transaction.created_at) }}
          </p>
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          <TransactionStatus :status="user_transaction.status" />
        </td>

        <td class="whitespace-nowrap py-3 pl-2 pr-5">
          <div class="flex items-center justify-end gap-2">
            <button
              type="button"
              v-tooltip="$t('Update')"
              @click="openModal('edit', user_transaction)"
              class="btn-row w-8"
            ><Icon name="edit_square" /></button>

            <button
              type="button"
              v-tooltip="$t('Delete')"
              @click="deleteModel(user_transaction.id)"
              class="btn-row btn-row-danger w-8"
            ><Icon name="delete" /></button>
          </div>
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
          <td colspan="8" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? $t("Please wait...") : $t("No Transactions Found") }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
  <Modal
    :show="isOpenModal"
    :modelIcon="'universal_currency'"
    :modalTitle="modalTitle"
    :titleClass="'text-lg font-font-semibold border-b'"
    :customClass="['md:max-w-2xl']"
    @closeModal="closeModal"
  >
    <form>
      <p v-if="!isEditing" class="mb-4 text-sm text-muted-fg">
        {{ $t("This only saves the payment. To give credits, change \"Credits\" in the user's profile.") }}
      </p>
      <div class="grid xl:grid-cols-2 md:grid-cols-2 grid-cols-1 gap-2.5 md:gap-4">
        <div class="">
          <label
            v-if="isEditing"
            for="transaction_id"
            class="text-sm required font-medium"
            >{{ $t("Transaction ID") }}</label
          >
          <label v-else for="transaction_id" class="text-sm font-medium"
            >{{ $t("Transaction ID") }}</label
          >
          <input
            v-model="payload.transaction_id"
            type="text"
            name="transaction_id"
            id="transaction_id"
            class="field mt-2"
            placeholder="02227184267462369"
          />
          <small
            id="transaction_id_message"
            class="error_message text-danger text-xs"
          ></small>
        </div>
        <div class="col-span-1">
          <label
            for="service"
            class="text-sm required font-medium"
            >{{ $t("Description") }}</label
          >
          <input
            v-model="payload.service"
            type="text"
            name="service"
            id="service"
            class="field flex-1 mt-2"
            :placeholder="$t('Add wallet credits')"
          />
          <small
            class="text-danger error_message text-xs"
            id="service_message"
          ></small>
        </div>
      </div>
      <div class="sm:flex grid grid-cols-1 gap-4 mt-3">
        <div class="sm:flex gap-4">
          <div class="sm:w-1/2">
            <label
              for="amount"
              v-if="!isEditing"
              class="text-sm required font-medium"
              >{{ $t("Amount") }}</label
            >
            <label for="amount" v-if="isEditing" class="text-sm font-medium"
              >{{ $t("Amount") }}</label
            >
            <div class="flex">
              <div
                class="pointer-events-none flex items-center mt-2 pl-3 pr-2 py-2 bg-muted text-muted-fg border border-line rounded-l-lg"
              >
                <span class="text-sm pr-0.5">{{ siteSettings.currency_symbol }}</span>
              </div>
              <input
                v-model="payload.amount"
                onwheel="this.blur()"
                type="number"
                id="amount"
                name="amount"
                class="field border-l-0 mt-2 rounded-r-lg pr-2"
                placeholder="199"
              />
            </div>
            <small
              id="amount_message"
              class="error_message text-danger text-xs"
            ></small>
          </div>
          <div class="sm:w-1/2 sm:mt-0 mt-3">
            <label for="coupon_code" class="text-sm font-medium"
              >{{ $t("Coupon Code") }}</label
            >
            <select
              v-model="payload.coupon_code"
              id="promo_code"
              name="promo_code"
              class="field flex-1 capitalize mt-2"
            >
              <option value="">{{ $t("Select a Coupon") }}</option>
              <option v-for="code in promocodes" :key="code.id">
                {{ code.code }}
              </option>
            </select>
            <small
              class="text-danger error_message text-xs"
              id="promo_code_message"
            ></small>
          </div>
        </div>
        <Button
          @click="getTotal"
          :disabled="gettingTotal" class="sm:mt-8">{{ gettingTotal ? $t("Please wait...") : $t("Calculate Total") }}</Button
        >
      </div>
      <div class="border rounded-md px-3 py-2 mt-4" v-if="totalIsCurrent">
        <span class="text-sm font-medium">{{ $t("Final Cost Overview") }}</span>
        <span class="text-[11px] mt-0.5 text-muted-fg block">
          {{ $t("The total, including taxes.") }}
        </span>
        <hr class="my-2" />
        <div v-if="hasParts(payload)" class="flex justify-between gap-5">
          <span class="text-sm text-muted-fg font-medium">{{ $t("Sub Total") }}</span>
          <span class="text-sm font-medium">{{
            formatSubTotal(payload)
          }}</span>
        </div>
        <div
          v-if="Number(payload.discount_amount) > 0"
          class="flex justify-between gap-5 mt-1"
        >
          <span class="text-sm text-muted-fg font-medium">{{ $t("Discount") }}</span>
          <span class="text-sm font-medium">{{
            formatCurrency(-payload.discount_amount)
          }}</span>
        </div>
        <template v-if="payload.tax_details && payload.tax_details.length > 0">
          <div
            class="flex justify-between gap-5 mt-1"
            v-for="tax in payload.tax_details"
            :key="tax"
          >
            <span class="text-sm text-muted-fg font-medium"
              >{{ tax.label }} ({{ tax.tax }}%)</span
            >
            <span class="text-sm font-medium">{{
              formatCurrency(tax.tax_amount)
            }}</span>
          </div>
        </template>
        <hr v-if="hasParts(payload)" class="my-2" />
        <div class="flex justify-between gap-5">
          <span class="text-sm text-muted-fg font-medium">{{ $t("Total") }}</span>
          <span
            class="text-brand-text font-medium"
            >{{ formatCurrency(payload.final_amount) }}</span
          >
        </div>
      </div>
      <p v-else-if="showCostOverview" class="mt-5 rounded-md border border-warning/25 bg-warning/5 px-3 py-2 text-sm">{{ $t("Please calculate the total again.") }}</p>
      <p class="font-medium mt-4">{{ $t("Payment Information") }}</p>
      <div
        class="grid xl:grid-cols-3 md:grid-cols-3 grid-cols-1 gap-x-2.5 md:gap-x-4 gap-y-2.5 mt-2"
      >
        <div class="">
          <label
            for="payment_gateway"
            class="text-sm required font-medium"
            >{{ $t("Gateway") }}</label
          >
          <select
            v-model="payload.payment_gateway"
            id="payment_gateway"
            name="payment_gateway"
            class="field capitalize mt-2"
          >
            <option value="">{{ $t("Select Payment") }}</option>
            <option value="Paypal">PayPal</option>
            <option value="Razorpay">{{ $t("Razorpay") }}</option>
            <option value="Stripe">{{ $t("Stripe") }}</option>
            <option value="Cashfree">{{ $t("Cashfree") }}</option>
            <option value="Lemonsqueezy">Lemon Squeezy</option>
          </select>
          <small
            class="text-danger error_message text-xs"
            id="payment_gateway_message"
          ></small>
        </div>

        <div class="">
          <label for="paid_at" class="text-sm font-medium">{{ $t("Pay At") }}</label>
          <input
            type="date"
            name="paid_at"
            v-model="payload.paid_at_human"
            id="paid_at"
            class="field mt-2"
          />
          <small
            class="text-danger error_message text-xs"
            id="paid_at_human_message"
          ></small>
        </div>

        <div class="">
          <label
            for="status"
            class="text-sm required font-medium"
            >{{ $t("Status") }}</label
          >
          <select
            v-model="payload.status"
            @change="setRefundData()"
            id="status"
            name="status"
            class="field capitalize mt-2"
          >
            <option value="">{{ $t("Select Status") }}</option>
            <option value="0">{{ $t("Failed") }}</option>
            <option value="1">{{ $t("Success") }}</option>
            <option value="2">{{ $t("Pending") }}</option>
            <option value="3" v-if="isEditing">{{ $t("Refunded") }}</option>
          </select>
          <small
            class="text-danger error_message text-xs"
            id="status_message"
          ></small>
        </div>

      </div>
      <div class="md:mt-4 mt-2">
        <label for="payment_link" class="text-sm font-medium"
          >{{ $t("Payment Link") }}</label
        >
        <input
          v-model="payload.payment_link"
          type="text"
          name="payment_link"
          id="payment_link"
          class="field mt-2"
          :placeholder="$t('Enter Payment Link...')"
        />
        <small
          class="text-danger error_message text-xs"
          id="payment_link_message"
        ></small>
      </div>
      <template v-if="payload.status == 3">
        <hr class="my-3" />
        <p class="font-medium mt-4">{{ $t("Refund Details") }}</p>
        <div
          class="grid xl:grid-cols-3 md:grid-cols-3 grid-cols-1 gap-x-2.5 md:gap-x-4 gap-y-2.5 mt-2"
        >
          <div class="">
            <label
              for="refund_id"
              class="text-sm required font-medium"
              >{{ $t("Refund ID") }}</label
            >
            <input
              v-model="payload.refund_id"
              type="text"
              name="refund_id"
              id="refund_id"
              class="field mt-2"
              :placeholder="$t('Enter refund ID')"
            />
            <small
              class="text-danger error_message text-xs"
              id="refund_id_message"
            ></small>
          </div>

          <div class="">
            <label
              for="refunded_at"
              class="text-sm required font-medium"
              >{{ $t("Refunded On") }}</label
            >
            <input
              type="date"
              name="refunded_at_human"
              v-model="payload.refunded_at_human"
              id="refunded_at_human"
              class="field mt-2"
              :placeholder="$t('Enter Refunded At')"
            />
            <small
              id="refunded_at_human_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>

          <div class="">
            <label
              for="service"
              class="text-sm required font-medium"
              >{{ $t("Refund Reason") }}</label
            >
            <input
              v-model="payload.refund_reason"
              type="text"
              name="refund_reason"
              id="refund_reason"
              class="field mt-2"
              :placeholder="$t('Enter Refund Reason')"
            />
            <small
              id="refund_reason_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </template>
      <div class="panel-foot">
        <button @click="closeModal" type="button" class="btn btn-neutral">
        {{ $t("Cancel") }}
      </button>
        <Button
          type="submit"
          :disabled="processing || !totalIsCurrent"
          @click="updateTransaction">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : buttonType }}
        </Button>
      </div>
    </form>
  </Modal>

  <Confirmation
    :show="openConfirmation"
    :showLoader="showLoader"
    @closeModal="closeModal"
    :confirmationTitle="$t('Delete Transaction History')"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="deleteHistory"
  >
    <template #icon>
      <Icon name="warning" class="text-danger" />
    </template>
    <template #content>
      <p class="text-sm text-muted-fg">
        {{ $t("Are you sure you want to delete this Transaction history?") }}
      </p>
    </template>
  </Confirmation>
</template>

<script>
export default {
  data() {
    return {
      breadcrumb: {
        icon: "groups",
        pages: [{ name: "Transactions" }],
      },
      openConfirmation: false,
      showLoader: false,
      processing: false,
      refreshing: false,
      isOpenModal: false,
      userTransaction: [],
      modelTitle: "",
      thead: [
        {
          title: "ID",
          classes: "pl-5",
        },
        {
          title: "Transaction ID",
          classes: "whitespace-nowrap",
        },
        "Description",
        {
          title: "Amount",
          classes: "",
        },
        {
          title: "Gateway",
          classes: " whitespace-nowrap",
        },
        {
          title: "Date & Time",
          classes: " whitespace-nowrap",
        },
        {
          title: "Status",
          classes: "",
        },
        {
          title: "Actions",
          classes: "pl-2 pr-5 text-right",
        },
      ],
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      per_page: 10,
      transaction_id: "",
      payload: {
        id: null,
        service: "",
        base_amount: 0,
        coupon_code: "",
        promo_code_id: "",
        refund_id: "",
        discount_amount: 0,
        final_amount: 0,
        payment_gateway: "",
        refund_reason: "",
        refunded_at_human: "",
        tax_amount: 0,
        status: "1",
        payment_link: "",
        paid_at_human: "",
        tax_details: [],
      },
      isEditing: false,
      promocodes: [],
      gettingTotal: false,
      showCostOverview: false,
      calculatedFor: null,
      modalTitle:'',
      buttonType:'',
    };
  },

  computed: {
    // The shown total belongs to this amount and coupon.
    totalIsCurrent() {
      return this.showCostOverview && this.calculatedFor === this.totalInput();
    },
  },
  methods: {
    totalInput() {
      return JSON.stringify([Number(this.payload.amount), this.payload.coupon_code]);
    },
    openModal(action, transaction) {
      this.isOpenModal = true;
      if (action === "create") {
        this.isEditing = false;
        this.modalTitle = this.$t("Create Transaction");
        this.buttonType = this.$t("Create")
        this.payload = {
          id: null,
          service: "",
          amount: 0,
          base_amount: 0,
          coupon_code: "",
          refund_id: "",
          discount_amount: 0,
          final_amount: 0,
          payment_gateway: "",
          refund_reason: "",
          refunded_at_human: "",
          tax_amount: 0,
          status: 1,
          payment_link: "",
          paid_at_human: "",
          tax_details: [],
        };
      } else if (action === "edit") {
        this.modalTitle = this.$t("Update Transaction");
        this.buttonType = this.$t("Update")
        this.isEditing = true;
        this.transaction_id = transaction.id;
        this.payload = {
          transaction_id: transaction.transaction_id,
          service: transaction.service,
          amount: Number(transaction.base_amount) + Number(transaction.discount_amount),
          base_amount: transaction.base_amount,
          coupon_code: "",
          refund_id: transaction.refund_id,
          discount_amount: transaction.discount_amount,
          final_amount: transaction.final_amount,
          payment_gateway: transaction.payment_gateway,
          refund_reason: transaction.refund_reason,
          refunded_at_human: transaction.refunded_at_human,
          tax_amount: transaction.tax_amount,
          status: transaction.status,
          payment_link: transaction.payment_link,
          paid_at_human: transaction.paid_at_human,
          tax_details: transaction.tax_details,
        };
        this.calculatedFor = this.totalInput();
        this.showCostOverview = true;
      }
    },
    closeModal() {
      this.isOpenModal = false;
      this.openConfirmation = false;
      this.showLoader = false;
      this.showCostOverview = false;
      this.isEditing = false;
    },
    setRefundData() {
      if (this.payload.status !== 3) {
        this.payload.refund_id = null;
        this.payload.refunded_at = null;
        this.payload.refund_reason = null;
      }
    },
    async fetchPromocodes() {
      await this.$axios
        .get("/admin/promo-codes/available")
        .then(({ data }) => {
          this.promocodes = data.promoCodes;
        })
        .catch((error) => {
          this.$toast.error(error.response.data.message);
        });
    },
    async getTotal() {
      const calculatedFor = this.totalInput();
      this.gettingTotal = true;
      this.hideError();
      await this.$axios
        .patch(
          `/admin/users/${this.$route.params.user}/transactions/tax-details`,
          {
            amount: this.payload.amount,
            promo_code: this.payload.coupon_code,
          }
        )
        .then(({ data }) => {
          this.payload.base_amount = data.checkout.base_amount;
          this.payload.discount_amount = data.checkout.discount_amount;
          this.payload.tax_amount = data.checkout.tax_amount;
          this.payload.final_amount = data.checkout.final_amount;
          this.payload.tax_details = data.checkout.tax_detail;
          this.payload.promo_code_id = data.promo_code
            ? data.promo_code.id
            : null;
          this.calculatedFor = calculatedFor;
          this.showCostOverview = true;
        })
        .catch((error) => {
          if (error.response && error.response.status === 422) {
            this.displayError(error.response.data);
          } else {
            this.closeModal();
            this.$toast.error(error.response.data.message);
          }
        })
        .finally(() => {
          this.gettingTotal = false;
        });
    },
    async fetchTransaction(page = 1) {
      const id = this.$route.params.user;
      this.refreshing = true;
      let url = `/admin/users/${id}/transactions?page=${page}&per_page=${this.per_page}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.userTransaction = data.transactions.data;
          this.pagination = {
            current_page: data.transactions.current_page,
            last_page: data.transactions.last_page,
            per_page: data.transactions.per_page,
            total: data.transactions.total,
            next_page_url: data.transactions.next_page_url,
            prev_page_url: data.transactions.prev_page_url,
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
      this.fetchTransaction(newPage);
    },
    handlePerPageChange() {
      this.fetchTransaction(1);
    },
    deleteModel(transaction_id) {
      this.user_transaction_id = transaction_id;
      this.openConfirmation = true;
    },

    deleteHistory() {
      const id = this.$route.params.user;
      this.showLoader = true;
      this.$axios
        .delete(`admin/users/${id}/transactions/${this.user_transaction_id}`)
        .then((response) => {
          this.$toast.success(response.data.message);
          this.fetchTransaction();
          this.closeModal();
        })
        .catch((error) => {
          this.$toast.error(error.response.data.message);
          this.closeModal();
        });
    },

    updateTransaction() {
      const id = this.$route.params.user;
      this.processing = true;
      this.hideError();
      let request;
      if (this.payload.id === null) {
        request = this.$axios.post(
          `/admin/users/${id}/transactions`,
          this.payload
        );
      } else {
        request = this.$axios.patch(
          `/admin/users/${id}/transactions/${this.transaction_id}`,
          this.payload
        );
      }
      request
        .then((response) => {
          this.$toast.success(response.data.message);
          this.closeModal();
          this.fetchTransaction();
        })
        .catch((error) => {
          if (error.response && error.response.status === 422) {
            this.displayError(error.response.data);
          } else {
            this.closeModal();
            this.$toast.error(error.response.data.message);
          }
        })
        .finally(() => {
          this.processing = false;
        });
    },
  },

  mounted() {
    this.fetchTransaction();
    this.fetchPromocodes();
    this.$emit("pass-breadcrumb", this.breadcrumb);
  },
};
</script>
