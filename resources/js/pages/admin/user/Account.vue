<template>
  <PageLoading v-if="loading" />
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
              type="text"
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
              class="block text-sm sm:text-nowrap required text-foreground font-medium"
            >
              {{ $t("Credits") }}
            </label>
          </div>
          <div>
            <div class="flex">
              <div
                class="pointer-events-none flex items-center pl-3 pr-2 py-2 bg-muted text-muted-fg border border-line rounded-l-lg"
              >
                <span class="text-sm pr-0.5">{{
                  siteSettings.currency_symbol
                }}</span>
              </div>
              <input
                v-model="userInfo.credits"
                onwheel="this.blur()"
                type="number"
                id="credits"
                placeholder="0"
                class="field rounded-r-lg border-l-0"
              />
            </div>
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="credits_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              for="Password"
              class="block text-sm text-foreground font-medium"
            >
              {{ $t("Password") }}
            </label>
          </div>
          <div>
              <div class="relative">
                <input
                  id="password"
                  name="password"
                  :type="ConfirmPassword ? 'text' : 'password'"
                  :placeholder="$t('Enter Password')"
                  v-model="userInfo.password"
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
          </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="password_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>

    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div class="xl:col-span-3 2xl:col-span-2 col-span-3">
            <label
              for="Country"
              class="block text-sm sm:text-nowrap required text-foreground font-medium"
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
          <div class="xl:col-span-3 2xl:col-span-2 col-span-3 xl:block hidden"></div>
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
              for="region"
              class="block text-sm sm:text-nowrap required text-foreground font-medium"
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
              for="status"
              class="block text-sm required text-foreground font-medium"
            >
              {{ $t("Status") }}
            </label>
          </div>
          <div>
            <select
              v-model="userInfo.status"
              id="status"
              name="status"
              class="field"
            >
              <option
                :value="status.name"
                selected
                v-for="status in filterstatus"
                :key="status"
              >
                {{ $label(status.name.charAt(0).toUpperCase() + status.name.slice(1)) }}
              </option>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="status_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div class="xl:col-span-3 2xl:col-span-2 md:pt-0 pt-2 col-span-4">
            <label
              for="Timezone"
              class="block sm:whitespace-nowrap text-sm required text-foreground font-medium"
            >
              {{ $t("Timezone") }}
            </label>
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
              <template #caret="{ toggle }">
                <div class="multiselect__select" @mousedown.prevent.stop="toggle">
                  <span class="inline-flex mt-0.5"><Icon name="keyboard_arrow_down" :size="18" /></span>
                </div>
              </template>
              <template #noResult>{{ $t("Nothing found. Please try another search.") }}</template>
            </multiselect>
          </div>
        </div>
        <div class="space-y-1.5">
          <div class="xl:col-span-3 2xl:col-span-2 md:pt-0 pt-2 col-span-4 xl:block hidden"></div>
          <div>
            <small
              id="timezone_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div class="space-y-1.5">
        <div>
          <div
            class="grid grid-rows-2 grid-flow-col justify-between border-line border rounded-md p-3.5"
          >
            <div>
              <span class="block text-sm font-medium">
                {{ $t("Email Verification") }}
              </span>
            </div>
            <div class="row-span-2">
              <span class="block text-sm text-muted-fg">{{ userInfo.isVerified ? $t("Verified") : $t("Not verified") }}</span>
            </div>
            <div class="row-span-3 xs:items-center flex">
              <input
                type="checkbox"
                name="verified"
                :aria-label="$t('Email Verification')"
                v-model="userInfo.isVerified"
                class="h-5 w-5 items-end rounded border-line cursor-pointer text-brand-text"
              />
            </div>
          </div>
        </div>
      </div>
      <div class="border-line border rounded-md bg-card-head p-3.5 sm:mt-0 mt-5">
        <div class="flex justify-between items-center pb-2">
          <span class="block text-[16px] font-medium">
            {{ $t("Admin Access Control") }}
          </span>
          <input
            type="checkbox"
            name="admin_access"
            :aria-label="$t('Admin Access Control')"
            v-model="userInfo.is_admin"
            :disabled="user.id == $route.params.user"
            class="h-5 w-5 items-end rounded border-line focus:ring-brand cursor-pointer text-brand-text"
          />
        </div>
        <div class="xs:max-w-[90%]">
          <span class="text-sm text-muted-fg">
            {{ $t("Check this box to grant full admin rights, allowing the user to manage all system settings, tools and features.") }}
          </span>
        </div>
      </div>
    </div>

    <div class="flex flex-row-reverse p-5">
      <div class="text-end rounded-md">
        <Button :disabled="processing" @click="updateProfile">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : $t("Update") }}
        </Button>
      </div>
    </div>
  </div>
