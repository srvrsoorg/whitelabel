<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <p class="text-2xl flex gap-3 justify-between font-semibold tracking-tight text-foreground">
    {{ $t("Settings") }}
  </p>
  <div class="panel mt-5 pb-4">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="prescriptions" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Billing Details") }}</h2>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label for="name"
              class="font-medium sm:text-nowrap text-sm required"
              >{{ $t("Full Name") }}</label
            >
          </div>
          <div>
            <input
              type="text"
              name="name"
              v-model="billingDetails.name"
              id="name"
              :placeholder="$t('Your company name')"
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
            <label for="city"
              class="block font-medium text-sm required"
              >{{ $t("City") }}</label
            >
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
              class="font-medium sm:text-nowrap text-sm required"
              >{{ $t("Email") }}</label
            >
          </div>
          <div>
            <input
              v-model="billingDetails.email"
              type="email"
              name="email"
              id="email"
              class="field"
              placeholder="noreply@example.com"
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
            <label for="postal_code"
              class="font-medium text-sm sm:text-nowrap required"
            >
              {{ $t("Postal Code") }}</label
            >
          </div>
          <div>
            <input
              v-model="billingDetails.postal_code"
              type="text"
              name="postal"
              id="postal_code"
              class="field"
              placeholder="395006"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="postal_code_message"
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
            class="font-medium sm:text-nowrap text-sm required"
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

      <div class="grid grid-cols-1 xl:gap-0 gap-3">
        <div>
          <div class="space-y-1.5">
            <div>
              <label
                for="region"
                class="block text-sm required text-foreground font-medium"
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
                id="country_code_message"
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
                class="block text-sm sm:whitespace-nowrap required text-foreground font-medium"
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
            </div>
          </div>
          <div class="space-y-1.5">
            <div>
              <small
                id="region_code_message"
                class="text-danger error_message text-xs"
              ></small>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div class="panel mt-5 pb-4">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="settings_applications" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Billing Settings") }}</h2>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
    <div>
     <div class="space-y-1.5">
          <div>
            <div class="bg-warning/10 text-warning text-xs px-3 py-2 rounded-md md:mb-2">
              <b class="font-medium">{{ $t("Note:") }}</b> {{ $t("Once you set the currency, you can't update it.") }}
            </div>
          </div>
      </div>
      </div>
      <div>
         <div class="space-y-1.5">
          <div>
            <div class="bg-brand/10 text-brand-text text-xs px-3 py-2 rounded-md md:mb-2">
              <b class="font-medium">{{ $t("Note:") }}</b> {{ $t("Select a currency format, or use billing country format by default.") }}
            </div>
          </div>
          </div>
      </div>
  </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div class="items-center flex gap-1">
            <label for="currency"
              class="font-medium sm:text-nowrap text-sm after:content-['*'] after:text-danger"
            >
              {{ $t("Currency") }}</label
            >
            <span
              v-tooltip="
                $t('Select your preferred currency from the dropdown. The chosen currency symbol will be displayed across the panel, and all payments will be processed in that currency.')
              "
              class="text-brand-text inline-flex cursor-pointer"
            ><Icon name="info" :size="16" /></span>
          </div>
          <div>
            
            <select
              id="currency"
              name="currency"
              :disabled="isDisableCurrency"
              v-model="billingDetails.currency"
              class="field"
            >
              <option value="">{{ $t("Select a Currency") }}</option>
              <option
                :value="currency.code"
                v-for="currency in currencies"
                :key="currency.iso2"
              >
                {{ currency.name }} ({{ currency.symbol_native }})
              </option>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <div class="items-center"></div>
          <div>
            <small
              id="currency_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div class="items-center flex gap-1">
            <label for="currency_locale" class="font-medium sm:text-nowrap text-sm">
              {{ $t("Currency Format") }}
            </label>
            <span
              v-tooltip="
                $t('Select a Currency Format (locale) for number/currency display. If not selected, billing country locale will be used automatically.')
              "
              class="text-brand-text inline-flex cursor-pointer"
            ><Icon name="info" :size="16" /></span>
          </div>
          <div>
            
            <select
              id="currency_locale"
              v-model="billingDetails.currency_locale"
              class="field"
            >
              <option value="">{{ $t("Auto (based on Billing Country)") }}</option>
              <option
                :value="locale.locale"
                v-for="locale in sortedLocaleOptions"
                :key="locale.locale"
              >
                {{ locale.country.name }} ({{ locale.locale }})
              </option>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <div class="items-center flex gap-1"></div>
          <div>
            <small id="currency_locale_message" class="text-muted-fg text-xs">
              {{ $t("Example: {price}", { price: currencyFormatExample }) }}
            </small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div class="items-center flex gap-1">
            <label
              class="font-medium sm:text-nowrap text-sm required"
            >
              {{ $t("Billing Mode") }}</label
            >
            <span
              v-tooltip="
                $t('Select the billing mode between prepaid or postpaid. Prepaid requires >0 credits, either free sign up credits or paid credits. Postpaid allows users to pay on the monthly basis after the services have been used.')
              "
              class="text-brand-text inline-flex cursor-pointer"
            ><Icon name="info" :size="16" /></span>
          </div>
          <div>
            <div class="flex flex-row 2xl:flex-row 2xl:gap-10 gap-5 w-full">
              <div class="flex items-center">
                <input
                  v-model="billingDetails.billing_mode"
                  id="postpaid"
                  name="billing_mode"
                  type="radio"
                  class="inline-flex h-4 w-4 border-line bg-card focus:ring-0"
                  value="postpaid"
                />
                <label
                  for="postpaid"
                  class="ml-2 text-sm text-muted-fg inline-flex"
                >
                  {{ $t("Postpaid") }}
                </label>
              </div>
              <div class="flex items-center">
                <input
                  v-model="billingDetails.billing_mode"
                  id="prepaid"
                  name="billing_mode"
                  type="radio"
                  class="inline-flex h-4 w-4 border-line bg-card focus:ring-0"
                  value="prepaid"
                />
                <label
                  for="prepaid"
                  class="ml-2 text-sm text-muted-fg inline-flex"
                >
                  {{ $t("Prepaid") }}
                </label>
              </div>
            </div>
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="billing_mode_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div class="items-center flex gap-1">
            <label for="new_registration_free_credits"
              class="font-medium sm:text-nowrap text-sm required"
            >
              {{ $t("Free Signup Credit") }}</label
            >
            <span
              v-tooltip="
                $t('This option allows you to offer a specific amount of free credit to new users who registered for the service. This can be used as an incentive to encourage users to signup and experience the service.')
              "
              class="text-brand-text inline-flex cursor-pointer"
            ><Icon name="info" :size="16" /></span>
          </div>
          <div>
            <div class="flex">
              <div
                class="pointer-events-none flex items-center pl-3 pr-2 py-2 bg-muted text-muted-fg border border-line rounded-l-lg"
              >
                <span class="text-sm pr-0.5">{{ currencySymbol }}</span>
              </div>
              <input
                v-model="billingDetails.new_registration_free_credits"
                type="number"
                name="New Registration"
                id="new_registration_free_credits"
                class="field rounded-r-lg border-l-0"
                placeholder="0"
              />
            </div>
          </div>
        </div>
        <div class="space-y-1.5">
          <div class="items-center"></div>
          <div>
            <small
              id="new_registration_free_credits_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div class="items-center flex gap-1">
            <label for="minimum_recharge_amount"
              class="font-medium sm:text-nowrap text-sm required"
              >{{ $t("Min. Recharge") }}</label
            >
            <span
              v-tooltip="
                $t('Specify the minimum amount that users must recharge their account with to access the service. This ensures that users have a certain level of investment in the service and users cannot add less than the designated amount to their balance.')
              "
              class="text-brand-text inline-flex cursor-pointer"
            ><Icon name="info" :size="16" /></span>
          </div>
          <div>
            <div class="flex">
              <div
                class="pointer-events-none flex items-center pl-3 pr-2 py-2 bg-muted text-muted-fg border border-line rounded-l-lg"
              >
                <span class="text-sm pr-0.5">{{ currencySymbol }}</span>
              </div>
              <input
                v-model="billingDetails.minimum_recharge_amount"
                type="number"
                name="minimum_recharge_amount"
                id="minimum_recharge_amount"
                class="field rounded-r-lg border-l-0"
                placeholder="10"
              />
            </div>
          </div>
        </div>
        <div class="space-y-1.5">
          <div class="items-center"></div>
          <div>
            <small
              id="minimum_recharge_amount_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div class="items-center flex gap-1">
            <label for="due_days"
              class="block font-medium text-sm required"
            >
              {{ $t("Payment Due (days)") }}</label
            >
            <span
              v-tooltip="
                $t('Number of days customers have to add credits after their balance runs out. After that, they can\'t open the panels of their servers.')
              "
              class="text-brand-text inline-flex cursor-pointer"
            ><Icon name="info" :size="16" /></span>
          </div>
          <div>
            <input
              v-model="billingDetails.due_days"
              type="number"
              name="due_days"
              id="due_days"
              class="field"
              placeholder="3"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div class="items-center"></div>
          <div>
            <small
              id="due_days_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div class="items-center gap-1 flex">
            <label for="retention_period"
              class="font-medium sm:text-nowrap text-sm required"
            >
              {{ $t("Retention Time (days)") }}</label
            >
            <span
              v-tooltip="
                $t('Number of days the servers are kept after the payment is due. After that, they are deleted permanently.')
              "
              class="text-brand-text inline-flex cursor-pointer"
            ><Icon name="info" :size="16" /></span>
          </div>
          <div>
            <input
              v-model="billingDetails.retention_period"
              type="number"
              name="retention "
              id="retention_period"
              class="field"
              placeholder="5"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div class="items-center"></div>
          <div>
            <small
              id="retention_period_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div class="panel mt-5 pb-4">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="contract" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Tax Identification Numbers") }}</h2>
    </div>

    <div class="xl:px-10 px-5 sm:my-5 mt-3">
      <div class="sm:flex gap-8">
        <p class="text-sm text-muted-fg pt-0.5 flex-1">
          {{ $t("Add your tax numbers here, for example GST number or VAT ID. They are shown on the invoices.") }}
        </p>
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
    <div class="flex justify-end mr-5">
      <Button
        type="button"
        @click="addTax()"
       variant="neutral" class="mt-2 sm:mt-0">
        <Icon name="plus" />
        {{ $t("Add") }}
      </Button>
    </div>
  </div>

  <div class="panel-bar">
    <Button @click="updateBillingManagment"> {{ $t("Save Settings") }} </Button>
  </div>
  <Confirmation
    @closeModal="closeModal"
    :show="openConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="$t('Update Billing Management')"
    :btnBgColor="'bg-warning'"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="saveData"
  >
    <template #icon>
      <span class="inline-flex text-warning"
        ><Icon name="subheader" :size="18" /></span>
    </template>

    <template v-slot:content
      ><span class="text-sm text-muted-fg"
        >{{ $t("Are you sure you want to update your billing details?") }}
      </span>
      <div class="my-5 text-sm font-medium flex gap-3">
        <div>
          <span
            class="inline-flex bg-warning/10 text-warning rounded-full p-0.5 flex items-center"
          ><Icon name="check" :size="20" /></span>
        </div>
        <span>
          {{ $t("The changes for billing settings will be applied to all the users. Kindly review the details carefully before saving the updates.") }}
        </span>
      </div>
    </template>
  </Confirmation>
