<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <template v-if="user">
    <section class="panel flex flex-wrap items-center justify-between gap-x-6 gap-y-4 p-5">
      <div class="flex min-w-0 items-center gap-4">
        <UserAvatar :src="user.avatar" :name="user.name" class="h-11 w-11 text-base" />
        <div class="min-w-0">
          <h1 class="flex items-center gap-2.5 text-lg font-semibold tracking-tight">
            <span class="truncate" v-tooltip="user.name">{{ user.name }}</span>
            <UserStatus :status="user.status" />
          </h1>
          <p class="flex items-center gap-1 text-sm text-muted-fg">
            <span class="truncate" v-tooltip="user.email">{{ user.email }}</span>
            <button
              type="button"
              :aria-label="$t('Copy email')"
              class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-sm hover:bg-muted hover:text-foreground"
              @click="copyToClipboard(user.email)"
            >
              <Icon name="copy" :size="14" />
            </button>
          </p>
        </div>
      </div>
      <div class="flex flex-wrap gap-2">
        <div v-if="!isOwnAccount" :class="{ 'cursor-not-allowed': isLoginDisabled }" v-tooltip="loginTooltip">
          <button
            type="button"
            class="btn btn-brand"
            :disabled="isLoginDisabled || switchingAccount"
            @click="switchAccount()"
          >
            <Icon name="switch_account" /> {{ switchingAccount ? $t("Logging in...") : $t("Log in as customer") }}
          </button>
        </div>
        <div :class="{ 'cursor-not-allowed': isDeleteDisabled }" v-tooltip="deleteDisabledTooltip">
          <button type="button" class="btn btn-danger" :disabled="isDeleteDisabled" @click="deleteAccounts()">
            <Icon name="delete" /> {{ $t("Delete Account") }}
          </button>
        </div>
      </div>
    </section>
  </template>
  <section v-else-if="loading" role="status" :aria-label="$t('Loading user')" class="panel flex items-center gap-4 p-5">
    <Skeleton class="h-11 w-11 flex-shrink-0 !rounded-full" />
    <div class="min-w-0 flex-1 space-y-2">
      <Skeleton class="h-5 w-40" />
      <Skeleton class="w-52" />
    </div>
    <Skeleton class="h-9 w-44 max-sm:hidden" />
    <Skeleton class="h-9 w-36 max-sm:hidden" />
  </section>
  <router-view
    :userData="user"
    :loading="loading"
    @refresh-user="fetchUser()"
    @pass-breadcrumb="handleObj"
  >
  </router-view>
  <Confirmation
    @closeModal="openConfirmation = false"
    :show="openConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="$t('Delete Account')"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="deleteAccount"
  >
    <template #icon>
      <span
        class="inline-flex text-danger"
      ><Icon name="person" :size="18" /></span>
    </template>
    <template v-slot:content
      ><span class="text-sm text-muted-fg">{{
        $t("Are you sure you want to delete the account {email}?", { email: user && user.email })
      }}</span>
      <p class="my-5 font-medium text-sm">
        {{
          $t("This action is permanent and it will remove all data associated with the account {email} and you will not be able to recover it again.", { email: user && user.email })
        }}
      </p>
    </template>
  </Confirmation>
</template>

<script>
import UserStatus from "@/components/admin/UserStatus.vue";
import { useAuthStore } from "@/store/auth";

export default {
  components: { UserStatus },
  setup() {
    const authStore = useAuthStore();
    return { authStore };
  },
  data() {
    return {
      breadcrumb: null,
      openConfirmation: false,
      showLoader: false,
      user: null,
      loading: true,
      breadcrumbUpdated: false,
      switchingAccount: false,
    };
  },
  created() {
    this.fetchUser();
  },
  watch: {
    user(newUser) {
      if (newUser && this.breadcrumb && !this.breadcrumbUpdated) {
        this.breadcrumb.pages.unshift({ name: "User", path: { name: "adminUsers" } }, { name: newUser.name });
        this.breadcrumbUpdated = true; // Set flag to true after updating breadcrumb
      }
    },
  },
  computed: {
    isOwnAccount() {
      return this.user && this.authStore.user && this.user.id === this.authStore.user.id;
    },
    isLoginDisabled() {
      if (!this.user) return true;
      return this.user.is_admin || ["banned", "locked"].includes(this.user.status);
    },
    loginDisabledTooltip() {
      if (!this.user) return "";
      if (this.user.is_admin) return this.$t("You cannot log in to another admin account.");
      if (this.user.status === "banned") return this.$t("You cannot log in to a banned user account.");
      if (this.user.status === "locked") return this.$t("You cannot log in to a locked user account.");
      return "";
    },
    loginTooltip() {
      if (!this.user) return "";
      if (this.isLoginDisabled) return this.loginDisabledTooltip;
      return this.$t("Log in as {email}", { email: this.user.email });
    },
    isDeleteDisabled() {
      if (!this.user) return true;
      return this.user.is_admin;
    },
    deleteDisabledTooltip() {
      if (!this.user) return "";
      if (!this.isDeleteDisabled) return "";
      if (this.isOwnAccount) return this.$t("You cannot delete your own account.");
      return this.$t("You cannot delete an admin account.");
    },
  },
  methods: {
    handleObj(data) {
      this.breadcrumb = data;
      if (this.user) {
        this.breadcrumb.pages.unshift({ name: "User", path: { name: "adminUsers" } }, { name: this.user.name });
        this.breadcrumbUpdated = true; // Set flag to true
      }
    },
    async fetchUser() {
      await this.$axios
        .get(`/admin/users/${this.$route.params.user}`)
        .then(({ data }) => {
          this.user = data.user;
        })
        .catch(({ response: { data } }) => {
          this.$toast.error(data.message);
        })
        .finally(() => {
          this.loading = false;
        });
    },
    async switchAccount() {
      this.switchingAccount = true;

      await this.$axios
        .post(`/admin/users/${this.$route.params.user}/switch-account`)
        .then(({ data }) => {
          this.authStore.applySession({ token: data.token, user: data.user });
          this.$toast.success(data.message);
          this.$router.push({ name: "dashboard" });
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.switchingAccount = false;
        });
    },
    deleteAccounts() {
      this.openConfirmation = true;
    },
    async deleteAccount() {
      this.showLoader = true;
      const id = this.$route.params.user;
      await this.$axios
        .delete(`/admin/users/${id} `)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.$router.push({ name: "adminUsers" });
          this.openConfirmation = false;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
          this.openConfirmation = false;
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
  },
};
</script>
