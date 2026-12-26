<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <h1 class="text-2xl text-foreground font-semibold tracking-tight">{{ $t("Profile") }}</h1>
  <div class="panel mt-5">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="account_circle" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Update Profile") }}</h2>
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
              v-model="userInfo.name"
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
            <label for="email"
              class="font-medium text-sm required"
              >{{ $t("Email") }}</label
            >
          </div>
          <div>
            <input
              v-model="userInfo.email"
              readonly
              type="text"
              name="email"
              id="email"
              :placeholder="$t('Enter Email')"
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
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              for="country_name"
              class="block text-sm required text-foreground font-medium"
            >
              {{ $t("Country") }}
            </label>
          </div>
          <div>
            <select
              id="country_name"
              v-model="userInfo.country_code"
              @change="updateCountryName()"
              :placeholder="$t('Select a Country')"
              class="field"
            >
              <option value="" disabled>{{ $t("Select a Country") }}</option>
              <template v-for="country in countries" :key="country.iso2">
                <option :value="country.iso2">
                  {{ country.country_name }}
                </option>
              </template>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="country_name_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              for="region_name"
              class="block text-sm required text-foreground font-medium"
            >
              {{ $t("Region") }}
            </label>
          </div>
          <div>
            <select
              id="region_name"
              name="region_name"
              @change="updateRegionName()"
              v-model="userInfo.region_code"
              :placeholder="$t('Select a Region')"
              class="field"
            >
              <option value="" disabled>{{ $t("Select a Region") }}</option>
              <template v-for="(region, key) in getRegions" :key="key">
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
              id="region_name_message"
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
            <label
              for="region_name"
              class="block text-sm required font-medium"
              >{{ $t("Timezone") }}</label
            >
          </div>
          <div>
            <multiselect
              :selectLabel="$t('Press enter to select')"
              :selectedLabel="$t('Selected')"
              :deselectLabel="$t('Press enter to remove')"
              v-model="timezone"
              :options="timezones"
              :close-on-select="false"
              :clear-on-select="false"
              :searchable="true"
              :hideSelected="true"
              :closeOnSelect="true"
              :placeholder="$t('Select Timezone')"
              label="name"
              track-by="value"
            >
              <template  #caret="{ toggle }">
                <div class="multiselect__select" @mousedown.prevent.stop="toggle">
                  <span class="inline-flex mt-0.5"><Icon name="keyboard_arrow_down" :size="18" /></span>
                </div>
              </template>
              <template #noResult>{{ $t("Nothing found. Please try another search.") }}</template>
            </multiselect>
          </div>
        </div>
        <div class="space-y-1.5">

          <div>
            <small
              id="timezone_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>

    <div class="flex flex-row-reverse p-5" v-if="user">
      <div class="text-end">
        <Button :disabled="processing" @click="updateProfile">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : $t("Update") }}
        </Button>
      </div>
    </div>
  </div>
  <section
    v-if="userInfo.credits > 0"
    class="panel mt-5 flex flex-wrap items-center justify-between gap-4 p-5"
  >
    <div class="max-w-3xl">
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Delete Account") }}</h2>
      <p class="mt-0.5 text-sm text-muted-fg">
        {{ $t("Your account will be closed, and you won't be able to log in again. This can't be undone. Please delete all your servers first.") }}
      </p>
    </div>
    <Button type="button" variant="danger" @click="accountdelete"><Icon name="delete" /> {{ $t("Delete Account") }}</Button>
  </section>
  <Confirmation
    :show="openConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="$t('Delete Account')"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="deleteAccount"
    @closeModal="closeModal"
  >
    <template #icon>
      <span class="inline-flex text-danger"
        ><Icon name="account_box" :size="18" /></span>
    </template>
    <template v-slot:content>
      <span class="text-sm text-muted-fg">{{ message }}</span>
      <div class="my-5">
        <span
          class="text-foreground font-medium text-sm required"
          >{{ $t("Password") }}</span
        >
        <div class="relative">
          <input
            id="password"
            name="password"
            :type="ConfirmPassword ? 'text' : 'password'"
            :placeholder="$t('Enter Password')"
            v-model="password"
            :class="{ 'tracking-widest': !ConfirmPassword }"
            class="field placeholder:tracking-normal"
          />
          <PasswordVisibility
            :showPassword="ConfirmPassword"
            @toggle="ConfirmPassword = !ConfirmPassword"
          />
        </div>
        <small
          id="password_message"
          class="error_message text-danger text-xs"
        ></small>
      </div>

      <div class="my-5">
        <p v-if="user" class="font-medium text-sm">
          {{
            $t("The account {email} and its credits will be lost. This can't be undone.", { email: user.email })
          }}
        </p>
      </div>
    </template>
  </Confirmation>
