<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Settings") }}</h1>
  <section class="panel mt-5">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="prescriptions" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Billing Details") }}</h2>
    </div>
    <div class="grid gap-x-6 gap-y-5 p-5 sm:grid-cols-2">
      <div>
        <label for="name" class="block required text-sm font-medium">{{ $t("Full Name") }}</label>
        <input id="name" v-model="billingDetails.name" type="text" name="name" :placeholder="$t('Your company name')" class="field mt-1.5" />
        <small id="name_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <label for="email" class="block required text-sm font-medium">{{ $t("Email") }}</label>
        <input id="email" v-model="billingDetails.email" type="email" name="email" placeholder="noreply@example.com" class="field mt-1.5" />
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
        <input id="postal_code" v-model="billingDetails.postal_code" type="text" name="postal_code" placeholder="395006" class="field mt-1.5" />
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
    <div class="panel-head">
      <span class="icon-tile"><Icon name="settings_applications" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Billing Settings") }}</h2>
    </div>
    <div class="grid gap-x-6 gap-y-5 p-5 sm:grid-cols-2">
      <div>
        <div class="flex items-center gap-1">
          <label for="currency" class="required text-sm font-medium">{{ $t("Currency") }}</label>
          <span v-tooltip="$t('Select your preferred currency from the dropdown. The chosen currency symbol will be displayed across the panel, and all payments will be processed in that currency.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
        </div>
        <select
          id="currency"
          name="currency"
          :disabled="isDisableCurrency"
          v-model="billingDetails.currency"
          class="field mt-1.5"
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
        <small class="mt-1 block text-xs text-muted-fg">{{ $t("Once you set the currency, you can't update it.") }}</small>
        <small id="currency_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <div class="flex items-center gap-1">
          <label for="currency_locale" class="text-sm font-medium">{{ $t("Currency Format") }}</label>
          <span v-tooltip="$t('Select a Currency Format (locale) for number/currency display. If not selected, billing country locale will be used automatically.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
        </div>
        <select
          id="currency_locale"
          v-model="billingDetails.currency_locale"
          class="field mt-1.5"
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
        <small id="currency_locale_message" class="mt-1 block text-xs text-muted-fg">{{ $t("Example: {price}", { price: currencyFormatExample }) }}</small>
      </div>
      <div class="sm:col-span-2">
        <div class="flex items-center gap-1">
          <span class="required text-sm font-medium">{{ $t("Billing Mode") }}</span>
          <span v-tooltip="$t('Select the billing mode between prepaid or postpaid. Prepaid requires >0 credits, either free sign up credits or paid credits. Postpaid allows users to pay on the monthly basis after the services have been used.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
        </div>
        <div class="mt-2.5 flex gap-6">
          <label for="postpaid" class="flex items-center gap-2 text-sm">
            <input id="postpaid" v-model="billingDetails.billing_mode" type="radio" name="billing_mode" value="postpaid" class="h-4 w-4 border-line bg-card focus:ring-0" />
            {{ $t("Postpaid") }}
          </label>
          <label for="prepaid" class="flex items-center gap-2 text-sm">
            <input id="prepaid" v-model="billingDetails.billing_mode" type="radio" name="billing_mode" value="prepaid" class="h-4 w-4 border-line bg-card focus:ring-0" />
            {{ $t("Prepaid") }}
          </label>
        </div>
        <small id="billing_mode_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <div class="flex items-center gap-1">
          <label for="new_registration_free_credits" class="required text-sm font-medium">{{ $t("Free Signup Credit") }}</label>
          <span v-tooltip="$t('This option allows you to offer a specific amount of free credit to new users who registered for the service. This can be used as an incentive to encourage users to signup and experience the service.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
        </div>
        <div class="mt-1.5 flex">
          <span class="flex items-center rounded-l-lg border border-line bg-muted px-3 text-sm text-muted-fg">{{ currencySymbol }}</span>
          <input id="new_registration_free_credits" v-model="billingDetails.new_registration_free_credits" type="number" name="new_registration_free_credits" placeholder="0" class="field rounded-r-lg border-l-0" />
        </div>
        <small id="new_registration_free_credits_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <div class="flex items-center gap-1">
          <label for="minimum_recharge_amount" class="required text-sm font-medium">{{ $t("Min. Recharge") }}</label>
          <span v-tooltip="$t('Specify the minimum amount that users must recharge their account with to access the service. This ensures that users have a certain level of investment in the service and users cannot add less than the designated amount to their balance.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
        </div>
        <div class="mt-1.5 flex">
          <span class="flex items-center rounded-l-lg border border-line bg-muted px-3 text-sm text-muted-fg">{{ currencySymbol }}</span>
          <input id="minimum_recharge_amount" v-model="billingDetails.minimum_recharge_amount" type="number" name="minimum_recharge_amount" placeholder="10" class="field rounded-r-lg border-l-0" />
        </div>
        <small id="minimum_recharge_amount_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <div class="flex items-center gap-1">
          <label for="due_days" class="required text-sm font-medium">{{ $t("Payment Due (days)") }}</label>
          <span v-tooltip="$t('Number of days customers have to add credits after their balance runs out. After that, they can\'t open the panels of their servers.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
        </div>
        <input id="due_days" v-model="billingDetails.due_days" type="number" name="due_days" placeholder="3" class="field mt-1.5" />
        <small id="due_days_message" class="error_message text-xs text-danger"></small>
      </div>
      <div>
        <div class="flex items-center gap-1">
          <label for="retention_period" class="required text-sm font-medium">{{ $t("Retention Time (days)") }}</label>
          <span v-tooltip="$t('Number of days the servers are kept after the payment is due. After that, they are deleted permanently.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
        </div>
        <input id="retention_period" v-model="billingDetails.retention_period" type="number" name="retention_period" placeholder="5" class="field mt-1.5" />
        <small id="retention_period_message" class="error_message text-xs text-danger"></small>
      </div>
    </div>
  </section>
  <section class="panel mt-5">
    <div class="panel-head head-row">
      <span class="icon-tile"><Icon name="contract" :size="18" /></span>
      <div class="head-text min-w-0">
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Tax Identification Numbers") }}</h2>
        <p class="text-sm text-muted-fg">{{ $t("Add your tax numbers here, for example GST number or VAT ID. They are shown on the invoices.") }}</p>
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
      >
      <div class="mb-5 text-sm font-medium flex gap-3">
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
