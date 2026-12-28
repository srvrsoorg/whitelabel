<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <p class="text-2xl font-semibold tracking-tight">{{ $t("Users") }}</p>
    <div class="flex w-full flex-wrap items-center justify-end gap-2 md:w-auto">
      <SearchInput v-model="search" :placeholder="$t('Search User')" class="w-full xs:w-auto xs:flex-1 md:w-72" @search="handleSearch()" @clear="clearSearch" />
      <div class="flex flex-wrap items-center justify-end gap-2">
        <RefreshButton :loading="refreshing" @click="getUsers(pagination.current_page)" />
        <Button variant="neutral" @click="exportUsers()" :disabled="exporting"> 
          <span class="inline-flex" v-if="!exporting"><Icon name="download" /></span>
          <Icon v-if="exporting" name="spinner" class="animate-spin" />
          {{ $t("Export Users") }}
        </Button>
        <Button @click="openModal"><Icon name="plus" /> {{ $t("Create") }}</Button>
      </div>
    </div>
  </div>
  <div class="h-full mt-5">
    <Table :head="thead" v-if="users.length > 0" :busy="refreshing">
      <tr
        class="hover:bg-muted/50"
        v-for="user in users"
        :key="user.id"
      >
        <td class="py-3 pl-5 px-4 font-medium">#{{ user.id }}</td>
        <td class="whitespace-nowrap py-3 px-4">
          <div class="flex items-center">
            <div class="">
              <router-link
                :to="{
                  name: 'userProfile',
                  params: {
                    user: user.id,
                  },
                }"
              >
                <div class="flex max-w-52">
                  <span
                    class="font-medium truncate text-sm"
                    v-tooltip="user.name"
                    >{{ user.name }}</span
                  >
                </div>
              </router-link>
              <div class="flex items-center mt-0.5 gap-0.5">
                <span
                  class="text-muted-fg max-w-44 truncate"
                  v-tooltip="user.email"
                  >{{ user.email }}</span
                >

                <span
                  @click="copyToClipboard(user.email)"
                  class="inline-flex text-muted-fg hover:text-foreground cursor-pointer"
                ><Icon name="content_copy" :size="13" /></span>
              </div>
              <span class="text-sm text-muted-fg block mt-1">
                {{ formatDate(user.created_at) }}
              </span>
            </div>
          </div>
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ formatCurrency(user.credits) }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ user.servers_count }}
        </td>
        <td class="whitespace-nowrap py-3 px-4 text-center">
          <span v-if="user.email_verified_at" class="text-success">
            {{ $t("Yes") }}
          </span>
          <span v-else class="text-danger"> {{ $t("No") }} </span>
        </td>

        <td class="whitespace-nowrap py-3 font-medium pl-5">
          <UserStatus :status="user.status" />
        </td>
        <td class="whitespace-nowrap py-3 px-4 h-full text-center">
          <div class="flex items-center gap-4 justify-center">
            <router-link
              :to="{
                name: 'userProfile',
                params: {
                  user: user.id,
                },
              }" v-tooltip="$t('View')" class="btn-row w-8"><Icon name="visibility" /></router-link>
            <button
              type="button"
              :disabled="user.status === 'pending' || user.id === this.user.id"
              v-tooltip="user.id === this.user.id ? $t('You cannot ban your own account.') : { active: $t('Ban'), banned: $t('Active') }[user.status]"
              :class="['btn-row w-8', { 'btn-row-danger': user.status === 'active' }]"
              @click="openUserStatus(user)"
            >
              <Icon :name="user.status === 'banned' ? 'how_to_reg' : 'person_off'" />
            </button>
          </div>
        </td>
      </tr>
      <template #pagination>
        <Pagination
          v-model:perPage="per_page"
          :pagination="pagination"
          :busy="refreshing"
          @page-change="handlePageChange"
          @per-page-change="handlePerPageChange"
        />
      </template>
    </Table>
    <template v-else>
      <TableSkeleton :head="thead" v-if="refreshing" />
      <Table :head="thead" v-else>
        <tr>
          <td colspan="7" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? $t("Please wait...") : $t("No Users Found") }}
          </td>
        </tr>
      </Table>
    </template>
  </div>

  <Modal
    :show="open"
    @closeModal="closeModal"
    :modalTitle="$t('Create User')"
    :modelIcon="'person'"
    :customClass="['md:max-w-2xl text-xl']"
  >
    <div class="grid md:grid-cols-2 grid-cols-1 md:gap-4 gap-2">
      <div class="">
        <label
          for="name"
          class="text-sm required font-medium"
          >{{ $t("Name") }}</label
        >
        <input
          v-model="userInfo.name"
          type="text"
          name="name"
          id="name"
          class="field mt-2"
          :placeholder="$t('Enter Name')"
        />
        <small
          id="name_message"
          class="error_message text-danger text-xs"
        ></small>
      </div>
      <div class="col-span-1">
        <label
          for="email"
          class="text-sm required font-medium"
          >{{ $t("Email") }}</label
        >
        <input
          v-model="userInfo.email"
          type="text"
          name="email"
          id="email"
          class="field mt-2"
          :placeholder="$t('Enter Email')"
        />
        <small
          class="text-danger error_message text-xs"
          id="email_message"
        ></small>
      </div>
    </div>
    <div class="grid md:grid-cols-2 grid-cols-1 md:gap-4 gap-2 mt-2.5">
      <div class="">
        <label
          for="password"
          class="text-sm required font-medium"
          >{{ $t("Password") }}</label
        >
        <div class="relative">
          <input
            id="password"
            name="password"
            :type="Password ? 'text' : 'password'"
            :placeholder="$t('Enter Password')"
            v-model="userInfo.password"
            :class="{ 'tracking-widest': !Password }"
            class="field mt-2 placeholder:tracking-normal"
          />
          <PasswordVisibility
            :showPassword="Password"
            @toggle="Password = !Password"
          />
        </div>
        <small
          id="password_message"
          class="error_message text-danger text-xs"
        ></small>
      </div>
      <div class="">
        <label
          for="password"
          class="text-sm required font-medium"
          >{{ $t("Confirm Password") }}</label
        >
        <div class="relative">
          <input
            id="password_confirmation"
            name="password_confirmation"
            :type="showPassword ? 'text' : 'password'"
            :placeholder="$t('Enter Confirm Password')"
            v-model="userInfo.password_confirmation"
            :class="{ 'tracking-widest': !showPassword }"
            class="field mt-2 placeholder:tracking-normal"
          />
          <PasswordVisibility
            :showPassword="showPassword"
            @toggle="showPassword = !showPassword"
          />
        </div>
        <small
          id="password_confirmation_message"
          class="error_message text-danger text-xs"
        ></small>
      </div>
    </div>
    <div class="grid md:grid-cols-2 grid-cols-1 md:gap-4 gap-2 mt-2.5">
      <div class="">
        <label
          for="credits"
          class="text-sm required font-medium"
          >{{ $t("Credits") }}</label
        >
        <div class="flex">
          <div
            class="pointer-events-none flex items-center mt-2 pl-3 pr-2 py-2 bg-muted text-muted-fg border border-line rounded-l-lg"
          >
            <span class="text-sm">{{ siteSettings.currency_symbol }}</span>
          </div>
          <input
            v-model="userInfo.credits"
            type="number"
            name="credits"
            id="credits"
            class="field border-l-0 mt-2 rounded-r-lg pr-2"
            placeholder="0"
          />
        </div>
        <small
          class="text-danger error_message text-xs"
          id="credits_message"
        ></small>
      </div>
      <div class="">
        <label
          for="country_name"
          class="text-sm required font-medium"
          >{{ $t("Country") }}</label
        >
        <select
          id="country_name"
          v-model="userInfo.country_code"
          @change="updateCountryName()"
          :placeholder="$t('Select a Country')"
          class="field border-sm mt-2"
        >
          <option value="" disabled>{{ $t("Select a Country") }}</option>
          <template v-for="country in countries" :key="country">
            <option :value="country.iso2">
              {{ country.country_name }}
            </option>
          </template>
        </select>
        <small
          id="country_name_message"
          class="error_message text-danger text-xs"
        ></small>
      </div>
    </div>
    <div class="grid md:grid-cols-2 grid-cols-1 md:gap-4 gap-2 mt-2.5">
      <div class="">
        <label
          for="region_name"
          class="text-sm font-medium required"
          >{{ $t("Region") }}</label
        >
        <select
          id="region_code"
          name="region_code"
          @change="updateRegionName()"
          v-model="userInfo.region_code"
          :placeholder="$t('Select a Region')"
          class="field border-sm"
        >
          <option value="" disabled>{{ $t("Select a Region") }}</option>
          <template v-for="(region, key) in getRegions" :key="key">
            <option :value="region.state_iso2">
              {{ region.state_name }}
            </option>
          </template>
        </select>
        <small
          class="text-danger error_message text-xs"
          id="region_name_message"
        ></small>
      </div>

      <div class="">
        <label
          for="timezone"
          class="text-sm required font-medium"
          >{{ $t("Timezone") }}</label
        >
        <multiselect
          :selectLabel="$t('Press enter to select')"
          :selectedLabel="$t('Selected')"
          :deselectLabel="$t('Press enter to remove')"
          v-model="timezone"
          :options="timezones"
          :close-on-select="false"
          :clear-on-select="false"
          :searchable="true"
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
        <small
          class="text-danger error_message text-xs"
          id="timezone_message"
        ></small>
      </div>
    </div>
    <div class="panel-foot">
      <button @click="closeModal" type="button" class="btn btn-neutral">
        {{ $t("Cancel") }}
      </button>
      <Button :disabled="processing" @click="createUser">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Create") }}
      </Button>
    </div>
  </Modal>
  <Confirmation
    :show="userConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="title"
    :btnBgColor="action == 'active' ? 'bg-success' : 'bg-danger'"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    :disableButton="action !== 'active' && !reason" 
    @confirm="submit"
    @closeModal="closeModal"
    >
    <template #icon>
      <span
        v-if="action === 'banned'"
        class="inline-flex text-danger p-1.5"
      ><Icon name="person_off" :size="20" /></span>
      <span class="inline-flex text-success" v-else><Icon name="how_to_reg" :size="20" /></span>
    </template>
    <template #content>
      <span class="text-sm text-muted-fg">{{ message }}</span>
      <div class="my-3" v-if="action !== 'active'">
        <label
          class="font-medium text-sm text-foreground required"
          >{{ $t("Reason") }}</label
        >
        <input
          v-model="reason"
          type="text"
          id="reason"
          :placeholder="$t('Enter Reason')"
          class="field mt-2"
        />
        <small
          id="reason_message"
          class="error_message text-danger text-xs"
        ></small>
      </div>
      <p class="my-5 text-sm font-medium" v-if="action !== 'active'">
        {{ $t("This action will prevent the user from accessing the platform.") }}
      </p>
    </template>
  </Confirmation>
