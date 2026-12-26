<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Taxes") }}</h1>
  <div class="panel mt-5 pb-4">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="contract" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Default Tax Settings") }}</h2>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="font-medium sm:text-nowrap text-sm required"
              >{{ $t("Tax (%)") }}</label
            >
          </div>
          <div>
            <input
              onwheel="this.blur()"
              type="number"
              v-model="tax.default[0].tax"
              name="tax_default_0_tax"
              id="tax_default_0_tax"
              placeholder="18"
              class="field"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="tax_default_0_tax_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="font-medium sm:text-nowrap text-sm required"
              >{{ $t("Tax Label") }}</label
            >
          </div>
          <div>
            <input
              type="text"
              v-model="tax.default[0].label"
              name="tax_default_0_label"
              id="tax_default_0_label"
              :placeholder="$t('Enter Label')"
              class="field"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="tax_default_0_label_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
  </div>
  <template
    v-for="(country, country_index) in tax.country"
    :key="country_index"
  >
    <div class="panel mt-5">
      <div class="panel-head">
      <span class="icon-tile"><Icon name="contract" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Country Specific Settings - {country}", { country: country.country }) }}</h2>
    </div>
      <h1 class="px-7 mt-5 xl:py-2 sm:mt-0 text-sm text-muted-fg">
        {{ $t("Set tax rates for specific countries and regions. Expand a country to customize or add new regional tax details.") }}
      </h1>
      <template
        v-for="(region, region_index) in country.regions"
        :key="region_index"
      >
        <div
          class="grid sm:grid-cols-3 grid-cols-1 xl:gap-x-12 2xl:gap-20 sm:gap-x-5 gap-3 px-7 xl:my-5 my-4"
        >
          <div>
            <div class="space-y-1.5">
              <div>
                <label
                  class="font-medium sm:text-nowrap text-sm required"
                  >{{ $t("Tax (%)") }}</label
                >
              </div>
              <div>
                <input
                  onwheel="this.blur()"
                  type="number"
                  v-model="tax.country[country_index].regions[region_index].tax"
                  :name="`tax_country_${country_index}_regions_${region_index}_tax`"
                  :id="`tax_country_${country_index}_regions_${region_index}_tax`"
                  placeholder="18"
                  class="field"
                />
              </div>
            </div>
            <div class="space-y-1.5">
              <div>
                <small
                  :id="`tax_country_${country_index}_regions_${region_index}_tax_message`"
                  class="text-danger error_message text-xs"
                ></small>
              </div>
            </div>
          </div>
          <div>
            <div class="space-y-1.5">
              <div>
                <label
                  class="font-medium sm:text-nowrap text-sm required"
                  >{{ $t("Tax Label") }}</label
                >
              </div>
              <div>
                <input
                  type="text"
                  v-model="
                    tax.country[country_index].regions[region_index].label
                  "
                  :name="`tax_country_${country_index}_regions_${region_index}_label`"
                  :id="`tax_country_${country_index}_regions_${region_index}_label`"
                  :placeholder="$t('Enter Tax Label')"
                  class="field"
                />
              </div>
            </div>
            <div class="space-y-1.5">
              <div>
                <small
                  :id="`tax_country_${country_index}_regions_${region_index}_label_message`"
                  class="text-danger error_message text-xs"
                ></small>
              </div>
            </div>
          </div>
          <div>
            <div class="space-y-1.5">
              <div>
                <label
                  class="font-medium sm:text-nowrap text-sm required"
                  >{{ $t("Region") }}</label
                >
              </div>
              <div class="flex items-center gap-x-3">
                <div class="w-full">
                  <select
                    :id="`tax_country_${country_index}_regions_${region_index}_region`"
                    :name="`tax_country_${country_index}_regions_${region_index}_region`"
                    @change="updateRegionName(country_index, region_index)"
                    v-model="
                      tax.country[country_index].regions[region_index]
                        .region_code
                    "
                    :placeholder="$t('Select a Country')"
                    class="field"
                  >
                    <option value="all">{{ $t("All Regions") }}</option>
                    <template
                      v-for="(region, key) in getRegions(country.country)"
                      :key="key"
                    >
                      <option :value="region.state_iso2">
                        {{ region.state_name }}
                      </option>
                    </template>
                  </select>
                </div>
                <div class="sm:min-w-6">
                  <button
                    @click="removeRegion(country_index, region_index)"
                    type="button"
                    v-if="region.region_code !== 'all'"
                  >
                    <Icon name="delete" class="text-danger" />
                  </button>
                </div>
              </div>
            </div>
            <div class="space-y-1.5">
              <div>
                <small
                  :id="`tax_country_${country_index}_regions_${region_index}_region_message`"
                  class="text-danger error_message text-xs"
                ></small>
              </div>
            </div>
          </div>
        </div>
      </template>
      <div class="my-5 xl:my-7 px-7 xs:flex justify-between items-center gap-5">
        <button
          @click="removeCountry(country_index)" class="btn btn-danger w-full xs:w-fit">
        <span class="inline-flex"><Icon name="delete" :size="18" /></span>
          {{ $t("Delete Country") }}
        </button>
        <Button
          @click="addRegion(country.country_code)" class="mt-5 xs:mt-0 w-full xs:w-fit">
          <span class="inline-flex"><Icon name="add" :size="18" /></span>
          <span> {{ $t("Add Region") }} </span>
        </Button>
      </div>
    </div>
  </template>

  <div class="my-5 flex flex-wrap justify-end items-center gap-5">
    <Button :disabled="processing" @click="saveTaxes">
      <Icon v-if="processing" name="spinner" class="animate-spin" />
      {{ processing ? $t("Please wait...") : $t("Save") }}
    </Button>
    <Button @click="openModal">
      <span class="inline-flex"><Icon name="add" :size="18" /></span>
      <span> {{ $t("Add Country") }} </span>
    </Button>
  </div>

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
    <div class="flex flex-row-reverse bg-card rounded-md mt-3 gap-4">
      <div class="text-end rounded-md">
        <Button :disabled="processing" @click="saveCountry">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : $t("Add") }}
        </Button>
      </div>
      <button @click="closeModal" type="button" class="btn btn-neutral">
        {{ $t("Cancel") }}
      </button>
    </div>
  </Modal>
</template>
<script>
export default {
  name: "Taxes",
  data() {
    return {
      loading: true,
      open: false,
      processing: false,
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
  async created() {
    await Promise.all([this.getCountries(), this.getTaxes()]);
    this.loading = false;
  },
  methods: {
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
    removeCountry(countryIndex) {
      this.tax.country.splice(countryIndex, 1);
      this.saveTaxes();
    },
    saveCountry() {
      this.hideError();
      if (
        this.payload.country == "" ||
        this.payload.country_code == "" ||
        this.payload.tax == "" ||
        this.payload.label == ""
      ) {
        if (this.payload.country == "" || this.payload.country_code == "") {
          $(`#country_message`).html(this.$t("Country field is required.")).fadeIn();
        }
        if (this.payload.tax == "") {
          $(`#tax_message`).html(this.$t("Default Tax field is required.")).fadeIn();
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
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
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
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
    async saveTaxes() {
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
          this.getTaxes();
          this.resetData();
          this.$toast.success(data.message);
        })
        .catch(({ response }) => {
          if (response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
            this.getTaxes();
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