</template>

<script>
import { useAuthStore } from "@/store/auth";
import { mapState, mapActions } from "pinia";
import Multiselect from "vue-multiselect";

export default {
  name: "AccountInformation",
  components: {
    Multiselect,
  },

  data() {
    return {
      breadcrumb: {
        // title: "Account",
        icon: "account_box",
        pages: [{ name: "Account" },{ name: "Profile" }],
      },
      loading: true,
      processing: false,
      id: "",
      openConfirmation: false,
      showLoader: false,
      message: "",
      userInfo: {
        name: "",
        email: "",
        country_name: "",
        country_code: "",
        region_name: "",
        region_code: "",
        timezone: "",
      },
      ConfirmPassword: false,
      countries: [],
      timezones: [],
      timezone: null,
    };
  },
  computed: {
    ...mapState(useAuthStore, ["user"]),
    getRegions() {
      let country = this.countries.find(
        (country) => country.country_name === this.userInfo.country_name
      );
      return country ? country.states : [];
    },
  },
  async created() {
    this.userInfo = { ...this.user };
    await Promise.all([this.getCountries(), this.fetchTimezones()]);
    if (this.userInfo.timezone) {
      this.timezone = this.timezones.find(
        (timezone) => timezone.value === this.userInfo.timezone
      );
    }
    this.loading = false;
  },
  methods: {
    ...mapActions(useAuthStore, ["getUser", "authLogout"]),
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
    async fetchTimezones() {
      await this.$axios
        .get("/timezone")
        .then(({ data }) => {
          Object.keys(data).forEach((key) => {
            let obj = {
              name: `${data[key]}`,
              value: key,
            };
            this.timezones.push(obj);
          });
        })
        .catch(() => {
          this.timezones = [];
        });
    },
    async deleteAccount() {
      this.showLoader = true;
      this.hideError();
      await this.$axios
        .post("user/delete", { password: this.password })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
          this.authLogout();
          this.$router.push({
            name: "login",
          });
        })
        .catch(({ response }) => {
          if (response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
            this.closeModal();
          }
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
    accountdelete() {
      this.openConfirmation = true;
      if (this.user) {
        this.message = this.$t("Are you sure you want to delete the account linked to {email}?", { email: this.user.email });
      }
    },
    closeModal() {
      this.openConfirmation = false;
      this.password = "";
    },
    updateCountryName() {
      this.userInfo.country_name = "";
      this.userInfo.region_code = "";
      this.userInfo.region_name = "";
      this.userInfo.country_name = this.countries.find(
        (country) => country.iso2 === this.userInfo.country_code
      ).country_name;
    },
    updateRegionName() {
      this.userInfo.region_name = "";
      let country_data = this.countries.find(
        (country_data) => country_data.iso2 === this.userInfo.country_code
      );
      let region_data = country_data.states.find(
        (region) => region.state_iso2 === this.userInfo.region_code
      );
      this.userInfo.region_name = region_data ? region_data.state_name : "";
    },
    async updateProfile() {
      this.hideError();
      this.processing = true;
      if (this.timezone) {
        this.userInfo.timezone = this.timezone.value;
      } else {
        this.userInfo.timezone = null;
      }
      this.$axios
        .patch("/user/update", this.userInfo)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.getUser();
        })
        .catch(({ response }) => {
          if (response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
          }
        })
        .finally(() => {
          this.processing = false;
        });
    },
  },
};
</script>
