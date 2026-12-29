<template>
  <GuestCard :title="$t('Create your account')">
    <form class="mt-6 space-y-5" action="javascript:void(0)" @submit="register()">
      <GuestField v-model="admin.name" name="name" :label="$t('Name')" :placeholder="$t('Enter Name')" autocomplete="name" autofocus />
      <GuestField v-model="admin.email" name="email" type="email" :label="$t('Email')" :placeholder="$t('Enter Email')" autocomplete="email" />
      <GuestField v-model="admin.password" name="password" type="password" :label="$t('Password')" :placeholder="$t('Enter Password')" :hint="$t('8 to 32 characters, with a capital letter, a number and one of these: {characters}', { characters: '@$!%*?&._+-' })" autocomplete="new-password" />
      <div>
        <label for="country_name" class="required block text-sm font-medium">{{ $t("Country") }}</label>
        <select id="country_name" v-model="admin.country_code" class="field mt-1.5" autocomplete="country" @change="updateCountryName()">
          <option value="" disabled>{{ $t("Select a Country") }}</option>
          <option v-for="country in countries" :key="country.iso2" :value="country.iso2">{{ country.country_name }}</option>
        </select>
        <small id="country_name_message" class="error_message text-danger"></small>
      </div>
      <div>
        <label for="region_name" class="required block text-sm font-medium">{{ $t("Region") }}</label>
        <select id="region_name" v-model="admin.region_code" name="region_name" class="field mt-1.5" :disabled="!admin.country_code" @change="updateRegionName()">
          <option value="" disabled>{{ $t("Select a Region") }}</option>
          <option v-for="region in getRegions" :key="region.state_iso2" :value="region.state_iso2">{{ region.state_name }}</option>
        </select>
        <small id="region_name_message" class="error_message text-danger"></small>
      </div>
      <Button :disabled="processing" class="w-full">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Register") }}
      </Button>
      <p v-if="siteSettings && (siteSettings.privacy_policy || siteSettings.terms_condition)" class="text-balance text-center text-xs text-muted-fg">
        <i18n-t
          v-if="siteSettings.terms_condition && siteSettings.privacy_policy"
          keypath="By registering, you agree to {terms} and {privacy}."
          tag="span"
          scope="global"
        >
          <template #terms><a :href="siteSettings.terms_condition" target="_blank" class="guest-link">{{ $t("Terms & Conditions") }}</a></template>
          <template #privacy><a :href="siteSettings.privacy_policy" target="_blank" class="guest-link">{{ $t("Privacy Policy") }}</a></template>
        </i18n-t>
        <i18n-t v-else keypath="By registering, you agree to {link}." tag="span" scope="global">
          <template #link>
            <a v-if="siteSettings.terms_condition" :href="siteSettings.terms_condition" target="_blank" class="guest-link">{{ $t("Terms & Conditions") }}</a>
            <a v-else :href="siteSettings.privacy_policy" target="_blank" class="guest-link">{{ $t("Privacy Policy") }}</a>
          </template>
        </i18n-t>
      </p>
    </form>
    <template #foot>
      {{ $t("Already have an account?") }}
      <router-link :to="{ name: 'login' }" class="guest-link whitespace-nowrap">{{ $t("Log In") }}</router-link>
    </template>
  </GuestCard>
</template>

<script>
import { mapActions } from "pinia";
import { useAuthStore } from "@/store/auth";
import { reloadWithMessage } from "@/plugins/reload-with-message";
import GuestField from "@/components/layout/GuestField.vue";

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
      countries: [],
    };
  },
  created() {
    this.getCountries();
  },
  components: { GuestField },
  computed: {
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
          this.setAccessToken(data.token);
          this.setUser(data.user);
          this.setIsAdmin(data.is_admin);
          this.setAuthenticated(true);
          reloadWithMessage(data.message);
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
