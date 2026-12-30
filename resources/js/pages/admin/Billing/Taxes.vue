<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Taxes") }}</h1>
    <Button v-if="!error" type="button" variant="neutral" @click="openModal"><Icon name="add" :size="18" /> {{ $t("Add Country") }}</Button>
  </div>
  <section v-if="error" class="panel mt-5 px-6 py-10 text-center">
    <p class="text-sm text-muted-fg">{{ error }}</p>
    <Button type="button" class="mt-4" @click="load">{{ $t("Try Again") }}</Button>
  </section>
  <template v-else>
  <section class="panel mt-5">
    <div class="panel-head head-row">
      <span class="icon-tile"><Icon name="contract" :size="18" /></span>
      <div class="head-text min-w-0">
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Default Tax") }}</h2>
        <p class="text-sm text-muted-fg">{{ $t("For all countries that have no tax of their own.") }}</p>
      </div>
    </div>
    <div class="grid gap-x-6 gap-y-5 p-5 sm:grid-cols-2">
      <div>
        <label for="tax_default_0_tax" class="required block text-sm font-medium">{{ $t("Tax (%)") }}</label>
        <input id="tax_default_0_tax" v-model="tax.default[0].tax" type="number" name="tax_default_0_tax" placeholder="18" class="field mt-1.5" @wheel="$event.target.blur()" />
        <small id="tax_default_0_tax_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <label for="tax_default_0_label" class="required block text-sm font-medium">{{ $t("Tax Label") }}</label>
        <input id="tax_default_0_label" v-model="tax.default[0].label" type="text" name="tax_default_0_label" :placeholder="$t('Enter Label')" class="field mt-1.5" />
        <small id="tax_default_0_label_message" class="error_message text-xs text-danger"></small>
      </div>
    </div>
  </section>
  <section v-for="(country, country_index) in tax.country" :key="country_index" class="panel mt-5">
    <div class="panel-head flex-wrap">
      <span class="icon-tile"><Icon name="contract" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ country.country }}</h2>
      <div class="ml-auto flex flex-wrap justify-end gap-2 max-sm:w-full max-sm:[&>.btn]:flex-auto">
        <Button type="button" variant="neutral" @click="addRegion(country.country_code)"><Icon name="add" :size="18" /> {{ $t("Add Region") }}</Button>
        <Button type="button" variant="danger" @click="askDeleteCountry(country)"><Icon name="delete" /> {{ $t("Delete Country") }}</Button>
      </div>
    </div>
    <div class="space-y-5 p-5 sm:space-y-3">
      <div v-for="(region, region_index) in country.regions" :key="region_index" :class="['tax-row', { 'tax-row-next': region_index }]">
        <div>
          <label :for="`tax_country_${country_index}_regions_${region_index}_tax`" class="required block text-sm font-medium">{{ $t("Tax (%)") }}</label>
          <input :id="`tax_country_${country_index}_regions_${region_index}_tax`" v-model="region.tax" type="number" :name="`tax_country_${country_index}_regions_${region_index}_tax`" placeholder="18" class="field mt-1.5" @wheel="$event.target.blur()" />
          <small :id="`tax_country_${country_index}_regions_${region_index}_tax_message`" class="error_message text-xs text-danger"></small>
        </div>
        <div>
          <label :for="`tax_country_${country_index}_regions_${region_index}_label`" class="required block text-sm font-medium">{{ $t("Tax Label") }}</label>
          <input :id="`tax_country_${country_index}_regions_${region_index}_label`" v-model="region.label" type="text" :name="`tax_country_${country_index}_regions_${region_index}_label`" :placeholder="$t('Enter Tax Label')" class="field mt-1.5" />
          <small :id="`tax_country_${country_index}_regions_${region_index}_label_message`" class="error_message text-xs text-danger"></small>
        </div>
        <div>
          <label :for="`tax_country_${country_index}_regions_${region_index}_region`" class="required block text-sm font-medium">{{ $t("Region") }}</label>
          <select :id="`tax_country_${country_index}_regions_${region_index}_region`" v-model="region.region_code" :name="`tax_country_${country_index}_regions_${region_index}_region`" class="field mt-1.5" @change="updateRegionName(country_index, region_index)">
            <option value="all">{{ $t("All Regions") }}</option>
            <option v-for="state in getRegions(country.country)" :key="state.state_iso2" :value="state.state_iso2">{{ state.state_name }}</option>
          </select>
          <small :id="`tax_country_${country_index}_regions_${region_index}_region_message`" class="error_message text-xs text-danger"></small>
        </div>
        <button v-if="region.region_code !== 'all'" type="button" :aria-label="$t('Delete')" class="tax-delete btn-row btn-row-danger w-9" @click="removeRegion(country_index, region_index)"><Icon name="delete" /></button>
      </div>
    </div>
  </section>
  <div class="mt-5 flex justify-end">
    <Button :disabled="processing" @click="saveTaxes()">
      <Icon v-if="processing" name="spinner" class="animate-spin" />
      {{ processing ? $t("Please wait...") : $t("Save Settings") }}
    </Button>
  </div>
  </template>

  <Modal
    :show="open"
    @closeModal="closeModal"
    :modalTitle="$t('Add New Country')"
    :modelIcon="'contract'"
  >
    <div class="">
      <label
        for="country"
        class="text-sm font-medium required"
        >{{ $t("Country") }}
      </label>
      <select
        id="country"
        v-model="payload.country_code"
        @change="updateCountryName()"
        :placeholder="$t('Select a Country')"
        class="field mt-2"
      >
        <option value="">{{ $t("Select a Country") }}</option>
        <template v-for="country in countries" :key="country.iso2">
          <option
            :disabled="taxCountryCodes.includes(country.iso2)"
            :value="country.iso2"
          >
            {{ country.country_name }}
          </option>
        </template>
      </select>
      <small
        class="text-danger text-xs error_message"
        id="country_message"
      ></small>
    </div>

    <div class="my-5">
      <label
        for="rate"
        class="text-sm font-medium required"
      >
        {{ $t("Default Tax (%)") }}
      </label>
      <input
        onwheel="this.blur()"
        type="number"
        name="tax"
        id="tax"
        v-model="payload.tax"
        class="field mt-2"
        placeholder="10"
      />
      <small
        class="text-danger text-xs error_message"
        id="tax_message"
      ></small>
    </div>
    <div class="my-5">
      <label
        for="label"
        class="text-sm font-medium required"
      >
        {{ $t("Default Tax Label") }}
      </label>
      <input
        type="text"
        name="label"
        id="label"
        v-model="payload.label"
        class="field mt-2"
        :placeholder="$t('Enter Tax Label')"
      />
      <small
        class="text-danger text-xs error_message"
        id="label_message"
      ></small>
    </div>
    <div class="panel-foot">
      <button @click="closeModal" type="button" class="btn btn-neutral">
        {{ $t("Cancel") }}
      </button>
      <Button :disabled="processing" @click="saveCountry">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Add") }}
      </Button>
    </div>
  </Modal>

  <Confirmation
    :show="confirmDelete"
    :showLoader="processing"
    :confirmationTitle="$t('Delete Country')"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="removeCountry"
    @closeModal="confirmDelete = false"
  >
    <template #icon><Icon name="delete" :size="18" /></template>
    <template #content>
      <p class="text-sm">
        {{ $t("The tax for {country} and its regions will be deleted. After that, the default tax applies there. Other changes on this page are saved too.", { country: countryToDelete?.country }) }}
      </p>
    </template>
  </Confirmation>