</template>
<script>
export default {
  name: "Settings",
  data() {
    return {
      breadcrumb: {
        title: "Billing",
        icon: "lab_profile",
        pages: [
          {
            name: "Billing",
          },
          { name: "Settings" }],
      },
      currencies: [],
      localeOptions: [],
      countries: [],
      loading: true,
      processing: false,
      showLoader: false,
      openConfirmation: false,
      isDisableCurrency: false,
      billingDetails: {
        billing_mode: "",
        name: "",
        email: "",
        address: "",
        city: "",
        region: "",
        region_code: "",
        country: "",
        country_code: "",
        postal_code: "",
        tax_numbers: [
          { name: "GST Number", value: "" },
          { name: "VAT ID", value: "" },
        ],
        created_at: "",
        update_at: "",
        price_per_gb: "",
        free_backups: "",
        free_backup_size: "",
        new_registration_free_credits: "",
        minimum_recharge_amount: "",
        due_days: "",
        currency: "",
        currency_symbol: "",
        currency_locale: "",
        invoice_prefix: "",
        refund_period: "",
        retention_period: "",
      },
    };
  },
  computed: {
    currencySymbol() {
      let currency_name = this.billingDetails.currency
        ? this.billingDetails.currency
        : window.siteSettings.currency;
      let currency = this.currencies.find(
        (currency) => currency.code === currency_name
      );
      return currency ? currency.symbol_native : "$";
    },
    getRegions() {
      let country = this.countries.find(
        (country) => country.country_name === this.billingDetails.country
      );
      return country ? country.states : [];
    },
    sortedLocaleOptions() {
      return [...this.localeOptions].sort((a, b) =>
        (a.country?.name || "").localeCompare(b.country?.name || "")
      );
    },
    effectiveCurrencyLocale() {
      if (this.billingDetails.currency_locale) {
        return this.billingDetails.currency_locale;
      }

      if (!this.billingDetails.country_code) {
        return "en-US";
      }

      return this.resolveLocaleFromCountryCode(this.billingDetails.country_code);
    },
    currencyFormatExample() {
      try {
        const currencyCode = this.billingDetails.currency || "USD";
        const formattedAmount = new Intl.NumberFormat(this.effectiveCurrencyLocale, {
          style: "currency",
          currency: currencyCode,
          currencyDisplay: "code",
          minimumFractionDigits: 3,
          maximumFractionDigits: 3,
        }).format(123456.789);

        return formattedAmount.replace(currencyCode, this.currencySymbol).replace(/\s+/g, "");
      } catch (error) {
        return "$123,456.789";
      }
    },
  },
  async mounted() {
    await Promise.all([
      this.fetchBillingManagement(),
      this.fetchCurrency(),
      this.fetchLocales(),
      this.getCountries(),
    ]);
    this.loading = false;
  },
  methods: {
    addTax() {
      let obj = { name: "", value: "" };
      this.billingDetails.tax_numbers.push(obj);
    },
    resolveLocaleFromCountryCode(countryCode) {
      const matchedLocale = this.localeOptions.find(
        (locale) => locale.country?.code === countryCode
      );
      return matchedLocale ? matchedLocale.locale : "en-US";
    },
    async fetchLocales() {
      await this.$axios
        .get(`/locales`)
        .then(({ data }) => {
          this.localeOptions = data.locales;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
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
    async fetchCurrency() {
      await this.$axios
        .get(`/currencies`)
        .then(({ data }) => {
          this.currencies = Object.keys(data.currencies).map((key) => ({
            code: key,
            ...data.currencies[key],
          }));
        })
        .catch((error) => {
          this.$toast.error(error.response.data.message);
        });
    },
    async fetchBillingManagement() {
      await this.$axios
        .get("/admin/billing-details")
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
            this.billingDetails = {
              ...data.billingDetail,
              tax_numbers: this.billingDetails.tax_numbers,
              currency_locale: data.billingDetail.currency_locale || "",
            };
            if (
              data.billingDetail.currency !== "" &&
              data.billingDetail.currency_symbol !== ""
            ) {
              this.isDisableCurrency = true;
            }
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.processing = false;
        });
    },
    updateBillingManagment() {
      this.openConfirmation = true;
    },
    closeModal() {
      this.openConfirmation = false;
    },
    async saveData() {
      this.hideError();
      this.showLoader = true;

      let { otherTaxs, ...otherProperties } = this.billingDetails;
      otherTaxs = this.billingDetails.tax_numbers.filter(
        (item) => item.name !== "" && item.value !== ""
      );

      let currency_symbol = this.currencies.find(
        (currency) => currency.code === this.billingDetails.currency
      );

      let final = {
        ...otherProperties,
        currency_symbol: currency_symbol ? currency_symbol.symbol_native : "",
        tax_numbers: otherTaxs.length ? [...otherTaxs] : null,
      };

      this.$axios
        .post(`/admin/billing-details`, final)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
          location.reload();
          setTimeout(() => {
            this.fetchBillingManagement();
          }, 600);
        })
        .catch(({ response }) => {
          if (response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
            this.fetchBillingManagement();
          }
          this.closeModal();
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
  },
};
</script>
