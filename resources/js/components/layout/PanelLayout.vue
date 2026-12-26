<template>
  <div class="flex min-h-screen flex-col bg-background text-foreground">
    <VerifyEmailNotice v-if="unverified" />

    <aside
      ref="aside"
      :class="[
        'fixed bottom-0 left-0 z-50 hidden overflow-hidden transition-[width] duration-200 motion-reduce:transition-none lg:block',
        unverified ? 'top-10' : 'top-0',
        small ? 'w-14' : 'w-64',
        { 'shadow-float': collapsed && !small },
      ]"
      @pointerenter="peek(true, $event)"
      @pointerleave="peek(false, $event)"
      @pointerdown="touched = $event.pointerType === 'touch'"
      @focusin="$event.target.matches(':focus-visible') && (peeking = true)"
      @focusout="$refs.aside.contains($event.relatedTarget) || (peeking = false)"
    >
      <SideMenuItems :menuList="menuList" :home="home" :back="back" :small="small" @open="peeking = true" />
    </aside>

    <TransitionRoot as="template" :show="menuOpen">
      <Dialog as="div" class="relative z-[1000] lg:hidden" @close="menuOpen = false">
        <TransitionChild
          as="template"
          enter="transition-opacity duration-200"
          enter-from="opacity-0"
          enter-to="opacity-100"
          leave="transition-opacity duration-200"
          leave-from="opacity-100"
          leave-to="opacity-0"
        >
          <div class="fixed inset-0 bg-black/50" />
        </TransitionChild>
        <div class="fixed inset-0 flex">
          <TransitionChild
            as="template"
            enter="transition ease-in-out duration-200 transform"
            enter-from="-translate-x-full"
            enter-to="translate-x-0"
            leave="transition ease-in-out duration-200 transform"
            leave-from="translate-x-0"
            leave-to="-translate-x-full"
          >
            <DialogPanel class="relative h-full w-72 max-w-[85vw]">
              <SideMenuItems :menuList="menuList" :home="home" :back="back" />
              <button
                type="button"
                :aria-label="$t('Close menu')"
                class="absolute right-2 top-3.5 flex h-9 w-9 items-center justify-center rounded-md text-muted-fg hover:bg-muted hover:text-foreground"
                @click="menuOpen = false"
              >
                <Icon name="close" :size="18" />
              </button>
            </DialogPanel>
          </TransitionChild>
        </div>
      </Dialog>
    </TransitionRoot>

    <header
      :class="[
        'fixed inset-x-0 z-40 flex h-16 items-center gap-3 border-b border-line bg-background/80 px-4 backdrop-blur-xl transition-[left] duration-200 motion-reduce:transition-none sm:px-6',
        collapsed ? 'lg:left-14' : 'lg:left-64',
        unverified ? 'top-16 sm:top-10' : 'top-0',
      ]"
    >
      <button type="button" class="btn-bar w-9 lg:hidden" :aria-label="$t('Open menu')" @click="menuOpen = true">
        <Icon name="menu" />
      </button>
      <button
        v-tooltip.right="collapsed ? $t('Expand menu') : $t('Collapse menu')"
        type="button"
        class="btn-bar w-9 max-lg:hidden"
        :aria-label="collapsed ? $t('Expand menu') : $t('Collapse menu')"
        :aria-expanded="!collapsed"
        @click="toggleMenu"
      >
        <Icon name="panel-left" />
      </button>
      <div id="page-crumb" class="min-w-0 flex-1 max-sm:invisible"></div>
      <div v-if="user" class="flex flex-shrink-0 items-center gap-2">
        <slot name="bar" />
        <LanguageMenu />
        <ThemeToggle />
        <UserMenu :admin="admin" />
      </div>
    </header>
    <main
      :class="[
        'min-w-0 flex-1 px-4 pb-8 transition-[margin] duration-200 motion-reduce:transition-none sm:px-6 xl:px-8',
        collapsed ? 'lg:ml-14' : 'lg:ml-64',
        unverified ? 'pt-[9.5rem] sm:pt-32' : 'pt-[5.5rem]',
        { 'page-loading': loading },
      ]"
      :aria-busy="loading"
      :inert="loading"
    >
      <slot />
    </main>
  </div>
</template>

<script>
import { mapState } from "pinia";
import { Dialog, DialogPanel, TransitionChild, TransitionRoot } from "@headlessui/vue";
import { useAuthStore } from "@/store/auth";
import { pageLoading } from "@/pageLoading";
import SideMenuItems from "@/components/layout/SideMenuItems.vue";
import LanguageMenu from "@/components/layout/LanguageMenu.vue";
import ThemeToggle from "@/components/layout/ThemeToggle.vue";
import UserMenu from "@/components/layout/UserMenu.vue";
import VerifyEmailNotice from "@/components/VerifyEmailNotice.vue";

const KEY = "menu_collapsed";

export default {
  name: "PanelLayout",
  components: {
    Dialog,
    DialogPanel,
    LanguageMenu,
    SideMenuItems,
    ThemeToggle,
    TransitionChild,
    TransitionRoot,
    UserMenu,
    VerifyEmailNotice,
  },
  props: {
    menuList: { type: Array, required: true },
    home: { type: String, required: true },
    back: { type: Object, default: null },
    admin: Boolean,
  },
  data() {
    return { menuOpen: false, collapsed: false, peeking: false, touched: false };
  },
  computed: {
    small() {
      return this.collapsed && !this.peeking;
    },
    ...mapState(useAuthStore, ["user"]),
    loading() {
      return pageLoading.count > 0;
    },
    unverified() {
      return !this.admin && Boolean(this.user) && this.user.email_verified_at === null;
    },
  },
  watch: {
    $route() {
      this.menuOpen = false;
      if (this.touched) this.peeking = false;
    },
  },
  created() {
    try {
      this.collapsed = localStorage.getItem(KEY) !== null;
    } catch {
      // Private windows may refuse storage.
    }
  },
  mounted() {
    window.addEventListener("keydown", this.onKeydown);
    window.addEventListener("pointerdown", this.onPointerdown);
  },
  beforeUnmount() {
    clearTimeout(this.peekTimer);
    window.removeEventListener("keydown", this.onKeydown);
    window.removeEventListener("pointerdown", this.onPointerdown);
  },
  methods: {
    toggleMenu() {
      clearTimeout(this.peekTimer);
      this.peeking = false;
      this.collapsed = !this.collapsed;
      try {
        if (this.collapsed) localStorage.setItem(KEY, "1");
        else localStorage.removeItem(KEY);
      } catch {
        // The choice then lasts until the reload.
      }
    },
    // The collapsed menu opens over the page while the mouse is on it.
    peek(open, { pointerType }) {
      if (pointerType === "touch") return;
      clearTimeout(this.peekTimer);
      this.peekTimer = setTimeout(() => (this.peeking = open), open ? 120 : 260);
    },
    // Ctrl+B or Cmd+B, as in the hosting panel.
    onKeydown(event) {
      if (event.key !== "b" || !(event.ctrlKey || event.metaKey) || !window.matchMedia("(min-width: 1024px)").matches) return;
      event.preventDefault();
      this.toggleMenu();
    },
    onPointerdown({ target }) {
      if (!this.$refs.aside?.contains(target)) this.peeking = false;
    },
  },
};
</script>
