<template>
  <PanelLayout :menuList="menuList" home="/">
    <template #bar>
      <router-link v-if="!['wallet', 'dashboard'].includes($route.name)" :to="{ name: 'wallet' }" class="btn-bar px-3" :aria-label="$t('Credits')">
        <Icon name="wallet" class="text-muted-fg max-[359px]:hidden" />
        <span class="tabular-nums">{{ formatCurrency(user?.credits) }}</span>
      </router-link>
    </template>
    <slot />
  </PanelLayout>
</template>

<script>
import { mapState } from "pinia";
import { useAuthStore } from "@/store/auth";
import PanelLayout from "@/components/layout/PanelLayout.vue";
import sideMenu from "@/sideMenu/sidebarList";

export default {
  name: "User",
  components: { PanelLayout },
  data() {
    return { paymentProviders: [] };
  },
  computed: {
    ...mapState(useAuthStore, ["user"]),
    autoRecharge() {
      const country = this.user?.effective_country_code || this.user?.country_code || "";
      return this.paymentProviders.includes("Stripe") && country.toUpperCase() !== "IN";
    },
    menuList() {
      if (this.autoRecharge) return sideMenu;
      return sideMenu.map((link) => ({
        ...link,
        children: link.children?.filter((child) => child.url !== "/billing/auto-recharge"),
      }));
    },
  },
  created() {
    this.$axios
      .get("/enable-providers")
      .then(({ data }) => {
        this.paymentProviders = data.payment || [];
      })
      .catch(() => {
        this.paymentProviders = [];
      });
  },
};
</script>
