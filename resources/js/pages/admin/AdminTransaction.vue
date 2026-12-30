<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Transactions") }}</h1>
    <div class="flex w-full items-center gap-2 sm:w-auto">
      <select class="field sm:!w-48" @change="fetchAdminTransaction(current_page)" v-model="filter.status">
        <option value="0">{{ $t("Failed") }}</option>
        <option value="1">{{ $t("Success") }}</option>
        <option value="2">{{ $t("Pending") }}</option>
        <option value="3">{{ $t("Refunded") }}</option>
      </select>
      <RefreshButton :loading="refreshing" @click="fetchAdminTransaction(pagination.current_page)" />
    </div>
  </div>

  <div class="h-full mt-5">
    <Table :head="thead" v-if="AdminTransaction.length > 0" :busy="refreshing">
      <tr
        class="hover:bg-muted/50"
        v-for="admin_transaction in AdminTransaction"
        :key="admin_transaction"
      >
        <td class="whitespace-nowrap py-3 px-4 pl-5">
          <p>#{{ admin_transaction.id }}</p>
        </td>
        <td class="whitespace-nowrap xl:max-w-[300px] truncate py-3 px-4">
          <div
            v-if="admin_transaction.user"
            class="flex items-center gap-3 w-full"
          >
            <div class="truncate">
              <router-link
                :to="{
                  name: 'userProfile',
                  params: {
                    user: admin_transaction.user.id,
                  },
                }"
              >
                <div class="whitespace-nowrap truncate text-sm font-medium max-w-[200px]">
                  <span v-tooltip="admin_transaction.user.name">
                    {{
                      admin_transaction.user.name
                        ? admin_transaction.user.name
                        : "-"
                    }}
                  </span>
                </div>
              </router-link>

              <div class="whitespace-nowrap text-muted-fg truncate items-center max-w-[150px] min-[1400px]:max-w-[240px]">
                <div class="flex items-center">
                  <span
                    v-tooltip="admin_transaction.user.email"
                    class="truncate"
                  >
                    {{
                      admin_transaction.user.email
                        ? admin_transaction.user.email
                        : "-"
                    }}
                  </span>
                  <span
                    @click="copyToClipboard(admin_transaction.user.email)"
                    class="inline-flex px-1 text-muted-fg hover:text-foreground cursor-pointer py-1"
                  ><Icon name="content_copy" :size="13" /></span>
                </div>
              </div>
            </div>
          </div>
          <span v-else>-</span>
        </td>
        <td class="whitespace-nowrap py-3 px-4 truncate max-w-[220px]">
          <p class="truncate max-w-[220px]" v-tooltip="$label(admin_transaction.service)">
            {{ admin_transaction.service ? $label(admin_transaction.service) : "-" }}
          </p>
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          <p>
            {{
              admin_transaction.final_amount
                ? formatCurrency(admin_transaction.final_amount)
                : "-"
            }}
          </p>
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          <p>
            {{ admin_transaction.payment_gateway }}
          </p>
        </td>

        <td class="whitespace-nowrap py-3 px-4 text-left">
          <TransactionStatus :status="admin_transaction.status" />
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{ formatDate(admin_transaction.created_at) }}
        </td>
        <td class="whitespace-nowrap py-3 pl-2 pr-5">
          <div class="flex items-center justify-end gap-2">
          <button
            v-if="admin_transaction.user"
            v-tooltip="$t('Update')"
            @click="openModalWithTransactionData(admin_transaction)" class="btn-row w-8"><Icon name="edit_square" /></button>
          <span v-else class="w-8 text-center">-</span>
          <button
            v-tooltip="$t('View')"
            @click="openViewTransactionDetail(admin_transaction)" class="btn-row w-8"><Icon name="visibility" /></button>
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
    :show="openModal"
    @closeModal="closeModal"
    :modalTitle="$t('Update Transaction')"
    :modelIcon="'universal_currency'"
    :titleClass="'text-lg font-font-semibold border-b'"
    :customClass="['md:max-w-2xl']"
  >
    <form>
      <div class="grid md:grid-cols-2 grid-cols-1 gap-2.5 md:gap-4">
        <div class="">
          <label for="transaction_id" class="text-sm required font-medium"
            >{{ $t("Transaction ID") }}</label
          >
          <input
            v-model="transaction.transaction_id"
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
            v-model="transaction.service"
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
      <div class="md:flex gap-x-4 mt-3">
        <div class="md:flex gap-x-4">
          <div class="md:w-1/2 w-full">
            <label
              for="amount"
              class="text-sm font-medium"
              >{{ $t("Amount") }}</label
            >
            <div class="flex">
              <div
                class="pointer-events-none flex items-center mt-2 pl-3 pr-2 py-2 bg-muted text-muted-fg border border-line rounded-l-lg"
              >
                <span class="text-sm pr-0.5">{{ siteSettings.currency_symbol }}</span>
              </div>
              <input
                v-model="transaction.amount"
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
          <div class="md:w-1/2 w-full mt-3 md:mt-0">
            <label
              for="coupon_code"
              class="text-sm font-medium"
              >{{ $t("Coupon Code") }}</label
            >
            <select
              v-model="transaction.coupon_code"
              id="promo_code"
              name="promo_code"
              class="field flex-1 capitalize mt-2"
            >
              <option value="">{{ $t("Select a Coupon") }}</option>
              <option v-for="code in promocodes" :key="code.id">{{ code.code }}</option>
            </select>
            <small
              class="text-danger error_message text-xs"
              id="promo_code_message"
            ></small>
          </div>
        </div>
        <Button @click="getTotal" :disabled="gettingTotal" class="md:mt-8 mt-4">{{gettingTotal ? $t("Please wait...") : $t("Calculate Total")}}</Button>
      </div>
      <div class="border rounded-md px-3 py-2 mt-5" v-if="totalIsCurrent">
        <span class="text-sm font-medium">{{ $t("Final Cost Overview") }}</span>
        <span class="text-[11px] mt-0.5 text-muted-fg block">
          {{ $t("The total, including taxes.") }}
        </span>
        <hr class="my-2"/>
        <div v-if="hasParts(transaction)" class="flex justify-between gap-5">
          <span class="text-sm text-muted-fg font-medium">{{ $t("Sub Total") }}</span>
          <span class="text-sm font-medium">{{ formatSubTotal(transaction) }}</span>
        </div>
        <div v-if="Number(transaction.discount_amount) > 0" class="flex justify-between gap-5 mt-1">
          <span class="text-sm text-muted-fg font-medium">{{ $t("Discount") }}</span>
          <span class="text-sm font-medium">{{ formatCurrency(-transaction.discount_amount) }}</span>
        </div>
        <template v-if="transaction.tax_details?.length > 0">   
          <div class="flex justify-between gap-5 mt-1" v-for="tax in transaction.tax_details" :key="tax">
            <span class="text-sm text-muted-fg font-medium">{{ tax.label }} ({{ tax.tax }}%)</span>
            <span class="text-sm font-medium">{{ formatCurrency(tax.tax_amount) }}</span>
          </div>
        </template>
        <hr v-if="hasParts(transaction)" class="my-2" />
        <div class="flex justify-between gap-5">
          <span class="text-sm text-muted-fg font-medium">{{ $t("Total") }}</span>
          <span class="text-brand-text font-medium">{{ formatCurrency(transaction.final_amount) }}</span>
        </div>
      </div>
      <p v-else-if="showCostOverview" class="mt-5 rounded-md border border-warning/25 bg-warning/5 px-3 py-2 text-sm">{{ $t("Please calculate the total again.") }}</p>
      <p class="font-medium mt-4">{{ $t("Payment Information") }}</p>
      <div class="grid xl:grid-cols-3 md:grid-cols-3 grid-cols-1 gap-x-2.5 md:gap-x-4 gap-y-2.5 mt-2">
        <div class="">
          <label
            for="payment_gateway"
            class="text-sm required font-medium"
            >{{ $t("Gateway") }}</label
          >
          <select
            v-model="transaction.payment_gateway"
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
            v-model="transaction.paid_at_human"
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
            v-model="transaction.status"
            @change="setRefundData()"
            id="status"
            name="status"
            class="field capitalize mt-2"
          >
            <option value="">{{ $t("Select Status") }}</option>
            <option value="0">{{ $t("Failed") }}</option>
            <option value="1">{{ $t("Success") }}</option>
            <option value="2">{{ $t("Pending") }}</option>
            <option value="3">{{ $t("Refunded") }}</option>
          </select>
          <small
            class="text-danger error_message text-xs"
            id="status_message"
          ></small>
        </div>
      </div>
      <div class="my-2 md:my-3">
        <label for="payment_link" class="text-sm font-medium"
          >{{ $t("Payment Link") }}</label
        >
        <input
          v-model="transaction.payment_link"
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
      <template v-if="transaction.status == 3">
        <hr class="mt-4 mb-3"/>
        <p class="font-medium">{{ $t("Refund Details") }}</p>
        <div class="grid xl:grid-cols-3 md:grid-cols-3 grid-cols-1 gap-x-2.5 md:gap-x-4 gap-y-2.5 mt-2">
          <div class="">
              <label
                for="refund_id"
                class="text-sm required font-medium"
                >{{ $t("Refund ID") }}</label
              >
              <input
                v-model="transaction.refund_id"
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
              v-model="transaction.refunded_at_human"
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
              v-model="transaction.refund_reason"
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
        <Button type="submit" :disabled="processing || !totalIsCurrent" @click="updateTransaction">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : $t("Update") }}
        </Button>
      </div>
    </form>
  </Modal>
  <Modal
    :show="viewTransactionModal"
    @closeModal="closeViewTransactionModal"
    :modalTitle="$t('Transaction Details')"
    :modelIcon="'universal_currency'"
  >
    <template v-if="viewTransaction">
      <div class="flex justify-between items-center gap-5 text-sm">
        <span class="text-muted-fg min-w-fit">{{ $t("Transaction ID") }}</span>
        <span
          class="truncate font-medium text-sm"
          v-tooltip="viewTransaction.transaction_id" v-if="viewTransaction.transaction_id">#{{ viewTransaction.transaction_id }}</span>
        <span
          class="truncate font-medium text-sm"
          v-tooltip="viewTransaction.transaction_id" v-else>-</span>
      </div>
      <div class="flex justify-between items-center gap-5 text-sm mt-2">
        <span class="text-muted-fg min-w-fit">{{ $t("User") }}</span>
        <span class="truncate text-sm font-medium" v-if="viewTransaction.user"
          >{{ viewTransaction.user.name }}
          <label v-tooltip="viewTransaction.user.email"
            >({{ viewTransaction.user.email }})</label
          ></span
        >
        <span v-else>-</span>
      </div>
      <div class="flex justify-between items-center gap-5 text-sm mt-2">
        <span class="text-muted-fg min-w-fit">{{ $t("Description") }}</span>
        <span
          class="truncate font-medium text-sm"
          v-tooltip="$label(viewTransaction.service)"
          v-if="viewTransaction.service"
        >
          {{ $label(viewTransaction.service) }}
        </span>
        <span class="truncate font-medium text-sm" v-else>-</span>
      </div>
      <div class="flex justify-between items-center gap-5 text-sm mt-2">
        <span class="text-muted-fg min-w-fit">{{ $t("Date") }}</span>
        <span class="truncate font-medium text-sm">{{ formatDate(viewTransaction.created_at) }}</span>
      </div>
      <div class="flex justify-between items-center gap-5 text-sm mt-2">
        <span class="text-muted-fg min-w-fit">{{ $t("Payment Method") }}</span>
        <span class="truncate font-medium text-sm">{{
          viewTransaction.payment_gateway
        }}</span>
      </div>
      <div class="border border-line rounded-md px-3 py-2.5 mt-5">
        <span class="text-sm font-medium">{{ $t("Amount Overview") }}</span>
        <hr class="my-2" />
        <div v-if="hasParts(viewTransaction)" class="flex justify-between items-center gap-5 text-sm mt-2">
          <span class="text-muted-fg min-w-fit">{{ $t("Sub Total") }}</span>
          <span class="truncate font-medium">
            {{ formatSubTotal(viewTransaction) }}
          </span>
        </div>
        <div v-if="Number(viewTransaction.discount_amount) > 0" class="flex justify-between items-center gap-5 text-sm mt-2">
          <span class="text-muted-fg min-w-fit">{{ $t("Discount") }}</span>
          <span class="truncate font-medium">
            {{ formatCurrency(-viewTransaction.discount_amount) }}
          </span>
        </div>
        <template v-if="viewTransaction.tax_details && viewTransaction.tax_details.length > 0">
          <div class="flex justify-between items-center gap-5 text-sm mt-2" v-for="(tax, index) in viewTransaction.tax_details" :key="index">
            <span class="text-muted-fg min-w-fit">{{ tax.label }} ({{ tax.tax }}%)</span>
            <span class="truncate font-medium">
              {{ formatCurrency(tax.tax_amount) }}
            </span>
          </div>
        </template>
        <hr v-if="hasParts(viewTransaction)" class="my-2" />
        <div class="flex justify-between items-center gap-5 text-sm mt-2">
          <span class="font-medium">{{ $t("Total") }}</span>
          <span
            class="truncate font-medium text-brand-text"
            >
            {{ formatCurrency(viewTransaction.final_amount) }}
          </span>
        </div>
      </div>
      <div class="flex justify-between items-center gap-5 text-sm mt-3">
        <span>{{ $t("Transaction Status") }}</span>
        <TransactionStatus :status="viewTransaction.status" />
      </div>
    </template>
  </Modal>