</template>
<script>
export default {
  name: "Taxes",
  data() {
    return {
      loading: true,
      error: "",
      open: false,
      processing: false,
      confirmDelete: false,
      countryToDelete: null,
      breadcrumb: {
        title: "Billing",
        icon: "lab_profile",
        pages: [
          {
            name: "Billing",
          },
          {
            name: "Taxes",
          },
        ],
      },
      countries: [],
      payload: {
        country: "",
        country_code: "",
        region: "All Regions",
        region_code: "all",
        tax: "",
        label: "",
      },
      tax: {
        default: [
          {
            tax: "",
            label: "",
          },
        ],
        country: [],
      },
    };
  },
  computed: {
    taxCountryCodes() {
      return this.tax.country.map((country) => country.country_code);
    },
  },
  created() {
    this.load();
  },
  methods: {
    // Without the saved taxes there is no form: saving it would delete them.
    async load() {
      this.loading = true;
      this.error = "";
      await Promise.all([this.getCountries(), this.getTaxes()]).catch(({ response }) => {
        this.error = response?.data?.message || this.$t("Something went wrong. Please try again.");
      });
      this.loading = false;
    },
    openModal() {
      this.open = true;
    },
    closeModal() {
      this.open = false;
      this.payload.label = "";
      this.payload.tax = "";
      this.payload.country_code = "";
    },
    updateCountryName() {
      this.payload.country = "";
      this.payload.country = this.countries.find(
        (country) => country.iso2 === this.payload.country_code
      ).country_name;
    },
    updateRegionName(country, region) {
      let countryData = this.tax.country[country];
      let stateData = this.tax.country[country].regions[region];
      let country_data = this.countries.find(
        (country_data) => country_data.iso2 === countryData.country_code
      );
      if (stateData.region_code == "all") {
        this.tax.country[country].regions[region].region = "All Regions";
      } else {
        this.tax.country[country].regions[region].region =
          country_data.states.find(
            (state) => state.state_iso2 === stateData.region_code
          ).state_name;
      }
    },
    getRegions(country_name) {
      let country = this.countries.find(
        (country) => country.country_name === country_name
      );
      return country ? country.states : [];
    },
    addRegion(country_code) {
      const countryIndex = this.tax.country.findIndex(
        (country) => country.country_code === country_code
      );
      this.tax.country[countryIndex].regions.push({
        country_code: country_code,
        country: this.countries.find((country) => country.iso2 === country_code)
          .country_name,
        region: "All Regions",
        region_code: "all",
        tax: "",
        label: "",
      });
    },
    removeRegion(countryIndex, regionIndex) {
      this.tax.country[countryIndex].regions.splice(regionIndex, 1);
    },
    askDeleteCountry(country) {
      this.countryToDelete = country;
      this.confirmDelete = true;
    },
    removeCountry() {
      this.confirmDelete = false;
      const deleted = this.countryToDelete;
      this.tax.country = this.tax.country.filter((country) => country !== deleted);
      this.saveTaxes(deleted);
    },
    saveCountry() {
      this.hideError();
      if (
        this.payload.country == "" ||
        this.payload.country_code == "" ||
        this.payload.tax === "" ||
        this.payload.tax <= 0 ||
        this.payload.label == ""
      ) {
        if (this.payload.country == "" || this.payload.country_code == "") {
          $(`#country_message`).html(this.$t("Country field is required.")).fadeIn();
        }
        if (this.payload.tax === "") {
          $(`#tax_message`).html(this.$t("Default Tax field is required.")).fadeIn();
        } else if (this.payload.tax <= 0) {
          // The API charges the default tax for a country with 0%.
          $(`#tax_message`).html(this.$t("The tax must be higher than 0%.")).fadeIn();
        }
        if (this.payload.label == "") {
          $(`#label_message`).html(this.$t("Tax Label field is required.")).fadeIn();
        }
      } else {
        this.addCountry(this.payload);
      }
    },
    resetData() {
      this.payload.country = "";
      this.payload.country_code = "";
      this.payload.region = "All Regions";
      this.payload.region_code = "all";
      this.payload.tax = "";
      this.payload.label = "";
    },
    addCountry(payload) {
      let obj = {
        country: payload.country,
        country_code: payload.country_code,
        regions: [
          {
            region: payload.region,
            region_code: payload.region_code,
            tax: payload.tax,
            label: payload.label,
          },
        ],
      };
      this.tax.country.push(obj);
      this.saveTaxes();
    },
    async getCountries() {
      await this.$axios
        .get(`/countries`)
        .then(({ data }) => {
          this.countries = data.countries;
        });
    },
    async getTaxes() {
      await this.$axios
        .get(`/admin/tax`)
        .then(({ data }) => {
          if (data.tax.default && data.tax.default.length) {
            this.tax.default = data.tax.default;
          }
          if (data.tax.country && data.tax.country.length) {
            this.tax.country = data.tax.country;
          }
        });
    },
    refreshTaxes() {
      return this.getTaxes().catch(({ response }) => {
        this.$toast.error(response.data.message);
      });
    },
    async saveTaxes(deleted = null) {
      this.processing = true;
      this.hideError();

      const countries = this.tax.country.map((country) => {
        country.regions = country.regions.map((region) => {
          return {
            region: region.region_code == "all" ? "All Regions" : this.countries.find((countryData) => countryData.iso2 === region.country_code).states.find((state) => state.state_iso2 === region.region_code).state_name,
            region_code: region.region_code,
            country: country.country,
            country_code: country.country_code,
            tax: region.tax,
            label: region.label,
          };
        });
        return country;
      });
      const filteredData = countries.filter(item => item.regions.length > 0);
      this.tax.country = filteredData;

      await this.$axios
        .post(`/admin/tax`, {
          tax: this.tax,
        })
        .then(({ data }) => {
          this.refreshTaxes();
          this.resetData();
          this.$toast.success(data.message);
        })
        .catch(({ response }) => {
          // Nothing was deleted. Last in the list, so the errors stay at the right countries.
          if (deleted) this.tax.country.push(deleted);
          if (response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
            this.refreshTaxes();
          }
        })
        .finally(() => {
          this.closeModal();
          this.processing = false;
        });
    },
  },
};
</script>

<style scoped>
.tax-row { @apply grid gap-x-6 gap-y-4 sm:grid-cols-[1fr_1fr_1fr_2.25rem]; }
.tax-delete { @apply h-9 justify-self-end sm:mt-[1.625rem]; }
.tax-row-next { @apply border-t border-line pt-5 sm:border-0 sm:pt-0; }
/* On wide screens the first row's labels are the column titles. */
@media (min-width: 640px) {
  .tax-row-next label { @apply sr-only; }
  .tax-row-next .field, .tax-row-next .tax-delete { margin-top: 0; }
}
</style>