</template>

<script>
import UserStatus from "@/components/admin/UserStatus.vue";
import Multiselect from "vue-multiselect";
import { useAuthStore } from "@/store/auth";
import { mapState } from "pinia";
import downloadCsv from "@/mixins/downloadCsv";

export default {
  mixins: [downloadCsv],
  data() {
    return {
      breadcrumb: {
        icon: "groups",
        pages: [
          {
            name: "User Management",
          },
          {
            name: "Users",
          },
        ],
      },
      users: [],
      userConfirmation: false,
      showLoader: false,
      action: null,
      title: null,
      message: null,
      userId: null,
      reason: "",
      search: "",
      open: false,
      processing: false,
      per_page: 10,
      userInfo: {
        name: "",
        email: "",
        password: "",
        password_confirmation: "",
        country_name: "",
        country_code: "",
        region_name: "",
        region_code: "",
        timezone: "",
      },
      showPassword: false,
      Password: false,
      userInfo: {
        password: "",
      },
      countries: [],
      timezones: [],
      timezone: null,
      thead: [
        {
          title: "ID",
          classes: " pl-5 font-medium",
        },
        {
          title: "Name",
          classes: "font-medium",
        },
        {
          title: "Credits",
          classes: "text-left font-medium",
        },
        {
          title: "Servers",
          classes: "font-medium",
        },
        {
          title: "Verified",
          classes: "text-center font-medium",
        },
        {
          title: "Status",
          classes: "font-medium pl-5",
        },
        {
          title: "Actions",
          classes: "text-center font-medium",
        },
      ],
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      per_page: 10,
      refreshing: false,
      open: false,
      exporting: false
    };
  },
  components: {
    UserStatus,
    Multiselect,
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
  created() {
    this.handleSearch = this.$debounce(this.getUsers, 1000);
    this.fetchTimezones();
    this.getCountries();
    this.timezone = { name: "(UTC+00:00) Etc/UTC", value: "Etc/UTC" };
  },
  mounted() {
    this.getUsers();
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
    async getUsers(page = 1) {
      this.refreshing = true;
      let url = `/admin/users?page=${page}&per_page=${this.per_page}&search=${this.search}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.users = data.users.data;
          this.pagination = {
            current_page: data.users.current_page,
            last_page: data.users.last_page,
            per_page: data.users.per_page,
            total: data.users.total,
            next_page_url: data.users.next_page_url,
            prev_page_url: data.users.prev_page_url,
          };
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
        });
    },

    handlePageChange(newPage) {
      this.getUsers(newPage);
    },
    handlePerPageChange() {
      this.getUsers(1);
    },

    openUserStatus(user) {
      this.userConfirmation = true;
      this.userId = user.id;
      if (user.status === "active") {
        this.title = this.$t("Ban User");
        this.action = "banned";
        this.reason = user.ban_lock_reason ? user.ban_lock_reason.value : "";
        this.message = this.$t("Do you want to ban {email}?", { email: user.email });
      } else {
        this.title = this.$t("Activate User");
        this.action = "active";
        this.reason = user.ban_lock_reason ? user.ban_lock_reason.value : "";
        this.message = this.$t("Do you want to activate {email}?", { email: user.email });
      }
    },
    openModal() {
      this.open = true;
      this.userInfo = {
        ...this.userInfo,
        country_name: "",
        country_code: "",
        region_name: "",
        region_code: "",
      };
    },
    closeModal() {
      this.userConfirmation = false;
      this.showLoader = false;
      this.reason = "";
      this.open = false;
      this.processing = false;
      this.timezone = { name: "(UTC+00:00) Etc/UTC", value: "Etc/UTC" };
      this.userInfo = {
        name: "",
        email: "",
        password: "",
        password_confirmation: "",
        country_name: "",
        country_code: "",
        region_name: "",
        region_code: "",
        timezone: "",
      };
    },
    async submit() {
      this.hideError();
      this.showLoader = true;
      await this.$axios
        .post(`/admin/users/${this.userId}/status-update/${this.action}`, {
          reason: this.reason,
        })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.getUsers();
          this.closeModal();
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
    async createUser() {
      this.hideError();
      if (this.timezone) {
        this.userInfo.timezone = this.timezone.value;
      } else {
        this.userInfo.timezone = null;
      }
      if (this.processing) return;
      this.processing = true;
      await this.$axios
        .post(`/admin/users`, this.userInfo)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
          this.getUsers();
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
          this.processing = false;
        });
    },
    clearSearch() {
      this.search = "";
      this.handleSearch();
    },
    async exportUsers(){
      this.exporting = true
      await this.$axios.get(`/admin/users`).then(({data}) => {
        let columns = {
            id: this.$t("ID"),
            name: this.$t("Name"),
            email: this.$t("Email"),
            email_verified_at: this.$t("Email Verified At"),
            credits: this.$t("Credits"),
            servers_count: this.$t("Servers"),
            country_name: this.$t("Country"),
            region_name: this.$t("Region"),
            status: this.$t("Status"),
            created_at: this.$t("Created At")
        };

        this.downloadCSV(
              data.users,
              columns,
              "users.csv"
          );
      }).catch(({ response }) => {
        this.$toast.error(response.data.message);
      })
      .finally(() => {
        this.exporting = false;
      });
    }
  },
};
</script>