</template>

<script>
export default {
  name: "AdminTransaction",
  data() {
    return {
      breadcrumb: {
        icon: "lab_profile",
        pages: [
          {
            name: "Billing",
          },
          {
            name: "Transactions",
          },
        ],
      },
      openModal: false,
      processing: false,
      credit: false,
      isOpenModal: false,
      current_page: 1,
      open: false,
      AdminTransaction: "",
      userId: null,
      transaction_id: null,
      thead: [
        { title: "ID", classes: "font-medium pl-5" },
        { title: "User", classes: "font-medium" },
        { title: "Description", classes: "font-medium whitespace-nowrap" },
        {
          title: "Amount",
          classes: " whitespace-nowrap font-medium",
        },
        {
          title: "Gateway",
          classes: "font-medium",
        },
        {
          title: "Status",
          classes: "font-medium",
        },
        {
          title: "Created At",
          classes: "font-medium whitespace-nowrap",
        },
        { title: "Actions", classes: "pl-2 pr-5 text-right" },
      ],
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      refreshing: false,
      per_page: 10,

      filter: {
        status: "1",
      },
      transaction: {
        id: null,
        service: "",
        base_amount: 0,
        coupon_code: "",
        promo_code_id: '',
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
        tax_details: []
      },
      viewTransaction: null,
      viewTransactionModal: false,
      promocodes: [],
      gettingTotal: false,
      showCostOverview: false,
      calculatedFor: null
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
      return JSON.stringify([Number(this.transaction.amount), this.transaction.coupon_code]);
    },
    openModalWithTransactionData(transaction) {
      this.openModal = true;
      this.showCostOverview = true
      this.transaction = {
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
        tax_details: transaction.tax_details
      };
      this.calculatedFor = this.totalInput();
      this.transaction_id = transaction.id;
      this.userId = transaction.user_id;
    },
    openViewTransactionDetail(transaction) {
      this.viewTransaction = transaction;
      this.viewTransactionModal = true;
    },
    clearFilter() {
      this.fetchAdminTransaction();
    },
    closeModal() {
      this.userConfirmation = false;
      this.reason = "";
      this.openModal = false;
      this.processing = false;
      this.showCostOverview = false;
      this.userInfo = {
        name: "",
        email: "",
        password: "",
        password_confirmation: "",
        country_name: "",
        country_code: "",
        region_name: "",
        region_code: "",
        timezone: "",
      };
    },
    closeViewTransactionModal() {
      this.viewTransactionModal = false;
      this.viewTransaction = null;
    },
    setRefundData() {
      if (this.transaction.status !== 3) {
        this.transaction.refund_id = null;
        this.transaction.refunded_at = null;
        this.transaction.refund_reason = null;
      }
    },
    async fetchPromocodes(){
      await this.$axios.get('/admin/promo-codes/available').then(({data}) => {
        this.promocodes = data.promoCodes
      }).catch((error) => {
        this.$toast.error(error.response.data.message);
      })
    },
    async getTotal(){
      const calculatedFor = this.totalInput();
      this.gettingTotal = true
      this.hideError()
      await this.$axios.patch(`/admin/users/${this.userId}/transactions/tax-details`, {
        amount: this.transaction.amount,
        promo_code: this.transaction.coupon_code
      }).then(({data}) => {
        this.transaction.base_amount = data.checkout.base_amount
        this.transaction.discount_amount = data.checkout.discount_amount
        this.transaction.tax_amount = data.checkout.tax_amount
        this.transaction.final_amount = data.checkout.final_amount
        this.transaction.tax_details = data.checkout.tax_detail
        this.transaction.promo_code_id = data.promo_code ? data.promo_code.id : null
        this.calculatedFor = calculatedFor;
        this.showCostOverview = true
      }).catch((error) => {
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
    async fetchAdminTransaction(page = 1) {
      this.refreshing = true;
      let url = `/admin/transactions?status=${this.filter.status}&page=${page}&per_page=${this.per_page}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.AdminTransaction = data.transactions.data;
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

    handlePerPageChange() {
      this.fetchAdminTransaction(1);
    },
    handlePageChange(newPage) {
      this.fetchAdminTransaction(newPage);
    },

    async updateTransaction() {
      this.processing = true;
      this.hideError();
      await this.$axios
        .patch(
          `/admin/users/${this.userId}/transactions/${this.transaction_id}`,
          this.transaction
        )
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
          this.fetchAdminTransaction();
        })
        .catch(({ response }) => {
          if (response.status !== 422) {
            this.closeModal();
            this.$toast.error(response.data.message);
          } else {
            this.displayError(response.data);
          }
        })
        .finally(() => {
          this.processing = false;
        });
    },
  },
  mounted() {
    this.fetchAdminTransaction();
    this.fetchPromocodes()
  },
};
</script>
