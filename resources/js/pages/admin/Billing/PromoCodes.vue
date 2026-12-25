<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="sm:flex justify-between items-center gap-5">
    <h1 class="text-2xl text-foreground whitespace-nowrap font-semibold tracking-tight">
      Promo Codes
    </h1>
    <div class="xs:flex justify-end sm:mt-0 mt-3 items-center gap-5">
      <SearchInput v-model="search" placeholder="Search" class="w-full sm:w-72" @search="handleSearch(current_page)" @clear="clearSearch" />
      <div class="flex justify-end gap-5 mt-5 xs:mt-0">
        <Button @click="openModal('create')" type="button">
          Create
        </Button>
        <RefreshButton :loading="refreshing" @click="fetchPromoCodes(pagination.current_page)" />
      </div>
    </div>
  </div>
  <div class="h-full mt-5">
    <Table :head="thead" v-if="promoCodeData && promoCodeData.length > 0">
      <tr
        class="hover:bg-muted/50"
        v-for="promoCode in promoCodeData"
        :key="promoCode.id"
      >
        <td class="py-3 px-4 pl-5">#{{ promoCode.id }}</td>
        <td class="whitespace-nowrap py-3 px-4">
          <span v-tooltip="promoCode.code">{{ promoCode.code }}</span>
        </td>
        <td class="py-3 px-4 whitespace-nowrap">
          {{ promoCode.usage_status ? promoCode.usage_status : "-" }}
        </td>
        <td class="py-3 px-4">{{ promoCode.discount }}%</td>
        <td class="py-3 px-4">
          {{ promoCode.expires_date ? promoCode.expires_date : "-" }}
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          <span
            class="font-medium text-warning min-w-[150px]"
            v-if="promoCode.customer_type === 'all_customer'"
            >For All Customers</span
          >
          <span
            class="font-medium text-success min-w-[150px]"
            v-else-if="promoCode.customer_type === 'new_customer'"
            >For New Customers</span
          >
        </td>
        <td class="whitespace-nowrap justify-center flex py-3 px-4">
          <div class="flex items-center gap-3">
            <button
              v-tooltip="'Update'"
              @click="openModal('update', promoCode)" class="btn-row w-8">
              <span class="inline-flex"><Icon name="edit_square" :size="20" /></span>
            </button>
            <button
              v-tooltip="'Delete'"
              @click="openConfirmation(promoCode.id)" class="btn-row btn-row-danger w-8">
              <span class="inline-flex"><Icon name="delete" :size="20" /></span>
            </button>
          </div>
        </td>
      </tr>
      <template #pagination>
        <div
          v-if="pagination.total > 10"
          :class="[
            pagination.total > 10 ? 'justify-between ' : 'justify-end',
            'sm:flex gap-3 py-5 px-4 ',
          ]"
        >
          <div v-if="pagination.total > 10">
            <Perpage v-model="per_page" :initialPerPage="pagination.per_page" @changePage="handlePerPageChange" />
          </div>
          <div v-if="promoCodeData.length > 0" class="mt-5 sm:mt-0">
            <Pagination
              :pagination="pagination"
              @page-change="handlePageChange"
            />
          </div>
        </div>
      </template>
    </Table>
    <template v-else>
      <TableSkeleton :heads="7" v-if="refreshing" />
      <Table :head="thead" v-else>
        <tr>
          <td colspan="7" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? "Please wait..." : "No promo codes yet" }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
  <Modal
    :show="isOpenModal"
    @closeModal="closeModal"
    :modalTitle="modalTitle"
    :modelIcon="'shoppingmode'"
    :customClass="['md:max-w-4xl ']"
  >
    <div class="grid grid-cols-3 md:grid-cols-3 xl:grid-cols-3 gap-x-4">
      <div class="py-1 md:col-span-2 col-span-3">
        <label
          for="promo_code"
          class="text-sm font-medium required"
          >Promo Code
        </label>
        <input
          v-model="promoCode.code"
          type="code"
          name="code"
          id="code"
          class="field mt-2"
          placeholder="Promo Code"
        />
        <small
          class="text-danger text-xs error_message"
          id="code_message"
        ></small>
      </div>

      <div class="py-1 md:col-span-1 col-span-3">
        <div class="flex items-center gap-1">
          <label
            for="rate"
            class="text-sm font-medium required"
            >Customer Type
          </label>
          <span
            v-tooltip="`All Customers: everyone can use this code.
