<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Settings") }}</h1>
  <section class="panel mt-5">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="lab_profile" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Billing Details") }}</h2>
    </div>
    <div class="grid gap-x-6 gap-y-5 p-5 sm:grid-cols-2">
      <div>
        <label for="name" class="block required text-sm font-medium">{{ $t("Name") }}</label>
        <input id="name" v-model="billingDetails.name" type="text" name="name" :placeholder="$t('Enter Name')" class="field mt-1.5" />
        <small id="name_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <label for="email" class="block required text-sm font-medium">{{ $t("Email Address") }}</label>
        <input id="email" v-model="billingDetails.email" type="email" name="email" :placeholder="$t('Enter Your Email Address')" class="field mt-1.5" />
        <small id="email_message" class="error_message text-xs text-danger"></small>
      </div>
      <div class="sm:col-span-2">
        <label for="address" class="block required text-sm font-medium">{{ $t("Address") }}</label>
        <textarea id="address" v-model="billingDetails.address" rows="2" name="address" :placeholder="$t('Enter Your Address')" class="field mt-1.5 !h-auto py-2"></textarea>
        <small id="address_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <label for="city" class="block required text-sm font-medium">{{ $t("City") }}</label>
        <input id="city" v-model="billingDetails.city" type="text" name="city" :placeholder="$t('Enter City')" class="field mt-1.5" />
        <small id="city_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <label for="postal_code" class="block required text-sm font-medium">{{ $t("Postal Code") }}</label>
        <input id="postal_code" v-model="billingDetails.postal_code" type="text" name="postal_code" :placeholder="$t('Enter Postal Code')" class="field mt-1.5" />
        <small id="postal_code_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <label for="country_code" class="block required text-sm font-medium">{{ $t("Country") }}</label>
        <select
          id="country_code"
          v-model="billingDetails.country_code"
          @change="updateCountryName()"
          :placeholder="$t('Select a Country')"
          class="field mt-1.5"
        >
          <option value="" disabled>{{ $t("Select a Country") }}</option>
          <template v-for="country in countries" :key="country.iso2">
            <option
              :value="country.iso2"
            >
              {{ country.country_name }}
            </option>
          </template>
        </select>
        <small id="country_code_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <label for="region_code" class="block required text-sm font-medium">{{ $t("Region") }}</label>
        <select
          id="region_code"
          name="region_code"
          @change="updateRegionName()"
          v-model="billingDetails.region_code"
          :placeholder="$t('Select a Region')"
          class="field mt-1.5"
        >
          <option value="" disabled>{{ $t("Select a Region") }}</option>
          <template
            v-for="(region, key) in getRegions"
            :key="key"
          >
            <option :value="region.state_iso2">
              {{ region.state_name }}
            </option>
          </template>
        </select>
        <small id="region_code_message" class="error_message text-xs text-danger"></small>
      </div>
    </div>
  </section>
  <section class="panel mt-5">
    <div class="panel-head head-row">
      <span class="icon-tile"><Icon name="contract" :size="18" /></span>
      <div class="head-text min-w-0">
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Tax Identification Numbers") }}</h2>
        <p class="text-sm text-muted-fg">{{ $t("Add your tax numbers here, for example GST number or VAT ID. They are shown on your invoices.") }}</p>
      </div>
      <Button type="button" variant="neutral" class="head-action ml-auto" @click="addTax()"><Icon name="add" :size="18" /> {{ $t("Add") }}</Button>
    </div>
    <div v-if="billingDetails.tax_numbers.length" class="space-y-5 p-5 sm:space-y-3">
      <div
        v-for="(items, index) in billingDetails.tax_numbers"
        :key="index"
        :class="['grid grid-cols-[minmax(0,1fr)_auto] items-end gap-3 sm:grid-cols-[1fr_1fr_auto] sm:gap-x-6', { 'max-sm:border-t max-sm:border-line max-sm:pt-5': index }]"
      >
        <div class="max-sm:col-span-2">
          <label :for="`tax_name_${index}`" :class="['mb-1.5 block text-sm font-medium', { 'sm:sr-only': index }]">{{ $t("Label") }}</label>
          <input :id="`tax_name_${index}`" v-model="items.name" type="text" :placeholder="$t('Enter Label')" class="field" />
        </div>
        <div>
          <label :for="`tax_value_${index}`" :class="['mb-1.5 block text-sm font-medium', { 'sm:sr-only': index }]">{{ $t("Number") }}</label>
          <input :id="`tax_value_${index}`" v-model="items.value" type="text" :placeholder="$t('Enter Number')" class="field" />
        </div>
        <button type="button" :aria-label="$t('Remove')" class="btn-row btn-row-danger h-9 w-9 sm:-ml-3" @click="removeTax(index)"><Icon name="delete" /></button>
      </div>
    </div>
  </section>
  <div class="mt-5 flex justify-end">
    <Button :disabled="processing" @click="openBillingUpdate"> {{ $t("Save Settings") }} </Button>
  </div>

  <Confirmation
    :show="billingConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="$t('Update Billing Details')"
    :btnBgColor="'bg-warning'"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="saveData"
    @closeModal="closeModal"
  >
    <template #icon>
      <span class="inline-flex text-warning"><Icon name="lab_profile" :size="20" /></span>
    </template>
    <template #content>
      <div class="mb-5 text-sm font-medium flex gap-3">
        <div>
          <span
            class="inline-flex bg-warning/10 text-warning rounded-full p-0.5 flex items-center"
          ><Icon name="check" :size="20" /></span>
        </div>
        <span>
          {{ $t("New invoices will show the new details. Old invoices stay as they are.") }}
        </span>
      </div>
    </template>
  </Confirmation>