</template>

<script>
import Multiselect from "vue-multiselect";
import { useAuthStore } from "@/store/auth";
import { mapState } from "pinia";
export default {
  name: "Account",
  components: {
    Multiselect,
  },
  data() {
    return {
      breadcrumb: {
        // title: "User",
        icon: "groups",
        pages: [{ name: "Profile" }],
      },
      loading: true,
      processing: false,
      userInfo: {
        email_verified_at: false,
        is_admin: false,
        name: "",
        email: "",
        country_name: "",
        country_code: "",
        region_name: "",
        region_code: "",
        timezone: "",
        password: "",
        status: "",
        credits: "",
        isVerified: false,
      },
      filterstatus: [
        {
          name: "banned",
        },
        {
          name: "active",
        },
        {
          name: "pending",
        },
      ],
      ConfirmPassword: false,
      countries: [],
      timezones: [],
      timezone: null,
    };
  },
  watch: {
    "userInfo.timezone": {
      handler(val) {
        if (val) {
          setTimeout(() => {
            this.timezone = this.timezones.find((timezone) => {
              return timezone.value === val;
            });
          }, 200);
        }
      },
    },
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
    this.$emit("pass-breadcrumb", this.breadcrumb);
    await Promise.all([this.getCountries(), this.fetchTimezones(), this.fetchUser()]);
    this.timezone = this.timezones.find(({ value }) => value === this.userInfo.timezone);
    this.loading = false;
  },
  methods: {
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
    async fetchUser() {
      await this.$axios
        .get(`/admin/users/${this.$route.params.user}`)
        .then(({ data }) => {
          this.userInfo = {
            email_verified_at:
              data.user && data.user.email_verified_at !== null ? true : false,
            is_admin: data.user.is_admin || false,
            name: data.user.name || "",
            email: data.user.email || "",
            country_name: data.user.country_name || "",
            country_code: data.user.country_code || "",
            region_name: data.user.region_name || "",
            region_code: data.user.region_code || "",
            timezone: data.user.timezone || "",
            password: "", // Avoid setting password from the API response
            status: data.user.status || "",
            credits: data.user.credits ?? "",
            // As loaded: the backend applies only the difference, so a payment made meanwhile stays.
            credits_shown: data.user.credits,
            isVerified:
              data.user && data.user.email_verified_at !== null ? true : false,
          };
        })
        .catch(({ response: { data } }) => {
          this.$toast.error(data.message);
        })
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
    async updateProfile() {
      this.hideError();
      this.processing = true;
      this.userInfo.email_verified_at = this.userInfo.isVerified;
      const id = this.$route.params.user;
      if (this.timezone) {
        this.userInfo.timezone = this.timezone.value;
      } else {
        this.userInfo.timezone = null;
      }
      this.$axios
        .patch(`/admin/users/${id}`, this.userInfo)
        .then(({ data }) => {
          this.$toast.success(data.message);
          // Saved: the same change must not count again if the next load fails.
          this.userInfo.credits_shown = this.userInfo.credits;
          this.fetchUser();
        })
        .catch(({ response }) => {
          if (response.status !== 422) {
            this.$toast.error(response.data.message);
          } else {
            this.displayError(response.data);
          }
        })
        .finally(() => {
          this.processing = false;
        });
    },
  },
};
</script>