New Customers Only: users who signed up within the last 30 days and have not used any promo code yet.`"
            class="inline-flex text-muted-fg cursor-pointer"
          ><Icon name="info" :size="16" /></span>
        </div>
        <select
          v-model="promoCode.customer_type"
          id="type"
          name="type"
          class="field mt-2"
        >
          <option value="all_customer">All Customers</option>
          <option value="new_customer">New Customers Only</option>
        </select>
        <small
          class="text-danger text-xs error_message"
          id="customer_type_message"
        ></small>
      </div>
    </div>
    <div class="rounded-md px-4 py-2 mt-3 mb-2 text-brand-text bg-brand/10">
      <p class="text-sm">
        <b class="font-medium">Note:</b> You can set both "Usage
        Limit" and "Expires On". The promo code ends as soon as one of them is
        reached.
      </p>
    </div>
    <div class="grid md:grid-cols-3 grid-cols-1 gap-x-4">
      <div class="py-1">
        <label
          for="discount"
          class="text-sm font-medium required"
          >Discount (%)
        </label>

        <input
          v-model="promoCode.discount"
          onwheel="this.blur()"
          type="number"
          name="discount"
          id="discount"
          class="field mt-2"
          placeholder="0"
        />
        <small
          class="text-danger text-xs error_message"
          id="discount_message"
        ></small>
      </div>
      <div class="py-1">
        <label for="usable" class="text-sm font-medium">Usage Limit </label>
        <input
          v-model="promoCode.usable"
          onwheel="this.blur()"
          type="number"
          name="usable"
          id="usable"
          class="field mt-2"
          placeholder="0"
        />
        <small
          class="text-danger text-xs error_message"
          id="usable_message"
        ></small>
      </div>
      <div class="py-1">
        <label for="expires at days" class="text-sm font-medium"
          >Expires On
        </label>
        <input
          v-model="promoCode.expires_date"
          type="date"
          name="expires in dayes"
          id="expires_date"
          class="field mt-2"
          placeholder="0"
        />
        <small
          class="text-danger text-xs error_message"
          id="expires_date_message"
        ></small>
      </div>
    </div>

    <div class="py-1 col-span-2">
      <label
        for="promo_code"
        class="text-sm font-medium required"
        >Description
      </label>
      <textarea
        rows="4"
        v-model="promoCode.description"
        type="text"
        name="Description"
        placeholder="Type here.."
        id="description"
        class="field !h-auto py-2 mt-2"
      />
      <small
        class="text-danger text-xs error_message"
        id="description_message"
      ></small>
    </div>

    <div class="flex flex-row-reverse bg-card rounded-md mt-3 gap-4">
        <Button :disabled="processing" @click="SaveData">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{
            processing
              ? "Please wait..."
              : modalType === "create"
              ? "Create"
              : "Update"
          }}
        </Button>
        <button @click="closeModal" type="button" class="btn btn-neutral">
          Cancel
        </button>
    </div>
  </Modal>

  <Confirmation
    :show="isOpenConfirmation"
    :showLoader="showLoader"
    :submitBtnTitle="`Yes, I'm sure`"
    :confirmationTitle="'Delete Promocode'"
    @confirm="deletePromoCode"
    @closeModal="closeModal"
  >
    <template #icon>
      <span class="inline-flex text-danger"
        ><Icon name="shoppingmode" :size="18" /></span>
    </template>
    <template v-slot:content>
      <span class="text-muted-fg text-sm"
        >Are you sure you want to delete this promo code?
      </span>
    </template>
  </Confirmation>
