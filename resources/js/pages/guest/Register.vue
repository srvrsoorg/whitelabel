<template>
  <GuestCard wide>
      <h2 class="text-2xl font-semibold tracking-tight mt-7 px-2.5">{{ $t("Register") }}</h2>
      <p class="text-muted-fg text-sm mt-1 font-normal px-2.5">
        {{ $t("Create your {name} account", { name: app_name }) }}
      </p>
      <form
        action="javascript:void(0)"
        @submit="register()"
        class="mt-5 px-2.5"
      >
        <div>
          <label
            for="name"
            class="block text-sm text-foreground required font-medium"
          >
            {{ $t("Name") }}
          </label>
          <div class="mt-1.5">
            <input
              id="name"
              name="name"
              type="text"
              :placeholder="$t('Enter Name')"
              v-model="admin.name"
              class="field placeholder:tracking-normal"
            />
            <small id="name_message" class="error_message text-danger"></small>
          </div>
        </div>
        <div class="mt-4">
          <label
            for="email"
            class="block text-sm text-foreground required font-medium"
          >
            {{ $t("Email") }}
          </label>
          <div class="mt-1.5">
            <input
              id="email"
              name="email"
              type="email"
              :placeholder="$t('Enter Email')"
              v-model="admin.email"
              class="field placeholder:tracking-normal"
            />
            <small
              id="email_message"
              class="error_message text-danger"
            ></small>
          </div>
        </div>
        <div class="mt-4">
          <label
            for="password"
            class="block text-sm text-foreground required font-medium"
          >
            {{ $t("Password") }}
          </label>
          <div class="mt-1.5">
            <div class="relative">
              <input
                id="password"
                name="password"
                :type="showPassword ? 'text' : 'password'"
                :placeholder="$t('Enter Password')"
                v-model="admin.password"
                :class="{ 'tracking-widest': !showPassword }"
                class="field placeholder:tracking-normal"
              />
              <PasswordVisibility
                :showPassword="showPassword"
                @toggle="showPassword = !showPassword"
              />
            </div>
            <small
              id="password_message"
              class="error_message text-danger"
            ></small>
          </div>
        </div>

        <div class="grid md:grid-cols-2 grid-cols-1 gap-x-4">
          <div class="mt-4">
            <label
              for="country_name"
              class="block text-sm text-foreground required font-medium"
            >
              {{ $t("Country") }}
            </label>
            <div class="mt-1.5">
              <select
                id="country_name"
                v-model="admin.country_code"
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
              <small
                id="country_name_message"
                class="error_message text-danger"
              ></small>
            </div>
          </div>
          <div class="mt-4">
            <label
              for="region_name"
              class="block text-sm text-foreground required font-medium"
            >
              {{ $t("Region") }}
            </label>
            <div class="mt-1.5">
              <select
                id="region_name"
                name="region_name"
                @change="updateRegionName()"
                v-model="admin.region_code"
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
                id="region_name_message"
                class="error_message text-danger"
              ></small>
            </div>
          </div>
        </div>
        <div class="my-5 text-sm text-muted-fg" v-if="siteSettings && (siteSettings.privacy_policy || siteSettings.terms_condition)">
          <i18n-t
            v-if="siteSettings.terms_condition && siteSettings.privacy_policy"
            keypath="By registering, you agree to {terms} and {privacy}."
            tag="span"
            scope="global"
          >
            <template #terms><a :href="siteSettings.terms_condition" target="_blank" class="text-brand-text hover:underline">{{ $t("Terms & Conditions") }}</a></template>
            <template #privacy><a :href="siteSettings.privacy_policy" target="_blank" class="text-brand-text hover:underline">{{ $t("Privacy Policy") }}</a></template>
          </i18n-t>
          <i18n-t v-else keypath="By registering, you agree to {link}." tag="span" scope="global">
            <template #link>
              <a v-if="siteSettings.terms_condition" :href="siteSettings.terms_condition" target="_blank" class="text-brand-text hover:underline">{{ $t("Terms & Conditions") }}</a>
              <a v-else :href="siteSettings.privacy_policy" target="_blank" class="text-brand-text hover:underline">{{ $t("Privacy Policy") }}</a>
            </template>
          </i18n-t>
        </div>
        <div class="mt-5">
          <Button :disabled="processing" class="w-full">
            <Icon v-if="processing" name="spinner" class="animate-spin" />
            {{ processing ? $t("Please wait...") : $t("Register") }}
          </Button>
        </div>
      </form>
      <div class="flex items-center justify-center mt-3">
        <div class="text-center text-sm leading-6 text-muted-fg">
          <span class="mr-1 font-normal">{{ $t("Already have an account?") }}</span>
          <router-link
            :to="{ name: 'login' }"
            class="whitespace-nowrap text-brand-text hover:text-brand-text font-medium"
          > {{ $t("Log In") }}
          </router-link>
        </div>
      </div>
  </GuestCard>
</template>

<script>
import { mapActions, mapState } from "pinia";
import { useAuthStore } from "@/store/auth";
import { useSetupStore } from "@/store/setup.js";
import Multiselect from "vue-multiselect";

export default {
  data() {
    return {
      admin: {
        name: "",
        email: "",
        password: "",
        country_name: "",
        country_code: "",
        region_name: "",
        region_code: "",
      },
      processing: false,
      showPassword: false,
      showConfirmPassword: false,
      countries: [],
    };
  },
  created() {
    this.getCountries();
  },
  components: {
    Multiselect,
  },
  computed: {
    ...mapState(useSetupStore, ["smtpComplete"]),
    getRegions() {
      let country = this.countries.find(
        (country) => country.country_name === this.admin.country_name
      );
      return country ? country.states : [];
    },
  },
  methods: {
    ...mapActions(useAuthStore, [
      "setAuthenticated",
      "setAccessToken",
      "setUser",
      "setIsAdmin",
    ]),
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
      this.admin.country_name = "";
      this.admin.region_code = ""
      this.admin.region_name = ""
      this.admin.country_name = this.countries.find(
        (country) => country.iso2 === this.admin.country_code
      ).country_name;
    },
    updateRegionName() {
      this.admin.region_name = "";
      let country_data = this.countries.find(
        (country_data) => country_data.iso2 === this.admin.country_code
      );
      let region_data = country_data.states.find(region => region.state_iso2 === this.admin.region_code)
      this.admin.region_name =  region_data ? region_data.state_name : ''
    },
    async register() {
      this.hideError();
      this.processing = true;

      await this.$axios
        .post("/register", this.admin)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.setAccessToken(data.token);
          this.setUser(data.user);
          this.setIsAdmin(data.is_admin);
          this.setAuthenticated(true);
          location.reload();
        })
        .catch(({ response }) => {
          if (response !== undefined) {
            const { status, data } = response;
            if (status === 422) {
              this.displayError(data);
            } else {
              this.$toast.error(data.message);
            }
          }
        })
        .finally(() => {
          this.processing = false;
        });
    },
  },
};
</script>
