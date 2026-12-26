<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Settings") }}</h1>
  <div class="panel mt-5">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="lab_profile" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Billing Details") }}</h2>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label for="name"
              class="block font-medium text-sm required"
              >{{ $t("Name") }}</label
            >
          </div>
          <div>
            <input
              v-model="billingDetails.name"
              type="text"
              id="name"
              :placeholder="$t('Enter Name')"
              class="field"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="name_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>

      <div>
        <div class="space-y-1.5">
          <div>
            <label
              for="city"
              class="block text-sm required font-medium"
            >
              {{ $t("City") }}
            </label>
          </div>

          <div>
            <input
              v-model="billingDetails.city"
              type="text"
              name="city"
              id="city"
              class="field"
              :placeholder="$t('City')"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="city_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label for="email"
              class="font-medium text-sm sm:whitespace-nowrap required"
              >{{ $t("Email Address") }}</label
            >
          </div>
          <div>
            <input
              v-model="billingDetails.email"
              type="email"
              id="email"
              name="email"
              :placeholder="$t('Enter Your Email Address')"
              class="field"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="email_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              for="country"
              class="block text-sm required font-medium"
            >
              {{ $t("Country") }}
            </label>
          </div>
          <div>
            <select
              id="country_code"
              v-model="billingDetails.country_code"
              @change="updateCountryName()"
              :placeholder="$t('Select a Country')"
              class="field"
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
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="country_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>

    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div class="space-y-1.5">
        <div>
          <label for="address"
            class="block font-medium text-sm required"
            >{{ $t("Address") }}</label
          >
        </div>
        <div>
          <textarea
            v-model="billingDetails.address"
            rows="4"
            name="address"
            id="address"
            :placeholder="$t('Enter Your Address')"
            class="field !h-auto py-2"
          ></textarea>
          <small
            id="address_message"
            class="text-danger error_message text-xs"
          ></small>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-x-5 gap-4">
        <div class="space-y-1.5">
          <div>
            <label
              for="region"
              class="block text-sm required font-medium"
            >
              {{ $t("Region") }}
            </label>
          </div>
          <div>
            <select
              id="region_code"
              name="region_code"
              @change="updateRegionName()"
              v-model="billingDetails.region_code"
              :placeholder="$t('Select a Region')"
              class="field"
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
            <small
              id="region_code_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <label
              for="country"
              class="block text-sm sm:whitespace-nowrap required font-medium"
            >
              {{ $t("Postal Code") }}
            </label>
          </div>
          <div>
            <input
              v-model="billingDetails.postal_code"
              onwheel="this.blur()"
              type="text"
              name="Postal code"
              id="postal_code"
              :placeholder="$t('Enter Postal Code')"
              class="field"
            />
            <small
              id="postal_code_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
    <hr class="my-3" />
    <div class="px-5 py-2">
      <div class="xs:flex justify-between items-center gap-3">
        <div class="">
          <label for="other" class="block font-medium leading-6"
            >{{ $t("Tax Identification Numbers") }}</label
          >

          <p class="text-sm text-muted-fg w-full">
            {{ $t("Add your tax numbers here, for example GST number or VAT ID. They are shown on your invoices.") }}
          </p>
          <small
            id="country_name_message"
            class="text-danger error_message text-xs"
          ></small>
        </div>
        <div>
          <Button
            type="button"
            @click="addTax()"
           variant="neutral" class="mt-3 sm:mt-0">
            <Icon name="plus" />
            {{ $t("Add") }}
          </Button>
        </div>
      </div>
    </div>
    <div
      v-for="(items, index) in billingDetails.tax_numbers"
      :key="index"
      class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2"
    >
      <div class="space-y-1.5">
        <div>
          <label class="font-medium sm:text-nowrap text-sm">{{ $t("Label") }}</label>
        </div>
        <div>
          <input
            v-model="items.name"
            type="text"
            :placeholder="$t('Enter Label')"
            class="field"
          />
          <small
            id="Label_message"
            class="text-danger error_message text-xs"
          ></small>
        </div>
      </div>

      <div class="space-y-1.5">
        <div>
          <label class="font-medium text-sm">{{ $t("Number") }}</label>
        </div>
        <div class="flex gap-5">
          <input
            v-model="items.value"
            type="text"
            class="field"
            :placeholder="$t('Enter Number')"
          />
          <button type="button" :aria-label="$t('Remove')" @click="removeTax(index)">
            <Icon name="delete" class="text-danger" />
          </button>
        </div>
      </div>
    </div>
    <div class="px-5 pb-5 pt-2.5 text-end">
      <Button :disabled="processing" @click="openBillingUpdate"> {{ $t("Save") }} </Button>
    </div>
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
      <p class="text-sm text-muted-fg">
        {{ $t("Do you want to update your billing details?") }}
      </p>
      <div class="my-5 text-sm font-medium flex gap-3">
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
