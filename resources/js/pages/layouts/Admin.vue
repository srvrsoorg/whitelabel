<template>
  <PanelLayout :menuList="menuList" :back="back" home="/admin" admin>
    <div v-if="back" class="mb-3 lg:hidden"><BackLink :to="back.path">{{ $label(back.text) }}</BackLink></div>
    <slot />
  </PanelLayout>
</template>

<script>
import PanelLayout from "@/components/layout/PanelLayout.vue";
import serverMenu from "@/adminSideMenu/servermenu";
import sideMenu from "@/adminSideMenu/sidebarList";
import userMenu from "@/adminSideMenu/userMenu";

export default {
  name: "Admin",
  components: { PanelLayout },
  computed: {
    // The pages of one server or one user have their own menu.
    section() {
      const { meta, params } = this.$route;
      if (meta.isAdminServer) {
        return { menu: serverMenu, id: params.server, back: { text: "Back to Servers", path: "/admin/servers" } };
      }
      if (meta.isAdminAccount) {
        return { menu: userMenu, id: params.user, back: { text: "Back to Users", path: "/admin/users" } };
      }
      return null;
    },
    menuList() {
      if (!this.section) return sideMenu;
      return this.section.menu.map((link) => ({ ...link, url: link.url.replace("{id}", this.section.id) }));
    },
    back() {
      return this.section?.back ?? null;
    },
  },
};
</script>
