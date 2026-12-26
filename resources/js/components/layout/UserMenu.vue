<template>
  <Menu v-if="user" as="div" class="relative">
    <MenuButton
      class="flex rounded-full outline-none ring-2 ring-transparent transition-shadow hover:ring-line focus-visible:ring-brand"
      :aria-label="$t('Account menu')"
    >
      <UserAvatar :src="user.avatar" :name="user.name" class="h-9 w-9 text-sm" />
    </MenuButton>
    <MenuItems
      class="absolute right-0 z-50 mt-1.5 w-60 rounded-lg border border-line bg-popover shadow-float outline-none"
    >
      <div class="flex items-center gap-2.5 border-b border-line p-2.5">
        <UserAvatar :src="user.avatar" :name="user.name" class="h-9 w-9 text-sm" />
        <div class="min-w-0">
          <p class="flex items-center gap-2 text-sm font-semibold">
            <span class="truncate">{{ user.name }}</span>
            <Badge v-if="is_admin" :badgeTitle="$t('Admin')" />
          </p>
          <p class="truncate text-xs text-muted-fg" :title="user.email">{{ user.email }}</p>
        </div>
      </div>
      <div class="space-y-0.5 p-1">
        <MenuItem v-slot="{ active }">
          <button type="button" :class="['menu-item', { 'bg-muted': active }]" @click="$router.push({ path: '/account/profile' })">
            <Icon name="account-settings" class="text-muted-fg" /> {{ $t("Account") }}
          </button>
        </MenuItem>
        <MenuItem v-if="admin" v-slot="{ active }">
          <button type="button" :class="['menu-item', { 'bg-muted': active }]" @click="$router.push({ name: 'dashboard' })">
            <Icon name="switch_account" class="text-muted-fg" /> {{ $t("Switch to User") }}
          </button>
        </MenuItem>
        <MenuItem v-else-if="is_admin || switched_from_admin" v-slot="{ active }" :disabled="switching">
          <button type="button" :disabled="switching" :class="['menu-item', { 'bg-muted': active }]" @click="switchToAdmin">
            <Icon name="shield" class="text-muted-fg" />
            {{ switching ? $t("Please wait...") : switched_from_admin ? $t("Return to Admin") : $t("Switch to Admin") }}
          </button>
        </MenuItem>
      </div>
      <div class="border-t border-line p-1">
        <MenuItem v-slot="{ active }">
          <button type="button" :class="['menu-item !text-danger', { 'bg-danger/10': active }]" @click="logout">
            <Icon name="logout" /> {{ $t("Log Out") }}
          </button>
        </MenuItem>
      </div>
    </MenuItems>
  </Menu>
</template>

<script>
import { mapActions, mapState } from "pinia";
import { Menu, MenuButton, MenuItem, MenuItems } from "@headlessui/vue";
import { useAuthStore } from "@/store/auth";

export default {
  name: "UserMenu",
  components: { Menu, MenuButton, MenuItem, MenuItems },
  props: { admin: Boolean },
  data() {
    return { switching: false };
  },
  computed: {
    ...mapState(useAuthStore, ["user", "is_admin", "switched_from_admin"]),
  },
  methods: {
    ...mapActions(useAuthStore, ["applySession", "authLogout"]),
    async switchToAdmin() {
      if (this.is_admin) {
        this.$router.push({ name: "adminDashboard" });
        return;
      }
      this.switching = true;
      await this.$axios
        .post("/user/switch-back-to-admin")
        .then(({ data }) => {
          this.applySession({ token: data.token, user: data.user });
          this.$toast.success(data.message);
          this.$router.push({ name: "adminDashboard" });
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.switching = false;
        });
    },
    async logout() {
      await this.$axios
        .get("/user/logout")
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.authLogout();
          this.$router.push("/login");
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
  },
};
</script>