</template>
<script>
export default {
  name: "promocodes",
  data() {
    return {
      breadcrumb: {
        // title: "Billing",
        icon: "lab_profile",
        pages: [
          {
            name: "Billing",
          },
          {
            name: "Promo Codes",
          },
        ],
      },
      isOpenConfirmation: false,
      showLoader: false,
      isOpenModal: false,
      pagination: null,
      processing: false,
      search: "",
      sort: "",
      filterSorting: [
        { title: "Usage (Descending)", value: "usage-desc" },
        { title: "Usage (Ascending)", value: "usage-asc" },
        { title: "Code (Descending)", value: "code-desc" },
        { title: "Code (Ascending)", value: "code-asc" },
        { title: "Discount (Descending)", value: "discount-desc" },
        { title: "Discount (Ascending)", value: "discount-asc" },
      ],
      thead: [
        {
          title: "ID",
          classes: "pl-5 ",
        },
        {
          title: "Code",
          classes: "min-w-[150px] max-w-[150px]",
        },
        {
          title: "Usage",
          classes: "",
        },

        {
          title: "Discount",
          classes: "",
        },
        {
          title: "Expires On",
          classes: "max-w-[150px] min-w-[150px]",
        },
        {
          title: "Customer Type",
          classes: "",
        },
        {
          title: "Actions",
          classes: "text-center",
        },
      ],
      modalTitle: null,
      modalType: null,
      promoCodeId: null,
      promoCodeData: [],
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      per_page: 10,
      promoCode: {
        code: "",
        usable: "",
        description: "",
        discount: "",
        expires_in_days: "",
        expires_date: "",
      },
      current_page: 1,
      refreshing: false,
    };
  },
  created() {
    this.fetchPromoCodes();
    this.handleSearch = this.$debounce(this.fetchPromoCodes, 500);
  },
  methods: {
    openModal(type, data) {
      this.modalType = type;
      this.isOpenModal = true;
      if (type === "create") {
        this.modalTitle = "Create Promo Code";
        this.promoCode = {
          code: "",
          usable: "",
          description: "",
          discount: "",
          expires_in_days: "",
          expires_date: "",
          customer_type: "all_customer",
        };
      } else if (type === "update") {
        this.modalTitle = "Update Promo Code";
        this.promoCodeId = data.id;
        this.promoCode = {
          ...data,
          expires_date: data.expires_date,
          usable: data.usable === 0 ? "" : data.usable,
          customer_type: data.customer_type || "all_customer",
        };

        this.$nextTick(() => {
          if (this.$refs.promoCode) {
            this.$refs.promoCode.disabled = true;
          }
        });
      }
    },

    toggleNewCustomer() {
      this.promoCode.for_new_customers !== this.promoCode.for_new_customers;
      if (this.promoCode.for_new_customers) {
        this.promoCode.for_all_customers = false;
      }
    },
    toggleAllCustomer() {
      this.promoCode.for_all_customers !== this.promoCode.for_all_customers;
      if (this.promoCode.for_all_customers) {
        this.promoCode.for_new_customers = false;
      }
    },

    closeModal() {
      this.isOpenModal = false;
      this.isOpenConfirmation = false;
      this.showLoader = false;
      (this.promoCode = {
        code: "",
        usable: "",
        description: "",
        discount: "",
        expires_in_days: "",
        expires_date: "",
        for_new_customers: false,
        for_all_customers: false,
      }),
        (this.modalType = null);
      this.modalTitle = null;
      this.promoCodeId = null;
      this.processing = false;
    },
    openConfirmation(id) {
      this.isOpenConfirmation = true;
      this.promoCodeId = id;
    },

    async fetchPromoCodes(page = 1) {
      this.refreshing = true;
      let url = `/admin/promo-codes?page=${page}&per_page=${this.per_page}&search=${this.search}&sorting=${this.sort}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.promoCodeData = data.promoCodes.data;
          this.pagination = {
            current_page: data.promoCodes.current_page,
            last_page: data.promoCodes.last_page,
            per_page: data.promoCodes.per_page,
            total: data.promoCodes.total,
            next_page_url: data.promoCodes.next_page_url,
            prev_page_url: data.promoCodes.prev_page_url,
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
      this.fetchPromoCodes(newPage);
    },
    handlePerPageChange() {
      this.fetchPromoCodes(1);
    },

    async SaveData() {
      this.hideError();
      this.processing = true;
      let url;
      try {
        if (this.modalType == "create") {
          url = await this.$axios.post("/admin/promo-codes", this.promoCode);
        } else if (this.modalType == "update") {
          url = await this.$axios.patch(
            `/admin/promo-codes/${this.promoCodeId}`,
            this.promoCode
          );
        }
        this.$toast.success(url.data.message);
        this.fetchPromoCodes();
        this.closeModal();
      } catch (error) {
        if (error.response && error.response.status === 422) {
          this.displayError(error.response.data);
        } else {
          this.$toast.error(error.response.data.message);
          this.closeModal();
        }
      } finally {
        this.processing = false;
      }
    },
    async deletePromoCode() {
      this.showLoader = true;
      await this.$axios
        .delete(`/admin/promo-codes/${this.promoCodeId}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchPromoCodes();
          this.closeModal();
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
          this.closeModal();
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
    clearSearch() {
      this.search = "";
      this.handleSearch();
    },
  },
};
</script>

<style>
input[type="date"]::-webkit-calendar-picker-indicator {
  font-size: 1rem;
  color: gray;
}
</style>