</template>

<script>
export default {
  name: "BillingDetails",
  data() {
    return {
      breadcrumb: {
        // title: "Billing",
        icon: "lab_profile",
        pages: [{ name: "Billing" },{ name: "Settings" }],
      },
      countries: [],
      processing: false,
      loading: true,
      billingConfirmation: false,
      showLoader: false,
      billingDetails: {
        name: "",
        city: "",
        email: "",
        address: "",
        country: "",
        country_code: "",
        region_name: "",
        region_code: "",
        tax_numbers: [
          { name: "GST Number", value: "" },
          { name: "VAT ID", value: "" },
        ],
        postal_code: "",
      },
    };
  },
  computed: {
    getRegions() {
      let country = this.countries.find(
        (country) => country.country_name === this.billingDetails.country
      );
      return country ? country.states : [];
    },
  },
  methods: {
    addTax() {
      let obj = { name: "", value: "" };
      this.billingDetails.tax_numbers.push(obj);
    },

    removeTax(index) {
      this.billingDetails.tax_numbers.splice(index, 1);
    },
    async getCountries() {
      await this.$axios
        .get(`/countries`)
        .then(({ data }) => {
          this.countries = data.countries;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
    updateCountryName() {
      this.billingDetails.country = "";
      this.billingDetails.region_code = ""
      this.billingDetails.region = ""
      this.billingDetails.country = this.countries.find(
        (country) => country.iso2 === this.billingDetails.country_code
      ).country_name;
    },
    updateRegionName() {
      this.billingDetails.region = "";
      let country_data = this.countries.find(
        (country_data) => country_data.iso2 === this.billingDetails.country_code
      );
      let region_data = country_data.states.find(region => region.state_iso2 === this.billingDetails.region_code)
      this.billingDetails.region =  region_data ? region_data.state_name : ''
    },
    async fetchBillingDetails() {
      await this.$axios
        .get("/billing-details")
        .then(({ data }) => {
          if (data.billingDetail !== null) {
            if (data.billingDetail.tax_numbers !== null) {
              this.billingDetails.tax_numbers =
                data.billingDetail.tax_numbers.map((row) => {
                  return {
                    name: row.name == "null" ? null : row.name,
                    value: row.value == "null" ? null : row.value,
                  };
                });
            } else {
              this.billingDetails.tax_numbers = [
                { name: "GST Number", value: "" },
                { name: "VAT ID", value: "" },
              ];
            }

            this.billingDetails.name = data.billingDetail.name;
            this.billingDetails.email = data.billingDetail.email;
            this.billingDetails.address = data.billingDetail.address;
            this.billingDetails.city = data.billingDetail.city;
            this.billingDetails.country = data.billingDetail.country;
            this.billingDetails.country_code = data.billingDetail.country_code;
            this.billingDetails.region = data.billingDetail.region;
            this.billingDetails.region_code = data.billingDetail.region_code;
            this.billingDetails.postal_code = data.billingDetail.postal_code;
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.processing = false;
        });
    },
    openBillingUpdate() {
      this.billingConfirmation = true;
    },
    closeModal() {
      this.billingConfirmation = false;
    },
    async saveData() {
      this.showLoader = true;
      this.hideError();
      let { otherTaxs, ...otherProperties } = this.billingDetails;
      otherTaxs = this.billingDetails.tax_numbers.filter(
        (item) => item.name !== "" && item.value !== ""
      );

      let final = {
        ...otherProperties,
        tax_numbers: otherTaxs.length ? [...otherTaxs] : null,
      };
      await this.$axios
        .patch("/billing-details", final)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchBillingDetails();
          this.closeModal();
          this.error = [];
        })
        .catch(({ response }) => {
          if (response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
          }
          this.closeModal();
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
  },
  async created() {
    await Promise.all([this.fetchBillingDetails(), this.getCountries()]);
    this.loading = false;
  },
};
</script>
